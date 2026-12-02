<?php

namespace Tests\Feature;

use App\Models\AccountabilityHistory;
use App\DTOs\AuditHistory\AuditEntryDTO;
use App\Services\AuditHistoryService;
use App\Support\ActiveSphere;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Histórico de auditoria agrupado por prestação (/history) e trilha completa (/history/{id}).
 */
class AuditHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_listagem_agrupa_por_prestacao_com_total_e_ultima_acao(): void
    {
        $admin = $this->makeUser('admin');
        $user  = $this->makeUser('user');
        $obra  = $this->makeAccountability(null, ['title' => 'Obra da Praça']);
        $ponte = $this->makeAccountability(null, ['title' => 'Reforma da Ponte']);

        AccountabilityHistory::log($obra->id, $user->id, 'Enviou o item 1');
        AccountabilityHistory::log($ponte->id, $admin->id, 'Criou a prestação');
        AccountabilityHistory::log($obra->id, $admin->id, 'Confirmou o item 1');

        $summaries = app(AuditHistoryService::class)->summaries(ActiveSphere::current());

        $this->assertCount(2, $summaries);
        // Atividade mais recente primeiro.
        $this->assertSame($obra->id, $summaries[0]->accountabilityId);
        $this->assertSame(2, $summaries[0]->totalEntries);
        $this->assertSame('Confirmou o item 1', $summaries[0]->lastEntry->action);
        $this->assertSame($admin->name, $summaries[0]->lastEntry->userName);
        $this->assertSame(1, $summaries[1]->totalEntries);

        $this->loginAs($admin)
            ->get('/history')
            ->assertOk()
            ->assertSee('Obra da Praça')
            ->assertSee('Reforma da Ponte')
            ->assertSee('/history/' . $obra->id, false)
            ->assertSee('/history/' . $ponte->id, false)
            ->assertDontSee('Enviou o item 1') // ações antigas ficam só no detalhe
            ->assertSee('id="fSearch"', false)
            ->assertSee('data-cat="analise"', false);
    }

    public function test_detalhe_mostra_todo_o_historico_somente_da_prestacao(): void
    {
        $admin = $this->makeUser('admin');
        $obra  = $this->makeAccountability(null, ['title' => 'Obra da Praça']);
        $outra = $this->makeAccountability(null, ['title' => 'Outra']);

        for ($i = 1; $i <= 120; $i++) {
            AccountabilityHistory::log($obra->id, $admin->id, "Ação número {$i}");
        }
        AccountabilityHistory::log($outra->id, $admin->id, 'Ação de outra prestação');

        $response = $this->loginAs($admin)->get('/history/' . $obra->id);

        $response->assertOk()
            ->assertSee('Obra da Praça')
            ->assertSee('120 registros de auditoria')
            ->assertSee('Ação número 1<', false) // sem o limite de 100 da tela antiga
            ->assertSee('Ação número 120')
            ->assertDontSee('Ação de outra prestação')
            ->assertSee('/accountability/' . $obra->id, false);

        // Do mais recente para o mais antigo.
        $response->assertSeeInOrder(['Ação número 120', 'Ação número 119', 'Ação número 1<'], false);
    }

    public function test_prestacao_excluida_continua_com_historico_visivel(): void
    {
        $admin = $this->makeUser('admin');
        $acc   = $this->makeAccountability(null, ['title' => 'Prestação Removida']);
        AccountabilityHistory::log($acc->id, $admin->id, 'Excluiu a prestação');
        $acc->delete();

        $this->loginAs($admin)->get('/history')
            ->assertOk()
            ->assertSee('Prestação Removida')
            ->assertSee('Excluída');

        $this->loginAs($admin)->get('/history/' . $acc->id)
            ->assertOk()
            ->assertSee('Excluiu a prestação')
            ->assertDontSee('Abrir prestação');
    }

    public function test_prestacao_inexistente_retorna_404(): void
    {
        $this->loginAs($this->makeUser('admin'))->get('/history/999999')->assertNotFound();
    }

    public function test_prestacao_sem_registros_mostra_estado_vazio(): void
    {
        $acc = $this->makeAccountability(null, ['title' => 'Sem movimento']);

        $this->loginAs($this->makeUser('admin'))->get('/history/' . $acc->id)
            ->assertOk()
            ->assertSee('Nenhuma movimentação registrada para esta prestação.');
    }

    public function test_usuario_comum_nao_acessa_historico(): void
    {
        $acc = $this->makeAccountability();
        $this->loginAs($this->makeUser('user'));

        $this->get('/history')->assertRedirect('/accountability');
        $this->get('/history/' . $acc->id)->assertRedirect('/accountability');
        $this->get('/history/' . $acc->id . '/print')->assertRedirect('/accountability');
    }

    public function test_impressao_mostra_titulo_e_registros_em_ordem_cronologica(): void
    {
        $admin = $this->makeUser('admin');
        $obra  = $this->makeAccountability(null, ['title' => 'Obra da Praça']);
        $outra = $this->makeAccountability(null, ['title' => 'Outra']);

        AccountabilityHistory::log($obra->id, $admin->id, 'Criou a prestação');
        AccountabilityHistory::log($obra->id, $admin->id, 'Enviou o item 1');
        AccountabilityHistory::log($outra->id, $admin->id, 'Ação de outra prestação');

        $this->loginAs($admin)->get('/history/' . $obra->id)
            ->assertSee('/history/' . $obra->id . '/print', false);

        $this->loginAs($admin)->get('/history/' . $obra->id . '/print')
            ->assertOk()
            ->assertSee('Relatório de Histórico de Auditoria')
            ->assertSee('Obra da Praça')
            ->assertSee('#' . $obra->id)
            ->assertDontSee('Ação de outra prestação')
            ->assertSeeInOrder(['Criou a prestação', 'Enviou o item 1']);
    }

    public function test_impressao_de_prestacao_inexistente_retorna_404(): void
    {
        $this->loginAs($this->makeUser('admin'))->get('/history/999999/print')->assertNotFound();
    }

    public function test_categoria_da_acao_para_filtro(): void
    {
        $cases = [
            'Prestação de contas Municipal criada com 3 item(ns) habilitado(s)' => 'criacao',
            'Anexou 2 arquivo(s) no Item 4'                                    => 'anexo',
            "Removeu anexo 'nf.pdf' do Item 4"                                 => 'anexo',
            'Enviou o Item 4 com 2 anexo(s) para análise'                      => 'envio',
            'Rejeitou o Item 4 — Motivo: ilegível'                             => 'analise',
            'Enviou cobrança/lembrete via WhatsApp para Ana'                   => 'cobranca',
            'Prestação de contas excluída'                                     => 'exclusao',
            'Pausou e ocultou a prestação de contas para ajustes'              => 'edicao',
            'Algo novo'                                                        => 'outros',
        ];

        foreach ($cases as $action => $expected) {
            $dto = new AuditEntryDTO(1, 'X', $action, null);
            $this->assertSame($expected, $dto->category(), $action);
        }
    }
}
