<?php

namespace Tests\Unit\Models;

use App\Models\AccountabilityHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountabilityHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_log_guarda_textos_longos_sem_cortar_em_250_caracteres(): void
    {
        AccountabilityHistory::log(1, 2, str_repeat('á', 300));

        $row = AccountabilityHistory::first();
        $this->assertSame(1, (int) $row->accountability_id);
        $this->assertSame(2, (int) $row->user_id);
        $this->assertSame(300, mb_strlen($row->status));
    }

    public function test_log_limita_textos_absurdos(): void
    {
        AccountabilityHistory::log(1, 2, str_repeat('a', AccountabilityHistory::MAX_ACTION_LENGTH + 500));

        $this->assertSame(AccountabilityHistory::MAX_ACTION_LENGTH, mb_strlen(AccountabilityHistory::first()->status));
    }

    public function test_log_nunca_lanca_excecao_mas_reporta_a_falha(): void
    {
        Schema::drop('public_accountability_history');
        $handler = $this->mock(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $handler->shouldReceive('report')->once();

        AccountabilityHistory::log(1, 2, 'sem tabela');
    }

    public function test_migration_preenche_registros_antigos_em_branco_com_texto_generico(): void
    {
        $migration = require database_path('migrations/2026_12_01_000002_widen_status_and_fill_blank_actions_in_history_table.php');
        \Illuminate\Support\Facades\DB::table('public_accountability_history')->insert([
            ['accountability_id' => 1, 'user_id' => 1, 'status' => null, 'created_at' => now()],
            ['accountability_id' => 1, 'user_id' => 1, 'status' => '', 'created_at' => now()],
            ['accountability_id' => 1, 'user_id' => 1, 'status' => 'Criou a prestação', 'created_at' => now()],
        ]);

        $migration->up();

        $this->assertSame(
            ['Ação não registrada (versão antiga do app mobile)', 'Ação não registrada (versão antiga do app mobile)', 'Criou a prestação'],
            AccountabilityHistory::orderBy('id')->pluck('status')->all()
        );
    }
}
