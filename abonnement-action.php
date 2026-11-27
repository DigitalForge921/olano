<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'] ?? '', ['proprietaire', 'agent'], true)) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$_SESSION['olano_csrf'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)$_SESSION['olano_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
    header('Location: formules.php?erreur=session');
    exit;
}
require_once __DIR__ . '/config/lire-formules.php';
$formules = olanoLireFormules();
$formule = (string)($_POST['formule'] ?? '');
$periode = (string)($_POST['periode'] ?? 'mensuel');
$periods = ['mensuel'=>1, 'trimestriel'=>3, 'annuel'=>12];
if (!isset($formules[$formule], $periods[$periode])) {
    header('Location: formules.php?erreur=choix');
    exit;
}
$months = $periods[$periode];
$amount = (float)$formules[$formule]['monthly'] * $months;
$userId = (int)$_SESSION['olano_user']['id'];
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $pdo->beginTransaction();
    $cancelPending = $pdo->prepare("UPDATE abonnements SET statut = 'annule' WHERE utilisateur_id = :user AND statut = 'en_attente_paiement'");
    $cancelPending->execute(['user'=>$userId]);
    if ($formule === 'gratuit') {
        $expire = $pdo->prepare("UPDATE abonnements SET statut = 'expire', date_fin = CURDATE() WHERE utilisateur_id = :user AND statut = 'actif'");
        $expire->execute(['user'=>$userId]);
        $insert = $pdo->prepare("INSERT INTO abonnements (utilisateur_id, formule, periode, montant, statut, date_debut) VALUES (:user, 'gratuit', 'mensuel', 0, 'actif', CURDATE())");
        $insert->execute(['user'=>$userId]);
        $pdo->commit();
        header('Location: formules.php?choix=gratuit');
        exit;
    }
    $insert = $pdo->prepare("INSERT INTO abonnements (utilisateur_id, formule, periode, montant, statut) VALUES (:user, :plan, :period, :amount, 'en_attente_paiement')");
    $insert->execute(['user'=>$userId, 'plan'=>$formule, 'period'=>$periode, 'amount'=>$amount]);
    $subscriptionId = (int)$pdo->lastInsertId();
    $pdo->commit();
    header('Location: checkout.php?type=abonnement&id=' . $subscriptionId);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Olano subscription request error: ' . $exception->getMessage());
    header('Location: formules.php?erreur=base');
}
exit;
