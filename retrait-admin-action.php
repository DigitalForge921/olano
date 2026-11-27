<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || ($_SESSION['olano_user']['profil'] ?? '') !== 'administrateur') {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$_SESSION['olano_admin_csrf'] ??= bin2hex(random_bytes(32));
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['olano_admin_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        throw new RuntimeException('Votre session a expiré. Rechargez la page et réessayez.');
    }
    $id = filter_var($_POST['withdrawal_id'] ?? null, FILTER_VALIDATE_INT);
    $action = (string)($_POST['action'] ?? '');
    $reference = trim((string)($_POST['reference_paiement'] ?? ''));
    $note = trim((string)($_POST['note_admin'] ?? ''));
    if (!$id || !in_array($action, ['payer', 'refuser'], true)) throw new RuntimeException('Cette action de retrait est invalide.');
    if (mb_strlen($reference) > 120 || mb_strlen($note) > 500) throw new RuntimeException('La référence ou la note est trop longue.');
    if ($action === 'payer' && $reference === '') throw new RuntimeException('Saisissez la référence du transfert effectué avant de confirmer le paiement.');
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id, statut FROM retraits WHERE id = :id FOR UPDATE');
    $lock->execute(['id' => $id]);
    $withdrawal = $lock->fetch();
    if (!$withdrawal || !in_array($withdrawal['statut'], ['demandee', 'en_cours'], true)) throw new RuntimeException('Cette demande a déjà été traitée ou n’existe plus.');
    if ($action === 'payer') {
        $update = $pdo->prepare("UPDATE retraits SET statut = 'payee', reference_paiement = :reference, note_admin = :note, date_traitement = NOW() WHERE id = :id AND statut IN ('demandee','en_cours')");
        $update->execute(['reference' => $reference, 'note' => $note ?: null, 'id' => $id]);
    } else {
        $update = $pdo->prepare("UPDATE retraits SET statut = 'refusee', note_admin = :note, date_traitement = NOW() WHERE id = :id AND statut IN ('demandee','en_cours')");
        $update->execute(['note' => $note ?: null, 'id' => $id]);
    }
    if ($update->rowCount() !== 1) throw new RuntimeException('Cette demande a déjà été traitée.');
    require_once __DIR__ . '/config/journal-admin.php';
    olanoJournalAdmin($pdo, $action === 'payer' ? 'retrait_paye' : 'retrait_refuse', 'retrait', (int)$id, $action === 'payer' ? ['reference' => $reference] : ['motif' => $note]);
    $pdo->commit();
    $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
    header('Location: administration.php?retrait=' . ($action === 'payer' ? 'paye' : 'refuse') . '#retraits');
    exit;
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Olano admin withdrawal action error: ' . $exception->getMessage());
    $_SESSION['olano_withdrawal_admin_error'] = $exception instanceof RuntimeException ? $exception->getMessage() : 'Le retrait n’a pas pu être mis à jour. Vérifiez que la migration 013_retraits.sql a été importée.';
    header('Location: administration.php?retrait=erreur#retraits');
    exit;
}
