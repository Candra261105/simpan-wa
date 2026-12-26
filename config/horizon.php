<?php

return [
    'domain' => null,
    'path' => 'horizon',
    'use' => 'default',
    'prefix' => env('HORIZON_PREFIX', 'simpan-wa:horizon:'),
    'middleware' => ['web', 'auth', 'active'],
    'waits' => ['redis:default' => 60],
    'trim' => [
        'recent' => 60, 'pending' => 60, 'completed' => 60,
        'recent_failed' => 1440, 'failed' => 1440, 'monitored' => 1440,
    ],
    'silenced' => [],
    'metrics' => ['trim_snapshots' => ['job' => 24, 'queue' => 24]],
    'fast_termination' => false,
    'memory_limit' => 128,
    'defaults' => [
        'supervisor-main' => [
            'connection' => 'redis',
            'queue' => ['default', 'exports'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'minProcesses' => 1,
            'maxProcesses' => 4,
            'maxTime' => 3600,
            'maxJobs' => 500,
            'memory' => 256,
            'tries' => 3,
            'timeout' => 900,
            'nice' => 0,
        ],
    ],
    'environments' => [
        'production' => ['supervisor-main' => ['maxProcesses' => 6]],
        'staging' => ['supervisor-main' => ['maxProcesses' => 2]],
        'local' => ['supervisor-main' => ['maxProcesses' => 2]],
    ],
];
