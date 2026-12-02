<?php

namespace App\Models;

use App\Enums\Sphere;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Accountability extends Model
{
    use SoftDeletes;

    protected $table = 'public_accountability';

    protected $fillable = [
        'title',
        'description',
        'status',
        'is_paused',
        'deadline',
        'enabled_items',
        'sphere',
    ];

    /** Mesmo padrão da coluna no banco, para o model recém-criado já conhecer a esfera. */
    protected $attributes = [
        'sphere' => 'estadual',
    ];

    protected function casts(): array
    {
        return [
            'sphere' => Sphere::class,
        ];
    }

    public function scopeOfSphere(Builder $query, Sphere $sphere): Builder
    {
        return $query->where('sphere', $sphere->value);
    }

    /** Esfera a partir do array da prestação (toArray()/linha crua); ausente = esfera padrão. */
    public static function sphereOf(array $accountability): Sphere
    {
        return Sphere::fromValue($accountability['sphere'] ?? null);
    }

    /** Esfera de uma prestação pelo id (inclui excluídas); inexistente = esfera padrão. */
    public static function sphereById(int $accountabilityId): Sphere
    {
        return Sphere::fromValue(self::withTrashed()->whereKey($accountabilityId)->value('sphere'));
    }

    /**
     * Itens do checklist da esfera: [item_number => título completo].
     *
     * @return array<int, string>
     */
    public static function getItems(Sphere $sphere): array
    {
        return array_map(static fn (array $i) => $i['title'], ChecklistItem::catalog($sphere));
    }

    /**
     * Filtra os números de itens recebidos, mantendo apenas os que existem no checklist da esfera.
     *
     * @param array<int, mixed> $raw
     * @return list<int>
     */
    public static function sanitizeEnabledItems(array $raw, Sphere $sphere): array
    {
        $catalog = self::getItems($sphere);
        $valid   = [];
        foreach ($raw as $num) {
            $n = (int) $num;
            if (isset($catalog[$n])) {
                $valid[$n] = $n;
            }
        }
        ksort($valid);

        return array_values($valid);
    }

    /**
     * Nomes curtos dos itens da esfera: [item_number => nome curto].
     *
     * @return array<int, string>
     */
    public static function getShortItems(Sphere $sphere): array
    {
        return array_map(static fn (array $i) => $i['short'], ChecklistItem::catalog($sphere));
    }

    public static function getEnabledItemsForAccountability(array $accountability): array
    {
        $allItems = self::getItems(self::sphereOf($accountability));
        $raw      = $accountability['enabled_items'] ?? null;

        if (empty($raw)) {
            return $allItems;
        }

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (! is_array($decoded) || empty($decoded)) {
            return $allItems;
        }

        $enabledNums = array_map('intval', $decoded);
        $filtered    = [];

        foreach ($allItems as $num => $label) {
            if (in_array((int) $num, $enabledNums, true)) {
                $filtered[(int) $num] = $label;
            }
        }

        return ! empty($filtered) ? $filtered : $allItems;
    }

    /**
     * Verifica se uma prestação de contas está finalizada/concluída:
     * - status explícito ('completed', 'finalizado', 'concluido'), OU
     * - todos os itens habilitados com status 'confirmado'.
     *
     * @param array<string, mixed>      $accountability
     * @param array<int, string>        $itemStatuses Mapa [item_number => status]
     */
    public static function isFinalized(array $accountability, array $itemStatuses = []): bool
    {
        $rawStatus = strtolower(trim((string) ($accountability['status'] ?? '')));
        if (in_array($rawStatus, ['completed', 'finalizado', 'finalizada', 'concluido', 'concluida'], true)) {
            return true;
        }

        $enabledItems = self::getEnabledItemsForAccountability($accountability);
        $totalEnabled = count($enabledItems);
        if ($totalEnabled === 0) {
            return false;
        }

        $confirmed = 0;
        foreach (array_keys($enabledItems) as $num) {
            if (($itemStatuses[(int) $num] ?? 'pendente') === 'confirmado') {
                $confirmed++;
            }
        }

        return $confirmed >= $totalEnabled;
    }

    /** Status gravados dos itens desta prestação: [item_number => status]. */
    public function itemStatusMap(): array
    {
        $map = [];
        foreach (AccountabilityItemStatus::where('accountability_id', $this->id)->get(['item_number', 'status']) as $row) {
            $map[(int) $row->item_number] = (string) $row->status;
        }

        return $map;
    }

    /** Finalizada agora (status de conclusão ou todos os itens habilitados confirmados). */
    public function isFinalizedNow(): bool
    {
        return self::isFinalized($this->toArray(), $this->itemStatusMap());
    }
}
