<?php

namespace App\Models;

use App\Enums\Sphere;
use Illuminate\Database\Eloquent\Model;

/**
 * Itens do checklist em que um usuário (não admin) pode atuar, separados por esfera.
 */
class UserAccountabilityPermission extends Model
{
    protected $table = 'user_accountability_permissions';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'sphere',
        'item_number',
        'created_at',
    ];

    /**
     * @return list<int>
     */
    public static function getAllowedItemsForUser(int $userId, Sphere $sphere): array
    {
        return self::where('user_id', $userId)
            ->where('sphere', $sphere->value)
            ->orderBy('item_number', 'asc')
            ->pluck('item_number')
            ->map(static fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Itens permitidos do usuário em todas as esferas.
     *
     * @return array<string, list<int>> [esfera => [item_number, ...]]
     */
    public static function getAllowedItemsBySphere(int $userId): array
    {
        $result = [];
        foreach (Sphere::cases() as $sphere) {
            $result[$sphere->value] = self::getAllowedItemsForUser($userId, $sphere);
        }

        return $result;
    }

    /**
     * Mapa de responsáveis por item numa esfera: [item_number => [user_id, ...]].
     *
     * @return array<int, list<int>>
     */
    public static function userIdsByItem(Sphere $sphere): array
    {
        $map = [];
        foreach (self::where('sphere', $sphere->value)->get(['user_id', 'item_number']) as $perm) {
            $map[(int) $perm->item_number][] = (int) $perm->user_id;
        }

        return $map;
    }

    /**
     * Grava as permissões vindas de formulário/API.
     * - Formato atual: ['estadual' => [1, 2], 'federal' => [3]] (cada esfera enviada é substituída);
     * - Formato antigo (lista simples, ex.: app desatualizado): vale só para o Estadual,
     *   sem tocar nas permissões federais.
     */
    public static function syncFromInput(int $userId, mixed $input): void
    {
        $input = is_array($input) ? $input : [];

        $bySphere = array_intersect_key($input, array_flip(Sphere::values()));
        if ($bySphere === [] && array_is_list($input)) {
            $bySphere = [Sphere::DEFAULT->value => $input];
        }

        foreach ($bySphere as $sphere => $items) {
            self::syncUserPermissions($userId, is_array($items) ? $items : [], Sphere::from($sphere));
        }
    }

    /**
     * Substitui as permissões do usuário naquela esfera. Números que não existem no checklist da esfera são ignorados.
     *
     * @param array<int, int|string> $itemNumbers
     */
    public static function syncUserPermissions(int $userId, array $itemNumbers, Sphere $sphere): void
    {
        self::where('user_id', $userId)->where('sphere', $sphere->value)->delete();

        $catalog = ChecklistItem::catalog($sphere);
        $now     = now()->format('Y-m-d H:i:s');
        $valid   = [];

        foreach ($itemNumbers as $num) {
            $n = (int) $num;
            if (isset($catalog[$n])) {
                $valid[$n] = [
                    'user_id'     => $userId,
                    'sphere'      => $sphere->value,
                    'item_number' => $n,
                    'created_at'  => $now,
                ];
            }
        }

        if (! empty($valid)) {
            self::insert(array_values($valid));
        }
    }
}
