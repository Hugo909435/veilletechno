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

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'analysis_model' => env('OPENAI_ANALYSIS_MODEL', env('AI_MODEL', 'gpt-4o-mini')),
        'base_url' => rtrim(env('OPENAI_ANALYSIS_BASE_URL', 'https://api.openai.com/v1'), '/'),
        'timeout' => (int) env('OPENAI_ANALYSIS_TIMEOUT', 30),
        'max_content_chars' => (int) env('OPENAI_ANALYSIS_MAX_CONTENT_CHARS', 12000),
        'analysis_failure_cooldown_minutes' => (int) env('OPENAI_ANALYSIS_FAILURE_COOLDOWN_MINUTES', 30),
        'analysis_lock_seconds' => (int) env('OPENAI_ANALYSIS_LOCK_SECONDS', 1800),
    ],

    'ai' => [
        'enabled' => filter_var(env('AI_ENABLED', true), FILTER_VALIDATE_BOOL),
        'provider' => env('AI_PROVIDER', 'openai'),
        'max_articles_per_run' => (int) env('AI_MAX_ARTICLES_PER_RUN', 20),
        'min_rule_score' => (int) env('AI_MIN_RULE_SCORE', 50),
        'model' => env('AI_MODEL', 'gpt-4o-mini'),
    ],

    'translation' => [
        'enabled' => filter_var(env('TRANSLATION_ENABLED', true), FILTER_VALIDATE_BOOL),
    ],

];
