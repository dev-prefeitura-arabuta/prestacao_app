<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Token do app mobile. Só o hash SHA-256 do token é gravado (o token em claro fica no aparelho).
 */
class MobileToken extends Model
{
    protected $table = 'mobile_tokens';

    protected $fillable = [
        'user_id',
        'token_hash',
        'expires_at',
        'last_used_at',
    ];

    protected $casts = [
        'expires_at'   => 'datetime',
        'last_used_at' => 'datetime',
    ];
}
