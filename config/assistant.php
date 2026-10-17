<?php

return [
    'enabled' => (bool) env('ASSISTANT_ENABLED', false),
    'chat' => [
        'providers' => [
            'public' => env('ASSISTANT_PUBLIC_CHAT_PROVIDER', 'ollama'),
            'internal' => env('ASSISTANT_INTERNAL_CHAT_PROVIDER', 'ollama'),
        ],
    ],
    'ollama' => [
        'url' => rtrim((string) env('ASSISTANT_OLLAMA_URL', 'http://127.0.0.1:11434'), '/'),
        'chat_model' => env('ASSISTANT_CHAT_MODEL', 'qwen3:4b-instruct-2507-q4_K_M'),
        'embedding_model' => env('ASSISTANT_EMBEDDING_MODEL', 'qwen3-embedding:0.6b'),
        'context_size' => (int) env('ASSISTANT_CONTEXT_SIZE', 4096),
        'max_output_tokens' => (int) env('ASSISTANT_MAX_OUTPUT_TOKENS', 500),
        'timeout' => (int) env('ASSISTANT_TIMEOUT', 90),
        'keep_alive' => env('ASSISTANT_KEEP_ALIVE', '30s'),
    ],
    'deepseek' => [
        'api_key' => env('ASSISTANT_DEEPSEEK_API_KEY'),
        'model' => env('ASSISTANT_DEEPSEEK_MODEL', 'deepseek-flash'),
        'timeout' => (int) env('ASSISTANT_DEEPSEEK_TIMEOUT', 60),
        'max_output_tokens' => (int) env('ASSISTANT_DEEPSEEK_MAX_OUTPUT_TOKENS', 500),
    ],
    'qdrant' => [
        'url' => rtrim((string) env('ASSISTANT_QDRANT_URL', 'http://127.0.0.1:6333'), '/'),
        'api_key' => env('ASSISTANT_QDRANT_API_KEY'),
        'public_collection' => env('ASSISTANT_QDRANT_PUBLIC_COLLECTION', 'timgravid_public'),
        'internal_collection' => env('ASSISTANT_QDRANT_INTERNAL_COLLECTION', 'timgravid_internal'),
        'vector_size' => (int) env('ASSISTANT_VECTOR_SIZE', 1024),
        'score_threshold' => (float) env('ASSISTANT_SCORE_THRESHOLD', 0.5),
        'result_limit' => (int) env('ASSISTANT_RESULT_LIMIT', 5),
    ],
    'index' => [
        'chunk_size' => (int) env('ASSISTANT_CHUNK_SIZE', 1600),
        'chunk_overlap' => (int) env('ASSISTANT_CHUNK_OVERLAP', 200),
    ],
    'rate_limits' => [
        'public_per_minute' => (int) env('ASSISTANT_PUBLIC_RATE_LIMIT', 6),
        'internal_per_minute' => (int) env('ASSISTANT_INTERNAL_RATE_LIMIT', 20),
    ],
];
