<?php

namespace Tests\Feature;

use App\Models\Accountability;
use App\Models\AccountabilityAttachment;
use App\Models\AccountabilityItemStatus;
use App\Models\AdminNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * BUS-01: envio de item pela web (POST /accountability/{id}/item/{n}/submit) precisa
 * seguir as mesmas regras do envio da prestação.
 */
class SubmitItemRulesTest extends TestCase
{
    use RefreshDatabase;

    private function statusOf(int $accId, int $item): ?string
    {
        return AccountabilityItemStatus::where('accountability_id', $accId)
            ->where('item_number', $item)
            ->value('status');
    }

    private function submitUrl(int $accId, int $item): string
    {
        return '/accountability/' . $accId . '/item/' . $item . '/submit';
    }

    public function test_item_confirmado_nao_volta_para_enviado(): void
    {
        $acc  = $this->makeAccountability([1, 2]);
        $user = $this->makeUser('user', [1, 2]);
        $this->makeAttachment($acc, 1, $user);
        $this->setItemStatus($acc, 1, 'confirmado');
        $this->loginAs($user);

        $this->post($this->submitUrl($acc->id, 1))->assertSessionHas('error');

        $this->assertSame('confirmado', $this->statusOf($acc->id, 1));
        $this->assertSame(0, AdminNotification::count());
    }

    public function test_item_rejeitado_com_anexo_pode_ser_reenviado(): void
    {
        $acc  = $this->makeAccountability([1]);
        $user = $this->makeUser('user', [1]);
        $this->makeAttachment($acc, 1, $user);
        $this->setItemStatus($acc, 1, 'rejeitado');
        $this->loginAs($user);

        $this->post($this->submitUrl($acc->id, 1))->assertSessionHas('success');

        $this->assertSame('enviado', $this->statusOf($acc->id, 1));
    }

    public function test_prestacao_pausada_recusa_envio_de_item(): void
    {
        $acc  = $this->makeAccountability([1], ['is_paused' => true]);
        $user = $this->makeUser('user', [1]);
        $this->makeAttachment($acc, 1, $user);
        $this->loginAs($user);

        $this->post($this->submitUrl($acc->id, 1))->assertSessionHas('error');

        $this->assertNull($this->statusOf($acc->id, 1));
    }

    public function test_prestacao_finalizada_recusa_envio_de_item(): void
    {
        $acc  = $this->makeAccountability([1], ['status' => 'concluida']);
        $user = $this->makeUser('user', [1]);
        $this->makeAttachment($acc, 1, $user);
        $this->loginAs($user);

        $this->post($this->submitUrl($acc->id, 1))->assertSessionHas('error');

        $this->assertNull($this->statusOf($acc->id, 1));
    }

    public function test_prestacao_inexistente_recusa_envio_de_item(): void
    {
        $user = $this->makeUser('user', [1]);
        // Anexo "solto" apontando para uma prestação que não existe
        AccountabilityAttachment::create([
            'accountability_id' => 999,
            'item_number'       => 1,
            'user_id'           => (int) $user->id,
            'original_name'     => 'doc.pdf',
            'file_name'         => 'doc.pdf',
            'file_path'         => 'uploads/accountability/999/item_1/doc.pdf',
            'file_ext'          => 'pdf',
            'file_size'         => 10,
            'created_at'        => now()->format('Y-m-d H:i:s'),
        ]);
        $this->loginAs($user);

        $this->post($this->submitUrl(999, 1))->assertRedirect('/accountability')->assertSessionHas('error');

        $this->assertNull($this->statusOf(999, 1));
        $this->assertSame(0, AdminNotification::count());
    }

    public function test_prestacao_excluida_recusa_envio_de_item(): void
    {
        $acc  = $this->makeAccountability([1]);
        $user = $this->makeUser('user', [1]);
        $this->makeAttachment($acc, 1, $user);
        $acc->delete(); // exclusão lógica
        $this->loginAs($user);

        $this->post($this->submitUrl($acc->id, 1))->assertRedirect('/accountability')->assertSessionHas('error');

        $this->assertNull($this->statusOf($acc->id, 1));
    }

    public function test_item_desabilitado_na_prestacao_recusa_envio(): void
    {
        $acc  = $this->makeAccountability([1]);          // só o item 1 habilitado
        $user = $this->makeUser('user', [1, 2]);         // usuário tem permissão no 2
        $this->makeAttachment($acc, 2, $user);           // anexo órfão no item 2
        $this->loginAs($user);

        $this->post($this->submitUrl($acc->id, 2))->assertSessionHas('error');

        $this->assertNull($this->statusOf($acc->id, 2));
    }

    public function test_item_fora_dos_24_recusa_envio(): void
    {
        $acc  = $this->makeAccountability([1]);
        $user = $this->makeUser('user', [1]);
        $this->loginAs($user);

        $this->post($this->submitUrl($acc->id, 99))->assertSessionHas('error');

        $this->assertNull($this->statusOf($acc->id, 99));
    }

    public function test_envio_valido_continua_funcionando(): void
    {
        $acc   = $this->makeAccountability([1, 2]);
        $admin = $this->makeUser('admin');
        $user  = $this->makeUser('user', [1, 2]);
        $this->makeAttachment($acc, 2, $user);
        $this->loginAs($user);

        $this->post($this->submitUrl($acc->id, 2))->assertRedirect('/accountability')->assertSessionHas('success');

        $this->assertSame('enviado', $this->statusOf($acc->id, 2));
        $this->assertNull($this->statusOf($acc->id, 1));
        $this->assertSame(1, AdminNotification::where('user_id', $admin->id)->count());
        $this->assertInstanceOf(Accountability::class, Accountability::find($acc->id));
    }
}
