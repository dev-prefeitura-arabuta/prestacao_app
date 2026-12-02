<?php

namespace App\Rules;

use App\Models\User;
use App\Support\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * WhatsApp único entre os usuários, comparando o número normalizado (só dígitos, sem DDI/zero):
 * "(49) 99999-0000", "49999990000" e "+55 49 99999-0000" são o mesmo número.
 * Formato inválido fica a cargo de BrazilianPhone.
 */
class UniqueWhatsapp implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreUserId = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $number = Phone::normalize(is_scalar($value) ? (string) $value : '');
        if ($number === null) {
            return;
        }

        // Pré-filtro pelos 4 últimos dígitos (contíguos em qualquer formato salvo); a comparação final é normalizada.
        $taken = User::query()
            ->whereNotNull('whatsapp')
            ->where('whatsapp', 'like', '%' . substr($number, -4))
            ->when($this->ignoreUserId !== null, fn ($q) => $q->where('id', '!=', $this->ignoreUserId))
            ->pluck('whatsapp')
            ->contains(fn ($saved) => Phone::normalize((string) $saved) === $number);

        if ($taken) {
            $fail('Este WhatsApp já está cadastrado para outro usuário.');
        }
    }
}
