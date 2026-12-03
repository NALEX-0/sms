<?php
declare(strict_types=1);

function sendSms(string $number, string $message, string $sender): array
{
    $configPath = __DIR__ . '/.env';
    $config = is_readable($configPath) ? parse_ini_file($configPath, false, INI_SCANNER_RAW) : [];
    $token = $config['MODULUS_API_TOKEN'] ?? '';

    if (!is_string($token) || !preg_match('/^[!-~]+$/D', $token)) {
        return ['errors' => ['Ρυθμίστε το API token της Modulus στο αρχείο .env.']];
    }
    if (!function_exists('curl_init')) {
        return ['errors' => ['Η αποστολή απαιτεί την επέκταση cURL της PHP.']];
    }

    $payload = json_encode([
        'priority' => 3,
        'recipients' => [['msisdn' => substr($number, 1)]],
        'sms' => ['sender' => $sender, 'text' => $message],
        'dlr' => false,
        'externalTags' => [$sender],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $request = curl_init('https://messaging.modulus.gr/ott-api/message');
    curl_setopt_array($request, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);

    if ($response === false || $status >= 500) {
        return ['errors' => ['Η κατάσταση αποστολής είναι άγνωστη. Ελέγξτε τη Modulus πριν προσπαθήσετε ξανά.']];
    }
    if ($status >= 200 && $status < 300) {
        return ['status' => "Η Modulus αποδέχτηκε το αίτημα αποστολής για τον αριθμό {$number}."];
    }
    return ['errors' => ["Η Modulus απέρριψε το αίτημα αποστολής (HTTP {$status})."]];
}
