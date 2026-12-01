<?php

namespace App\Enums;

/**
 * Esfera da prestação de contas. Cada esfera tem seu próprio checklist de itens
 * e suas próprias permissões de usuário.
 */
enum Sphere: string
{
    case Estadual = 'estadual';
    case Federal  = 'federal';

    public const DEFAULT = self::Estadual;

    public function label(): string
    {
        return match ($this) {
            self::Estadual => 'Estadual',
            self::Federal  => 'Federal',
        };
    }

    /** Converte valores vindos do banco/requisição; valor ausente ou inválido vira a esfera padrão. */
    public static function fromValue(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return self::tryFrom(strtolower(trim((string) $value))) ?? self::DEFAULT;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s) => $s->value, self::cases());
    }
}
