<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || $_SESSION['olano_user']['profil'] !== 'locataire') {
    header('Location: connexion.php?mode=connexion');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    header('Location: espace-locataire.php?avis=erreur#avis');
    exit;
}
$reservationId = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT);
$rating = filter_var($_POST['note'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
$comment = trim((string)($_POST['commentaire'] ?? ''));
if (!$reservationId || !$rating || mb_strlen($comment) < 5 || mb_strlen($comment) > 1000) {
    header('Location: espace-locataire.php?avis=erreur#avis');
    exit;
}
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $insert = $pdo->prepare("INSERT INTO avis (reservation_id, logement_id, locataire_id, note, commentaire) SELECT r.id, r.logement_id, r.locataire_id, :note, :commentaire FROM reservations r WHERE r.id = :reservation AND r.locataire_id = :tenant AND r.statut IN ('acceptee','terminee') AND r.date_fin <= NOW() AND NOT EXISTS (SELECT 1 FROM avis a WHERE a.reservation_id = r.id)");
        $insert->execute(['note'=>$rating, 'commentaire'=>$comment, 'reservation'=>$reservationId, 'tenant'=>(int)$_SESSION['olano_user']['id']]);
    if ($insert->rowCount()) {
        try {
            $details = $pdo->prepare('SELECT l.proprietaire_id, l.titre FROM reservations r JOIN logements l ON l.id = r.logement_id WHERE r.id = :reservation');
            $details->execute(['reservation' => $reservationId]);
            $listing = $details->fetch();
            if ($listing) {
                require_once __DIR__ . '/config/notifications.php';
                olanoCreateNotification($pdo, (int)$listing['proprietaire_id'], $reservationId, 'avis_publie', 'Nouvel avis reçu', 'Un client a laissé une note de ' . $rating . '/5 pour « ' . $listing['titre'] . ' ».', 'dashboard-proprietaire.php#avis');
            }
        } catch (Throwable $notificationException) { error_log('Olano review notification error: ' . $notificationException->getMessage()); }
    }
    header('Location: espace-locataire.php?avis=' . ($insert->rowCount() ? 'envoye' : 'erreur') . '#avis');
} catch (Throwable $exception) {
    error_log('Olano review submission error: ' . $exception->getMessage());
    header('Location: espace-locataire.php?avis=erreur#avis');
}
exit;
