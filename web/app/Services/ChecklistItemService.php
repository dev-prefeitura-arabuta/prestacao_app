<?php

namespace App\Services;

use App\Enums\Sphere;
use App\Exceptions\ActionException;
use App\Models\Accountability;
use App\Models\AccountabilityAttachment;
use App\Models\AccountabilityItemStatus;
use App\Models\ChecklistItem;
use App\Models\UserAccountabilityPermission;
use Illuminate\Support\Facades\DB;

/**
 * Cadastro dos itens do checklist de cada esfera.
 *
 * O número do item nunca muda: status, anexos e permissões guardam (prestação, item_number).
 * Por isso um item só pode ser removido enquanto nenhuma prestação da esfera o utiliza.
 */
class ChecklistItemService
{
    public function create(Sphere $sphere, string $title, string $shortTitle): ChecklistItem
    {
        return DB::transaction(fn () => ChecklistItem::create([
            'sphere'      => $sphere->value,
            'item_number' => ChecklistItem::nextNumber($sphere),
            'title'       => $title,
            'short_title' => $shortTitle,
        ]));
    }

    /**
     * @throws ActionException
     */
    public function update(int $id, string $title, string $shortTitle): ChecklistItem
    {
        $item = $this->find($id);
        $item->update(['title' => $title, 'short_title' => $shortTitle]);

        return $item;
    }

    /**
     * @throws ActionException
     */
    public function delete(int $id): ChecklistItem
    {
        $item = $this->find($id);

        if ($this->isInUse($item)) {
            throw new ActionException(
                "O Item {$item->item_number} já é usado em prestações {$item->sphere->label()}s e não pode ser removido. Você pode renomeá-lo."
            );
        }

        DB::transaction(function () use ($item) {
            UserAccountabilityPermission::where('sphere', $item->sphere->value)
                ->where('item_number', $item->item_number)
                ->delete();
            $item->delete();
        });

        return $item;
    }

    /** Alguma prestação da esfera (inclusive excluída) tem o item habilitado, status ou anexo nele. */
    public function isInUse(ChecklistItem $item): bool
    {
        $number = (int) $item->item_number;
        $accs   = Accountability::withTrashed()->ofSphere($item->sphere)->get(['id', 'sphere', 'enabled_items']);
        if ($accs->isEmpty()) {
            return false;
        }

        foreach ($accs as $acc) {
            $raw     = $acc->enabled_items;
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            // Sem lista própria = todos os itens da esfera habilitados.
            if (! is_array($decoded) || $decoded === [] || in_array($number, array_map('intval', $decoded), true)) {
                return true;
            }
        }

        $ids = $accs->pluck('id');

        return AccountabilityItemStatus::whereIn('accountability_id', $ids)->where('item_number', $number)->exists()
            || AccountabilityAttachment::whereIn('accountability_id', $ids)->where('item_number', $number)->exists();
    }

    /**
     * @throws ActionException
     */
    private function find(int $id): ChecklistItem
    {
        return ChecklistItem::find($id) ?? throw ActionException::notFound('Item do checklist não encontrado.');
    }
}
