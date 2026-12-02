<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Inteligência artificial (resumo do assistente, análise de anexos, planilha).
    | Valores crus do .env: cada service aplica o próprio padrão quando vierem nulos.
    | Ficam aqui (e não em env() nos services) para funcionar com `php artisan config:cache`.
    */
    'ai' => [
        'provider'        => env('AI_PROVIDER'),
        'summary_enabled' => env('AI_SUMMARY_ENABLED', env('GEMINI_SUMMARY_ENABLED', true)),
        'timeout'         => env('AI_TIMEOUT'),
        'groq'            => [
            'key'   => env('GROQ_API_KEY'),
            'model' => env('GROQ_MODEL'),
        ],
        'gemini'          => [
            'key'   => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL'),
        ],
        'openrouter'      => [
            'key'   => env('OPENROUTER_API_KEY'),
            'model' => env('OPENROUTER_MODEL'),
        ],
        'ollama'          => [
            'base_url' => env('OLLAMA_BASE_URL'),
            'model'    => env('OLLAMA_MODEL'),
        ],
    ],

    // OCR local do assistente documental (caminho do executável; vazio = procurar nos locais padrão)
    'tesseract' => [
        'path' => env('TESSERACT_PATH'),
    ],

];
