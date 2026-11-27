<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
require_once __DIR__ . '/config/database.php';
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$message = '';
$isSuccess = ($_GET['etat'] ?? '') === 'envoyee';
$resumePendingReservation = ($_GET['reprendre'] ?? '') === '1' && !empty($_SESSION['olano_pending_reservation']);
if ($resumePendingReservation && !empty($_SESSION['olano_user'])) {
    $_POST = $_SESSION['olano_pending_reservation'];
    unset($_SESSION['olano_pending_reservation']);
    $_SERVER['REQUEST_METHOD'] = 'POST';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $listingId = (string)($_POST['listing_id'] ?? '');
    if (empty($_SESSION['olano_user'])) {
        $_SESSION['olano_pending_reservation'] = [
            'listing_id' => $listingId,
            'arrival' => (string)($_POST['arrival'] ?? ''),
            'departure' => (string)($_POST['departure'] ?? ''),
            'guests' => (string)($_POST['guests'] ?? '1'),
            'message' => (string)($_POST['message'] ?? ''),
            'csrf_token' => (string)($_POST['csrf_token'] ?? ''),
        ];
        header('Location: connexion.php?mode=inscription&profil=locataire&next=' . rawurlencode('reservation.php?reprendre=1'));
        exit;
    }
    if ($_SESSION['olano_user']['profil'] !== 'locataire') {
        $message = 'Connectez-vous avec un compte locataire pour envoyer une demande de réservation.';
    } elseif (!hash_equals((string)($_SESSION['olano_reservation_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
        $message = 'Votre session a expiré. Rechargez la fiche du logement puis réessayez.';
    } elseif (!preg_match('/^db-([1-9][0-9]*)$/', $listingId, $matches)) {
        $message = 'Les demandes en ligne concernent uniquement les annonces publiées dans Olano.';
    } else {
        $dbId = (int)$matches[1];
        $startRaw = (string)($_POST['arrival'] ?? '');
        $endRaw = (string)($_POST['departure'] ?? '');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $startRaw);
        $startErrors = DateTimeImmutable::getLastErrors();
        $end = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $endRaw);
        $endErrors = DateTimeImmutable::getLastErrors();
        $invalidDate = ($startErrors && ($startErrors['warning_count'] || $startErrors['error_count'])) || ($endErrors && ($endErrors['warning_count'] || $endErrors['error_count'])) || !$start || !$end || $start->format('Y-m-d\\TH:i') !== $startRaw || $end->format('Y-m-d\\TH:i') !== $endRaw;
        $now = new DateTimeImmutable();
        $currentMinute = $now->setTime((int)$now->format('H'), (int)$now->format('i'), 0);
        $guests = filter_var($_POST['guests'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
        $requestMessage = trim((string)($_POST['message'] ?? ''));
        if ($invalidDate) {
            $message = 'Les dates saisies ne sont pas valides. Vérifiez l’arrivée et le départ.';
        } elseif ($start < $currentMinute) {
            $message = 'L’arrivée doit être fixée à partir de la minute actuelle. Choisissez un horaire futur.';
        } elseif ($end <= $start) {
            $message = 'Le départ doit être après la date et l’heure d’arrivée.';
        } elseif (($end->getTimestamp() - $start->getTimestamp()) > 315360000) {
            $message = 'La durée du séjour ne peut pas dépasser dix ans.';
        } elseif (!$guests) {
            $message = 'Choisissez un nombre de voyageurs valide.';
        } elseif (mb_strlen($requestMessage) > 1000) {
            $message = 'Le message à l’hôte ne peut pas dépasser 1 000 caractères.';
        } else {
            try {
                $pdo = olanoDatabase();
                $pdo->beginTransaction();
                $listingQuery = $pdo->prepare("SELECT l.id, l.proprietaire_id, l.titre, l.prix, l.unite_prix, l.voyageurs FROM logements l JOIN utilisateurs h ON h.id = l.proprietaire_id AND h.statut = 'actif' WHERE l.id = :id AND l.statut = 'publie' FOR UPDATE");
                $listingQuery->execute(['id' => $dbId]);
                $listing = $listingQuery->fetch();
                if (!$listing) {
                    $pdo->rollBack();
                    $message = 'Ce logement n’est plus disponible.';
                } elseif ($guests > (int)$listing['voyageurs']) {
                    $pdo->rollBack();
                    $message = 'Le nombre de voyageurs dépasse la capacité de ce logement.';
                } else {
                    $overlap = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE logement_id = :id AND statut IN ('demandee','acceptee') AND date_debut < :end_date AND date_fin > :start_date");
                    $overlap->execute(['id' => $dbId, 'end_date' => $end->format('Y-m-d H:i:s'), 'start_date' => $start->format('Y-m-d H:i:s')]);
                    if ((int)$overlap->fetchColumn() > 0) {
                        $pdo->rollBack();
                        $message = 'Une demande ou réservation existe déjà pour cette période. Choisissez d’autres dates.';
                    } else {
                        require_once __DIR__ . '/config/durees.php';
                        $units = olanoNombreUnites($end->getTimestamp() - $start->getTimestamp(), (string)$listing['unite_prix'], $start, $end);
                        $estimated = round($units * (float)$listing['prix'], 0, PHP_ROUND_HALF_UP);
                        $insert = $pdo->prepare("INSERT INTO reservations (logement_id, locataire_id, date_debut, date_fin, voyageurs, message, montant_estime, unite_prix, statut) VALUES (:listing_id, :tenant_id, :start_date, :end_date, :guests, :message, :amount, :price_unit, 'demandee')");
                        $insert->execute([
                            'listing_id' => $dbId, 'tenant_id' => (int)$_SESSION['olano_user']['id'],
                            'start_date' => $start->format('Y-m-d H:i:s'), 'end_date' => $end->format('Y-m-d H:i:s'),
                            'guests' => $guests, 'message' => $requestMessage ?: null, 'amount' => $estimated, 'price_unit' => $listing['unite_prix'],
                        ]);
                        $reservationId = (int)$pdo->lastInsertId();
                        try {
                            require_once __DIR__ . '/config/journal-evenement.php';
                            olanoJournalEvenement($pdo, (int)$_SESSION['olano_user']['id'], 'reservation_demandee', 'reservation', $reservationId, ['logement' => $listing['titre'], 'statut' => 'demandee', 'date_debut' => $start->format('Y-m-d H:i:s'), 'date_fin' => $end->format('Y-m-d H:i:s'), 'voyageurs' => $guests, 'montant_estime' => $estimated]);
                        } catch (Throwable $journalException) { error_log('Olano reservation creation journal error: ' . $journalException->getMessage()); }
                        try {
                            require_once __DIR__ . '/config/notifications.php';
                            $guestName = trim($_SESSION['olano_user']['prenom'] . ' ' . $_SESSION['olano_user']['nom']);
                            olanoCreateNotification($pdo, (int)$listing['proprietaire_id'], $reservationId, 'reservation_demandee', 'Nouvelle demande de réservation', $guestName . ' souhaite réserver « ' . $listing['titre'] . ' ».', 'reservations-professionnel.php?id=' . $reservationId);
                        } catch (Throwable $notificationException) { error_log('Olano reservation notification error: ' . $notificationException->getMessage()); }
                        $pdo->commit();
                        header('Location: reservation.php?etat=envoyee');
                        exit;
                    }
                }
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Olano reservation request error: ' . $exception->getMessage());
                $message = 'La demande n’a pas pu être enregistrée. Vérifiez les migrations 003_reservations.sql et 011_durees_et_commissions.sql.';
            }
        }
    }
}
if ($isSuccess) $message = 'Votre demande a été transmise au propriétaire. Vous serez informé de sa réponse.';
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Demande de réservation — Olano</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/reservation.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head><body class="reservation-page"><nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><a class="account-back" href="index.php"><i class="bi bi-arrow-left"></i> Retour aux annonces</a></div></nav><main class="reservation-main"><div class="reservation-icon <?= $isSuccess ? 'success' : 'error' ?>"><i class="bi <?= $isSuccess ? 'bi-check-lg' : 'bi-info-lg' ?>"></i></div><span class="eyebrow"><?= $isSuccess ? 'DEMANDE ENVOYÉE' : 'INFORMATION' ?></span><h1><?= $isSuccess ? 'Votre séjour commence ici.' : 'Un petit ajustement est nécessaire.' ?></h1><p><?= e($message) ?></p><?php if ($isSuccess): ?><div class="reservation-steps"><span><i class="bi bi-send-check"></i> Demande reçue</span><span><i class="bi bi-hourglass-split"></i> En attente du propriétaire</span><span><i class="bi bi-credit-card"></i> Paiement après confirmation</span></div><?php endif; ?><a class="reservation-return" href="index.php#logements">Retour aux logements <i class="bi bi-arrow-right"></i></a></main></body></html>
