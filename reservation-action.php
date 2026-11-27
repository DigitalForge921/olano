<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'], ['proprietaire', 'agent'], true)) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    header('Location: ' . (($_POST['return_to'] ?? '') === 'reservations' ? 'reservations-professionnel.php' : 'dashboard-proprietaire.php') . '?demande=erreur');
    exit;
}
$requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
$action = (string)($_POST['action'] ?? '');
if (!$requestId || !in_array($action, ['accepter', 'refuser'], true)) {
    header('Location: ' . (($_POST['return_to'] ?? '') === 'reservations' ? 'reservations-professionnel.php' : 'dashboard-proprietaire.php') . '?demande=erreur');
    exit;
}
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $newStatus = $action === 'accepter' ? 'acceptee' : 'refusee';
    $statement = $pdo->prepare("UPDATE reservations r JOIN logements l ON l.id = r.logement_id SET r.statut = :status WHERE r.id = :request_id AND l.proprietaire_id = :owner_id AND r.statut = 'demandee'");
    $statement->execute(['status' => $newStatus, 'request_id' => $requestId, 'owner_id' => (int)$_SESSION['olano_user']['id']]);
    if ($statement->rowCount()) {
        try {
            require_once __DIR__ . '/config/journal-evenement.php';
            $activity = $pdo->prepare('SELECT l.titre, r.montant_estime, r.date_debut, r.date_fin FROM reservations r JOIN logements l ON l.id = r.logement_id WHERE r.id = :id');
            $activity->execute(['id' => $requestId]);
            $activityData = $activity->fetch() ?: [];
            $activityData['statut_precedent'] = 'demandee';
            $activityData['statut_nouveau'] = $newStatus;
            olanoJournalEvenement($pdo, (int)$_SESSION['olano_user']['id'], 'reservation_' . $newStatus, 'reservation', (int)$requestId, $activityData);
        } catch (Throwable $journalException) { error_log('Olano reservation response journal error: ' . $journalException->getMessage()); }
        try {
            $details = $pdo->prepare('SELECT r.locataire_id, l.titre FROM reservations r JOIN logements l ON l.id = r.logement_id WHERE r.id = :id');
            $details->execute(['id' => $requestId]);
            $reservation = $details->fetch();
            if ($reservation) {
                require_once __DIR__ . '/config/notifications.php';
                $accepted = $newStatus === 'acceptee';
                olanoCreateNotification($pdo, (int)$reservation['locataire_id'], $requestId, 'reservation_' . $newStatus, $accepted ? 'Réservation acceptée' : 'Réservation refusée', 'Votre demande pour « ' . $reservation['titre'] . ' » a été ' . ($accepted ? 'acceptée' : 'refusée') . '.', 'espace-locataire.php#reservations');
            }
        } catch (Throwable $notificationException) { error_log('Olano reservation response notification error: ' . $notificationException->getMessage()); }
    }
    $destination = ($_POST['return_to'] ?? '') === 'reservations' ? 'reservations-professionnel.php' : 'dashboard-proprietaire.php';
    header('Location: ' . $destination . '?demande=' . ($statement->rowCount() ? $newStatus : 'erreur'));
} catch (Throwable $exception) {
    error_log('Olano reservation update error: ' . $exception->getMessage());
    $destination = ($_POST['return_to'] ?? '') === 'reservations' ? 'reservations-professionnel.php' : 'dashboard-proprietaire.php';
    header('Location: ' . $destination . '?demande=erreur');
}
exit;
