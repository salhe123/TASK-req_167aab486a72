<?php

/**
 * LexRoute-specific configuration. Everything tunable-per-install lives here so
 * the codebase doesn't scatter magic numbers.
 */

return [
    'auth' => [
        'lockout_attempts' => 5,
        'lockout_window_minutes' => 15,
        'lockout_duration_minutes' => 15,
        'recovery_attempts' => 5,
        'recovery_lock_hours' => 24,
        'recovery_questions_required' => 2,
        'min_password_length' => 12,
        'max_active_sessions' => 2,
    ],

    'token_skew_seconds' => 60,

    'crypto' => [
        'kek_path' => env('KEK_PATH', '/run/secrets/kek'),
    ],

    'argon' => [
        // Intentionally modest: CI must stay fast. Prod tunes via env.
        'memory' => env('ARGON_MEMORY_KB', 65536),
        'time'   => env('ARGON_TIME_COST', 4),
        'threads'=> env('ARGON_THREADS', 1),
    ],

    'storage' => [
        'photos' => storage_path('app/photos'),
        'question_assets' => storage_path('app/question_assets'),
        // LEXROUTE_BACKUP_DIR lets tests (and non-root deployments) point
        // backups at a writable path like /tmp/lexroute_backups.
        'backups' => env('LEXROUTE_BACKUP_DIR', '/var/backups/lexroute'),
    ],

    'sla' => [
        // Phase 4 seeds these, but the config exposes defaults for tests.
        'tiers' => [
            'STANDARD'     => 240,
            'RUSH_2H'      => 120,
            'AFTER_HOURS'  => 480,
        ],
    ],
];
