<?php

return [
    'enabled' => (bool) env('ASSISTANT_ENABLED', false),
    'provider' => env('ASSISTANT_PROVIDER', 'gemini'),
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('ASSISTANT_GEMINI_MODEL', 'gemini-flash-lite-latest'),
        'timeout' => (int) env('ASSISTANT_GEMINI_TIMEOUT', 60),
        'max_output_tokens' => (int) env('ASSISTANT_GEMINI_MAX_OUTPUT_TOKENS', 1000),
    ],
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('ASSISTANT_OPENAI_MODEL', 'gpt-6-luna'),
        'timeout' => (int) env('ASSISTANT_OPENAI_TIMEOUT', 60),
        'max_output_tokens' => (int) env('ASSISTANT_OPENAI_MAX_OUTPUT_TOKENS', 500),
    ],
    'search' => [
        'result_limit' => (int) env('ASSISTANT_SEARCH_RESULT_LIMIT', 5),
    ],
    'rate_limits' => [
        'public_per_minute' => (int) env('ASSISTANT_PUBLIC_RATE_LIMIT', 6),
        'internal_per_minute' => (int) env('ASSISTANT_INTERNAL_RATE_LIMIT', 20),
    ],
];
