<?php

use Rats\Zkteco\Lib\ZKTeco;

/**
 * Connect to the ZKTeco device and fetch attendance logs.
 *
 * When a last-sync timestamp is available, only logs recorded
 * after that timestamp are returned to avoid re-pushing data.
 *
 * @return array<int, mixed>
 *
 * @throws RuntimeException If the device connection fails.
 */
function fetchAttendance(): array
{
    $config = require __DIR__ . '/config.php';

    $deviceLogFile = __DIR__ . '/storage/logs/zkteco.log';
    $deviceLogDirectory = dirname($deviceLogFile);

    if (! is_dir($deviceLogDirectory)) {
        mkdir($deviceLogDirectory, 0755, true);
    }

    if (! defined('ZK_LIB_LOG')) {
        define('ZK_LIB_LOG', $deviceLogFile);
    }

    $zk = new ZKTeco(
        $config['device_ip'],
        $config['device_port']
    );

    if (! $zk->connect()) {
        throw new RuntimeException(
            "Failed to connect to ZKTeco device at {$config['device_ip']}:{$config['device_port']}"
        );
    }

    try {
        $logs = $zk->getAttendance();
    } finally {
        $zk->disconnect();
    }

    if (! is_array($logs)) {
        return [];
    }

    $lastSync = readLastSyncTimestamp($config);

    if ($lastSync !== null) {
        $logs = array_filter($logs, function ($log) use ($lastSync): bool {
            $timestamp = $log['timestamp'] ?? $log[3] ?? null;

            if ($timestamp === null) {
                return true;
            }

            return strtotime((string) $timestamp) > strtotime($lastSync);
        });

        $logs = array_values($logs);
    }

    return $logs;
}

/**
 * Read the last successful sync timestamp from the state file.
 *
 * @param array<string, mixed> $config
 */
function readLastSyncTimestamp(array $config): ?string
{
    $file = $config['last_sync_file'] ?? null;

    if ($file === null || ! file_exists($file)) {
        return null;
    }

    $content = trim((string) file_get_contents($file));

    return $content !== '' ? $content : null;
}
