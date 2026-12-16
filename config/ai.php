<?php
declare(strict_types=1);

return [
    'encryption_key' => env('AI_ENCRYPTION_KEY', env('APP_KEY', 'pmi-ai-enc-key-change-me')),
    'timeout' => 90,
    'providers' => [
        'gemini' => [
            'name' => 'Google Gemini',
            'api_key' => env('GEMINI_API_KEY', ''),
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ],
        'openai' => [
            'name' => 'OpenAI',
            'api_key' => env('OPENAI_API_KEY', ''),
            'base_url' => 'https://api.openai.com/v1',
        ],
        'openai_compatible' => [
            'name' => 'OpenAI-Compatible API',
            'api_key' => env('OPENAI_COMPAT_API_KEY', ''),
            'base_url' => env('OPENAI_COMPAT_BASE_URL', ''),
        ],
        'local' => [
            'name' => 'Local AI (Ollama / vLLM)',
            'api_key' => env('LOCAL_AI_API_KEY', 'ollama'),
            'base_url' => env('LOCAL_AI_BASE_URL', 'http://127.0.0.1:11434/v1'),
        ],
    ],
];
