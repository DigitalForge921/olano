<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
require_once __DIR__ . '/config/database.php';

$_SESSION['olano_csrf'] ??= bin2hex(random_bytes(32));
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$success = false;
$error = '';
$resuming = ($_GET['reprendre'] ?? '') === '1' && !empty($_SESSION['olano_pending_visit']);
if ($resuming && !empty($_SESSION['olano_user'])) {
    $_POST = $_SESSION['olano_pending_visit'];
    unset($_SESSION['olano_pending_visit']);
    $_POST['csrf_token'] = (string)($_SESSION['olano_reservation_csrf'] ?? '');
    $_SERVER['REQUEST_METHOD'] = 'POST';
}
if (!isset($_SESSION['olano_reservation_csrf'])) $_SESSION['olano_reservation_csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $listingId = (string)($_POST['listing_id'] ?? '');
    $preferredRaw = (string)($_POST['disponibilite_souhaitee'] ?? '');
    $message = trim((string)($_POST['message'] ?? ''));
    if (empty($_SESSION['olano_user'])) {
        $_SESSION['olano_pending_visit'] = [
            'listing_id' => $listingId,
            'disponibilite_souhaitee' => $preferredRaw,
            'message' => $message,
            'csrf_token' => (string)($_POST['csrf_token'] ?? ''),
        ];
        header('Location: connexion.php?mode=inscription&profil=locataire&next=' . rawurlencode('visite-demander.php?reprendre=1'));
        exit;
    }
    if (($_SESSION['olano_user']['profil'] ?? '') !== 'locataire') {
        $error = 'Connectez-vous avec un compte locataire pour demander une visite.';
    } elseif (!hash_equals((string)($_SESSION['olano_reservation_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Votre session a expiré. Rechargez l’annonce puis réessayez.';
    } elseif (!preg_match('/^db-([1-9][0-9]*)$/', $listingId, $matches)) {
        $error = 'Les demandes de visite concernent uniquement les annonces publiées sur Olano.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $preferredRaw)) {
        $error = 'Choisissez une date et une heure de visite souhaitées.';
    } elseif (mb_strlen($message) > 1000) {
        $error = 'Votre message ne peut pas dépasser 1 000 caractères.';
    } else {
        $preferred = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $preferredRaw);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (!$preferred || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $preferred->format('Y-m-d\\TH:i') !== $preferredRaw || $preferred <= new DateTimeImmutable()) {
            $error = 'La date souhaitée doit être valide et située dans le futur.';
        } else {
            try {
                $pdo = olanoDatabase();
                $pdo->beginTransaction();
                $listingQuery = $pdo->prepare("SELECT l.id, l.proprietaire_id, l.titre, l.duree FROM logements l JOIN utilisateurs h ON h.id = l.proprietaire_id AND h.statut = 'actif' WHERE l.id = :id AND l.statut = 'publie' FOR UPDATE");
                $listingQuery->execute(['id' => (int)$matches[1]]);
                $listing = $listingQuery->fetch();
                if (!$listing || $listing['duree'] !== 'Long séjour') {
                    throw new RuntimeException('Les demandes de visite sont disponibles pour les annonces de location longue durée publiées.');
                }
                $activeCheck = $pdo->prepare("SELECT COUNT(*) FROM demandes_visite WHERE logement_id = :listing AND locataire_id = :tenant AND statut IN ('demandee','acceptee','payee')");
                $activeCheck->execute(['listing' => (int)$listing['id'], 'tenant' => (int)$_SESSION['olano_user']['id']]);
                if ((int)$activeCheck->fetchColumn() > 0) throw new RuntimeException('Vous avez déjà une demande de visite active pour cette annonce. Consultez son suivi dans votre espace client.');
                $insert = $pdo->prepare("INSERT INTO demandes_visite (logement_id, locataire_id, message, disponibilite_souhaitee, statut) VALUES (:listing, :tenant, :message, :preferred, 'demandee')");
                $insert->execute(['listing' => (int)$listing['id'], 'tenant' => (int)$_SESSION['olano_user']['id'], 'message' => $message ?: null, 'preferred' => $preferred->format('Y-m-d H:i:s')]);
                $visitId = (int)$pdo->lastInsertId();
                try {
                    require_once __DIR__ . '/config/journal-evenement.php';
                    olanoJournalEvenement($pdo, (int)$_SESSION['olano_user']['id'], 'visite_demandee', 'visite', $visitId, ['logement' => $listing['titre'], 'disponibilite_souhaitee' => $preferred->format('Y-m-d H:i:s')]);
                } catch (Throwable $journalException) { error_log('Olano visit request journal error: ' . $journalException->getMessage()); }
                try {
                    require_once __DIR__ . '/config/notifications.php';
                    $tenantName = trim($_SESSION['olano_user']['prenom'] . ' ' . $_SESSION['olano_user']['nom']);
                    olanoCreateNotification($pdo, (int)$listing['proprietaire_id'], null, 'visite_demandee', 'Nouvelle demande de visite', $tenantName . ' souhaite visiter « ' . $listing['titre'] . ' ». Choisissez un rendez-vous dans votre espace.', 'reservations-professionnel.php#visites', $visitId);
                } catch (Throwable $notificationException) { error_log('Olano visit request notification error: ' . $notificationException->getMessage()); }
                $pdo->commit();
                $_SESSION['olano_csrf'] = bin2hex(random_bytes(32));
                header('Location: espace-locataire.php?visite=envoyee#visites');
                exit;
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Olano visit request error: ' . $exception->getMessage());
                $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'La demande de visite n’a pas pu être enregistrée. Importez la migration 014_visites_logements.sql puis réessayez.';
            }
        }
    }
}
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Demander une visite — Olano</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/reservation.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head><body class="reservation-page"><nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><a class="account-back" href="index.php#logements"><i class="bi bi-arrow-left"></i> Retour aux annonces</a></div></nav><main class="reservation-main"><div class="reservation-icon <?= $error ? 'error' : 'success' ?>"><i class="bi <?= $error ? 'bi-info-lg' : 'bi-check-lg' ?>"></i></div><span class="eyebrow"><?= $error ? 'INFORMATION' : 'DEMANDE DE VISITE ENVOYÉE' ?></span><h1><?= $error ? 'Un petit ajustement est nécessaire.' : 'Organisons votre visite.' ?></h1><p><?= e($error ?: 'Votre demande a été transmise au propriétaire. Les frais de visite de 2 000 FCFA ne seront à régler qu’après son accord et la fixation du rendez-vous.') ?></p><a class="reservation-return" href="espace-locataire.php#visites">Voir mes demandes de visite <i class="bi bi-arrow-right"></i></a></main></body></html>
