<?php

namespace Tests\Feature;

use App\Models\Accountability;
use App\Models\AccountabilityAttachment;
use App\Models\AccountabilityItemStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Visualizador: vê as prestações como o administrador (web e app), mas não altera nada.
 */
class ViewerRoleTest extends TestCase
{
    use RefreshDatabase;

    // ---------- Web: leitura ----------

    public function test_ve_prestacoes_e_telas_de_consulta_do_admin(): void
    {
        $viewer = $this->makeUser('viewer');
        $acc    = $this->makeAccountability();
        $this->loginAs($viewer);

        $this->get('/accountability')->assertOk()->assertSee('Prestação de teste')
            ->assertDontSee('accountability/create', false)
            ->assertDontSee('/toggle-pause', false)
            ->assertDontSee('/delete', false);

        $this->get('/accountability/' . $acc->id)->assertOk()
            ->assertDontSee('/upload/', false)
            ->assertDontSee('openSendEmailModalBtn', false)
            ->assertDontSee('/duplicate', false)
            ->assertDontSee('class="status-select js-status-select"', false);

        foreach (['/review', '/pendencias', '/historico-anual', '/history'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_nao_acessa_cadastros_e_configuracoes(): void
    {
        $this->loginAs($this->makeUser('viewer'));

        foreach (['/users', '/settings', '/checklist-items', '/accountability/create'] as $url) {
            $this->get($url)->assertRedirect('/accountability');
        }
    }

    // ---------- Web: gravação ----------

    public function test_web_bloqueia_todas_as_alteracoes(): void
    {
        $owner  = $this->makeUser('user', [1]);
        $acc    = $this->makeAccountability();
        $att    = $this->makeAttachment($acc, 1, $owner);
        $this->setItemStatus($acc, 1, 'enviado');
        $this->loginAs($this->makeUser('viewer'));

        $posts = [
            '/accountability'                                   => ['title' => 'Nova'],
            "/accountability/{$acc->id}/update"                 => ['title' => 'X'],
            "/accountability/{$acc->id}/toggle-pause"           => [],
            "/accountability/{$acc->id}/delete"                 => [],
            "/accountability/{$acc->id}/duplicate"              => [],
            "/accountability/{$acc->id}/confirm-sent"           => [],
            "/accountability/{$acc->id}/item/1/status"          => ['status' => 'confirmado'],
            "/accountability/{$acc->id}/item/1/submit"          => [],
            "/accountability/{$acc->id}/submit"                 => [],
            "/accountability/{$acc->id}/send-email"             => ['emails' => 'a@b.com'],
            "/accountability/attachment/{$att->id}/delete"      => [],
        ];

        foreach ($posts as $url => $data) {
            $this->post($url, $data)->assertSessionHas('error', 'Seu acesso é somente para visualização.');
        }

        $this->assertSame(1, Accountability::count());
        $this->assertFalse((bool) $acc->fresh()->is_paused);
        $this->assertSame('Prestação de teste', $acc->fresh()->title);
        $this->assertNotNull(AccountabilityAttachment::find($att->id));
        $this->assertSame('enviado', AccountabilityItemStatus::where('accountability_id', $acc->id)->where('item_number', 1)->value('status'));
    }

    public function test_pode_trocar_esfera_e_editar_o_proprio_perfil(): void
    {
        $this->loginAs($this->makeUser('viewer'));

        $this->post('/sphere', ['sphere' => 'federal'])->assertSessionMissing('error');
    }

    // ---------- API mobile ----------

    public function test_api_mostra_tudo_como_admin(): void
    {
        $viewer = $this->makeUser('viewer');
        $acc    = $this->makeAccountability([1, 2, 3]);
        $headers = $this->mobileHeaders($viewer);

        $this->getJson('/api/mobile/me', $headers)->assertOk()->assertJsonPath('user.read_only', true);

        $detail = $this->getJson('/api/mobile/accountabilities/' . $acc->id, $headers)->assertOk();
        $this->assertCount(3, $detail->json('data.items'));
        $this->assertFalse($detail->json('data.can_submit'));

        foreach (['review-queue', 'pending-by-user', 'annual-history', 'audit-history', 'notifications'] as $path) {
            $this->getJson('/api/mobile/' . $path, $headers)->assertOk();
        }

        // Cadastros continuam só do administrador
        $this->getJson('/api/mobile/users', $headers)->assertForbidden();
        $this->getJson('/api/mobile/settings-summary', $headers)->assertForbidden();
    }

    public function test_api_bloqueia_alteracoes(): void
    {
        $owner   = $this->makeUser('user', [1]);
        $acc     = $this->makeAccountability();
        $att     = $this->makeAttachment($acc, 1, $owner);
        $this->setItemStatus($acc, 1, 'enviado');
        $headers = $this->mobileHeaders($this->makeUser('viewer'));

        $this->postJson("/api/mobile/accountabilities/{$acc->id}/submit", [], $headers)->assertForbidden();
        $this->deleteJson("/api/mobile/attachments/{$att->id}", [], $headers)->assertForbidden();
        $this->postJson('/api/mobile/accountabilities', ['title' => 'X'], $headers)->assertForbidden();
        $this->postJson("/api/mobile/accountabilities/{$acc->id}/items/1/status", ['status' => 'confirmado'], $headers)->assertForbidden();
        $this->postJson("/api/mobile/accountabilities/{$acc->id}/confirm-sent", [], $headers)->assertForbidden();

        $this->assertNotNull(AccountabilityAttachment::find($att->id));
        $this->assertSame('enviado', AccountabilityItemStatus::where('accountability_id', $acc->id)->where('item_number', 1)->value('status'));
    }

    // ---------- Fora das listas de "usuários comuns" ----------

    public function test_visualizador_nao_aparece_como_pessoa_com_pendencia(): void
    {
        $viewer = $this->makeUser('viewer', [], ['name' => 'Fulano Visualizador']);
        $this->makeAccountability();
        $this->loginAs($this->makeUser('admin'));

        $this->get('/pendencias')->assertOk()->assertDontSee('Fulano Visualizador');
        $this->assertSame('viewer', User::find($viewer->id)->role);
    }
}
