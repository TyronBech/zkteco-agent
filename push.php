<?php

/**
 * Push biometric logs to the Laravel API with retry and error handling.
 *
 * Implements exponential backoff (1s → 2s → 4s) on transient failures.
 * Logs request/response details to the configured log file.
 *
 * @param array<int, mixed> $logs
 * @return array{success: bool, status: int, body: string}
 *
 * @throws RuntimeException If all retry attempts fail.
 */
function sendToLaravel(array $logs): array
{
    $config = require __DIR__ . '/config.php';

    $payload = [
        'branch_id' => $config['branch_id'],
        'source' => 'zkteco-agent',
        'logs' => $logs,
    ];

    $maxRetries = $config['max_retries'] ?? 3;
    $lastError = '';
    $lastStatus = 0;
    $lastBody = '';

    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $config['api_url'],
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer ' . $config['api_token'],
            ],
            CURLOPT_SSL_VERIFYPEER => $config['verify_ssl'] ?? false,
            CURLOPT_SSL_VERIFYHOST => ($config['verify_ssl'] ?? false) ? 2 : 0,
        ]);

        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($curlError !== '') {
            $lastError = "cURL error: {$curlError}";
            writeLog($config, "Attempt {$attempt}/{$maxRetries} failed — {$lastError}");

            if ($attempt < $maxRetries) {
                $delay = (int) pow(2, $attempt - 1);
                sleep($delay);

                continue;
            }

            break;
        }

        $lastStatus = $httpCode;
        $lastBody = (string) $body;

        if ($httpCode >= 200 && $httpCode < 300) {
            writeLog($config, "Push succeeded (HTTP {$httpCode}) — " . count($logs) . ' logs sent.');

            return [
                'success' => true,
                'status' => $httpCode,
                'body' => $lastBody,
            ];
        }

        // Client errors (4xx) are not retryable — the request is invalid.
        if ($httpCode >= 400 && $httpCode < 500) {
            $lastError = "HTTP {$httpCode}: {$lastBody}";
            writeLog($config, "Push rejected (HTTP {$httpCode}) — {$lastBody}");

            return [
                'success' => false,
                'status' => $httpCode,
                'body' => $lastBody,
            ];
        }

        // Server errors (5xx) are retryable.
        $lastError = "HTTP {$httpCode}";
        writeLog($config, "Attempt {$attempt}/{$maxRetries} — server error (HTTP {$httpCode}).");

        if ($attempt < $maxRetries) {
            $delay = (int) pow(2, $attempt - 1);
            sleep($delay);
        }
    }

    throw new RuntimeException(
        "All {$maxRetries} push attempts failed. Last error: {$lastError}"
    );
}

/**
 * Append a timestamped entry to the log file.
 *
 * @param array<string, mixed> $config
 */
function writeLog(array $config, string $message): void
{
    $logFile = $config['log_file'] ?? null;

    if ($logFile === null) {
        return;
    }

    $dir = dirname($logFile);
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(
        $logFile,
        "[{$timestamp}] {$message}" . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}