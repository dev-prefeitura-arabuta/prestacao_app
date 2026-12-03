<?php

namespace App\Console\Commands;

use App\Models\Accountability;
use App\Services\RagService;
use Illuminate\Console\Command;

class RagIndexCommand extends Command
{
    protected $signature = 'rag:index {--accountability= : ID específico da prestação para indexar}';

    protected $description = 'Processa e indexa documentos, dados do banco e legislação no banco vetorial RAG (PostgreSQL + pgvector)';

    public function handle(RagService $rag): int
    {
        $legCount = $rag->indexLegislation();
        $this->info("Legislação indexada: {$legCount} chunk(s).");

        $specificId = $this->option('accountability');
        if ($specificId !== null && $specificId !== '') {
            $res = $rag->indexAccountability((int) $specificId);
            $this->info("Prestação #{$specificId}: {$res['chunks_indexed']} chunk(s), {$res['attachments_processed']} anexo(s) processado(s).");
            return self::SUCCESS;
        }

        $totalChunks = 0;
        $totalAtts   = 0;
        $accs        = Accountability::orderBy('id', 'asc')->get();

        foreach ($accs as $acc) {
            $res = $rag->indexAccountability((int) $acc->id);
            $totalChunks += $res['chunks_indexed'];
            $totalAtts   += $res['attachments_processed'];
            $this->line("  • #{$acc->id} {$acc->title}: {$res['chunks_indexed']} chunk(s), {$res['attachments_processed']} anexo(s)");
        }

        $this->info("Indexação RAG concluída! Total: {$totalChunks} chunk(s) e {$totalAtts} anexo(s) em {$accs->count()} prestação(ões).");
        return self::SUCCESS;
    }
}
