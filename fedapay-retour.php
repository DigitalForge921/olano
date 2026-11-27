<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/fedapay.php';
require_once __DIR__ . '/config/traiter-paiement-fedapay.php';

$reference = (string)($_GET['reference'] ?? '');
$providerId = (string)($_GET['id'] ?? '');
$target = 'index.php';
$result = 'pending';
try {
    if ($reference === '' || $providerId === '' || strlen($reference) > 40 || !ctype_digit($providerId)) throw new RuntimeException('Retour de paiement incomplet.');
    $pdo = olanoDatabase();
    $lookup = $pdo->prepare('SELECT id, utilisateur_id, reservation_id, abonnement_id, visite_id, reference_fournisseur FROM paiements WHERE reference = :reference AND fournisseur = \'fedapay\' LIMIT 1');
    $lookup->execute(['reference' => $reference]);
    $payment = $lookup->fetch();
    if (!$payment || (string)$payment['reference_fournisseur'] !== $providerId) throw new RuntimeException('Cette transaction ne correspond pas à une commande Olano.');
    $transaction = olanoFedapayRequest('GET', 'transactions/' . rawurlencode($providerId));
    $status = olanoFedapayReconcile($pdo, $transaction);
    $result = $status === 'paye' ? 'success' : ($status === 'echec' ? 'failed' : ($status === 'annule' ? 'cancelled' : 'pending'));
    if (!empty($payment['reservation_id'])) $target = 'reservation';
    elseif (!empty($payment['visite_id'])) { $target = 'visite'; $targetId = (int)$payment['visite_id']; }
    elseif (!empty($payment['abonnement_id'])) $target = 'abonnement';
    if (empty($targetId)) $targetId = (int)($payment['reservation_id'] ?: $payment['abonnement_id']);
} catch (Throwable $exception) {
    error_log('Olano FedaPay return error: ' . $exception->getMessage());
    $targetId = 0;
}
if (!empty($targetId)) {
    if ($target === 'abonnement' && $result === 'success') {
        header('Location: formules.php?paiement=confirme', true, 303);
        exit;
    }
    $location = 'checkout.php?type=' . rawurlencode($target) . '&id=' . (int)$targetId . '&result=' . rawurlencode($result);
    header('Location: ' . $location, true, 303);
    exit;
}
header('Location: checkout.php?result=' . rawurlencode($result), true, 303);
exit;
