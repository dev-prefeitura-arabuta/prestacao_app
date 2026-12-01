<?php

namespace Tests\Feature;

use App\Models\AccountabilityHistory;
use App\Models\WhatsappConfig;
use App\Services\AuditHistoryService;
use App\Services\OverdueWhatsappNotifierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A cobrança de atraso por WhatsApp (agendada ou disparada em Configurações) deve aparecer
 * no histórico de auditoria da prestação.
 */
class OverdueWhatsappAuditTest extends TestCase
{
    use RefreshDatabase;

    private function overdueScenario(): array
    {
        $acc  = $this->makeAccountability([3], ['title' => 'Obra Atrasada', 'deadline' => date('Y-m-d', strtotime('-5 days'))]);
        $user = $this->makeUser('user', [3], ['name' => 'Maria Souza', 'whatsapp' => '49999998888']);

        return [$acc, $user];
    }

    private function enableWhatsapp(): void
    {
        WhatsappConfig::create([
            'api_url'    => 'http://openwa.test',
            'api_key'    => 'chave',
            'session_id' => 'sessao',
            'status'     => 1,
        ]);
    }

    public function test_cobranca_automatica_enviada_fica_no_historico_como_sistema(): void
    {
        [$acc] = $this->overdueScenario();
        $this->enableWhatsapp();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $res = (new OverdueWhatsappNotifierService())->notifyOverdue();

        $this->assertSame(1, $res['sent']);
        $row = AccountabilityHistory::where('accountability_id', $acc->id)->sole();
        $this->assertSame('Cobrança automática de atraso enviada por WhatsApp para Maria Souza (Item 3)', $row->status);
        $this->assertSame(AccountabilityHistory::SYSTEM_USER_ID, (int) $row->user_id);

        $entry = app(AuditHistoryService::class)->trailFor($acc->id)->entries[0];
        $this->assertSame('Sistema (automático)', $entry->userName);
    }

    public function test_falha_na_cobranca_tambem_fica_no_historico(): void
    {
        [$acc] = $this->overdueScenario(); // WhatsApp desativado => envio falha

        $res = (new OverdueWhatsappNotifierService())->notifyOverdue();

        $this->assertSame(1, $res['failed']);
        $this->assertSame(
            'Falha na cobrança automática de atraso por WhatsApp para Maria Souza (Item 3)',
            AccountabilityHistory::where('accountability_id', $acc->id)->value('status')
        );
    }

    public function test_simulacao_nao_registra_no_historico(): void
    {
        $this->overdueScenario();

        (new OverdueWhatsappNotifierService())->notifyOverdue(dryRun: true);

        $this->assertSame(0, AccountabilityHistory::count());
    }

    public function test_disparo_manual_em_configuracoes_registra_o_admin(): void
    {
        [$acc] = $this->overdueScenario();
        $this->enableWhatsapp();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $admin = $this->makeDeveloper();

        $this->loginAs($admin)->post('/settings/whatsapp/notify-overdue')->assertRedirect();

        $row = AccountabilityHistory::where('accountability_id', $acc->id)->sole();
        $this->assertSame((int) $admin->id, (int) $row->user_id);
        $this->assertStringStartsWith('Cobrança manual de atraso enviada por WhatsApp', $row->status);
    }
}
