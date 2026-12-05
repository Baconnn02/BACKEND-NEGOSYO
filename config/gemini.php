<?php

return [
    'api_key' => env('GEMINI_API_KEY', ''),
    'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
    'base_url' => rtrim((string) env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/'),
    'timeout' => (int) env('GEMINI_TIMEOUT', 45),
    'max_retries' => (int) env('GEMINI_MAX_RETRIES', 2),
    'prompt_version' => 'v1.0',
];
