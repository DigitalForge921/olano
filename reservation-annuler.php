<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || $_SESSION['olano_user']['profil'] !== 'locataire') {
    header('Location: connexion.php?mode=connexion');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    header('Location: espace-locataire.php?annulation=erreur#reservations');
    exit;
}
$reservationId = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT);
if (!$reservationId) {
    header('Location: espace-locataire.php?annulation=erreur#reservations');
    exit;
}
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $previous = $pdo->prepare('SELECT statut FROM reservations WHERE id = :reservation AND locataire_id = :tenant');
    $previous->execute(['reservation' => $reservationId, 'tenant' => (int)$_SESSION['olano_user']['id']]);
    $previousStatus = $previous->fetchColumn();
    $cancel = $pdo->prepare("UPDATE reservations SET statut = 'annulee' WHERE id = :reservation AND locataire_id = :tenant AND (statut = 'demandee' OR (statut = 'acceptee' AND date_debut > NOW()))");
        $cancel->execute(['reservation' => $reservationId, 'tenant' => (int)$_SESSION['olano_user']['id']]);
    if ($cancel->rowCount()) {
        try {
            require_once __DIR__ . '/config/journal-evenement.php';
            $activity = $pdo->prepare('SELECT l.titre, r.montant_estime, r.date_debut, r.date_fin FROM reservations r JOIN logements l ON l.id = r.logement_id WHERE r.id = :id');
            $activity->execute(['id' => $reservationId]);
            $activityData = $activity->fetch() ?: [];
            $activityData['statut_precedent'] = $previousStatus;
            $activityData['statut_nouveau'] = 'annulee';
            olanoJournalEvenement($pdo, (int)$_SESSION['olano_user']['id'], 'reservation_annulee', 'reservation', (int)$reservationId, $activityData);
        } catch (Throwable $journalException) { error_log('Olano reservation cancellation journal error: ' . $journalException->getMessage()); }
        try {
            $details = $pdo->prepare('SELECT l.proprietaire_id, l.titre FROM reservations r JOIN logements l ON l.id = r.logement_id WHERE r.id = :reservation');
            $details->execute(['reservation' => $reservationId]);
            $listing = $details->fetch();
            if ($listing) {
                require_once __DIR__ . '/config/notifications.php';
                $guestName = trim($_SESSION['olano_user']['prenom'] . ' ' . $_SESSION['olano_user']['nom']);
                olanoCreateNotification($pdo, (int)$listing['proprietaire_id'], $reservationId, 'reservation_annulee', 'Réservation annulée', $guestName . ' a annulé sa demande pour « ' . $listing['titre'] . ' ».', 'reservations-professionnel.php?id=' . $reservationId);
            }
        } catch (Throwable $notificationException) { error_log('Olano cancellation notification error: ' . $notificationException->getMessage()); }
    }
    header('Location: espace-locataire.php?annulation=' . ($cancel->rowCount() ? 'faite' : 'refusee') . '#reservations');
} catch (Throwable $exception) {
    error_log('Olano reservation cancellation error: ' . $exception->getMessage());
    header('Location: espace-locataire.php?annulation=erreur#reservations');
}
exit;
