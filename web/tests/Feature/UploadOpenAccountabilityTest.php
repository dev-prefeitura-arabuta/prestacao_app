<?php

namespace Tests\Feature;

use App\Models\AccountabilityAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * BUS-02: usuário comum não anexa em prestação pausada ou finalizada (web e API);
 * administrador continua podendo anexar.
 * Também cobre a idempotência da fila offline (client_upload_id) e a localização das fotos
 * (migration 2026_12_02_000005) em casos ainda não cobertos por MobileApiTest.
 */
class UploadOpenAccountabilityTest extends TestCase
{
    use RefreshDatabase;

    private function pdf(string $name = 'nota.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 10, 'application/pdf');
    }

    private function webUpload(int $accId, int $item = 1)
    {
        return $this->post('/accountability/' . $accId . '/upload/' . $item, ['attachments' => [$this->pdf()]]);
    }

    private function apiUrl(int $accId, int $item = 1): string
    {
        return '/api/mobile/accountabilities/' . $accId . '/upload/' . $item;
    }

    // ---------- Web ----------

    public function test_web_usuario_nao_anexa_em_prestacao_pausada(): void
    {
        $this->useTempStorage();
        $acc = $this->makeAccountability([1], ['is_paused' => true]);
        $this->loginAs($this->makeUser('user', [1]));

        $this->webUpload($acc->id)->assertSessionHas('error');

        $this->assertSame(0, AccountabilityAttachment::count());
    }

    public function test_web_usuario_nao_anexa_em_prestacao_finalizada_por_status(): void
    {
        $this->useTempStorage();
        $acc = $this->makeAccountability([1], ['status' => 'concluida']);
        $this->loginAs($this->makeUser('user', [1]));

        $this->webUpload($acc->id)->assertSessionHas('error');

        $this->assertSame(0, AccountabilityAttachment::count());
    }

    public function test_web_usuario_nao_anexa_em_prestacao_com_todos_itens_confirmados(): void
    {
        $this->useTempStorage();
        $acc  = $this->makeAccountability([1, 2]);
        $user = $this->makeUser('user', [1, 2]);
        $this->setItemStatus($acc, 1, 'confirmado');
        $this->setItemStatus($acc, 2, 'confirmado');
        $this->loginAs($user);

        $this->webUpload($acc->id, 2)->assertSessionHas('error');

        $this->assertSame(0, AccountabilityAttachment::count());
    }

    public function test_web_admin_anexa_em_prestacao_pausada_e_finalizada(): void
    {
        $this->useTempStorage();
        $paused    = $this->makeAccountability([1], ['is_paused' => true]);
        $finalized = $this->makeAccountability([1], ['status' => 'concluida']);
        $this->loginAs($this->makeUser('admin'));

        $this->webUpload($paused->id)->assertSessionHas('success');
        $this->webUpload($finalized->id)->assertSessionHas('success');

        $this->assertSame(2, AccountabilityAttachment::count());
    }

    public function test_web_upload_ignora_campos_de_localizacao(): void
    {
        $this->useTempStorage();
        $acc = $this->makeAccountability([1]);
        $this->loginAs($this->makeUser('user', [1]));

        $this->post('/accountability/' . $acc->id . '/upload/1', [
            'attachments' => [$this->pdf()],
            'latitude'    => '-23.5',
            'longitude'   => '-46.6',
        ])->assertSessionHas('success');

        $att = AccountabilityAttachment::firstOrFail();
        $this->assertNull($att->latitude);
        $this->assertNull($att->longitude);
        $this->assertNull($att->location_accuracy);
    }

    // ---------- API mobile ----------

    public function test_api_usuario_nao_anexa_em_prestacao_pausada(): void
    {
        $this->useTempStorage();
        $acc = $this->makeAccountability([1], ['is_paused' => true]);

        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf()], $this->mobileHeaders($this->makeUser('user', [1])))
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertSame(0, AccountabilityAttachment::count());
    }

    public function test_api_usuario_nao_anexa_em_prestacao_finalizada(): void
    {
        $this->useTempStorage();
        $acc = $this->makeAccountability([1], ['status' => 'concluida']);

        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf()], $this->mobileHeaders($this->makeUser('user', [1])))
            ->assertForbidden();

        $this->assertSame(0, AccountabilityAttachment::count());
    }

    public function test_api_admin_anexa_em_prestacao_pausada_e_finalizada(): void
    {
        $this->useTempStorage();
        $paused    = $this->makeAccountability([1], ['is_paused' => true]);
        $finalized = $this->makeAccountability([1], ['status' => 'concluida']);
        $headers   = $this->mobileHeaders($this->makeUser('admin'));

        $this->post($this->apiUrl($paused->id), ['file' => $this->pdf()], $headers)->assertOk();
        $this->post($this->apiUrl($finalized->id), ['file' => $this->pdf()], $headers)->assertOk();

        $this->assertSame(2, AccountabilityAttachment::count());
    }

    public function test_api_fila_offline_nao_entrega_novo_anexo_depois_da_pausa(): void
    {
        $this->useTempStorage();
        $acc     = $this->makeAccountability([1]);
        $headers = $this->mobileHeaders($this->makeUser('user', [1]));

        // Foto tirada offline; nesse meio tempo o admin pausou a prestação
        $acc->forceFill(['is_paused' => true])->save();

        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf(), 'client_upload_id' => 'fila-pausa-0001'], $headers)
            ->assertForbidden();

        $this->assertSame(0, AccountabilityAttachment::count());
    }

    public function test_api_reenvio_de_anexo_ja_gravado_e_aceito_mesmo_apos_pausa(): void
    {
        $this->useTempStorage();
        $acc     = $this->makeAccountability([1]);
        $headers = $this->mobileHeaders($this->makeUser('user', [1]));

        $first = $this->post($this->apiUrl($acc->id), ['file' => $this->pdf(), 'client_upload_id' => 'fila-pausa-0002'], $headers)
            ->assertOk();
        $acc->forceFill(['is_paused' => true])->save();

        // A resposta do primeiro envio se perdeu: o reenvio devolve o anexo existente (sem 403, sem duplicar)
        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf(), 'client_upload_id' => 'fila-pausa-0002'], $headers)
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('attachment.id', $first->json('attachment.id'));

        $this->assertSame(1, AccountabilityAttachment::count());
    }

    // ---------- Idempotência: casos complementares ----------

    public function test_api_mesmo_identificador_em_outro_item_devolve_o_anexo_original(): void
    {
        $this->useTempStorage();
        $acc     = $this->makeAccountability([1, 2]);
        $headers = $this->mobileHeaders($this->makeUser('user', [1, 2]));

        $id = $this->post($this->apiUrl($acc->id, 1), ['file' => $this->pdf(), 'client_upload_id' => 'fila-item-0001'], $headers)
            ->assertOk()->json('attachment.id');

        $this->post($this->apiUrl($acc->id, 2), ['file' => $this->pdf(), 'client_upload_id' => 'fila-item-0001'], $headers)
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('attachment.id', $id);

        $this->assertSame(1, AccountabilityAttachment::count());
    }

    public function test_api_sem_identificador_cada_envio_cria_um_anexo(): void
    {
        $this->useTempStorage();
        $acc     = $this->makeAccountability([1]);
        $headers = $this->mobileHeaders($this->makeUser('user', [1]));

        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf()], $headers)->assertOk()->assertJsonPath('duplicate', false);
        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf()], $headers)->assertOk()->assertJsonPath('duplicate', false);

        $this->assertSame(2, AccountabilityAttachment::count());
        $this->assertSame(0, AccountabilityAttachment::whereNotNull('client_upload_id')->count());
    }

    public function test_api_identificador_curto_demais_e_recusado(): void
    {
        $acc = $this->makeAccountability([1]);

        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf(), 'client_upload_id' => 'abc'], $this->mobileHeaders($this->makeUser('user', [1])))
            ->assertStatus(422);

        $this->assertSame(0, AccountabilityAttachment::count());
    }

    // ---------- Localização (migration 000005) ----------

    public function test_api_grava_localizacao_completa_do_anexo(): void
    {
        $this->useTempStorage();
        $acc = $this->makeAccountability([1]);

        $this->post($this->apiUrl($acc->id), [
            'file'              => $this->pdf(),
            'latitude'          => '-27.5953778',
            'longitude'         => '-48.5480499',
            'location_accuracy' => '12.6',
        ], $this->mobileHeaders($this->makeUser('user', [1])))
            ->assertOk()
            ->assertJsonPath('attachment.latitude', -27.5953778)
            ->assertJsonPath('attachment.longitude', -48.5480499)
            ->assertJsonPath('attachment.location_accuracy', 13);

        $att = AccountabilityAttachment::firstOrFail();
        $this->assertEqualsWithDelta(-27.5953778, (float) $att->latitude, 0.0000001);
        $this->assertEqualsWithDelta(-48.5480499, (float) $att->longitude, 0.0000001);
        $this->assertSame(13, (int) $att->location_accuracy);
    }

    public function test_api_anexo_sem_localizacao_devolve_campos_nulos(): void
    {
        $this->useTempStorage();
        $acc = $this->makeAccountability([1]);

        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf()], $this->mobileHeaders($this->makeUser('user', [1])))
            ->assertOk()
            ->assertJsonPath('attachment.latitude', null)
            ->assertJsonPath('attachment.longitude', null)
            ->assertJsonPath('attachment.location_accuracy', null);
    }

    public function test_api_localizacao_invalida_e_recusada_sem_gravar(): void
    {
        $this->useTempStorage();
        $acc     = $this->makeAccountability([1]);
        $headers = $this->mobileHeaders($this->makeUser('user', [1]));

        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf(), 'latitude' => '95', 'longitude' => '10'], $headers)
            ->assertStatus(422);
        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf(), 'latitude' => 'abc', 'longitude' => '10'], $headers)
            ->assertStatus(422);
        $this->post($this->apiUrl($acc->id), ['file' => $this->pdf(), 'latitude' => '-10'], $headers)
            ->assertStatus(422);

        $this->assertSame(0, AccountabilityAttachment::count());
    }

    public function test_api_detalhe_da_prestacao_expoe_localizacao_do_anexo(): void
    {
        $acc  = $this->makeAccountability([1]);
        $user = $this->makeUser('user', [1]);
        $att  = $this->makeAttachment($acc, 1, $user, 'foto.jpg');
        $att->forceFill(['latitude' => -23.55, 'longitude' => -46.63, 'location_accuracy' => 5])->save();

        $res = $this->getJson('/api/mobile/accountabilities/' . $acc->id, $this->mobileHeaders($user))->assertOk();

        $this->assertStringContainsString('-23.55', json_encode($res->json('data.items')));
    }
}
