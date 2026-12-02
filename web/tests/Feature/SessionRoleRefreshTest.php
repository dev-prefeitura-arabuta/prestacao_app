<?php

namespace Tests\Feature;

use App\Models\Accountability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SEC-09: na web o perfil é lido a cada requisição; um admin rebaixado perde o acesso
 * às rotas de admin já na próxima requisição, sem precisar sair.
 */
class SessionRoleRefreshTest extends TestCase
{
    use RefreshDatabase;

    private function demote(User $user): void
    {
        $user->forceFill(['role' => 'user'])->save();
    }

    public function test_admin_rebaixado_perde_acesso_as_rotas_de_admin(): void
    {
        $this->makeUser('admin'); // outro admin (o rebaixado não é o principal)
        $admin = $this->makeUser('admin');
        $this->loginAs($admin);

        $this->get('/users')->assertOk();

        $this->demote($admin);

        $this->get('/users')->assertRedirect('/accountability');
        $this->get('/settings')->assertRedirect('/accountability');
        $this->get('/review')->assertRedirect('/accountability');
        $this->get('/history')->assertRedirect('/accountability');
        $this->postJson('/users', [])->assertForbidden();
    }

    public function test_admin_rebaixado_nao_executa_acoes_de_admin_checadas_no_controller(): void
    {
        $this->makeUser('admin');
        $admin = $this->makeUser('admin');
        $acc   = $this->makeAccountability([1]);
        $this->loginAs($admin);

        $this->demote($admin);

        $this->post('/accountability/' . $acc->id . '/toggle-pause');
        $this->post('/accountability', ['title' => 'Criada por rebaixado', 'enabled_items' => [1]]);
        $this->post('/accountability/' . $acc->id . '/delete');

        $fresh = Accountability::find($acc->id);
        $this->assertNotNull($fresh, 'prestação não pode ser excluída');
        $this->assertFalse((bool) $fresh->is_paused, 'prestação não pode ser pausada');
        $this->assertSame(0, Accountability::where('title', 'Criada por rebaixado')->count());
    }

    public function test_admin_rebaixado_continua_logado_como_usuario(): void
    {
        $this->makeUser('admin');
        $admin = $this->makeUser('admin');
        $this->loginAs($admin);

        $this->demote($admin);

        $this->get('/accountability')->assertOk();
        $this->get('/profile')->assertOk();
        $this->assertTrue((bool) session('isLoggedIn'));
    }

    public function test_usuario_promovido_ganha_acesso_sem_novo_login(): void
    {
        $user = $this->makeUser('user');
        $this->loginAs($user);

        $this->get('/users')->assertRedirect('/accountability');

        $user->forceFill(['role' => 'admin'])->save();

        $this->get('/users')->assertOk();
    }

    public function test_usuario_excluido_perde_a_sessao(): void
    {
        $this->makeUser('admin');
        $admin = $this->makeUser('admin');
        $this->loginAs($admin);

        User::whereKey($admin->id)->delete();

        $this->get('/users')->assertRedirect();
        $this->get('/users')->assertRedirectContains('/login');
    }
}
