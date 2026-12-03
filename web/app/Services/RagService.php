<?php

namespace App\Services;

use App\Models\Accountability;
use App\Models\AccountabilityAttachment;
use App\Models\AccountabilityItemStatus;
use App\Models\RagDocumentChunk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use ZipArchive;

class RagService
{
    private RagEmbeddingService $embedder;

    public function __construct(?RagEmbeddingService $embedder = null)
    {
        $this->embedder = $embedder ?? new RagEmbeddingService();
    }

    /**
     * Indexa a base de legislação / regras gerais de prestação de contas (global, accountability_id = null).
     */
    public function indexLegislation(): int
    {
        $docs = [
            [
                'title'   => 'Legislação — Prestação de Contas de Convênios e Transferências (Itens 01 a 24)',
                'content' => 'A prestação de contas de recursos públicos e convênios exige comprovação documental completa: '
                    . 'Balancete de prestação de contas (receita, despesa e saldos), cópias das notas de empenho, notas fiscais válidas com CNPJ e data dentro da vigência, '
                    . 'comprovantes de recolhimento de encargos tributários (INSS, ISS, FGTS), ordem de serviço, medições do período completo, '
                    . 'laudo técnico de engenharia assinado, acervo fotográfico atual do objeto, relação de bens adquiridos ou construídos, '
                    . 'ART (Anotação de Responsabilidade Técnica) de execução e fiscalização, comprovação de aporte e execução da contrapartida, '
                    . 'extratos bancários completos da conta específica e da aplicação financeira, conciliação bancária, placa de obra com marca oficial, '
                    . 'CNO (Cadastro Nacional de Obras em até 30 dias do início), parecer do órgão de controle interno municipal, CND da obra ao final, '
                    . 'comprovante de devolução de saldos e recolhimento de rendimentos, relatório físico-financeiro, termo de aceitação definitiva e termo de encerramento.',
            ],
            [
                'title'   => 'Legislação — Lei nº 14.133/2021 e Controle Interno Municipal',
                'content' => 'Conforme a Lei nº 14.133/2021 (Nova Lei de Licitações e Contratos) e normas dos Tribunais de Contas (TCE/SC), '
                    . 'todo pagamento de obra ou serviço público deve estar respaldado em nota de empenho prévia, liquidação baseada em medição ou ateste técnico, '
                    . 'nota fiscal correspondente ao objeto contratado e regularidade fiscal. Documentos rejeitados pelo controle interno devem ser substituídos '
                    . 'antes do envio final e da emissão do parecer conclusivo. O descumprimento do prazo limite sujeita o convênio a diligências e bloqueio de repasses.',
            ],
        ];

        $inserted = 0;
        foreach ($docs as $doc) {
            $inserted += $this->storeChunks(
                null,
                null,
                null,
                'legislation',
                $doc['title'],
                $doc['content'],
                ['scope' => 'global']
            );
        }

        return $inserted;
    }

    /**
     * Processa e indexa uma prestação de contas inteira: dados estruturados do banco + todos os documentos anexados (PDF, DOCX, XLSX, CSV, imagens OCR).
     *
     * @return array{chunks_indexed: int, attachments_processed: int}
     */
    public function indexAccountability(int $accountabilityId): array
    {
        $accObj = Accountability::find($accountabilityId);
        if (! $accObj) {
            return ['chunks_indexed' => 0, 'attachments_processed' => 0];
        }

        // Garante que a base de legislação global esteja indexada
        if (RagDocumentChunk::where('source_type', 'legislation')->count() === 0) {
            $this->indexLegislation();
        }

        // Limpa chunks antigos desta prestação para reindexação limpa
        RagDocumentChunk::where('accountability_id', $accountabilityId)->delete();

        $acc          = $accObj->toArray();
        $enabledItems = Accountability::getEnabledItemsForAccountability($acc);
        $statuses     = [];
        $reasons      = [];
        foreach (AccountabilityItemStatus::where('accountability_id', $accountabilityId)->get() as $st) {
            $statuses[(int) $st->item_number] = (string) $st->status;
            $reasons[(int) $st->item_number]  = (string) ($st->rejection_reason ?? '');
        }

        $attachments = AccountabilityAttachment::where('accountability_id', $accountabilityId)
            ->orderBy('item_number', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $attsByItem = [];
        foreach ($attachments as $att) {
            $attsByItem[(int) $att->item_number][] = $att;
        }

        $deadlineStr  = ! empty($acc['deadline']) ? date('d/m/Y', strtotime((string) $acc['deadline'])) : 'Não definido';
        $isOverdue    = ! empty($acc['deadline']) && strtotime((string) $acc['deadline']) < strtotime(date('Y-m-d'));
        $missingLines = [];
        $sentLines    = [];
        $rejLines     = [];

        foreach ($enabledItems as $num => $label) {
            $num    = (int) $num;
            $numPad = str_pad((string) $num, 2, '0', STR_PAD_LEFT);
            $clean  = rtrim((string) $label, ';.');
            $st     = $statuses[$num] ?? ($isOverdue ? 'prazo_vencido' : 'pendente');
            $cnt    = count($attsByItem[$num] ?? []);

            if ($cnt === 0) {
                $missingLines[] = "Item {$numPad} ({$clean}) — FALTANDO ANEXO (status: {$st})";
            } elseif ($st === 'rejeitado') {
                $rejLines[] = "Item {$numPad} ({$clean}) — REJEITADO: " . ($reasons[$num] ?: 'sem motivo informado');
            } else {
                $sentLines[] = "Item {$numPad} ({$clean}) — {$cnt} anexo(s) (status: {$st})";
            }
        }

        $dbSummary = "PRESTAÇÃO DE CONTAS #{$accountabilityId}: {$acc['title']}.\n"
            . "Descrição: " . ($acc['description'] ?: 'Sem descrição') . "\n"
            . "Prazo limite: {$deadlineStr}" . ($isOverdue ? ' (PRAZO VENCIDO)' : '') . "\n"
            . "Total de itens habilitados: " . count($enabledItems) . " | Itens sem anexo (faltando): " . count($missingLines)
            . " | Itens rejeitados: " . count($rejLines) . " | Itens com anexo: " . count($sentLines) . "\n\n"
            . "DOCUMENTOS FALTANDO:\n" . (empty($missingLines) ? "Nenhum documento faltando.\n" : implode("\n", $missingLines) . "\n")
            . "\nDOCUMENTOS REJEITADOS:\n" . (empty($rejLines) ? "Nenhum documento rejeitado.\n" : implode("\n", $rejLines) . "\n")
            . "\nDOCUMENTOS ANEXADOS:\n" . (empty($sentLines) ? "Nenhum documento anexado ainda.\n" : implode("\n", $sentLines));

        $chunksCount = $this->storeChunks(
            $accountabilityId,
            null,
            null,
            'database',
            "Checklist e Situação Atual — {$acc['title']}",
            $dbSummary,
            ['deadline' => $deadlineStr, 'missing_count' => count($missingLines)]
        );

        $attProcessed = 0;
        foreach ($attachments as $att) {
            $itemNum   = (int) $att->item_number;
            $numPad    = str_pad((string) $itemNum, 2, '0', STR_PAD_LEFT);
            $itemTitle = rtrim((string) ($enabledItems[$itemNum] ?? "Item {$numPad}"), ';.');
            $fullPath  = storage_path('app/' . $att->file_path);

            $extracted = $this->extractTextFromFile($fullPath, strtolower((string) $att->file_ext));
            $header    = "Item {$numPad} ({$itemTitle}) — Arquivo anexado: {$att->original_name} ({$att->file_ext}).\n";
            $body      = $extracted !== '' ? ($header . $extracted) : ($header . 'Arquivo anexado sem texto extraível.');

            $chunksCount += $this->storeChunks(
                $accountabilityId,
                $itemNum,
                (int) $att->id,
                'attachment',
                "Item {$numPad} — {$att->original_name}",
                $body,
                ['file_ext' => $att->file_ext, 'file_size' => (int) $att->file_size]
            );
            $attProcessed++;
        }

        return [
            'chunks_indexed'        => $chunksCount,
            'attachments_processed' => $attProcessed,
        ];
    }

    /**
     * Etapa de Retrieval (recuperação vetorial no PostgreSQL + pgvector via distância de cosseno).
     *
     * @return array<int, array<string, mixed>>
     */
    public function retrieve(string $question, ?int $accountabilityId = null, int $topK = 8): array
    {
        $queryVec = $this->embedder->embed($question);
        $driver   = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            $vecLiteral = $this->embedder->toPgVectorLiteral($queryVec);
            if ($accountabilityId !== null) {
                $rows = DB::select(
                    'SELECT id, accountability_id, item_number, attachment_id, source_type, source_title, chunk_index, content,
                            ROUND((1 - (embedding <=> ?::vector))::numeric, 4) AS similarity
                     FROM rag_document_chunks
                     WHERE embedding IS NOT NULL AND (accountability_id = ? OR accountability_id IS NULL)
                     ORDER BY embedding <=> ?::vector ASC
                     LIMIT ?',
                    [$vecLiteral, $accountabilityId, $vecLiteral, $topK]
                );
            } else {
                $rows = DB::select(
                    'SELECT id, accountability_id, item_number, attachment_id, source_type, source_title, chunk_index, content,
                            ROUND((1 - (embedding <=> ?::vector))::numeric, 4) AS similarity
                     FROM rag_document_chunks
                     WHERE embedding IS NOT NULL
                     ORDER BY embedding <=> ?::vector ASC
                     LIMIT ?',
                    [$vecLiteral, $vecLiteral, $topK]
                );
            }

            return array_map(static fn ($r) => (array) $r, $rows);
        }

        // Fallback em PHP quando rodando fora do PostgreSQL/pgvector
        $q = RagDocumentChunk::query();
        if ($accountabilityId !== null) {
            $q->where(static function ($sub) use ($accountabilityId) {
                $sub->where('accountability_id', $accountabilityId)->orWhereNull('accountability_id');
            });
        }

        $scored = [];
        foreach ($q->get() as $chunk) {
            $vec = json_decode((string) ($chunk->embedding_json ?? ''), true);
            $sim = is_array($vec) ? $this->embedder->cosineSimilarity($queryVec, $vec) : 0.0;
            $scored[] = [
                'id'                => (int) $chunk->id,
                'accountability_id' => $chunk->accountability_id,
                'item_number'       => $chunk->item_number,
                'attachment_id'     => $chunk->attachment_id,
                'source_type'       => $chunk->source_type,
                'source_title'      => $chunk->source_title,
                'chunk_index'       => (int) $chunk->chunk_index,
                'content'           => $chunk->content,
                'similarity'        => round($sim, 4),
            ];
        }

        usort($scored, static fn ($a, $b) => $b['similarity'] <=> $a['similarity']);
        return array_slice($scored, 0, $topK);
    }

    /**
     * Pipeline completo de pergunta RAG:
     * Pergunta → Retrieval no banco vetorial → LLM (Groq/Gemini/Ollama) → Resposta contextualizada com fontes.
     *
     * @return array<string, mixed>
     */
    public function ask(string $question, ?int $accountabilityId = null): array
    {
        $startedAt = microtime(true);
        $question  = trim($question);
        if ($question === '') {
            $question = 'Quais documentos estão faltando nesta prestação de contas?';
        }

        // Garante indexação atualizada da prestação solicitada
        if ($accountabilityId !== null) {
            $existingCount = RagDocumentChunk::where('accountability_id', $accountabilityId)->count();
            if ($existingCount === 0) {
                $this->indexAccountability($accountabilityId);
            }
        } elseif (RagDocumentChunk::count() === 0) {
            $this->indexLegislation();
        }

        $chunks = $this->retrieve($question, $accountabilityId, 8);

        // Sempre inclui o chunk de situação atual do banco de dados da prestação se existir
        if ($accountabilityId !== null) {
            $dbChunk = RagDocumentChunk::where('accountability_id', $accountabilityId)
                ->where('source_type', 'database')
                ->orderBy('chunk_index', 'asc')
                ->first();
            if ($dbChunk) {
                $alreadyIn = false;
                foreach ($chunks as $c) {
                    if ((int) ($c['id'] ?? 0) === (int) $dbChunk->id) {
                        $alreadyIn = true;
                        break;
                    }
                }
                if (! $alreadyIn) {
                    array_unshift($chunks, [
                        'id'                => (int) $dbChunk->id,
                        'accountability_id' => $accountabilityId,
                        'item_number'       => null,
                        'source_type'       => 'database',
                        'source_title'      => $dbChunk->source_title,
                        'content'           => $dbChunk->content,
                        'similarity'        => 1.0,
                    ]);
                }
            }
        }

        $contextBlocks = [];
        $sources       = [];
        foreach ($chunks as $idx => $c) {
            $n = $idx + 1;
            $contextBlocks[] = "[Fonte {$n} | {$c['source_title']}]:\n{$c['content']}";
            $sources[] = [
                'ref'         => "Fonte {$n}",
                'title'       => (string) $c['source_title'],
                'source_type' => (string) $c['source_type'],
                'item_number' => $c['item_number'] !== null ? (int) $c['item_number'] : null,
                'similarity'  => round(((float) ($c['similarity'] ?? 0)) * 100, 1),
                'excerpt'     => mb_substr((string) $c['content'], 0, 180) . '...',
            ];
        }

        $llmResult = $this->generateWithLlm($question, implode("\n\n---\n\n", $contextBlocks));
        $driver    = DB::connection()->getDriverName();
        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

        return [
            'success' => true,
            'answer'  => $llmResult['answer'],
            'sources' => $sources,
            'meta'    => [
                'architecture'     => 'RAG (Retrieval-Augmented Generation)',
                'vector_db'        => $driver === 'pgsql' ? 'PostgreSQL + pgvector (384d HNSW)' : 'Fallback JSON (' . $driver . ')',
                'llm'              => $llmResult['engine'],
                'chunks_retrieved' => count($chunks),
                'elapsed_ms'       => $elapsedMs,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function storeChunks(
        ?int $accountabilityId,
        ?int $itemNumber,
        ?int $attachmentId,
        string $sourceType,
        string $sourceTitle,
        string $rawText,
        array $metadata = []
    ): int {
        $cleaned = $this->cleanText($rawText);
        if ($cleaned === '') {
            return 0;
        }

        $chunks = $this->chunkText($cleaned, 700, 120);
        $driver = DB::connection()->getDriverName();
        $saved  = 0;

        foreach ($chunks as $idx => $chunkContent) {
            $hash = hash('sha256', ($accountabilityId ?? 'g') . '|' . $sourceType . '|' . $sourceTitle . '|' . $idx . '|' . $chunkContent);
            $vec  = $this->embedder->embed($sourceTitle . "\n" . $chunkContent);

            $row = RagDocumentChunk::create([
                'accountability_id' => $accountabilityId,
                'item_number'       => $itemNumber,
                'attachment_id'     => $attachmentId,
                'source_type'       => $sourceType,
                'source_title'      => mb_substr($sourceTitle, 0, 250),
                'chunk_index'       => $idx,
                'content'           => $chunkContent,
                'metadata'          => $metadata,
                'embedding_json'    => json_encode($vec),
                'content_hash'      => $hash,
            ]);

            if ($driver === 'pgsql') {
                $vecLiteral = $this->embedder->toPgVectorLiteral($vec);
                DB::statement(
                    'UPDATE rag_document_chunks SET embedding = ?::vector WHERE id = ?',
                    [$vecLiteral, $row->id]
                );
            }

            $saved++;
        }

        return $saved;
    }

    private function cleanText(string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text) ?? $text;
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        return trim($text);
    }

    /**
     * Divide o texto em chunks com sobreposição (overlap) preservando quebras naturais.
     *
     * @return array<int, string>
     */
    private function chunkText(string $text, int $chunkSize = 700, int $overlap = 120): array
    {
        $len = mb_strlen($text, 'UTF-8');
        if ($len <= $chunkSize) {
            return [$text];
        }

        $chunks = [];
        $start  = 0;
        while ($start < $len) {
            $slice = mb_substr($text, $start, $chunkSize, 'UTF-8');
            if ($start + $chunkSize < $len) {
                $lastBreak = max(
                    (int) mb_strrpos($slice, "\n"),
                    (int) mb_strrpos($slice, '. ')
                );
                if ($lastBreak > (int) ($chunkSize * 0.55)) {
                    $slice = mb_substr($slice, 0, $lastBreak + 1, 'UTF-8');
                }
            }

            $trimmed = trim($slice);
            if ($trimmed !== '') {
                $chunks[] = $trimmed;
            }

            $step = max(100, mb_strlen($slice, 'UTF-8') - $overlap);
            $start += $step;
        }

        return $chunks;
    }

    /**
     * Extrai texto de PDF, DOCX, XLSX, CSV, TXT e imagens (via OCR Tesseract).
     */
    private function extractTextFromFile(string $fullPath, string $ext): string
    {
        if (! is_file($fullPath)) {
            return '';
        }

        try {
            if ($ext === 'pdf' && class_exists(PdfParser::class)) {
                $parser = new PdfParser();
                $pdf    = $parser->parseFile($fullPath);
                return trim((string) $pdf->getText());
            }

            if ($ext === 'docx' && class_exists(ZipArchive::class)) {
                $zip = new ZipArchive();
                if ($zip->open($fullPath) === true) {
                    $xml = $zip->getFromName('word/document.xml') ?: '';
                    $zip->close();
                    return trim(strip_tags(str_replace(['</w:p>', '</w:tr>'], "\n", $xml)));
                }
            }

            if ($ext === 'xlsx' && class_exists(ZipArchive::class)) {
                $zip = new ZipArchive();
                if ($zip->open($fullPath) === true) {
                    $shared = [];
                    $ssXml  = $zip->getFromName('xl/sharedStrings.xml');
                    if ($ssXml) {
                        preg_match_all('/<t[^>]*>(.*?)<\/t>/s', $ssXml, $m);
                        $shared = array_map('html_entity_decode', $m[1] ?? []);
                    }
                    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml') ?: '';
                    $zip->close();
                    $lines = [];
                    if (! empty($shared)) {
                        $lines[] = implode(' | ', array_slice($shared, 0, 200));
                    }
                    if ($sheetXml !== '') {
                        $lines[] = trim(strip_tags(str_replace('</row>', "\n", $sheetXml)));
                    }
                    return trim(implode("\n", $lines));
                }
            }

            if (in_array($ext, ['csv', 'txt'], true)) {
                return trim((string) file_get_contents($fullPath));
            }

            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && class_exists(\thiagoalessio\TesseractOCR\TesseractOCR::class)) {
                $ocr = new \thiagoalessio\TesseractOCR\TesseractOCR($fullPath);
                $tesseractExe = 'C:\\Users\\Usuario\\AppData\\Local\\Programs\\Tesseract-OCR\\tesseract.exe';
                if (is_file($tesseractExe)) {
                    $ocr->executable($tesseractExe);
                }
                $tessDataDir = storage_path('app/tessdata');
                if (is_file($tessDataDir . DIRECTORY_SEPARATOR . 'por.traineddata')) {
                    $ocr->tessdataDir($tessDataDir)->lang('por');
                }
                return trim((string) $ocr->run());
            }
        } catch (Throwable) {
            return '';
        }

        return '';
    }

    /**
     * Etapa LLM da arquitetura RAG: analisa a pergunta junto aos trechos recuperados do banco vetorial.
     *
     * @return array{answer: string, engine: string}
     */
    private function generateWithLlm(string $question, string $context): array
    {
        $systemPrompt = 'Você é o assistente oficial de Prestação de Contas Pública rodando em arquitetura RAG (PostgreSQL + pgvector). '
            . 'Responda em português (pt-BR), de forma clara, objetiva e estruturada, baseando-se EXCLUSIVAMENTE nos trechos recuperados abaixo. '
            . 'Sempre cite explicitamente as fontes utilizadas (ex.: [Fonte 1], [Fonte 2]). '
            . 'Se algum dado não constar nas fontes, informe claramente sem inventar.';

        $userPrompt = "TRECHOS RECUPERADOS DO BANCO VETORIAL:\n\n{$context}\n\n"
            . "PERGUNTA DO USUÁRIO:\n{$question}\n\n"
            . "Responda com precisão e cite as fontes utilizadas:";

        // 1. Groq (se configurado no .env)
        $groqKey = trim((string) env('GROQ_API_KEY', ''));
        if ($groqKey !== '') {
            try {
                $model = trim((string) env('GROQ_MODEL', 'openai/gpt-oss-120b'), " '\"");
                $res   = Http::timeout(45)
                    ->withToken($groqKey)
                    ->post('https://api.groq.com/openai/v1/chat/completions', [
                        'model'       => $model,
                        'temperature' => 0.2,
                        'messages'    => [
                            ['role' => 'system', 'content' => $systemPrompt],
                            ['role' => 'user', 'content' => $userPrompt],
                        ],
                    ]);

                if ($res->successful()) {
                    $text = trim((string) ($res->json('choices.0.message.content') ?? ''));
                    if ($text !== '') {
                        return ['answer' => $text, 'engine' => "Groq ({$model})"];
                    }
                }
            } catch (Throwable) {
            }
        }

        // 2. Ollama local (fallback se estiver rodando)
        try {
            $ollamaUrl   = rtrim((string) env('OLLAMA_URL', 'http://127.0.0.1:11434'), '/');
            $ollamaModel = trim((string) env('OLLAMA_MODEL', 'llama3.2'));
            $res         = Http::timeout(25)->post($ollamaUrl . '/api/chat', [
                'model'    => $ollamaModel,
                'stream'   => false,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ]);
            if ($res->successful()) {
                $text = trim((string) ($res->json('message.content') ?? ''));
                if ($text !== '') {
                    return ['answer' => $text, 'engine' => "Ollama ({$ollamaModel})"];
                }
            }
        } catch (Throwable) {
        }

        // 3. Fallback extrativo contextualizado (sempre retorna resposta com fontes mesmo offline)
        return [
            'answer' => "Resposta baseada nos trechos recuperados do banco vetorial:\n\n" . mb_substr($context, 0, 1800),
            'engine' => 'Extrativo Local (RAG sem LLM externo)',
        ];
    }
}
