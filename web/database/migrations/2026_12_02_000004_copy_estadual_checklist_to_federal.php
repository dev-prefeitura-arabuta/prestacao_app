<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O checklist Federal passa a ter os mesmos 24 itens do Estadual (substitui os 18 itens
 * iniciais da migration 2026_12_02_000002). O administrador continua podendo ajustá-los
 * em "Itens do Checklist".
 *
 * Só roda enquanto não houver prestação federal cadastrada: status e anexos apontam para o
 * número do item, então trocar o catálogo depois descaracterizaria esses registros.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('accountability_checklist_items')) {
            return;
        }

        if (DB::table('public_accountability')->where('sphere', 'federal')->exists()) {
            return;
        }

        $estadual = DB::table('accountability_checklist_items')
            ->where('sphere', 'estadual')
            ->orderBy('item_number')
            ->get(['item_number', 'title', 'short_title']);

        if ($estadual->isEmpty()) {
            return;
        }

        $now  = now();
        $rows = $estadual->map(fn ($item) => [
            'sphere'      => 'federal',
            'item_number' => $item->item_number,
            'title'       => $item->title,
            'short_title' => $item->short_title,
            'created_at'  => $now,
            'updated_at'  => $now,
        ])->all();

        DB::transaction(function () use ($rows) {
            DB::table('accountability_checklist_items')->where('sphere', 'federal')->delete();
            DB::table('accountability_checklist_items')->insert($rows);
        });
    }

    public function down(): void
    {
        // Irreversível de propósito: o catálogo Federal anterior pode ter sido editado à mão.
    }
};
