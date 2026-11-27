<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || ($_SESSION['olano_user']['profil'] ?? '') !== 'administrateur') {
    header('Location: connexion.php?mode=connexion');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_admin_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    header('Location: administration.php?abonnement=erreur');
    exit;
}
$requestId = filter_var($_POST['subscription_id'] ?? null, FILTER_VALIDATE_INT);
if (!$requestId) {
    header('Location: administration.php?abonnement=erreur');
    exit;
}

$pdo = null;
try {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/config/synchroniser-abonnement.php';
    $pdo = olanoDatabase();
    $pdo->beginTransaction();
    $lookup = $pdo->prepare("SELECT id, utilisateur_id, formule, periode, statut FROM abonnements WHERE id = :id FOR UPDATE");
    $lookup->execute(['id' => $requestId]);
    $request = $lookup->fetch();
    if (!$request || $request['statut'] !== 'en_attente_paiement' || !in_array($request['formule'], ['standard', 'premium'], true)) {
        throw new RuntimeException('Cette demande a déjà été traitée ou n’existe plus.');
    }
    $months = ['mensuel' => 1, 'trimestriel' => 3, 'annuel' => 12][$request['periode']] ?? 0;
    if (!$months) throw new RuntimeException('La période de cette demande est invalide.');
    $startDate = new DateTimeImmutable('today');
    $targetMonth = $startDate->modify('first day of this month')->modify('+' . $months . ' months');
    $billingDay = min((int)$startDate->format('d'), (int)$targetMonth->format('t'));
    $endDate = $targetMonth->setDate((int)$targetMonth->format('Y'), (int)$targetMonth->format('m'), $billingDay);
    $closeCurrent = $pdo->prepare("UPDATE abonnements SET statut = 'expire', date_fin = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE utilisateur_id = :user AND statut = 'actif'");
    $closeCurrent->execute(['user' => (int)$request['utilisateur_id']]);
    $activate = $pdo->prepare("UPDATE abonnements SET statut = 'actif', date_debut = :start, date_fin = :end WHERE id = :id AND statut = 'en_attente_paiement'");
    $activate->execute(['start' => $startDate->format('Y-m-d'), 'end' => $endDate->format('Y-m-d'), 'id' => $requestId]);
    if ($activate->rowCount() !== 1) throw new RuntimeException('La demande n’a pas pu être activée.');
    $cancelPending = $pdo->prepare("UPDATE abonnements SET statut = 'annule' WHERE utilisateur_id = :user AND statut = 'en_attente_paiement' AND id <> :id");
    $cancelPending->execute(['user' => (int)$request['utilisateur_id'], 'id' => $requestId]);
    olanoSynchroniserAbonnement($pdo, (int)$request['utilisateur_id']);
    require_once __DIR__ . '/config/journal-admin.php';
    olanoJournalAdmin($pdo, 'abonnement_active', 'abonnement', (int)$requestId, ['utilisateur_id' => (int)$request['utilisateur_id'], 'formule' => $request['formule'], 'periode' => $request['periode']]);
    $pdo->commit();

    try {
        require_once __DIR__ . '/config/notifications.php';
        $planName = $request['formule'] === 'premium' ? 'Premium' : 'Standard';
        olanoCreateNotification($pdo, (int)$request['utilisateur_id'], null, 'abonnement_active', 'Formule activée', 'Votre formule ' . $planName . ' est active jusqu’au ' . $endDate->format('d/m/Y') . '.', 'formules.php');
    } catch (Throwable $notificationException) {
        error_log('Olano subscription activation notification error: ' . $notificationException->getMessage());
    }
    $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
    header('Location: administration.php?abonnement=active');
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Olano admin subscription activation error: ' . $exception->getMessage());
    header('Location: administration.php?abonnement=erreur');
}
exit;
