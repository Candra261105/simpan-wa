<?php

return [

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // ── AI: ollama | groq | auto (Groq jika Ollama offline / model tidak ada) ──
    'ai' => [
        'provider' => strtolower((string) env('AI_PROVIDER', 'auto')),
    ],

    // ── Ollama AI (lokal, opsional) ──────────────────────────────
    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_MODEL', 'llama3.2:3b'),
        'timeout' => 0,
        'num_ctx' => (int) env('OLLAMA_NUM_CTX', 32768),
        'num_gpu' => (int) env('OLLAMA_NUM_GPU', 999),
        'num_thread' => (int) env('OLLAMA_NUM_THREAD', 8),
    ],

    // ── Groq cloud (chat + transkripsi Whisper) ─────────────────
    'groq' => [
        'key' => trim((string) env('GROQ_API_KEY', '')),
        'chat_model' => env('GROQ_CHAT_MODEL', 'llama-3.3-70b-versatile'),
        'timeout' => (int) env('GROQ_TIMEOUT', 60),
    ],

    // ── Anthropic Claude AI ─────────────────────────────────
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY', ''),
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-4-5-20251001'),
    ],

    // ── WhatsApp Sidecar ───────────────────────────────────────
    'wa_sidecar' => [
        'allowed_ips' => array_values(array_filter(explode(',', (string) env('WA_ALLOWED_IPS', '')))),
        'url' => env('WA_SIDECAR_URL', 'http://127.0.0.1:3001'),
        'secret' => env('WA_SECRET'),
        // Rotasi secret: isi WA_SECRET_PREVIOUS dengan secret lama selama masa transisi,
        // lalu kosongkan setelah semua komponen memakai secret baru.
        'previous_secret' => env('WA_SECRET_PREVIOUS'),
        'redis' => [
            'enabled' => filter_var(env('SIDECAR_REDIS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'command_channel' => env('SIDECAR_REDIS_COMMAND_CHANNEL', 'simpan-wa:commands'),
            'event_channel' => env('SIDECAR_REDIS_EVENT_CHANNEL', 'simpan-wa:events'),
        ],
        // Throttle kirim WA per kontak (detik) — C4
        'min_send_interval_sec' => (int) env('WA_MIN_SEND_INTERVAL_SEC', 5),
    ],

    // ── Notifikasi Polling ─────────────────────────────────────
    'notif_poll_interval' => (int) env('NOTIF_POLL_INTERVAL', 10),

    // ── Auto Reply WhatsApp ────────────────────────────────────
    'auto_reply' => [
        'enabled' => filter_var(env('AUTO_REPLY_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'ai_fallback' => filter_var(env('AUTO_REPLY_AI_FALLBACK', false), FILTER_VALIDATE_BOOLEAN),
        'ai_handover_after' => (int) env('AUTO_REPLY_AI_HANDOVER_AFTER', 3),
        'greeting_cooldown_min' => (int) env('AUTO_REPLY_GREETING_COOLDOWN_MIN', 60),
        'contact_reply_cooldown_sec' => (int) env('AUTO_REPLY_CONTACT_COOLDOWN_SEC', 90),
        'handover_reply_cooldown_min' => (int) env('AUTO_REPLY_HANDOVER_COOLDOWN_MIN', 30),
        'notify_tts' => filter_var(env('AUTO_REPLY_NOTIFY_TTS', true), FILTER_VALIDATE_BOOLEAN),
        'voice_reply' => filter_var(env('AUTO_REPLY_VOICE_REPLY', true), FILTER_VALIDATE_BOOLEAN),
    ],

    // ── Transkripsi suara via API (Gemini multimodal / Groq Whisper / OpenAI Whisper) ──
    'transcription' => [
        'provider' => env('TRANSCRIPTION_PROVIDER', 'gemini'),
        'timeout' => (int) env('TRANSCRIPTION_TIMEOUT', 120),
        'gemini' => [
            'key' => env('GEMINI_API_KEY', ''),
            'model' => env('GEMINI_TRANSCRIPTION_MODEL', 'gemini-2.5-flash'),
        ],
        'groq' => [
            'key' => trim((string) env('GROQ_TRANSCRIPTION_API_KEY', '')),
            'model' => env('GROQ_TRANSCRIPTION_MODEL', 'whisper-large-v3'),
        ],
        'openai' => [
            'key' => env('OPENAI_API_KEY', ''),
            'model' => env('OPENAI_TRANSCRIPTION_MODEL', 'whisper-1'),
        ],
    ],

    // ── Rate limit (permintaan per menit) ──
    'rate_limit' => [
        'login' => (int) env('RATE_LIMIT_LOGIN', 10),
        'api' => (int) env('RATE_LIMIT_API', 120),
        'wa_send' => (int) env('RATE_LIMIT_WA_SEND', 30),
    ],

    // ── Retensi data (hari). 0 = nonaktif ──
    'retention' => [
        'chat_days' => (int) env('CHAT_RETENTION_DAYS', 0),
    ],

    // ── FAQ / Knowledge base (D1, D3) ──
    'faq' => [
        // Confidence minimal agar jawaban FAQ otomatis diterima; di bawah ini → manual/petugas.
        'confidence_threshold' => (float) env('FAQ_CONFIDENCE_THRESHOLD', 0.75),
        'auto_template' => filter_var(env('FAQ_AUTO_TEMPLATE', true), FILTER_VALIDATE_BOOLEAN),
    ],

    // ── Notifikasi & pemantauan (H4) ──
    'monitoring' => [
        'alert_webhook_url' => env('ALERT_WEBHOOK_URL', ''),
        'alert_cooldown_min' => (int) env('ALERT_COOLDOWN_MIN', 30),
    ],

    // ── Backup terenkripsi (H5) ──
    'backup' => [
        // Kunci enkripsi 32-byte (base64) untuk AES-256. Jika kosong, gunakan APP_KEY.
        'encryption_key' => env('BACKUP_ENCRYPTION_KEY', ''),
        'disk' => env('BACKUP_DISK', 'local'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    ],

    // ── TTS balasan suara WA (opsional, butuh edge-tts di Python) ──
    'tts' => [
        'enabled' => filter_var(env('TTS_REPLY_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'python' => env('PYTHON_PATH', 'python'),
        'ffmpeg' => env('FFMPEG_PATH', 'ffmpeg'),
        'edge_voice' => env('TTS_EDGE_VOICE', 'id-ID-ArdiNeural'),
    ],

];
