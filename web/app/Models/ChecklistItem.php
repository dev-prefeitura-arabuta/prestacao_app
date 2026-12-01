<?php

namespace App\Models;

use App\Enums\Sphere;
use Illuminate\Database\Eloquent\Model;

/**
 * Item do checklist de documentos de uma esfera (Estadual/Federal).
 * O número do item é estável: status, anexos e permissões referenciam (esfera da prestação, item_number).
 */
class ChecklistItem extends Model
{
    protected $table = 'accountability_checklist_items';

    protected $fillable = [
        'sphere',
        'item_number',
        'title',
        'short_title',
    ];

    protected function casts(): array
    {
        return [
            'sphere'      => Sphere::class,
            'item_number' => 'integer',
        ];
    }

    /** @var array<string, array<int, array{title: string, short: string}>> Cache por esfera (por processo). */
    private static array $cache = [];

    protected static function booted(): void
    {
        static::saved(static fn () => self::flushCache());
        static::deleted(static fn () => self::flushCache());
    }

    public static function flushCache(): void
    {
        self::$cache = [];
    }

    /**
     * Catálogo da esfera, ordenado pelo número do item.
     *
     * @return array<int, array{title: string, short: string}>
     */
    public static function catalog(Sphere $sphere): array
    {
        return self::$cache[$sphere->value] ??= self::query()
            ->where('sphere', $sphere->value)
            ->orderBy('item_number')
            ->get(['item_number', 'title', 'short_title'])
            ->mapWithKeys(static fn (self $i) => [
                (int) $i->item_number => ['title' => (string) $i->title, 'short' => (string) $i->short_title],
            ])
            ->all();
    }

    public static function nextNumber(Sphere $sphere): int
    {
        return ((int) self::query()->where('sphere', $sphere->value)->max('item_number')) + 1;
    }
}
