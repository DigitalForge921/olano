<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'] ?? '', ['proprietaire', 'agent'], true)) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    header('Location: reservations-professionnel.php?visite=erreur#visites');
    exit;
}
$visitId = filter_var($_POST['visit_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action = (string)($_POST['action'] ?? '');
if (!$visitId || !in_array($action, ['accepter', 'refuser'], true)) {
    header('Location: reservations-professionnel.php?visite=erreur#visites');
    exit;
}
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $appointment = null;
    if ($action === 'accepter') {
        $raw = (string)($_POST['rendez_vous'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $raw)) throw new RuntimeException('Choisissez une date et une heure de rendez-vous.');
        $appointment = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $raw);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (!$appointment || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $appointment->format('Y-m-d\\TH:i') !== $raw || $appointment <= new DateTimeImmutable()) throw new RuntimeException('Le rendez-vous doit être valide et situé dans le futur.');
    }
    $pdo->beginTransaction();
    $find = $pdo->prepare("SELECT d.id, d.locataire_id, d.disponibilite_souhaitee, l.proprietaire_id, l.titre FROM demandes_visite d JOIN logements l ON l.id = d.logement_id WHERE d.id = :id AND l.proprietaire_id = :owner FOR UPDATE");
    $find->execute(['id' => $visitId, 'owner' => (int)$_SESSION['olano_user']['id']]);
    $visit = $find->fetch();
    if (!$visit) throw new RuntimeException('Cette demande de visite est introuvable.');
    if ($action === 'accepter') {
        $update = $pdo->prepare("UPDATE demandes_visite SET statut = 'acceptee', rendez_vous = :appointment WHERE id = :id AND statut = 'demandee'");
        $update->execute(['appointment' => $appointment->format('Y-m-d H:i:s'), 'id' => $visitId]);
    } else {
        $update = $pdo->prepare("UPDATE demandes_visite SET statut = 'refusee' WHERE id = :id AND statut = 'demandee'");
        $update->execute(['id' => $visitId]);
    }
    if ($update->rowCount() !== 1) throw new RuntimeException('Cette demande a déjà été traitée.');
    try {
        require_once __DIR__ . '/config/journal-evenement.php';
        olanoJournalEvenement($pdo, (int)$_SESSION['olano_user']['id'], 'visite_' . $action, 'visite', (int)$visitId, ['logement' => $visit['titre'], 'rendez_vous' => $appointment?->format('Y-m-d H:i:s'), 'statut_precedent' => 'demandee', 'statut_nouveau' => $action === 'accepter' ? 'acceptee' : 'refusee']);
    } catch (Throwable $journalException) { error_log('Olano visit decision journal error: ' . $journalException->getMessage()); }
    try {
        require_once __DIR__ . '/config/notifications.php';
        $accepted = $action === 'accepter';
        $message = $accepted
            ? 'Votre visite de « ' . $visit['titre'] . ' » est acceptée pour le ' . $appointment->format('d/m/Y à H:i') . '. Réglez les frais de 2 000 FCFA pour confirmer le rendez-vous.'
            : 'Votre demande de visite pour « ' . $visit['titre'] . ' » n’a pas été retenue.';
        olanoCreateNotification($pdo, (int)$visit['locataire_id'], null, 'visite_' . ($accepted ? 'acceptee' : 'refusee'), $accepted ? 'Visite acceptée · paiement requis' : 'Demande de visite refusée', $message, 'espace-locataire.php#visites', (int)$visitId);
    } catch (Throwable $notificationException) { error_log('Olano visit decision notification error: ' . $notificationException->getMessage()); }
    $pdo->commit();
    $_SESSION['olano_csrf'] = bin2hex(random_bytes(32));
    header('Location: reservations-professionnel.php?visite=' . ($action === 'accepter' ? 'acceptee' : 'refusee') . '#visites');
    exit;
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Olano visit decision error: ' . $exception->getMessage());
    $_SESSION['olano_visit_error'] = $exception instanceof RuntimeException ? $exception->getMessage() : 'La réponse à la demande n’a pas pu être enregistrée. Vérifiez la migration 014_visites_logements.sql.';
    header('Location: reservations-professionnel.php?visite=erreur#visites');
    exit;
}
