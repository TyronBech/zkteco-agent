<?php

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/device.php';
require __DIR__ . '/push.php';

$config = require __DIR__ . '/config.php';

echo '[ZKTeco Agent] Starting sync at ' . date('Y-m-d H:i:s') . PHP_EOL;

// ── Fetch logs from device ──────────────────────────────────────────────
try {
    $logs = fetchAttendance();
} catch (RuntimeException $e) {
    $message = 'Device error: ' . $e->getMessage();
    echo '[ERROR] ' . $message . PHP_EOL;
    writeLog($config, $message);
    exit(1);
}

$logCount = count($logs);

if ($logCount === 0) {
    $message = 'No new logs to push.';
    echo '[INFO] ' . $message . PHP_EOL;
    writeLog($config, $message);
    exit(0);
}

echo "[INFO] Fetched {$logCount} log(s) from device." . PHP_EOL;

// ── Push logs to Laravel API ────────────────────────────────────────────
try {
    $result = sendToLaravel($logs);
} catch (RuntimeException $e) {
    $message = 'Push failed: ' . $e->getMessage();
    echo '[ERROR] ' . $message . PHP_EOL;
    writeLog($config, $message);
    exit(1);
}

if (! $result['success']) {
    $message = "Push rejected (HTTP {$result['status']}): {$result['body']}";
    echo '[ERROR] ' . $message . PHP_EOL;
    writeLog($config, $message);
    exit(1);
}

// ── Save last sync timestamp ────────────────────────────────────────────
$lastSyncFile = $config['last_sync_file'];
$lastSyncDir = dirname($lastSyncFile);

if (! is_dir($lastSyncDir)) {
    mkdir($lastSyncDir, 0755, true);
}

file_put_contents($lastSyncFile, date('Y-m-d H:i:s'));

// ── Summary ─────────────────────────────────────────────────────────────
$responseData = json_decode($result['body'], true);
$data = $responseData['data'] ?? [];

$summary = sprintf(
    'Sync complete — Sent: %d, Inserted: %s, Duplicates: %s, Failed: %s',
    $logCount,
    $data['inserted'] ?? '?',
    $data['duplicates'] ?? '?',
    $data['failed'] ?? '?',
);

echo '[OK] ' . $summary . PHP_EOL;
writeLog($config, $summary);

exit(0);