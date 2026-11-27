<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';

if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'], ['proprietaire', 'agent'], true)) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard-proprietaire.php#retraits');
    exit;
}

$_SESSION['olano_csrf'] ??= bin2hex(random_bytes(32));
$userId = (int)$_SESSION['olano_user']['id'];
$message = '';
try {
    if (!hash_equals($_SESSION['olano_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        throw new RuntimeException('Votre session a expiré. Rechargez la page et réessayez.');
    }
    $amountRaw = (string)($_POST['montant'] ?? '');
    if (!preg_match('/^[0-9]{1,10}$/', $amountRaw) || (int)$amountRaw < 1) {
        throw new RuntimeException('Saisissez un montant entier positif en FCFA.');
    }
    $phone = trim((string)($_POST['telephone_destination'] ?? ''));
    $operator = trim((string)($_POST['operateur'] ?? ''));
    if (mb_strlen($phone) < 8 || mb_strlen($phone) > 30 || !preg_match('/^[0-9+().\s-]+$/', $phone)) {
        throw new RuntimeException('Saisissez un numéro de paiement mobile valide.');
    }
    if (!in_array($operator, ['MTN Mobile Money', 'Moov Money', 'Celtiis Cash', 'Autre'], true)) {
        throw new RuntimeException('Choisissez un opérateur de paiement valide.');
    }

    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $pdo->beginTransaction();
    // Verrouille le compte pour sérialiser les demandes et empêcher un double retrait concurrent.
    $lock = $pdo->prepare('SELECT id FROM utilisateurs WHERE id = :id FOR UPDATE');
    $lock->execute(['id' => $userId]);
    if (!$lock->fetchColumn()) throw new RuntimeException('Compte introuvable.');
    $balanceQuery = $pdo->prepare("SELECT COALESCE(SUM(p.montant_net_proprietaire), 0) FROM paiements p JOIN reservations r ON r.id = p.reservation_id JOIN logements l ON l.id = r.logement_id WHERE l.proprietaire_id = :user AND p.statut = 'paye'");
    $balanceQuery->execute(['user' => $userId]);
    $earned = (float)$balanceQuery->fetchColumn();
    $heldQuery = $pdo->prepare("SELECT COALESCE(SUM(montant), 0) FROM retraits WHERE utilisateur_id = :user AND statut IN ('demandee', 'en_cours', 'payee')");
    $heldQuery->execute(['user' => $userId]);
    $available = max(0, $earned - (float)$heldQuery->fetchColumn());
    $amount = (int)$amountRaw;
    if ($amount > $available) throw new RuntimeException('Le montant demandé dépasse votre solde disponible de ' . number_format($available, 0, ',', ' ') . ' FCFA.');
    $insert = $pdo->prepare("INSERT INTO retraits (utilisateur_id, montant, telephone_destination, operateur) VALUES (:user, :amount, :phone, :operator)");
    $insert->execute(['user' => $userId, 'amount' => $amount, 'phone' => $phone, 'operator' => $operator]);
    $pdo->commit();
    $_SESSION['olano_csrf'] = bin2hex(random_bytes(32));
    header('Location: dashboard-proprietaire.php?retrait=demande#retraits');
    exit;
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Olano withdrawal request error: ' . $exception->getMessage());
    $message = $exception instanceof RuntimeException ? $exception->getMessage() : 'La demande de retrait n’a pas pu être enregistrée. Importez la migration 013_retraits.sql puis réessayez.';
}
$_SESSION['olano_withdrawal_error'] = $message;
header('Location: dashboard-proprietaire.php?retrait=erreur#retraits');
exit;
