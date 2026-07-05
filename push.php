<?php

/**
 * Push one batch of biometric logs to the Laravel API.
 *
 * Implements exponential backoff on transient failures.
 *
 * @param  array<int, mixed>  $logs
 * @return array{success: bool, status: int, body: string}
 *
 * @throws RuntimeException If all retry attempts fail.
 */
function sendToLaravel(array $logs, ?int $batchNumber = null, ?int $batchCount = null): array
{
    $config = require __DIR__.'/config.php';
    $batchLabel = $batchNumber !== null && $batchCount !== null
        ? "Batch {$batchNumber}/{$batchCount}"
        : 'Batch';

    $payload = [
        'branch_id' => $config['branch_id'],
        'source' => 'zkteco-agent',
        'logs' => $logs,
    ];

    $maxRetries = $config['max_retries'] ?? 3;
    $lastError = '';

    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => $config['api_url'],
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer '.$config['api_token'],
            ],
            CURLOPT_SSL_VERIFYPEER => $config['verify_ssl'] ?? false,
            CURLOPT_SSL_VERIFYHOST => ($config['verify_ssl'] ?? false) ? 2 : 0,
        ]);

        $body = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);

        curl_close($curl);

        if ($curlError !== '') {
            $lastError = "cURL error: {$curlError}";
            writeLog($config, "{$batchLabel} attempt {$attempt}/{$maxRetries} failed — {$lastError}");

            if ($attempt < $maxRetries) {
                sleep((int) pow(2, $attempt - 1));

                continue;
            }

            break;
        }

        $responseBody = (string) $body;

        if ($httpCode >= 200 && $httpCode < 300) {
            writeLog($config, "{$batchLabel} succeeded (HTTP {$httpCode}) — ".count($logs).' logs sent.');

            return [
                'success' => true,
                'status' => $httpCode,
                'body' => $responseBody,
            ];
        }

        if ($httpCode >= 400 && $httpCode < 500) {
            writeLog($config, "{$batchLabel} rejected (HTTP {$httpCode}) — {$responseBody}");

            return [
                'success' => false,
                'status' => $httpCode,
                'body' => $responseBody,
            ];
        }

        $lastError = "HTTP {$httpCode}";
        writeLog($config, "{$batchLabel} attempt {$attempt}/{$maxRetries} — server error (HTTP {$httpCode}).");

        if ($attempt < $maxRetries) {
            sleep((int) pow(2, $attempt - 1));
        }
    }

    throw new RuntimeException(
        "{$batchLabel} failed after {$maxRetries} attempts. Last error: {$lastError}"
    );
}

/**
 * Append a timestamped entry to the log file.
 *
 * @param  array<string, mixed>  $config
 */
function writeLog(array $config, string $message): void
{
    $logFile = $config['log_file'] ?? null;

    if ($logFile === null) {
        return;
    }

    $directory = dirname($logFile);
    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(
        $logFile,
        "[{$timestamp}] {$message}".PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}
