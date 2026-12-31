<?php

return [
    'enabled' => (bool) env('ASSISTANT_ENABLED', false),
    'foundation_contacts' => [
        'address' => env('ASSISTANT_FOUNDATION_ADDRESS'),
        'phone' => env('ASSISTANT_FOUNDATION_PHONE'),
        'email' => env('ASSISTANT_FOUNDATION_EMAIL'),
    ],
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
    'openai_compatible' => [
        'base_url' => env('ASSISTANT_COMPATIBLE_URL', 'http://127.0.0.1:11434/v1'),
        'api_key' => env('ASSISTANT_COMPATIBLE_KEY'),
        'model' => env('ASSISTANT_COMPATIBLE_MODEL', 'qwen2.5:3b'),
        'timeout' => (int) env('ASSISTANT_COMPATIBLE_TIMEOUT', 60),
        'max_output_tokens' => (int) env('ASSISTANT_COMPATIBLE_MAX_OUTPUT_TOKENS', 500),
        'temperature' => (float) env('ASSISTANT_COMPATIBLE_TEMPERATURE', 0.3),
    ],
    // Used only when the selected provider fails. Leave GROQ_API_KEY empty to disable.
    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'models' => explode(',', (string) env('ASSISTANT_GROQ_MODELS', 'openai/gpt-oss-120b,qwen/qwen3.8-27b')),
        'timeout' => (int) env('ASSISTANT_GROQ_TIMEOUT', 20),
        'max_output_tokens' => (int) env('ASSISTANT_GROQ_MAX_OUTPUT_TOKENS', 2000),
    ],
    'search' => [
        'result_limit' => (int) env('ASSISTANT_SEARCH_RESULT_LIMIT', 5),
    ],
    'rate_limits' => [
        'public_per_minute' => (int) env('ASSISTANT_PUBLIC_RATE_LIMIT', 6),
        'internal_per_minute' => (int) env('ASSISTANT_INTERNAL_RATE_LIMIT', 20),
    ],
];
