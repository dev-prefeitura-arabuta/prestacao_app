<?php

namespace App\Support;

use App\Enums\Sphere;

/**
 * Esfera (Estadual/Federal) em que o usuário está trabalhando.
 * - API mobile: cabeçalho "X-Sphere" ou parâmetro "sphere" em cada requisição;
 * - Web: escolhida no seletor da sidebar e guardada na sessão.
 */
final class ActiveSphere
{
    public const SESSION_KEY = 'active_sphere';

    public const HEADER = 'X-Sphere';

    public static function current(): Sphere
    {
        $request = request();
        $explicit = $request->header(self::HEADER) ?? $request->query('sphere');
        if (is_string($explicit) && Sphere::tryFrom($explicit) !== null) {
            return Sphere::from($explicit);
        }

        return Sphere::fromValue($request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null);
    }

    public static function set(Sphere $sphere): void
    {
        session([self::SESSION_KEY => $sphere->value]);
    }
}
