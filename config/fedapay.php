<?php
declare(strict_types=1);

/** Configuration and small REST client for FedaPay. Never expose the secret key to the browser. */
function olanoFedapayConfig(): array
{
    $mode = strtolower((string)(getenv('FEDAPAY_MODE') ?: 'sandbox'));
    if (!in_array($mode, ['sandbox', 'live'], true)) $mode = 'sandbox';
    return [
        'mode' => $mode,
        'secret_key' => trim((string)(getenv('FEDAPAY_SECRET_KEY') ?: '')),
        'webhook_secret' => trim((string)(getenv('FEDAPAY_WEBHOOK_SECRET') ?: '')),
        'api_base' => $mode === 'live' ? 'https://api.fedapay.com/v1' : 'https://sandbox-api.fedapay.com/v1',
    ];
}

function olanoFedapayDisponible(): bool
{
    $config = olanoFedapayConfig();
    return $config['secret_key'] !== '' && function_exists('curl_init');
}

function olanoFedapayRequest(string $method, string $path, ?array $payload = null): array
{
    $config = olanoFedapayConfig();
    if ($config['secret_key'] === '') throw new RuntimeException('La clé secrète FedaPay n’est pas configurée sur le serveur.');
    if (!function_exists('curl_init')) throw new RuntimeException('L’extension cURL de PHP doit être activée pour utiliser FedaPay.');
    $curl = curl_init($config['api_base'] . '/' . ltrim($path, '/'));
    $headers = ['Authorization: Bearer ' . $config['secret_key'], 'Content-Type: application/json', 'Accept: application/json'];
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if ($payload !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($body === false) throw new RuntimeException('Connexion à FedaPay impossible : ' . $error);
    $decoded = json_decode((string)$body, true);
    if ($status < 200 || $status >= 300 || !is_array($decoded)) {
        error_log('FedaPay API error (' . $status . '): ' . substr((string)$body, 0, 1000));
        $message = is_array($decoded) ? ($decoded['message'] ?? $decoded['error'] ?? null) : null;
        throw new RuntimeException(is_string($message) ? 'FedaPay a refusé la demande : ' . $message : 'FedaPay n’a pas pu traiter le paiement (HTTP ' . $status . ').');
    }
    return $decoded;
}

function olanoFedapayRecord(array $response): array
{
    foreach (['v1/transactions', 'v1/transaction', 'transaction', 'data'] as $key) {
        if (isset($response[$key]) && is_array($response[$key])) {
            $candidate = $response[$key];
            if (isset($candidate['data']) && is_array($candidate['data'])) $candidate = $candidate['data'];
            return $candidate;
        }
    }
    return $response;
}

function olanoFedapayCallbackUrl(string $reference): string
{
    $configured = trim((string)(getenv('OLANO_BASE_URL') ?: ''));
    if ($configured !== '') return rtrim($configured, '/') . '/fedapay-retour.php?reference=' . rawurlencode($reference);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
    $directory = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/olano')));
    $directory = $directory === '/' || $directory === '.' ? '' : '/' . trim($directory, '/');
    return $scheme . '://' . $host . $directory . '/fedapay-retour.php?reference=' . rawurlencode($reference);
}

/** Verify FedaPay's documented t=...,s=... HMAC-SHA256 signature format. */
function olanoFedapayVerifyWebhook(string $body, string $header, string $secret, int $tolerance = 300): bool
{
    if ($secret === '' || $header === '') return false;
    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $header) as $part) {
        $pair = explode('=', trim($part), 2);
        if (count($pair) !== 2) continue;
        if ($pair[0] === 't' && ctype_digit($pair[1])) $timestamp = (int)$pair[1];
        if ($pair[0] === 's') $signatures[] = $pair[1];
    }
    if (!$timestamp || !$signatures || abs(time() - $timestamp) > $tolerance) return false;
    $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    foreach ($signatures as $signature) if (hash_equals($expected, $signature)) return true;
    return false;
}
