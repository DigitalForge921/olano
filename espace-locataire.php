<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || $_SESSION['olano_user']['profil'] !== 'locataire') {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$_SESSION['olano_csrf'] ??= bin2hex(random_bytes(32));
$user = $_SESSION['olano_user'];
$notice = '';
$noticeType = 'success';
$notifications = [];
$unreadNotificationCount = 0;
$reservationPayments = [];
$paymentTableAvailable = false;
$visitRequests = [];
$visitPayments = [];
$visitTableAvailable = false;
try {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/config/durees.php';
    $pdo = olanoDatabase();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
        if (!hash_equals($_SESSION['olano_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Votre session a expiré. Rechargez la page puis réessayez.');
        }
        $firstName = trim((string)($_POST['prenom'] ?? ''));
        $lastName = trim((string)($_POST['nom'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['telephone'] ?? ''));
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        if (mb_strlen($firstName) < 2 || mb_strlen($lastName) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($phone) > 30) {
            throw new RuntimeException('Vérifiez votre prénom, votre nom, votre e-mail et votre téléphone.');
        }
        $passwordHash = null;
        if ($newPassword !== '') {
            $current = $pdo->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = :id');
            $current->execute(['id' => (int)$user['id']]);
            if (!password_verify($currentPassword, (string)$current->fetchColumn())) throw new RuntimeException('Votre mot de passe actuel est incorrect.');
            if (strlen($newPassword) < 8) throw new RuntimeException('Le nouveau mot de passe doit contenir au moins 8 caractères.');
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        }
        if ($passwordHash) {
            $update = $pdo->prepare('UPDATE utilisateurs SET prenom = :prenom, nom = :nom, email = :email, telephone = :telephone, mot_de_passe = :password WHERE id = :id');
            $update->execute(['prenom'=>$firstName, 'nom'=>$lastName, 'email'=>$email, 'telephone'=>$phone ?: null, 'password'=>$passwordHash, 'id'=>(int)$user['id']]);
        } else {
            $update = $pdo->prepare('UPDATE utilisateurs SET prenom = :prenom, nom = :nom, email = :email, telephone = :telephone WHERE id = :id');
            $update->execute(['prenom'=>$firstName, 'nom'=>$lastName, 'email'=>$email, 'telephone'=>$phone ?: null, 'id'=>(int)$user['id']]);
        }
        try {
            require_once __DIR__ . '/config/journal-evenement.php';
            olanoJournalEvenement($pdo, (int)$user['id'], 'profil_modifie', 'utilisateur', (int)$user['id'], ['ancien_nom' => trim($user['prenom'] . ' ' . $user['nom']), 'nouveau_nom' => trim($firstName . ' ' . $lastName), 'nouvel_email' => $email, 'mot_de_passe_change' => (bool)$passwordHash]);
        } catch (Throwable $journalException) { error_log('Olano tenant profile journal error: ' . $journalException->getMessage()); }
        $_SESSION['olano_user']['prenom'] = $firstName;
        $_SESSION['olano_user']['nom'] = $lastName;
        $_SESSION['olano_user']['email'] = $email;
        $_SESSION['olano_csrf'] = bin2hex(random_bytes(32));
        header('Location: espace-locataire.php?profil=maj');
        exit;
    }
    $userQuery = $pdo->prepare('SELECT prenom, nom, email, telephone, date_creation FROM utilisateurs WHERE id = :id AND statut = \'actif\'');
    $userQuery->execute(['id' => (int)$user['id']]);
    $profile = $userQuery->fetch() ?: ['prenom'=>$user['prenom'], 'nom'=>$user['nom'], 'email'=>$user['email'], 'telephone'=>'', 'date_creation'=>date('Y-m-d')];
    $reservationQuery = $pdo->prepare('SELECT r.id, r.date_debut, r.date_fin, r.unite_prix, r.voyageurs, r.montant_estime, r.statut, l.id AS logement_id, l.titre, l.ville, l.quartier, l.unite_prix AS unite_annonce, (SELECT chemin FROM photos_logements WHERE logement_id = l.id ORDER BY ordre LIMIT 1) AS image FROM reservations r JOIN logements l ON l.id = r.logement_id WHERE r.locataire_id = :tenant ORDER BY r.date_creation DESC');
    $reservationQuery->execute(['tenant' => (int)$user['id']]);
    $reservations = $reservationQuery->fetchAll();
    try {
        $visitQuery = $pdo->prepare('SELECT d.id, d.message, d.disponibilite_souhaitee, d.rendez_vous, d.statut, d.date_creation, l.id AS logement_id, l.titre, l.ville, l.quartier, (SELECT chemin FROM photos_logements WHERE logement_id = l.id ORDER BY ordre LIMIT 1) AS image FROM demandes_visite d JOIN logements l ON l.id = d.logement_id WHERE d.locataire_id = :tenant ORDER BY d.date_creation DESC');
        $visitQuery->execute(['tenant' => (int)$user['id']]);
        $visitRequests = $visitQuery->fetchAll();
        $visitPaymentQuery = $pdo->prepare('SELECT visite_id, statut FROM paiements WHERE utilisateur_id = :user AND visite_id IS NOT NULL');
        $visitPaymentQuery->execute(['user' => (int)$user['id']]);
        foreach ($visitPaymentQuery->fetchAll() as $visitPayment) $visitPayments[(int)$visitPayment['visite_id']] = $visitPayment['statut'];
        $visitTableAvailable = true;
    } catch (Throwable $visitException) { error_log('Olano tenant visits read error: ' . $visitException->getMessage()); $visitTableAvailable = false; }
    try {
        $paymentQuery = $pdo->prepare('SELECT reservation_id, statut FROM paiements WHERE utilisateur_id = :user AND reservation_id IS NOT NULL');
        $paymentQuery->execute(['user' => (int)$user['id']]);
        foreach ($paymentQuery->fetchAll() as $paymentRecord) $reservationPayments[(int)$paymentRecord['reservation_id']] = $paymentRecord['statut'];
        $paymentTableAvailable = true;
    } catch (Throwable $paymentException) { error_log('Olano tenant payments read error: ' . $paymentException->getMessage()); }
    $notifications = []; $unreadNotificationCount = 0;
    try {
        $notificationQuery = $pdo->prepare('SELECT id, titre, message, lien, lu_at, date_creation FROM notifications WHERE utilisateur_id = :user_id ORDER BY date_creation DESC LIMIT 8');
        $notificationQuery->execute(['user_id' => (int)$user['id']]);
        $notifications = $notificationQuery->fetchAll();
        $unreadQuery = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE utilisateur_id = :user_id AND lu_at IS NULL');
        $unreadQuery->execute(['user_id' => (int)$user['id']]);
        $unreadNotificationCount = (int)$unreadQuery->fetchColumn();
    } catch (Throwable $notificationException) { error_log('Olano tenant notifications read error: ' . $notificationException->getMessage()); }
    $suggestionQuery = $pdo->query("SELECT l.id, l.titre, l.ville, l.quartier, l.prix, l.unite_prix, (SELECT chemin FROM photos_logements WHERE logement_id = l.id ORDER BY ordre LIMIT 1) AS image FROM logements l WHERE l.statut = 'publie' ORDER BY l.date_creation DESC LIMIT 3");
    $suggestions = $suggestionQuery->fetchAll();
    $reviewedReservationIds = [];
    try {
        $reviewedQuery = $pdo->prepare('SELECT reservation_id FROM avis WHERE locataire_id = :tenant');
        $reviewedQuery->execute(['tenant' => (int)$user['id']]);
        $reviewedReservationIds = array_map('intval', $reviewedQuery->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $exception) { error_log('Olano review status read error: ' . $exception->getMessage()); }
    foreach ($reservations as &$reservation) $reservation['avis_depose'] = in_array((int)$reservation['id'], $reviewedReservationIds, true);
    unset($reservation);
    $myReviews = [];
    try {
        $reviewQuery = $pdo->prepare('SELECT a.note, a.commentaire, a.date_creation, l.titre FROM avis a JOIN logements l ON l.id = a.logement_id WHERE a.locataire_id = :tenant ORDER BY a.date_creation DESC');
        $reviewQuery->execute(['tenant' => (int)$user['id']]);
        $myReviews = $reviewQuery->fetchAll();
    } catch (Throwable $exception) { error_log('Olano review list read error: ' . $exception->getMessage()); }
    $favoriteRefs = [];
    try {
        $favoriteQuery = $pdo->prepare('SELECT logement_ref FROM favoris WHERE utilisateur_id = :user ORDER BY date_creation DESC');
        $favoriteQuery->execute(['user' => (int)$user['id']]);
        $favoriteRefs = array_column($favoriteQuery->fetchAll(), 'logement_ref');
    } catch (Throwable $exception) { error_log('Olano favorites read error: ' . $exception->getMessage()); }
} catch (RuntimeException $exception) {
    $notice = $exception->getMessage(); $noticeType = 'error';
    $profile ??= ['prenom'=>$user['prenom'], 'nom'=>$user['nom'], 'email'=>$user['email'], 'telephone'=>'', 'date_creation'=>date('Y-m-d')];
    $reservations ??= [];
    $suggestions ??= [];
    $myReviews ??= [];
    $favoriteRefs ??= [];
} catch (PDOException $exception) {
    error_log('Olano tenant dashboard error: ' . $exception->getMessage());
    $notice = 'Impossible de charger votre espace. Vérifiez que MySQL est démarré et que la base olano est à jour.'; $noticeType = 'error';
    $profile = ['prenom'=>$user['prenom'], 'nom'=>$user['nom'], 'email'=>$user['email'], 'telephone'=>'', 'date_creation'=>date('Y-m-d')];
    $reservations = [];
    $suggestions = [];
    $myReviews = [];
    $favoriteRefs = [];
}
try {
    require_once __DIR__ . '/data/logements.php';
    $favoriteHomes = array_values(array_filter($homes, fn($home) => in_array((string)$home['id'], $favoriteRefs, true)));
} catch (Throwable $exception) { $favoriteHomes = []; error_log('Olano favorite listing display error: ' . $exception->getMessage()); }
if (($_GET['profil'] ?? '') === 'maj') { $notice = 'Votre profil a bien été mis à jour.'; }
$pendingCount = count(array_filter($reservations, fn($item) => $item['statut'] === 'demandee'));
$acceptedCount = count(array_filter($reservations, fn($item) => $item['statut'] === 'acceptee'));
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Mon espace — Olano</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/tenant.css" rel="stylesheet"><link href="assets/css/notifications.css" rel="stylesheet"><link href="assets/css/tenant-payments.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head><body class="tenant-page">
<nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><div class="tenant-nav-right"><a href="messagerie.php"><i class="bi bi-chat-dots"></i> Messagerie</a><a href="#reservations">Mes réservations</a><a href="#visites">Mes visites</a><a href="#logements">Logements</a><a href="#favoris">Favoris</a><a href="#avis">Mes avis</a><a href="#profil">Mon profil</a><a href="index.php#logements"><i class="bi bi-search"></i> Explorer les logements</a><div class="tenant-notifications"><button class="notification-button" id="notificationToggle" data-csrf="<?= e($_SESSION['olano_csrf']) ?>" type="button" aria-label="Notifications non lues : <?= $unreadNotificationCount ?>" aria-expanded="false" aria-controls="notificationPanel" title="Afficher les notifications"><i class="bi bi-bell"></i><?php if ($unreadNotificationCount > 0): ?><span class="notification-count"><?= $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount ?></span><?php endif; ?></button><section class="notification-panel" id="notificationPanel" aria-label="Notifications" hidden><div class="notification-panel-heading"><div><strong>Notifications</strong><small><?= $unreadNotificationCount ?> non lue<?= $unreadNotificationCount > 1 ? 's' : '' ?></small></div><?php if ($unreadNotificationCount > 0): ?><form method="post" action="notification-lire.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="action" value="tout_lire"><button type="submit">Tout lire</button></form><?php endif; ?></div><?php if (!$notifications): ?><p class="notification-empty">Aucune notification pour le moment.</p><?php else: ?><div class="notification-list"><?php foreach ($notifications as $notification): ?><form class="notification-item<?= $notification['lu_at'] === null ? ' unread' : '' ?>" method="post" action="notification-lire.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="notification_id" value="<?= (int)$notification['id'] ?>"><button type="submit"><span class="notification-item-icon"><i class="bi bi-calendar2-check"></i></span><span class="notification-item-copy"><strong><?= e($notification['titre']) ?></strong><small><?= e($notification['message']) ?></small><time><?= e(date('d/m/Y à H:i', strtotime($notification['date_creation']))) ?></time></span><?php if ($notification['lu_at'] === null): ?><i class="bi bi-circle-fill notification-unread-dot" aria-label="Non lue"></i><?php endif; ?></button></form><?php endforeach; ?></div><?php endif; ?></section></div><a href="deconnexion.php" aria-label="Se déconnecter"><i class="bi bi-box-arrow-right"></i></a></div></div></nav>
<main class="tenant-main" id="overview"><div class="tenant-heading"><div><span class="eyebrow">VOTRE ESPACE PERSONNEL</span><h1>Bonjour <?= e($profile['prenom']) ?> <span class="welcome-mark" aria-hidden="true"><i class="bi bi-sunrise"></i></span></h1><p>Retrouvez vos séjours et gérez vos informations personnelles.</p></div><a class="tenant-explore" href="index.php#logements"><i class="bi bi-search"></i> Trouver un logement</a></div>
<?php if ($notice): ?><div class="tenant-notice <?= e($noticeType) ?>"><i class="bi <?= $noticeType === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?>"></i><?= e($notice) ?></div><?php endif; ?>
<?php if (($_GET['visite'] ?? '') === 'envoyee'): ?><div class="tenant-notice success"><i class="bi bi-check-circle-fill"></i>Votre demande de visite a été envoyée. Les frais de 2 000 FCFA seront à régler après l’accord du propriétaire.</div><?php endif; ?><?php if (($_GET['annulation'] ?? '') === 'faite'): ?><div class="tenant-notice success"><i class="bi bi-check-circle-fill"></i>La réservation a été annulée.</div><?php elseif (($_GET['annulation'] ?? '') === 'refusee'): ?><div class="tenant-notice error"><i class="bi bi-exclamation-circle-fill"></i>Cette réservation ne peut plus être annulée en ligne.</div><?php elseif (($_GET['annulation'] ?? '') === 'erreur'): ?><div class="tenant-notice error"><i class="bi bi-exclamation-circle-fill"></i>L’annulation a échoué. Rechargez la page puis réessayez.</div><?php endif; ?><section class="tenant-stats"><article><span class="tenant-stat-icon green"><i class="bi bi-calendar2-week"></i></span><div><small>Mes demandes</small><strong><?= count($reservations) ?></strong></div></article><article><span class="tenant-stat-icon amber"><i class="bi bi-hourglass-split"></i></span><div><small>En attente</small><strong><?= $pendingCount ?></strong></div></article><article><span class="tenant-stat-icon blue"><i class="bi bi-check2-circle"></i></span><div><small>Confirmées</small><strong><?= $acceptedCount ?></strong></div></article></section>
<section class="tenant-panel tenant-suggestions" id="logements"><div class="tenant-panel-head"><div><h2>Logements à découvrir</h2><p>Quelques annonces publiées pour préparer votre prochain séjour.</p></div><a class="tenant-see-all" href="index.php#logements">Tout explorer <i class="bi bi-arrow-right"></i></a></div><?php if (!$suggestions): ?><div class="tenant-empty"><h3>Aucun logement publié pour le moment</h3><p>Revenez bientôt pour découvrir les nouvelles annonces.</p></div><?php else: ?><div class="tenant-suggestion-grid"><?php foreach ($suggestions as $suggestion): ?><a class="tenant-suggestion-card" href="logement.php?id=db-<?= (int)$suggestion['id'] ?>"><img src="<?= e($suggestion['image'] ?: 'assets/images/logement-placeholder.svg') ?>" alt="<?= e($suggestion['titre']) ?>"><span><strong><?= e($suggestion['titre']) ?></strong><small><i class="bi bi-geo-alt"></i> <?= e($suggestion['quartier']) ?>, <?= e($suggestion['ville']) ?></small><b><?= number_format((float)$suggestion['prix'], 0, ',', ' ') ?> FCFA / <?= e($suggestion['unite_prix']) ?></b></span></a><?php endforeach; ?></div><?php endif; ?></section><section class="tenant-panel tenant-favorites" id="favoris"><div class="tenant-panel-head"><div><h2>Mes favoris</h2><p>Les logements que vous avez enregistrés.</p></div><span class="panel-counter"><?= count($favoriteHomes) ?></span></div><?php if (!$favoriteHomes): ?><div class="tenant-empty"><span><i class="bi bi-heart"></i></span><h3>Vos favoris apparaîtront ici</h3><p>Appuyez sur le cœur d’une annonce pour la garder sous la main.</p><a href="index.php#logements">Trouver un logement <i class="bi bi-arrow-right"></i></a></div><?php else: ?><div class="tenant-suggestion-grid"><?php foreach ($favoriteHomes as $favorite): ?><a class="tenant-suggestion-card" href="logement.php?id=<?= e($favorite['id']) ?>"><img src="<?= e($favorite['image_url'] ?? ('https://images.unsplash.com/' . $favorite['image'] . '?auto=format&fit=crop&w=600&q=75')) ?>" alt="<?= e($favorite['title']) ?>"><span><strong><?= e($favorite['title']) ?></strong><small><i class="bi bi-geo-alt"></i> <?= e($favorite['district']) ?>, <?= e($favorite['city']) ?></small><b><?= number_format((float)$favorite['price'], 0, ',', ' ') ?> FCFA / <?= e($favorite['unit']) ?></b></span></a><?php endforeach; ?></div><?php endif; ?></section><section class="tenant-panel tenant-visits" id="visites"><div class="tenant-panel-head"><div><h2>Mes demandes de visite</h2><p>Les frais de 2 000 FCFA se règlent après l’accord du propriétaire et la fixation du rendez-vous.</p></div><span class="panel-counter"><?= count($visitRequests) ?></span></div><?php if (!$visitTableAvailable): ?><div class="tenant-empty"><h3>Suivi des visites indisponible</h3><p>La base de données doit recevoir la migration 014_visites_logements.sql.</p></div><?php elseif (!$visitRequests): ?><div class="tenant-empty"><span><i class="bi bi-calendar2-heart"></i></span><h3>Aucune demande de visite</h3><p>Choisissez une chambre en location longue durée pour demander un rendez-vous.</p><a href="index.php#logements">Voir les logements <i class="bi bi-arrow-right"></i></a></div><?php else: ?><div class="tenant-visit-list"><?php foreach ($visitRequests as $visit): $visitLabels = ['demandee'=>'En attente de réponse','acceptee'=>'Rendez-vous proposé · paiement requis','refusee'=>'Demande refusée','payee'=>'Visite confirmée','annulee'=>'Annulée']; ?><article class="tenant-visit-card"><img src="<?= e($visit['image'] ?: 'assets/images/logement-placeholder.svg') ?>" alt="<?= e($visit['titre']) ?>"><div class="tenant-visit-copy"><span class="reservation-status <?= e($visit['statut']) ?>"><i></i><?= e($visitLabels[$visit['statut']] ?? $visit['statut']) ?></span><h3><?= e($visit['titre']) ?></h3><p><i class="bi bi-geo-alt"></i> <?= e($visit['quartier']) ?>, <?= e($visit['ville']) ?></p><div class="tenant-visit-dates"><span><small>VOTRE DISPONIBILITÉ</small><?= e(date('d/m/Y à H:i', strtotime($visit['disponibilite_souhaitee']))) ?></span><?php if ($visit['rendez_vous']): ?><span><small>RENDEZ-VOUS FIXÉ</small><?= e(date('d/m/Y à H:i', strtotime($visit['rendez_vous']))) ?></span><?php endif; ?></div><?php if ($visit['message']): ?><p class="tenant-visit-message"><?= nl2br(e($visit['message'])) ?></p><?php endif; ?></div><?php if ($visit['statut'] === 'acceptee'): ?><?php if (($visitPayments[(int)$visit['id']] ?? '') === 'paye'): ?><span class="tenant-payment-received"><i class="bi bi-check-circle-fill"></i> Frais réglés</span><?php else: ?><a class="tenant-checkout-link" href="checkout.php?type=visite&amp;id=<?= (int)$visit['id'] ?>">Payer 2 000 FCFA <i class="bi bi-arrow-right"></i></a><?php endif; ?><?php elseif ($visit['statut'] === 'payee'): ?><span class="tenant-payment-received"><i class="bi bi-check-circle-fill"></i> Visite confirmée</span><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></section><div class="tenant-layout"><section class="tenant-panel tenant-bookings" id="reservations"><div class="tenant-panel-head"><div><h2>Mes réservations</h2><p>Suivez ici les réponses des propriétaires.</p></div><span class="panel-counter"><?= count($reservations) ?></span></div>
<?php if (!$reservations): ?><div class="tenant-empty"><span><i class="bi bi-calendar-heart"></i></span><h3>Votre prochain séjour commence ici</h3><p>Parcourez les logements et envoyez une demande aux propriétaires.</p><a href="index.php#logements">Explorer les logements <i class="bi bi-arrow-right"></i></a></div><?php else: ?><div class="tenant-reservation-list"><?php foreach ($reservations as $reservation): $statusLabels = ['demandee'=>'En attente de réponse', 'acceptee'=>'Confirmée', 'refusee'=>'Refusée', 'annulee'=>'Annulée', 'terminee'=>'Terminée']; ?><article class="tenant-reservation"><img src="<?= e($reservation['image'] ?: 'assets/images/logement-placeholder.svg') ?>" alt="<?= e($reservation['titre']) ?>"><div class="tenant-reservation-info"><span class="reservation-status <?= e($reservation['statut']) ?>"><i></i><?= e($statusLabels[$reservation['statut']] ?? $reservation['statut']) ?></span><h3><?= e($reservation['titre']) ?></h3><p><i class="bi bi-geo-alt"></i> <?= e($reservation['quartier']) ?>, <?= e($reservation['ville']) ?></p><div class="tenant-reservation-meta"><span><i class="bi bi-calendar3"></i> <?= e(olanoFormatPlageReservation($reservation['date_debut'], $reservation['date_fin'])) ?></span><span><i class="bi bi-people"></i> <?= (int)$reservation['voyageurs'] ?> voyageur<?= $reservation['voyageurs'] > 1 ? 's' : '' ?></span></div></div><strong class="tenant-reservation-price"><?= number_format((float)$reservation['montant_estime'], 0, ',', ' ') ?><small> FCFA</small><small class="reservation-estimate-note">Montant de la demande</small></strong><?php if ($reservation['statut'] === 'acceptee' && $paymentTableAvailable): ?><?php if (($reservationPayments[(int)$reservation['id']] ?? '') === 'paye'): ?><span class="tenant-payment-received"><i class="bi bi-check-circle-fill"></i> Paiement reçu</span><?php else: ?><a class="tenant-checkout-link" href="checkout.php?type=reservation&amp;id=<?= (int)$reservation['id'] ?>"><i class="bi bi-lock"></i> Régler le séjour</a><?php endif; ?><?php endif; ?><?php if ($reservation['statut'] === 'demandee' || ($reservation['statut'] === 'acceptee' && strtotime($reservation['date_debut']) > time())): ?><form method="post" action="reservation-annuler.php" class="cancel-reservation-form" onsubmit="return confirm(&quot;Confirmer l’annulation de cette réservation ?&quot;)"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="reservation_id" value="<?= (int)$reservation['id'] ?>"><button type="submit">Annuler la réservation</button></form><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></section>
<section class="tenant-panel tenant-profile" id="profil"><div class="tenant-panel-head"><div><h2>Mon profil</h2><p>Vos informations sont privées et sécurisées.</p></div><span class="profile-avatar"><?= e(mb_strtoupper(mb_substr($profile['prenom'], 0, 1) . mb_substr($profile['nom'], 0, 1))) ?></span></div><form method="post" action="espace-locataire.php#profil" class="tenant-profile-form"><input type="hidden" name="action" value="update_profile"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><div class="tenant-input-row"><label><span>PRÉNOM</span><input required minlength="2" name="prenom" value="<?= e($profile['prenom']) ?>"></label><label><span>NOM</span><input required minlength="2" name="nom" value="<?= e($profile['nom']) ?>"></label></div><label><span>ADRESSE E-MAIL</span><input required type="email" name="email" value="<?= e($profile['email']) ?>"></label><label><span>TÉLÉPHONE</span><input type="tel" name="telephone" maxlength="30" value="<?= e($profile['telephone'] ?? '') ?>" placeholder="Ex. +229 01 00 00 00 00"></label><details class="password-change"><summary>Modifier mon mot de passe</summary><label><span>MOT DE PASSE ACTUEL</span><input type="password" name="current_password" autocomplete="current-password"></label><label><span>NOUVEAU MOT DE PASSE</span><input type="password" name="new_password" minlength="8" autocomplete="new-password" placeholder="8 caractères minimum"></label></details><button class="save-profile" type="submit">Enregistrer mes informations <i class="bi bi-arrow-right"></i></button></form></section></div>
<section class="tenant-panel tenant-reviews" id="avis"><div class="tenant-panel-head"><div><h2>Mes avis</h2><p>Partagez votre expérience après un séjour terminé.</p></div><span class="panel-counter"><?= count($myReviews) ?></span></div><?php if (($_GET['avis'] ?? '') === 'envoye'): ?><div class="tenant-notice success"><i class="bi bi-check-circle-fill"></i>Votre avis a été publié. Merci pour votre retour.</div><?php elseif (($_GET['avis'] ?? '') === 'erreur'): ?><div class="tenant-notice error"><i class="bi bi-exclamation-circle-fill"></i>Impossible d’ajouter cet avis. Vérifiez que le séjour est terminé et réessayez.</div><?php endif; ?><?php $eligibleReviews = array_filter($reservations, fn($r) => in_array($r['statut'], ['acceptee','terminee'], true) && strtotime($r['date_fin']) <= time() && !$r['avis_depose']); ?><?php if ($eligibleReviews): ?><div class="review-form-list"><?php foreach ($eligibleReviews as $eligible): ?><form method="post" action="avis-action.php" class="tenant-review-form"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="reservation_id" value="<?= (int)$eligible['id'] ?>"><strong><?= e($eligible['titre']) ?></strong><label>Votre note<select name="note" required><option value="5">5/5 — Excellent</option><option value="4">4/5 — Très bien</option><option value="3">3/5 — Bien</option><option value="2">2/5 — À améliorer</option><option value="1">1/5 — Décevant</option></select></label><label>Votre commentaire<textarea name="commentaire" required minlength="5" maxlength="1000" rows="3" placeholder="Racontez votre expérience"></textarea></label><button class="save-profile" type="submit">Publier mon avis <i class="bi bi-arrow-right"></i></button></form><?php endforeach; ?></div><?php endif; ?><?php if ($myReviews): ?><div class="tenant-my-reviews"><?php foreach ($myReviews as $review): ?><article><strong><?= e($review['titre']) ?> <span class="review-stars" role="img" aria-label="Note <?= (int)$review['note'] ?> sur 5"><?php for ($star = 1; $star <= 5; $star++): ?><i class="bi <?= $star <= (int)$review['note'] ? 'bi-star-fill' : 'bi-star' ?>" aria-hidden="true"></i><?php endfor; ?></span></strong><p><?= e($review['commentaire']) ?></p><small><?= e(date('d/m/Y', strtotime($review['date_creation']))) ?></small></article><?php endforeach; ?></div><?php elseif (!$eligibleReviews): ?><div class="tenant-empty"><p>Vos avis pourront être publiés après la fin d’un séjour confirmé.</p></div><?php endif; ?></section>
<footer class="tenant-footer"><span>Compte créé le <?= e(date('d/m/Y', strtotime($profile['date_creation']))) ?></span><span>Besoin d’aide ? <a href="contact.php?motif=assistance">Contacter Olano</a></span></footer></main><script src="assets/js/notifications.js"></script></body></html>
