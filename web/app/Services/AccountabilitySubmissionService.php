<?php

namespace App\Services;

use App\Exceptions\ActionException;
use App\Models\Accountability;
use App\Models\AccountabilityAttachment;
use App\Models\AccountabilityHistory;
use App\Models\AccountabilityItemStatus;
use App\Models\AdminNotification;
use App\Support\Actor;

/**
 * Envio dos documentos de uma prestação para análise do administrador (Web e API mobile).
 */
class AccountabilitySubmissionService
{
    /** Status que podem ser (re)enviados para análise. */
    private const SENDABLE_STATUSES = ['pendente', 'rejeitado', 'prazo_vencido'];

    /**
     * Prestação + itens habilitados nela em que o usuário pode atuar.
     *
     * @return array{accountability: Accountability, enabled: array<int, int>, allowed: array<int, int>, with_files: array<int, int>}
     *
     * @throws ActionException
     */
    public function context(Actor $actor, int $accountabilityId): array
    {
        if ($actor->isAdmin) {
            throw ActionException::forbidden('Administradores não utilizam o envio interno de prestação. Use o botão "Enviar por E-mail".');
        }

        $acc = Accountability::find($accountabilityId);
        if ($acc === null) {
            throw ActionException::notFound('Prestação de contas não encontrada.');
        }
        AttachmentService::assertOpenForUser($acc);

        $enabled = array_map('intval', array_keys(Accountability::getEnabledItemsForAccountability($acc->toArray())));
        $allowed = array_values(array_intersect($actor->allowedItems($acc->sphere), $enabled));
        if (empty($allowed)) {
            throw ActionException::forbidden('Você não possui itens liberados nesta prestação.');
        }

        $withFiles = AccountabilityAttachment::where('accountability_id', $accountabilityId)
            ->whereIn('item_number', $allowed)
            ->pluck('item_number')
            ->map(static fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        return ['accountability' => $acc, 'enabled' => $enabled, 'allowed' => $allowed, 'with_files' => $withFiles];
    }

    /**
     * Envio de um único item para análise (Web). Mesmas regras do envio da prestação:
     * prestação existente, ativa (não pausada nem finalizada), item habilitado e permitido,
     * com anexo e ainda não confirmado.
     *
     * @return array{accountability: Accountability, attachments: int}
     *
     * @throws ActionException
     */
    public function submitItem(Actor $actor, int $accountabilityId, int $itemNumber): array
    {
        $actor->assertCanWrite();
        $ctx = $this->context($actor, $accountabilityId);
        $acc = $ctx['accountability'];

        if (! in_array($itemNumber, $ctx['enabled'], true)) {
            throw new ActionException('Item inválido.');
        }
        if (! in_array($itemNumber, $ctx['allowed'], true)) {
            throw ActionException::forbidden('Você não tem permissão para enviar este item.');
        }

        $current = AccountabilityItemStatus::where('accountability_id', $accountabilityId)
            ->where('item_number', $itemNumber)
            ->value('status');
        if ($current === 'confirmado') {
            throw ActionException::forbidden('Este item já foi confirmado pelo administrador.');
        }

        $attCount = AccountabilityAttachment::where('accountability_id', $accountabilityId)
            ->where('item_number', $itemNumber)
            ->count();
        if ($attCount === 0) {
            throw new ActionException('Anexe pelo menos um arquivo neste item antes de clicar em Enviar.');
        }

        AccountabilityItemStatus::setStatus($accountabilityId, $itemNumber, 'enviado', $actor->id);
        AccountabilityHistory::log($accountabilityId, $actor->id, "Enviou o Item {$itemNumber} com {$attCount} anexo(s) para análise");

        $title  = (string) ($acc->title ?: "Prestação #{$accountabilityId}");
        $numPad = str_pad((string) $itemNumber, 2, '0', STR_PAD_LEFT);
        AdminNotification::notifyAdmins(
            "Item {$numPad} enviado",
            "{$actor->name} enviou o Item {$numPad} ({$attCount} anexo(s)) na prestação \"{$title}\".",
            $accountabilityId,
            $actor->name
        );

        return ['accountability' => $acc, 'attachments' => $attCount];
    }

    /**
     * Marca os itens como 'enviado', registra histórico e notifica os administradores.
     *
     * @param array<int, int> $items
     * @return array{sent_count: int, all_filled: bool}
     */
    public function submit(Actor $actor, Accountability $acc, array $items, array $enabledItems, string $historySuffix = ''): array
    {
        $actor->assertCanWrite();
        $accId     = (int) $acc->id;
        $sentCount = 0;

        foreach ($items as $itemNum) {
            $existing = AccountabilityItemStatus::where('accountability_id', $accId)
                ->where('item_number', $itemNum)
                ->first();

            if ($existing === null || in_array($existing->status, self::SENDABLE_STATUSES, true)) {
                AccountabilityItemStatus::setStatus($accId, (int) $itemNum, 'enviado', $actor->id);
                $sentCount++;
            }
        }

        AccountabilityHistory::log($accId, $actor->id, "Enviou documentos da prestação de contas ({$sentCount} item(ns)) para análise{$historySuffix}");

        // Todos os itens habilitados da prestação (de todos os usuários) já têm anexos?
        $itemsWithAnyFile = AccountabilityAttachment::where('accountability_id', $accId)
            ->pluck('item_number')
            ->map(static fn ($v) => (int) $v)
            ->unique()
            ->all();
        $allFilled = count(array_diff($enabledItems, $itemsWithAnyFile)) === 0;

        $title = (string) ($acc->title ?: "Prestação #{$accId}");
        AdminNotification::notifyAdmins(
            $allFilled ? 'Todos os anexos enviados!' : 'Envio de anexos concluído',
            $allFilled
                ? "Todos os anexos foram enviados na prestação \"{$title}\" (último envio por {$actor->name})."
                : "{$actor->name} enviou {$sentCount} item(ns) na prestação \"{$title}\" para análise.",
            $accId,
            $actor->name
        );

        return ['sent_count' => $sentCount, 'all_filled' => $allFilled];
    }
}
