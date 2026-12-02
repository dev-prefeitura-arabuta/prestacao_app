<?php

namespace Tests\Feature;

use App\Enums\Sphere;
use App\Models\AccountabilityItemStatus;
use App\Models\UserAccountabilityPermission;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * BUS-09: unicidade garantida pelo banco.
 * - public_accountability_item_statuses: (accountability_id, item_number)
 * - user_accountability_permissions:     (user_id, sphere, item_number) — a tabela não tem
 *   accountability_id; a permissão é global por esfera.
 */
class UniqueIndexesTest extends TestCase
{
    use RefreshDatabase;

    private const STATUS_TABLE = 'public_accountability_item_statuses';
    private const PERM_TABLE   = 'user_accountability_permissions';

    private function migration(): object
    {
        $files = glob(database_path('migrations/*_add_unique_indexes_to_item_statuses_and_permissions.php'));
        $this->assertNotEmpty($files, 'migration do BUS-09 não encontrada');

        return require $files[0];
    }

    private function statusRow(int $accId, int $item, string $status, string $updatedAt): array
    {
        return ['accountability_id' => $accId, 'item_number' => $item, 'status' => $status, 'updated_at' => $updatedAt];
    }

    private function permRow(int $userId, int $item, string $sphere = 'estadual'): array
    {
        return ['user_id' => $userId, 'sphere' => $sphere, 'item_number' => $item, 'created_at' => now()->format('Y-m-d H:i:s')];
    }

    // ---------- Status por item ----------

    public function test_status_duplicado_para_o_mesmo_item_e_recusado_pelo_banco(): void
    {
        $acc = $this->makeAccountability([1]);
        DB::table(self::STATUS_TABLE)->insert($this->statusRow($acc->id, 1, 'enviado', '2026-12-01 10:00:00'));

        $this->expectException(QueryException::class);
        DB::table(self::STATUS_TABLE)->insert($this->statusRow($acc->id, 1, 'confirmado', '2026-12-01 11:00:00'));
    }

    public function test_mesmo_item_em_prestacoes_diferentes_e_permitido(): void
    {
        $a = $this->makeAccountability([1]);
        $b = $this->makeAccountability([1]);

        $this->setItemStatus($a, 1, 'enviado');
        $this->setItemStatus($b, 1, 'enviado');

        $this->assertSame(2, AccountabilityItemStatus::where('item_number', 1)->count());
    }

    public function test_set_status_repetido_atualiza_a_mesma_linha(): void
    {
        $acc = $this->makeAccountability([1]);

        $this->setItemStatus($acc, 1, 'enviado');
        $this->setItemStatus($acc, 1, 'rejeitado');
        $this->setItemStatus($acc, 1, 'confirmado');

        $rows = AccountabilityItemStatus::where('accountability_id', $acc->id)->where('item_number', 1)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('confirmado', $rows[0]->status);
        $this->assertNull($rows[0]->rejection_reason);
    }

    // ---------- Permissões por item ----------

    public function test_permissao_duplicada_e_recusada_pelo_banco(): void
    {
        $user = $this->makeUser('user');
        DB::table(self::PERM_TABLE)->insert($this->permRow($user->id, 3));

        $this->expectException(QueryException::class);
        DB::table(self::PERM_TABLE)->insert($this->permRow($user->id, 3));
    }

    public function test_mesmo_item_em_esferas_diferentes_e_permitido(): void
    {
        $user = $this->makeUser('user');
        DB::table(self::PERM_TABLE)->insert($this->permRow($user->id, 3, 'estadual'));
        DB::table(self::PERM_TABLE)->insert($this->permRow($user->id, 3, 'federal'));

        $this->assertSame([3], UserAccountabilityPermission::getAllowedItemsForUser((int) $user->id, Sphere::Estadual));
        $this->assertSame([3], UserAccountabilityPermission::getAllowedItemsForUser((int) $user->id, Sphere::Federal));
    }

    public function test_sync_com_itens_repetidos_nao_quebra_o_indice(): void
    {
        $user = $this->makeUser('user');

        UserAccountabilityPermission::syncUserPermissions((int) $user->id, [2, 2, '2', 5], Sphere::Estadual);
        UserAccountabilityPermission::syncUserPermissions((int) $user->id, [5, 6, 6], Sphere::Estadual);

        $this->assertSame([5, 6], UserAccountabilityPermission::getAllowedItemsForUser((int) $user->id, Sphere::Estadual));
    }

    // ---------- Migration: remove duplicatas legadas antes de criar o índice ----------

    public function test_migration_remove_duplicatas_mantendo_a_mais_recente(): void
    {
        $migration = $this->migration();
        $migration->down();

        $acc  = $this->makeAccountability([1, 2]);
        $user = $this->makeUser('user');

        DB::table(self::STATUS_TABLE)->insert([
            $this->statusRow($acc->id, 1, 'enviado', '2026-11-01 08:00:00'),
            $this->statusRow($acc->id, 1, 'confirmado', '2026-11-02 08:00:00'),  // mais recente
            $this->statusRow($acc->id, 1, 'rejeitado', '2026-10-01 08:00:00'),
            $this->statusRow($acc->id, 2, 'enviado', '2026-11-01 08:00:00'),
        ]);
        DB::table(self::PERM_TABLE)->insert([
            $this->permRow($user->id, 4),
            $this->permRow($user->id, 4),
            $this->permRow($user->id, 4, 'federal'),
        ]);

        $migration->up();

        $this->assertSame(1, DB::table(self::STATUS_TABLE)->where('accountability_id', $acc->id)->where('item_number', 1)->count());
        $this->assertSame('confirmado', DB::table(self::STATUS_TABLE)->where('accountability_id', $acc->id)->where('item_number', 1)->value('status'));
        $this->assertSame(1, DB::table(self::STATUS_TABLE)->where('accountability_id', $acc->id)->where('item_number', 2)->count());
        $this->assertSame(1, DB::table(self::PERM_TABLE)->where('user_id', $user->id)->where('sphere', 'estadual')->where('item_number', 4)->count());
        $this->assertSame(1, DB::table(self::PERM_TABLE)->where('user_id', $user->id)->where('sphere', 'federal')->where('item_number', 4)->count());

        // Índice ativo após a migration
        $this->expectException(QueryException::class);
        DB::table(self::STATUS_TABLE)->insert($this->statusRow($acc->id, 2, 'confirmado', '2026-12-01 08:00:00'));
    }

    public function test_migration_e_idempotente(): void
    {
        $migration = $this->migration();

        $migration->up(); // índice já existe: não deve falhar

        $this->assertTrue(true);
    }
}
