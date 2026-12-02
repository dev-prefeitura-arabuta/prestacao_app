<?php

namespace Tests\Feature;

use App\Models\AccountabilityHistory;
use App\Models\WhatsappConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * BUS-03: cobrança manual via WhatsApp (POST /api/mobile/accountabilities/{id}/remind-whatsapp).
 * Com o OpenWA inativo o servidor responde 409 / code "whatsapp_disabled" e não grava
 * auditoria (o app usa isso para parar de reenviar e abrir o WhatsApp do celular).
 */
class WhatsappReminderTest extends TestCase
{
    use RefreshDatabase;

    private function url(int $accId): string
    {
        return '/api/mobile/accountabilities/' . $accId . '/remind-whatsapp';
    }

    private function historyCount(int $accId): int
    {
        return AccountabilityHistory::withTrashed()->where('accountability_id', $accId)->count();
    }

    private function enableWhatsapp(): void
    {
        WhatsappConfig::create(['api_url' => 'http://openwa.test', 'api_key' => 'chave', 'session_id' => 'sessao', 'status' => 1]);
    }

    public function test_openwa_sem_configuracao_responde_409_sem_historico(): void
    {
        Http::fake();
        $acc    = $this->makeAccountability([1], ['title' => 'Cobranca']);
        $target = $this->makeUser('user', [1], ['whatsapp' => '(11) 98765-4321']);
        $before = $this->historyCount($acc->id);

        $this->postJson($this->url($acc->id), ['user_id' => $target->id, 'item_number' => 1], $this->mobileHeaders($this->makeUser('admin')))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'whatsapp_disabled');

        $this->assertSame($before, $this->historyCount($acc->id));
        Http::assertNothingSent();
    }

    public function test_openwa_desativado_responde_409_sem_historico(): void
    {
        Http::fake();
        WhatsappConfig::create(['api_url' => 'http://openwa.test', 'api_key' => 'chave', 'session_id' => 'sessao', 'status' => 0]);
        $acc    = $this->makeAccountability([1]);
        $target = $this->makeUser('user', [1], ['whatsapp' => '(11) 98765-4321']);
        $before = $this->historyCount($acc->id);

        $this->postJson($this->url($acc->id), ['user_id' => $target->id], $this->mobileHeaders($this->makeUser('admin')))
            ->assertStatus(409)
            ->assertJsonPath('code', 'whatsapp_disabled');

        $this->assertSame($before, $this->historyCount($acc->id));
        Http::assertNothingSent();
    }

    public function test_reenvios_repetidos_com_openwa_inativo_nao_acumulam_historico(): void
    {
        $acc     = $this->makeAccountability([1]);
        $target  = $this->makeUser('user', [1], ['whatsapp' => '(11) 98765-4321']);
        $headers = $this->mobileHeaders($this->makeUser('admin'));
        $before  = $this->historyCount($acc->id);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson($this->url($acc->id), ['user_id' => $target->id], $headers)->assertStatus(409);
        }

        $this->assertSame($before, $this->historyCount($acc->id));
    }

    public function test_openwa_ativo_envia_e_grava_historico(): void
    {
        $this->enableWhatsapp();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $acc    = $this->makeAccountability([1], ['title' => 'Cobranca']);
        $target = $this->makeUser('user', [1], ['name' => 'Joana Lima', 'whatsapp' => '(11) 98765-4321']);
        $before = $this->historyCount($acc->id);

        $this->postJson($this->url($acc->id), ['user_id' => $target->id, 'item_number' => 1], $this->mobileHeaders($this->makeUser('admin')))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('sent_via_api', true);

        $this->assertSame($before + 1, $this->historyCount($acc->id));
        $this->assertStringContainsString('Joana Lima', (string) AccountabilityHistory::where('accountability_id', $acc->id)->latest('id')->value('status'));
        Http::assertSentCount(1);
    }

    public function test_validacoes_continuam_antes_do_estado_do_openwa(): void
    {
        $acc     = $this->makeAccountability([1]);
        $headers = $this->mobileHeaders($this->makeUser('admin'));
        $semZap  = $this->makeUser('user', [1]);
        $comZap  = $this->makeUser('user', [1], ['whatsapp' => '(11) 98765-4321']);

        $this->postJson($this->url(999), ['user_id' => $comZap->id], $headers)->assertNotFound();
        $this->postJson($this->url($acc->id), ['user_id' => 999999], $headers)->assertNotFound();
        $this->postJson($this->url($acc->id), ['user_id' => $semZap->id], $headers)->assertStatus(422);
    }

    public function test_usuario_comum_nao_cobra(): void
    {
        $acc    = $this->makeAccountability([1]);
        $target = $this->makeUser('user', [1], ['whatsapp' => '(11) 98765-4321']);

        $this->postJson($this->url($acc->id), ['user_id' => $target->id], $this->mobileHeaders($this->makeUser('user', [1])))
            ->assertForbidden();
    }
}
