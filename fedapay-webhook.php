<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/fedapay.php';
require_once __DIR__ . '/config/traiter-paiement-fedapay.php';

header('Content-Type: application/json; charset=utf-8');
$config = olanoFedapayConfig();
$body = (string)file_get_contents('php://input');
$signature = (string)($_SERVER['HTTP_X_FEDAPAY_SIGNATURE'] ?? '');
if (!olanoFedapayVerifyWebhook($body, $signature, $config['webhook_secret'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Signature invalide']);
    exit;
}
$event = json_decode($body, true);
$entity = $event['entity'] ?? null;
$providerId = (string)((is_array($entity) ? ($entity['id'] ?? null) : null) ?? $event['data']['id'] ?? $event['transaction']['id'] ?? $event['object_id'] ?? '');
if ($providerId === '' || !ctype_digit($providerId)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Transaction manquante']);
    exit;
}
try {
    // Treat the signed notification as a trigger only; amount and status come from the authenticated API.
    $transaction = olanoFedapayRequest('GET', 'transactions/' . rawurlencode($providerId));
    olanoFedapayReconcile(olanoDatabase(), $transaction);
    http_response_code(200);
    echo json_encode(['ok' => true]);
} catch (Throwable $exception) {
    error_log('Olano FedaPay webhook error: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false]);
}
