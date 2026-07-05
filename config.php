<?php

$envFile = __DIR__ . '/.env';

if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);

        if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
            continue;
        }

        [$key, $value] = array_map('trim', explode('=', $line, 2));

        if ($key === '' || getenv($key) !== false) {
            continue;
        }

        $valueLength = strlen($value);
        if ($valueLength >= 2) {
            $firstChar = $value[0];
            $lastChar = $value[$valueLength - 1];

            if (($firstChar === '"' && $lastChar === '"') || ($firstChar === "'" && $lastChar === "'")) {
                $value = substr($value, 1, -1);
            }
        }

        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
    }
}

$env = static function (string $key, $default = null) {
    $value = getenv($key);

    return $value === false ? $default : $value;
};

$envBool = static function (string $key, bool $default = false) use ($env): bool {
    $value = $env($key);

    if ($value === null || $value === '') {
        return $default;
    }

    $boolean = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    return $boolean === null ? $default : $boolean;
};

$envPath = static function (string $key, string $default) use ($env): string {
    $path = (string) $env($key, $default);

    if ($path === '' || preg_match('/^(?:[A-Za-z]:[\\\\\\/]|[\\\\\\/])/', $path) === 1) {
        return $path;
    }

    return __DIR__ . DIRECTORY_SEPARATOR . $path;
};

return [

    'device_ip' => (string) $env('ZKTECO_DEVICE_IP', '192.168.x.xxx'),

    'device_port' => (int) $env('ZKTECO_DEVICE_PORT', 1234),

    'branch_id' => (int) $env('BRANCH_ID', 1),

    'api_url' => (string) $env('API_URL', 'http://127.0.0.1:8000/api/biometric-logs'),

    'api_token' => (string) $env('API_TOKEN', 'YOUR_SANCTUM_TOKEN'),

    // Set to true in production with valid SSL certificates.
    'verify_ssl' => $envBool('API_VERIFY_SSL', false),

    // Maximum number of retry attempts for API push failures.
    'max_retries' => (int) $env('MAX_RETRIES', 3),

    // Keep API requests small enough for reliable processing.
    'batch_size' => max(250, min(500, (int) $env('BATCH_SIZE', 500))),

    // File paths for persistent state and logging.
    'log_file' => $envPath('LOG_FILE', 'storage/logs/sync.log'),
    'last_sync_file' => $envPath('LAST_SYNC_FILE', 'storage/queue/last_sync.txt'),

];
