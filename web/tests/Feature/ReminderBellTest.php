<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Services\OverdueWhatsappNotifierService;
use App\Services\ReminderBellService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Usuário cobrado (atraso automático, app ou botão "Cobrar" da web) recebe aviso no sininho.
 */
class ReminderBellTest extends TestCase
{
    use RefreshDatabase;

    private function overdueScenario(): array
    {
        $acc  = $this->makeAccountability([3, 5], ['title' => 'Obra Atrasada', 'deadline' => date('Y-m-d', strtotime('-5 days'))]);
        $user = $this->makeUser('user', [3, 5], ['name' => 'Maria Souza', 'whatsapp' => '49999998888']);

        return [$acc, $user];
    }

    public function test_cobranca_automatica_de_atraso_gera_uma_notificacao_por_prestacao(): void
    {
        [$acc, $user] = $this->overdueScenario(); // WhatsApp desativado: envio falha, mas o sininho avisa

        (new OverdueWhatsappNotifierService())->notifyOverdue();

        $n = AdminNotification::where('user_id', $user->id)->sole();
        $this->assertSame(ReminderBellService::TITLE_OVERDUE, $n->title);
        $this->assertSame((int) $acc->id, (int) $n->accountability_id);
        $this->assertStringContainsString('Os itens 03, 05 estão pendentes em "Obra Atrasada"', $n->message);
        $this->assertStringContainsString('prazo vencido em ' . date('d/m/Y', strtotime('-5 days')), $n->message);
        $this->assertSame('Sistema (automático)', $n->actor_name);

        // Nova rodada no mesmo dia (falhas são reenviadas) não repete o aviso
        (new OverdueWhatsappNotifierService())->notifyOverdue(force: true);
        $this->assertSame(1, AdminNotification::where('user_id', $user->id)->count());
    }

    public function test_simulacao_nao_gera_notificacao(): void
    {
        $this->overdueScenario();

        (new OverdueWhatsappNotifierService())->notifyOverdue(dryRun: true);

        $this->assertSame(0, AdminNotification::count());
    }

    public function test_usuario_ve_a_cobranca_no_sininho_da_web_e_do_app(): void
    {
        [, $user] = $this->overdueScenario();
        (new OverdueWhatsappNotifierService())->notifyOverdue();

        $this->loginAs($user)->getJson('/notifications')
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.title', ReminderBellService::TITLE_OVERDUE);

        $headers = $this->mobileHeaders($user);
        $this->getJson('/api/mobile/notifications', $headers)
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        // Usuário comum não pausa os avisos de cobrança
        $this->postJson('/api/mobile/notifications/toggle', ['enabled' => false], $headers)->assertForbidden();
        $this->loginAs($user)->postJson('/notifications/toggle', ['enabled' => false])->assertForbidden();

        $id = AdminNotification::where('user_id', $user->id)->value('id');
        $this->postJson('/api/mobile/notifications/' . $id . '/read', [], $headers)->assertOk();
        $this->getJson('/api/mobile/notifications', $headers)->assertJsonPath('unread_count', 0);
    }

    public function test_navbar_mostra_sininho_para_usuario_sem_botao_de_pausar(): void
    {
        $user = $this->makeUser('user', [1]);

        $this->loginAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('id="adminNotifBellBtn"', false)
            ->assertDontSee('id="adminNotifToggleBtn"', false);
    }

    public function test_botao_cobrar_da_web_avisa_no_sininho(): void
    {
        [$acc, $user] = $this->overdueScenario();
        $admin = $this->makeUser('admin');

        $this->loginAs($admin)->get('/pendencias')
            ->assertOk()
            ->assertSee('/pendencias/' . $user->id . '/cobrar', false);

        $this->loginAs($admin)->postJson('/pendencias/' . $user->id . '/cobrar')
            ->assertOk()
            ->assertJsonPath('created', 1);
        // Clicar de novo no mesmo dia não duplica
        $this->postJson('/pendencias/' . $user->id . '/cobrar')->assertJsonPath('created', 0);

        $n = AdminNotification::where('user_id', $user->id)->sole();
        $this->assertSame((int) $acc->id, (int) $n->accountability_id);
        $this->assertSame($admin->name, $n->actor_name);
    }

    public function test_cobranca_pelo_app_avisa_no_sininho_mesmo_sem_whatsapp_do_servidor(): void
    {
        $acc   = $this->makeAccountability([1], ['title' => 'Prestação Junho', 'deadline' => date('Y-m-d', strtotime('+10 days'))]);
        $user  = $this->makeUser('user', [1], ['whatsapp' => '(11) 98765-4321']);
        $admin = $this->makeUser('admin');

        // OpenWA desligado: servidor devolve o link wa.me para o admin enviar do celular
        $this->postJson('/api/mobile/accountabilities/' . $acc->id . '/remind-whatsapp', [
            'user_id' => $user->id, 'item_number' => 1,
        ], $this->mobileHeaders($admin));

        $n = AdminNotification::where('user_id', $user->id)->sole();
        $this->assertSame(ReminderBellService::TITLE_PENDING, $n->title);
        $this->assertStringContainsString('O Item 01 está pendente em "Prestação Junho"', $n->message);
        $this->assertStringContainsString('prazo até ' . date('d/m/Y', strtotime('+10 days')), $n->message);
    }
}
