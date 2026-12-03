<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class RagEmbeddingService
{
    public const DIMENSIONS = 384;

    /**
     * Gera um vetor de embedding L2-normalizado com 384 dimensões.
     * Prioriza Ollama (se RAG_EMBEDDING_PROVIDER=ollama e disponível) e usa
     * fallback semântico local determinístico (n-grams + termos PT-BR), sempre compatível com pgvector(384).
     *
     * @return array<int, float>
     */
    public function embed(string $text): array
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($clean === '') {
            return array_fill(0, self::DIMENSIONS, 0.0);
        }

        $provider = strtolower(trim((string) env('RAG_EMBEDDING_PROVIDER', 'local')));
        if ($provider === 'ollama') {
            $vec = $this->embedWithOllama($clean);
            if ($vec !== null) {
                return $vec;
            }
        }

        return $this->embedLocalHash($clean);
    }

    /**
     * Converte vetor float[] para literal pgvector: "[0.012345,-0.045678,...]".
     *
     * @param array<int, float> $vector
     */
    public function toPgVectorLiteral(array $vector): string
    {
        $parts = [];
        for ($i = 0; $i < self::DIMENSIONS; $i++) {
            $parts[] = number_format((float) ($vector[$i] ?? 0.0), 6, '.', '');
        }
        return '[' . implode(',', $parts) . ']';
    }

    /**
     * Similaridade de cosseno (fallback quando não está em PostgreSQL/pgvector).
     *
     * @param array<int, float> $a
     * @param array<int, float> $b
     */
    public function cosineSimilarity(array $a, array $b): float
    {
        $dot  = 0.0;
        $magA = 0.0;
        $magB = 0.0;
        $len  = min(count($a), count($b));
        for ($i = 0; $i < $len; $i++) {
            $va    = (float) $a[$i];
            $vb    = (float) $b[$i];
            $dot  += $va * $vb;
            $magA += $va * $va;
            $magB += $vb * $vb;
        }
        if ($magA <= 0.0 || $magB <= 0.0) {
            return 0.0;
        }
        return $dot / (sqrt($magA) * sqrt($magB));
    }

    /**
     * @return array<int, float>|null
     */
    private function embedWithOllama(string $text): ?array
    {
        try {
            $baseUrl = rtrim((string) env('OLLAMA_URL', 'http://127.0.0.1:11434'), '/');
            $model   = trim((string) env('RAG_EMBEDDING_MODEL', 'all-minilm'));

            $res = Http::timeout(10)->post($baseUrl . '/api/embeddings', [
                'model'  => $model,
                'prompt' => mb_substr($text, 0, 2000),
            ]);

            if (! $res->successful()) {
                return null;
            }

            $raw = $res->json('embedding');
            if (! is_array($raw) || empty($raw)) {
                return null;
            }

            // Ajusta para exatamente 384 dimensões e normaliza L2
            $vec = array_fill(0, self::DIMENSIONS, 0.0);
            foreach ($raw as $idx => $val) {
                $vec[$idx % self::DIMENSIONS] += (float) $val;
            }

            return $this->normalize($vec);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Vetorização local determinística (feature hashing de palavras, bigramas e 4-gramas de caracteres).
     *
     * @return array<int, float>
     */
    private function embedLocalHash(string $text): array
    {
        $norm = mb_strtolower($text, 'UTF-8');
        $norm = strtr($norm, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
        $norm = preg_replace('/[^a-z0-9\s]/', ' ', $norm) ?? $norm;
        $tokens = array_values(array_filter(
            preg_split('/\s+/', trim($norm)) ?: [],
            static fn ($t) => strlen($t) >= 2
        ));

        $stopwords = [
            'de', 'da', 'do', 'das', 'dos', 'em', 'na', 'no', 'nas', 'nos',
            'para', 'por', 'com', 'sem', 'que', 'uma', 'um', 'uns', 'umas',
            'os', 'as', 'ao', 'aos', 'ou', 'se', 'foi', 'ser', 'esta', 'este',
            'nesta', 'neste', 'sao', 'como', 'mais', 'pelo', 'pela',
        ];
        $stopMap = array_flip($stopwords);

        $vec = array_fill(0, self::DIMENSIONS, 0.0);
        $prev = null;

        foreach ($tokens as $tok) {
            if (isset($stopMap[$tok])) {
                $prev = null;
                continue;
            }

            $this->addFeature($vec, 'w:' . $tok, 2.0);

            if ($prev !== null) {
                $this->addFeature($vec, 'b:' . $prev . '_' . $tok, 2.5);
            }

            $len = strlen($tok);
            if ($len >= 4) {
                $max = min($len - 3, 12);
                for ($i = 0; $i < $max; $i++) {
                    $this->addFeature($vec, 'g:' . substr($tok, $i, 4), 0.6);
                }
            }

            $prev = $tok;
        }

        return $this->normalize($vec);
    }

    /**
     * @param array<int, float> $vec
     */
    private function addFeature(array &$vec, string $feature, float $weight): void
    {
        $h1   = crc32($feature);
        $h2   = crc32('s:' . $feature);
        $idx  = abs($h1) % self::DIMENSIONS;
        $sign = (($h2 & 1) === 0) ? 1.0 : -1.0;
        $vec[$idx] += $sign * $weight;
    }

    /**
     * @param array<int, float> $vec
     * @return array<int, float>
     */
    private function normalize(array $vec): array
    {
        $sumSq = 0.0;
        foreach ($vec as $v) {
            $sumSq += $v * $v;
        }
        if ($sumSq <= 0.0) {
            return $vec;
        }
        $inv = 1.0 / sqrt($sumSq);
        foreach ($vec as $i => $v) {
            $vec[$i] = $v * $inv;
        }
        return $vec;
    }
}
