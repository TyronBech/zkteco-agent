<?php

return [

    'device_ip' => '192.168.x.xxx',

    'device_port' => 1234,

    'branch_id' => 1,

    'api_url' => 'http://127.0.0.1:8000/api/biometric-logs',

    'api_token' => 'YOUR_SANCTUM_TOKEN',

    // Set to true in production with valid SSL certificates.
    'verify_ssl' => false,

    // Maximum number of retry attempts for API push failures.
    'max_retries' => 3,

    // File paths for persistent state and logging.
    'log_file' => __DIR__ . '/storage/logs/sync.log',
    'last_sync_file' => __DIR__ . '/storage/queue/last_sync.txt',

];