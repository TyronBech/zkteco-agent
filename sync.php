<?php

require __DIR__.'/vendor/autoload.php';
require __DIR__.'/device.php';
require __DIR__.'/push.php';

$config = require __DIR__.'/config.php';

echo '[ZKTeco Agent] Starting sync at '.date('Y-m-d H:i:s').PHP_EOL;

try {
    $logs = fetchAttendance();
} catch (RuntimeException $exception) {
    $message = 'Device error: '.$exception->getMessage();
    echo '[ERROR] '.$message.PHP_EOL;
    writeLog($config, $message);
    exit(1);
}

$logCount = count($logs);

if ($logCount === 0) {
    $message = 'No new logs to push.';
    echo '[INFO] '.$message.PHP_EOL;
    writeLog($config, $message);
    exit(0);
}

echo "[INFO] Fetched {$logCount} log(s) from device.".PHP_EOL;

$batches = array_chunk($logs, $config['batch_size']);
$batchCount = count($batches);
$totals = [
    'inserted' => 0,
    'duplicates' => 0,
    'failed' => 0,
];

foreach ($batches as $batchIndex => $batch) {
    $batchNumber = $batchIndex + 1;

    echo "[INFO] Sending batch {$batchNumber}/{$batchCount} (".count($batch).' logs).'.PHP_EOL;

    try {
        $result = sendToLaravel($batch, $batchNumber, $batchCount);
    } catch (RuntimeException $exception) {
        $message = 'Push failed: '.$exception->getMessage();
        echo '[ERROR] '.$message.PHP_EOL;
        writeLog($config, $message);
        exit(1);
    }

    if (! $result['success']) {
        $message = "Batch {$batchNumber}/{$batchCount} rejected (HTTP {$result['status']}): {$result['body']}";
        echo '[ERROR] '.$message.PHP_EOL;
        writeLog($config, $message);
        exit(1);
    }

    $response = json_decode($result['body'], true);
    $batchData = is_array($response) ? ($response['data'] ?? []) : [];

    foreach (array_keys($totals) as $key) {
        $totals[$key] += (int) ($batchData[$key] ?? 0);
    }
}

$lastSyncFile = $config['last_sync_file'];
$lastSyncDirectory = dirname($lastSyncFile);

if (! is_dir($lastSyncDirectory)) {
    mkdir($lastSyncDirectory, 0755, true);
}

file_put_contents($lastSyncFile, date('Y-m-d H:i:s'), LOCK_EX);

$summary = sprintf(
    'Sync complete — Batches: %d, Sent: %d, Inserted: %d, Duplicates: %d, Failed: %d',
    $batchCount,
    $logCount,
    $totals['inserted'],
    $totals['duplicates'],
    $totals['failed'],
);

echo '[OK] '.$summary.PHP_EOL;
writeLog($config, $summary);

exit(0);
