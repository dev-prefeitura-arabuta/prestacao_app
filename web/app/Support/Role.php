<?php

namespace App\Support;

/**
 * Papéis de usuário.
 *
 * - admin:  gerencia tudo;
 * - user:   anexa e envia documentos dos itens liberados para ele;
 * - viewer: "Visualizador" — enxerga as prestações exatamente como o administrador
 *           (todas as prestações, todos os itens, fila de avaliação, pendências, históricos),
 *           mas não altera nada. As gravações são barradas no servidor pelo middleware
 *           'readonly' (web e API); a interface apenas esconde os botões.
 */
final class Role
{
    public const ADMIN  = 'admin';
    public const USER   = 'user';
    public const VIEWER = 'viewer';

    public const ALL = [self::ADMIN, self::USER, self::VIEWER];

    public static function normalize(mixed $role): string
    {
        $role = (string) $role;

        return in_array($role, self::ALL, true) ? $role : self::USER;
    }

    /** Papel gravado na sessão web. */
    public static function fromSession(): string
    {
        return self::normalize(session('user_role') ?? session('role') ?? self::USER);
    }

    /** Enxerga como administrador (admin ou visualizador). */
    public static function seesAll(mixed $role): bool
    {
        $role = self::normalize($role);

        return $role === self::ADMIN || $role === self::VIEWER;
    }

    public static function isReadOnly(mixed $role): bool
    {
        return self::normalize($role) === self::VIEWER;
    }

    /**
     * Papel usado para decidir o que MOSTRAR: o visualizador vê as telas do administrador.
     * Nunca usar para autorizar gravações — essas passam pelo middleware 'readonly'.
     */
    public static function effective(mixed $role): string
    {
        return self::seesAll($role) ? self::ADMIN : self::USER;
    }

    public static function effectiveFromSession(): string
    {
        return self::effective(self::fromSession());
    }

    public static function sessionIsReadOnly(): bool
    {
        return self::isReadOnly(self::fromSession());
    }

    public static function label(mixed $role): string
    {
        return match (self::normalize($role)) {
            self::ADMIN  => 'Administrador',
            self::VIEWER => 'Visualizador',
            default      => 'Usuário',
        };
    }
}
