<?php

function sendToLaravel(array $logs)
{
    $config = require 'config.php';

    $payload = [
        'branch_id' => $config['branch_id'],
        'logs' => $logs
    ];

    $ch = curl_init();

    curl_setopt_array($ch, [
        CURLOPT_URL => $config['api_url'],
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer '.$config['api_token'],
        ],
    ]);

    $response = curl_exec($ch);

    curl_close($ch);

    return $response;
}