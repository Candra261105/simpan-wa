<?php

return [
    /*
    |--------------------------------------------------------------------------
    | AI Provider Configuration
    |--------------------------------------------------------------------------
    |
    | Configure multiple AI providers with automatic fallback.
    | Provider: 'auto' (try all), 'ollama', 'groq', 'gemini', 'openrouter', 'deepseek'
    |
    */

    'provider' => env('AI_PROVIDER', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | Ollama (Local AI)
    |--------------------------------------------------------------------------
    | Fast, free, runs locally. Best for privacy and no API costs.
    */
    'ollama' => [
        'enabled' => env('OLLAMA_ENABLED', true),
        'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
        'model' => env('OLLAMA_MODEL', 'llama3.2:3b'),
        'timeout' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Groq (Ultra-Fast Cloud AI)
    |--------------------------------------------------------------------------
    | Extremely fast inference, free tier available.
    | Models: llama-3.3-70b-versatile, mixtral-8x7b-32768
    */
    'groq' => [
        'enabled' => env('GROQ_ENABLED', true),
        'api_key' => env('GROQ_API_KEY', ''),
        'model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
        'timeout' => (int) env('GROQ_TIMEOUT', 180),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google Gemini
    |--------------------------------------------------------------------------
    | Google's powerful AI with multimodal capabilities.
    | Models: gemini-1.5-flash, gemini-1.5-pro, gemini-2.0-flash-exp
    */
    'gemini' => [
        'enabled' => env('GEMINI_ENABLED', true),
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'), // Fast recommended model
        'timeout' => (int) env('GEMINI_TIMEOUT', 180),
    ],

    /*
    |--------------------------------------------------------------------------
    | OpenRouter (Access to Latest Models)
    |--------------------------------------------------------------------------
    | Gateway to multiple AI providers. Always use latest models.
    | Models: gpt-4o, claude-3.5-sonnet, gemini-pro, llama-3.1-405b
    */
    'openrouter' => [
        'enabled' => env('OPENROUTER_ENABLED', true),
        'api_key' => env('OPENROUTER_API_KEY', ''),
        'model' => env('OPENROUTER_MODEL', 'openrouter/free'), // Auto-select available free model
        'timeout' => (int) env('OPENROUTER_TIMEOUT', 180),
        
        // Recommended models for different use cases
        'models' => [
            'fast' => 'openai/gpt-4o-mini',
            'balanced' => 'anthropic/claude-3.5-sonnet',
            'powerful' => 'openai/gpt-4o',
            'reasoning' => 'anthropic/claude-3.5-sonnet', // Best for complex reasoning
            'free' => 'openrouter/free',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | DeepSeek (Fallback Provider)
    |--------------------------------------------------------------------------
    | Reliable Chinese AI provider. Good as final fallback.
    | Models: deepseek-chat, deepseek-coder
    */
    'deepseek' => [
        'enabled' => env('DEEPSEEK_ENABLED', true),
        'api_key' => env('DEEPSEEK_API_KEY', ''),
        'model' => env('DEEPSEEK_MODEL', 'deepseek-chat'),
        'timeout' => (int) env('DEEPSEEK_TIMEOUT', 180),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Agent Capabilities (OpenClaw-like features)
    |--------------------------------------------------------------------------
    | Enable advanced AI agent features:
    | - Tool use / function calling
    | - Database access
    | - Multi-step reasoning
    | - Context memory
    */
    'agent' => [
        'enabled' => env('AI_AGENT_ENABLED', true),
        
        // Tools available to AI Agent
        'tools' => [
            'database_query' => true,    // Query knowledge base
            'search_faq' => true,        // Search FAQ database
            'get_contact_history' => true, // Get chat history
            'search_official_answers' => true, // Search validated answers
        ],
        
        // Context window management
        'context' => [
            'max_messages' => 10,        // Remember last 10 messages
            'max_tokens' => 4000,        // Max context tokens
            'compress_old' => true,      // Compress older messages
        ],
        
        // Reasoning capabilities
        'reasoning' => [
            'enabled' => true,
            'max_steps' => 5,            // Max reasoning steps
            'chain_of_thought' => true,  // Use CoT prompting
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fallback Chain Priority
    |--------------------------------------------------------------------------
    | Order of providers to try (1 = highest priority)
    */
    /*
    |--------------------------------------------------------------------------
    | Use-Case Provider Mapping
    |--------------------------------------------------------------------------
    | Tentukan provider untuk setiap use case secara spesifik.
    | Nilai: 'auto' (ikuti default), 'ollama', 'groq', 'gemini', 'openrouter', 'deepseek'
    */
    'use_cases' => [
        'chatbot'         => env('AI_USE_CASE_CHATBOT', 'gemini'),
        'customer_reply'  => env('AI_USE_CASE_CUSTOMER_REPLY', 'gemini'),
        'analysis'        => env('AI_USE_CASE_ANALYSIS', 'gemini'),
        'faq_clustering'  => env('AI_USE_CASE_FAQ', 'gemini'),
        'sentiment'       => env('AI_USE_CASE_SENTIMENT', 'gemini'),
        'transcription'   => env('AI_USE_CASE_TRANSCRIPTION', 'gemini'),
    ],

    // Default values when user resets to 'auto'
    'use_cases_default' => [
        'chatbot'         => 'gemini',
        'customer_reply'  => 'gemini',
        'analysis'        => 'gemini',
        'faq_clustering'  => 'gemini',
        'sentiment'       => 'gemini',
        'transcription'   => 'gemini',
    ],

    'fallback_priority' => [
        'gemini' => 1,      // Google Gemini (primary - more reliable connectivity)
        'groq' => 2,        // Fast cloud AI fallback
        'openrouter' => 3,  // Then multi-provider gateway
        'deepseek' => 4,    // Final official API fallback
        'ollama' => 99,     // Local AI disabled by default in this setup
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance & Caching
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'enabled' => true,
        'ttl' => 3600, // Cache responses for 1 hour
        'similar_threshold' => 0.85, // Consider questions similar at 85%
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    */
    'rate_limit' => [
        'enabled' => true,
        'max_requests_per_minute' => 60,
        'max_requests_per_hour' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Skill System
    |--------------------------------------------------------------------------
    | Context-aware AI skill matching system with 3-level fallback:
    | Level 3: Year + Topics + Location
    | Level 2: Topics + Year/Location
    | Level 1: Core Topic only
    | Level 0: AI generated with database reference
    */
    'skills' => [
        'enabled' => env('AI_SKILLS_ENABLED', true),

        'matching' => [
            'level3_threshold' => 0.85,
            'level2_threshold' => 0.65,
            'level1_threshold' => 0.40,
        ],

        'context' => [
            'extract_year' => true,
            'extract_location' => true,
            'extract_topics' => true,
            'max_topics' => 5,
        ],

        'learning' => [
            'auto_detect_feedback' => true,
            'min_confidence_to_learn' => 0.6,
            'positive_keywords' => [
                'terima kasih', 'makasih', 'bermanfaat', 'jelas', 'paham',
                'mengerti', 'mantap', 'lengkap', 'terimakasih', 'thanks',
            ],
            'negative_patterns' => [
                'bukan itu', 'salah', 'tidak sesuai', 'bukan maksud',
                'tidak membantu', 'tidak benar', 'kurang tepat',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging & Monitoring
    |--------------------------------------------------------------------------
    */
    'logging' => [
        'enabled' => true,
        'log_prompts' => env('AI_LOG_PROMPTS', false), // Log full prompts (dev only)
        'log_responses' => env('AI_LOG_RESPONSES', false), // Log full responses (dev only)
        'log_performance' => true, // Log response times
    ],
];
