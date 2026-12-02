<?php

namespace App\Models;

use App\Support\LegacySecret;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class WhatsappConfig extends Model
{
    protected $table = 'config_whatsapp';

    protected $fillable = [
        'api_url',
        'api_key',
        'session_id',
        'session_name',
        'engine_type',
        'default_country_code',
        'timeout',
        'webhook_url',
        'status',
    ];

    /** SEC-08: gravado criptografado; registros antigos em texto puro continuam legíveis. */
    protected function apiKey(): Attribute
    {
        return LegacySecret::attribute();
    }
}
