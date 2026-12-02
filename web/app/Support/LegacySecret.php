<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Crypt;

/**
 * SEC-08: segredo gravado criptografado (APP_KEY), tolerante a valores legados em texto puro.
 *
 * - Leitura: tenta descriptografar; se o valor não for um payload do Laravel (registro antigo,
 *   ainda em texto puro), devolve o valor bruto. Assim não é preciso migração de dados: o valor
 *   passa a ser criptografado na próxima vez que for salvo.
 * - Gravação: vazio/null continua vazio (as telas testam "tem senha?" com empty()); o resto é
 *   criptografado.
 *
 * Atenção: trocar o APP_KEY torna os segredos já criptografados ilegíveis (seriam lidos como
 * texto "lixo"); nesse caso basta salvar a senha/chave de novo nas Configurações.
 */
final class LegacySecret
{
    public static function attribute(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value) => self::reveal($value),
            set: static fn (mixed $value) => self::conceal($value),
        );
    }

    public static function reveal(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return Crypt::decryptString((string) $value);
        } catch (DecryptException) {
            return $value;
        }
    }

    public static function conceal(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return Crypt::encryptString((string) $value);
    }
}
