<?php

namespace Tests\Feature;

use App\Services\SmtpMailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * WEB-01: tokens do app não podem depender do cache (cache:clear não desconecta ninguém).
 * SEC-05: troca e redefinição de senha revogam os tokens do app já emitidos.
 */
class MobileTokenRevocationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $sentSubjects = [];

    private function fakeMailer(): void
    {
        $test = $this;
        $this->app->instance(SmtpMailService::class, new class($test) extends SmtpMailService {
            public function __construct(private $test)
            {
            }

            public function send(...$args): array
            {
                return $this->test->recordMail($args);
            }
        });
    }

    /** @internal usado pelo mailer falso */
    public function recordMail(array $args): array
    {
        $this->sentSubjects[] = (string) $args[2];

        return ['success' => true, 'error' => null];
    }

    private function sentCode(): string
    {
        $this->assertNotEmpty($this->sentSubjects, 'Nenhum e-mail foi enviado');
        preg_match('/\((\d{6})\)/', (string) end($this->sentSubjects), $m);

        return $m[1];
    }

    private function loginToken(string $email, string $password = 'segredo123'): string
    {
        return (string) $this->postJson('/api/mobile/login', ['email' => $email, 'password' => $password])
            ->assertOk()
            ->json('token');
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'];
    }

    // ---------- WEB-01 ----------

    public function test_token_continua_valido_apos_cache_flush(): void
    {
        $user  = $this->makeUser();
        $token = $this->loginToken($user->email);

        Cache::flush();

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertOk()->assertJsonPath('user.id', (int) $user->id);
    }

    public function test_token_continua_valido_apos_artisan_cache_clear(): void
    {
        $user    = $this->makeUser();
        $headers = $this->mobileHeaders($user);

        Artisan::call('cache:clear');

        $this->getJson('/api/mobile/me', $headers)->assertOk();
    }

    public function test_logout_continua_revogando_token_persistido(): void
    {
        $user  = $this->makeUser();
        $token = $this->loginToken($user->email);

        $this->postJson('/api/mobile/logout', [], $this->bearer($token))->assertOk();
        Cache::flush();

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertUnauthorized();
    }

    public function test_token_nao_e_gravado_em_claro_no_banco(): void
    {
        $user  = $this->makeUser();
        $token = $this->loginToken($user->email);

        $this->assertDatabaseMissing('mobile_tokens', ['token_hash' => $token]);
        $this->assertDatabaseHas('mobile_tokens', ['user_id' => (int) $user->id, 'token_hash' => hash('sha256', $token)]);
    }

    public function test_token_expirado_e_recusado(): void
    {
        $user  = $this->makeUser();
        $token = $this->loginToken($user->email);

        $this->travel(8)->days();

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertUnauthorized();
    }

    // ---------- SEC-05: troca de senha ----------

    public function test_troca_de_senha_pelo_app_revoga_tokens_de_outros_aparelhos(): void
    {
        $user    = $this->makeUser();
        $celular = $this->loginToken($user->email);
        $tablet  = $this->loginToken($user->email);

        $this->postJson('/api/mobile/profile', [
            'whatsapp'         => '(49) 99999-0000',
            'name'             => $user->name,
            'email'            => $user->email,
            'new_password'     => 'novaSenha77',
            'confirm_password' => 'novaSenha77',
        ], $this->bearer($celular))->assertOk();

        $this->getJson('/api/mobile/me', $this->bearer($tablet))->assertUnauthorized();
    }

    public function test_troca_de_senha_pela_web_revoga_tokens_do_app(): void
    {
        $user  = $this->makeUser();
        $token = $this->loginToken($user->email);
        $this->loginAs($user);

        $this->post('/profile/update', [
            'whatsapp'         => '(49) 99999-0000',
            'name'             => $user->name,
            'email'            => $user->email,
            'new_password'     => 'novaSenha77',
            'confirm_password' => 'novaSenha77',
        ])->assertSessionHas('success');

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertUnauthorized();
    }

    public function test_atualizar_perfil_sem_trocar_senha_mantem_tokens(): void
    {
        $user   = $this->makeUser();
        $outro  = $this->loginToken($user->email);
        $atual  = $this->loginToken($user->email);

        $this->postJson('/api/mobile/profile', ['whatsapp' => '(49) 99999-0000', 'name' => 'Nome Novo', 'email' => $user->email], $this->bearer($atual))
            ->assertOk();

        $this->getJson('/api/mobile/me', $this->bearer($outro))->assertOk();
    }

    public function test_troca_de_senha_nao_afeta_tokens_de_outro_usuario(): void
    {
        $user   = $this->makeUser();
        $other  = $this->makeUser();
        $mine   = $this->loginToken($user->email);
        $theirs = $this->loginToken($other->email);

        $this->postJson('/api/mobile/profile', [
            'whatsapp'         => '(49) 99999-0000',
            'name'             => $user->name,
            'email'            => $user->email,
            'new_password'     => 'novaSenha77',
            'confirm_password' => 'novaSenha77',
        ], $this->bearer($mine))->assertOk();

        $this->getJson('/api/mobile/me', $this->bearer($theirs))->assertOk();
    }

    public function test_troca_da_propria_senha_mantem_o_aparelho_atual_conectado(): void
    {
        $user  = $this->makeUser();
        $atual = $this->loginToken($user->email);

        $this->postJson('/api/mobile/profile', [
            'whatsapp'         => '(49) 99999-0000',
            'name'             => $user->name,
            'email'            => $user->email,
            'new_password'     => 'novaSenha77',
            'confirm_password' => 'novaSenha77',
        ], $this->bearer($atual))->assertOk();

        $this->getJson('/api/mobile/me', $this->bearer($atual))->assertOk();
    }

    public function test_admin_trocando_senha_de_usuario_pelo_app_revoga_tokens_dele(): void
    {
        $user    = $this->makeUser('user', [1]);
        $token   = $this->loginToken($user->email);
        $headers = $this->mobileHeaders($this->makeUser('admin'));

        $this->postJson('/api/mobile/users/' . $user->id, [
            'whatsapp' => '(49) 99999-0000',
            'name' => $user->name, 'email' => $user->email, 'role' => 'user', 'password' => 'trocadaPeloAdmin', 'allowed_items' => [1],
        ], $headers)->assertOk();

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertUnauthorized();
    }

    public function test_admin_trocando_senha_de_usuario_pela_web_revoga_tokens_dele(): void
    {
        $user  = $this->makeUser('user', [1]);
        $token = $this->loginToken($user->email);
        $this->loginAs($this->makeUser('admin'));

        $this->post('/users/' . $user->id . '/update', [
            'name' => $user->name, 'email' => $user->email, 'whatsapp' => '(49) 99999-0000', 'role' => 'user',
            'password' => 'trocadaPeloAdmin', 'allowed_items' => ['1'],
        ])->assertSessionHas('success');

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertUnauthorized();
    }

    public function test_excluir_usuario_revoga_tokens_dele(): void
    {
        $user  = $this->makeUser('user', [1]);
        $token = $this->loginToken($user->email);
        $this->loginAs($this->makeUser('admin'));

        $this->post('/users/' . $user->id . '/delete')->assertSessionHas('success');

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertUnauthorized();
    }

    // ---------- SEC-05: redefinição de senha ----------

    public function test_redefinicao_de_senha_pelo_app_revoga_tokens(): void
    {
        $this->fakeMailer();
        $user  = $this->makeUser();
        $token = $this->loginToken($user->email);

        $this->postJson('/api/mobile/forgot-password', ['email' => $user->email])->assertOk();
        $this->postJson('/api/mobile/reset-password', [
            'email'                 => $user->email,
            'code'                  => $this->sentCode(),
            'password'              => 'novaSenha88',
            'password_confirmation' => 'novaSenha88',
        ])->assertOk()->assertJsonPath('success', true);

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertUnauthorized();
        // A nova senha funciona
        $this->loginToken($user->email, 'novaSenha88');
    }

    public function test_redefinicao_de_senha_pela_web_revoga_tokens(): void
    {
        $this->fakeMailer();
        $user  = $this->makeUser();
        $token = $this->loginToken($user->email);

        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect('/reset-password');
        $this->post('/reset-password/verify', ['email' => $user->email, 'code' => $this->sentCode()])
            ->assertSessionHas('reset_verified_token_id');
        $this->post('/reset-password', ['password' => 'novaSenha99', 'confirm_password' => 'novaSenha99'])
            ->assertRedirect('/login');

        $this->getJson('/api/mobile/me', $this->bearer($token))->assertUnauthorized();
    }
}
