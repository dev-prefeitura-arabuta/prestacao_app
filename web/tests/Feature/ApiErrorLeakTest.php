<?php

namespace Tests\Feature;

use App\Models\AccountabilityAttachment;
use App\Models\WhatsappConfig;
use App\Services\AccountabilitySubmissionService;
use App\Services\AttachmentService;
use App\Services\ItemReviewService;
use App\Services\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * SEC-11: erro interno na API não pode devolver a mensagem da exceção ao cliente
 * (caminhos, SQL, nomes de tabela...). A resposta deve ser genérica.
 */
class ApiErrorLeakTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'SQLSTATE[42S02] tabela_secreta em /var/www/segredo-interno.php';

    private function boom(): RuntimeException
    {
        return new RuntimeException(self::SECRET);
    }

    private function assertNoLeak(TestResponse $res): void
    {
        $body = (string) $res->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertStringNotContainsString('segredo-interno', $body);
        $this->assertStringNotContainsString('tabela_secreta', $body);
    }

    public function test_upload_com_erro_interno_responde_mensagem_generica(): void
    {
        $this->useTempStorage();
        $acc = $this->makeAccountability([1]);
        $this->partialMock(AttachmentService::class, function ($mock) {
            $mock->shouldReceive('store')->andThrow($this->boom());
        });

        $res = $this->post('/api/mobile/accountabilities/' . $acc->id . '/upload/1', [
            'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'),
        ], $this->mobileHeaders($this->makeUser('user', [1])));

        $res->assertStatus(500)->assertJsonPath('success', false);
        $this->assertNoLeak($res);
        $this->assertSame(0, AccountabilityAttachment::count());
    }

    public function test_exclusao_de_anexo_com_erro_interno_responde_mensagem_generica(): void
    {
        $this->partialMock(AttachmentService::class, function ($mock) {
            $mock->shouldReceive('delete')->andThrow($this->boom());
        });
        $acc  = $this->makeAccountability([1]);
        $user = $this->makeUser('user', [1]);
        $att  = $this->makeAttachment($acc, 1, $user);

        $res = $this->deleteJson('/api/mobile/attachments/' . $att->id, [], $this->mobileHeaders($user));

        $res->assertStatus(500);
        $this->assertNoLeak($res);
    }

    public function test_perfil_com_erro_interno_responde_mensagem_generica(): void
    {
        $this->mock(ProfileService::class, function ($mock) {
            $mock->shouldReceive('update')->andThrow($this->boom());
        });
        $user = $this->makeUser();

        $res = $this->postJson('/api/mobile/profile', ['whatsapp' => '(49) 99999-0000', 'name' => 'Nome Novo', 'email' => $user->email], $this->mobileHeaders($user));

        $res->assertStatus(500);
        $this->assertNoLeak($res);
    }

    public function test_avaliacao_de_item_com_erro_interno_responde_mensagem_generica(): void
    {
        $this->mock(ItemReviewService::class, function ($mock) {
            $mock->shouldReceive('setStatus')->andThrow($this->boom());
        });
        $acc = $this->makeAccountability([1]);

        $res = $this->postJson('/api/mobile/accountabilities/' . $acc->id . '/items/1/status', ['status' => 'confirmado'], $this->mobileHeaders($this->makeUser('admin')));

        $res->assertStatus(500);
        $this->assertNoLeak($res);
    }

    public function test_envio_da_prestacao_com_erro_interno_responde_mensagem_generica(): void
    {
        $acc  = $this->makeAccountability([1]);
        $user = $this->makeUser('user', [1]);
        $this->makeAttachment($acc, 1, $user);
        $this->partialMock(AccountabilitySubmissionService::class, function ($mock) {
            $mock->shouldReceive('submit')->andThrow($this->boom());
        });

        $res = $this->postJson('/api/mobile/accountabilities/' . $acc->id . '/submit', ['notify_admin' => false], $this->mobileHeaders($user));

        $res->assertStatus(500);
        $this->assertNoLeak($res);
    }

    public function test_excecao_nao_tratada_na_api_nao_vaza_em_producao(): void
    {
        config(['app.debug' => false]);
        $this->mock(ItemReviewService::class, function ($mock) {
            $mock->shouldReceive('reviewQueue')->andThrow($this->boom());
        });

        $res = $this->getJson('/api/mobile/review-queue', $this->mobileHeaders($this->makeUser('admin')));

        $res->assertStatus(500);
        $this->assertNoLeak($res);
    }

    public function test_cobranca_whatsapp_nao_repassa_corpo_de_erro_do_openwa(): void
    {
        WhatsappConfig::create(['api_url' => 'http://openwa.test', 'api_key' => 'chave', 'session_id' => 'sessao', 'status' => 1]);
        Http::fake(['*' => Http::response(self::SECRET, 500)]);
        $acc  = $this->makeAccountability([1]);
        $user = $this->makeUser('user', [1], ['whatsapp' => '(11) 98765-4321']);

        $res = $this->postJson('/api/mobile/accountabilities/' . $acc->id . '/remind-whatsapp', [
            'user_id' => $user->id, 'item_number' => 1,
        ], $this->mobileHeaders($this->makeUser('admin')));

        $this->assertNoLeak($res);
    }

    public function test_avaliacao_ajax_na_web_com_erro_interno_responde_mensagem_generica(): void
    {
        $this->mock(ItemReviewService::class, function ($mock) {
            $mock->shouldReceive('setStatus')->andThrow($this->boom());
        });
        $acc = $this->makeAccountability([1]);
        $this->loginAs($this->makeUser('admin'));

        $res = $this->post('/accountability/' . $acc->id . '/item/1/status', ['status' => 'confirmado'], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);

        $res->assertStatus(500);
        $this->assertNoLeak($res);
    }
}
