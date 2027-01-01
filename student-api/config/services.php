<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
        'url' => env('GROQ_API_URL', 'https://api.groq.com/openai/v1/chat/completions'),
    ],

    'crewai' => [
        'url' => rtrim((string) env('CREWAI_SERVICE_URL', 'http://127.0.0.1:8010'), '/'),
        'api_key' => env('CREWAI_SERVICE_API_KEY', ''),
        'timeout' => (int) env('CREWAI_TIMEOUT_SECONDS', 45),
    ],

    'resume' => [
        'max_file_size' => (int) env('RESUME_MAX_FILE_SIZE', 5 * 1024 * 1024),
        'storage_path' => (string) env('RESUME_STORAGE_PATH', 'resumes'),
    ],

];
