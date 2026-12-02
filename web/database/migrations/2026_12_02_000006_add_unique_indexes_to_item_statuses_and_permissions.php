<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BUS-09: unicidade garantida pelo banco (antes dependia só do código).
 *
 * - public_accountability_item_statuses: uma linha por (prestação, item). setStatus() usa updateOrCreate,
 *   que em requisições simultâneas pode criar duas linhas.
 * - user_accountability_permissions: uma linha por (usuário, esfera, item). A tabela NÃO tem
 *   accountability_id: a permissão é global por esfera (ver 2026_12_02_000001).
 *
 * Antes de criar cada índice as duplicatas existentes são removidas, mantendo a linha mais recente
 * (status: maior updated_at, depois maior id; permissões: maior id — as linhas são equivalentes).
 * A deduplicação é feita em PHP, linha a linha, para funcionar igual em MySQL e SQLite.
 * Idempotente: se o índice já existir (por nome ou pelas mesmas colunas), nada é feito.
 */
return new class extends Migration
{
    private const STATUS_TABLE = 'public_accountability_item_statuses';
    private const STATUS_UNIQUE = 'item_statuses_accountability_item_unique';

    private const PERM_TABLE = 'user_accountability_permissions';
    private const PERM_UNIQUE = 'user_permissions_user_sphere_item_unique';

    public function up(): void
    {
        if (Schema::hasTable(self::STATUS_TABLE)) {
            $columns = ['accountability_id', 'item_number'];
            if (! $this->hasUnique(self::STATUS_TABLE, self::STATUS_UNIQUE, $columns)) {
                $this->dedupe(self::STATUS_TABLE, $columns, static function ($a, $b): int {
                    // Mais recente primeiro: updated_at desc (nulos por último), depois id desc
                    $cmp = strcmp((string) ($b->updated_at ?? ''), (string) ($a->updated_at ?? ''));

                    return $cmp !== 0 ? $cmp : ((int) $b->id <=> (int) $a->id);
                });

                Schema::table(self::STATUS_TABLE, function (Blueprint $table) use ($columns) {
                    $table->unique($columns, self::STATUS_UNIQUE);
                });
            }
        }

        if (Schema::hasTable(self::PERM_TABLE)) {
            $columns = Schema::hasColumn(self::PERM_TABLE, 'sphere')
                ? ['user_id', 'sphere', 'item_number']
                : ['user_id', 'item_number'];

            if (! $this->hasUnique(self::PERM_TABLE, self::PERM_UNIQUE, $columns)) {
                $this->dedupe(self::PERM_TABLE, $columns, static fn ($a, $b): int => (int) $b->id <=> (int) $a->id);

                Schema::table(self::PERM_TABLE, function (Blueprint $table) use ($columns) {
                    $table->unique($columns, self::PERM_UNIQUE);
                });
            }
        }
    }

    public function down(): void
    {
        // As duplicatas removidas não são restauradas (eram lixo de concorrência).
        if (Schema::hasTable(self::PERM_TABLE) && Schema::hasIndex(self::PERM_TABLE, self::PERM_UNIQUE)) {
            Schema::table(self::PERM_TABLE, function (Blueprint $table) {
                $table->dropUnique(self::PERM_UNIQUE);
            });
        }

        if (Schema::hasTable(self::STATUS_TABLE) && Schema::hasIndex(self::STATUS_TABLE, self::STATUS_UNIQUE)) {
            Schema::table(self::STATUS_TABLE, function (Blueprint $table) {
                $table->dropUnique(self::STATUS_UNIQUE);
            });
        }
    }

    /** @param list<string> $columns */
    private function hasUnique(string $table, string $name, array $columns): bool
    {
        return Schema::hasIndex($table, $name) || Schema::hasIndex($table, $columns, 'unique');
    }

    /**
     * Remove duplicatas de $columns, mantendo a primeira linha de cada grupo segundo $order.
     *
     * @param list<string> $columns
     */
    private function dedupe(string $table, array $columns, callable $order): void
    {
        $groups = DB::table($table)
            ->select($columns)
            ->groupBy($columns)
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            $query = DB::table($table);
            foreach ($columns as $column) {
                $query->where($column, $group->{$column});
            }

            $rows = $query->get()->all();
            usort($rows, $order);
            array_shift($rows); // mantém a mais recente

            $ids = array_map(static fn ($row) => (int) $row->id, $rows);
            if ($ids !== []) {
                DB::table($table)->whereIn('id', $ids)->delete();
            }
        }
    }
};
