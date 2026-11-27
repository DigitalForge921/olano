<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || ($_SESSION['olano_user']['profil'] ?? '') !== 'administrateur') {
    header('Location: connexion.php?mode=connexion');
    exit;
}

$redirect = 'administration.php?page=paiements#paiements';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_admin_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    $_SESSION['olano_payment_sync_error'] = 'Session expirée. Rechargez la page puis réessayez.';
    header('Location: ' . $redirect, true, 303);
    exit;
}

try {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/config/fedapay.php';
    require_once __DIR__ . '/config/traiter-paiement-fedapay.php';
    require_once __DIR__ . '/config/journal-admin.php';
    $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$paymentId) throw new RuntimeException('Paiement invalide.');
    if (!olanoFedapayDisponible()) throw new RuntimeException('La connexion API FedaPay n’est pas configurée sur le serveur.');
    $pdo = olanoDatabase();
    $find = $pdo->prepare('SELECT id, reference, reference_fournisseur, fournisseur, statut FROM paiements WHERE id = :id LIMIT 1');
    $find->execute(['id' => $paymentId]);
    $payment = $find->fetch();
    if (!$payment || $payment['fournisseur'] !== 'fedapay' || !ctype_digit((string)$payment['reference_fournisseur'])) {
        throw new RuntimeException('Aucune transaction FedaPay valide n’est associée à ce paiement.');
    }
    $transaction = olanoFedapayRequest('GET', 'transactions/' . rawurlencode((string)$payment['reference_fournisseur']));
    $status = olanoFedapayReconcile($pdo, $transaction);
    $pdo->beginTransaction();
    try {
        olanoJournalAdmin($pdo, 'paiement_fedapay_synchronise', 'paiement', (int)$payment['id'], ['reference' => $payment['reference'], 'ancien_statut' => $payment['statut'], 'nouveau_statut' => $status]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
    $_SESSION['olano_payment_sync_result'] = $status;
} catch (Throwable $exception) {
    error_log('Olano admin payment synchronization error: ' . $exception->getMessage());
    $_SESSION['olano_payment_sync_error'] = $exception instanceof RuntimeException ? $exception->getMessage() : 'Le statut du paiement n’a pas pu être actualisé.';
}
$_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
header('Location: ' . $redirect, true, 303);
exit;
