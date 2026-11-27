<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'], ['proprietaire', 'agent'], true)) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$ownerName = trim($_SESSION['olano_user']['prenom'] . ' ' . $_SESSION['olano_user']['nom']);
$isAgent = $_SESSION['olano_user']['profil'] === 'agent';
$spaceLabel = $isAgent ? 'Agent immobilier' : 'Propriétaire';
$_SESSION['olano_csrf'] ??= bin2hex(random_bytes(32));
$profileNotice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
    try {
        if (!hash_equals($_SESSION['olano_csrf'], (string)($_POST['csrf_token'] ?? ''))) throw new RuntimeException('Votre session a expiré. Rechargez la page puis réessayez.');
        $firstName = trim((string)($_POST['prenom'] ?? ''));
        $lastName = trim((string)($_POST['nom'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['telephone'] ?? ''));
        if (mb_strlen($firstName) < 2 || mb_strlen($lastName) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($phone) > 30) throw new RuntimeException('Vérifiez votre prénom, votre nom, votre e-mail et votre téléphone.');
        require_once __DIR__ . '/config/database.php';
        $pdo = olanoDatabase();
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $passwordHash = null;
        if ($newPassword !== '') {
            $current = $pdo->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = :id');
            $current->execute(['id' => (int)$_SESSION['olano_user']['id']]);
            if (!password_verify($currentPassword, (string)$current->fetchColumn())) throw new RuntimeException('Votre mot de passe actuel est incorrect.');
            if (strlen($newPassword) < 8) throw new RuntimeException('Le nouveau mot de passe doit contenir au moins 8 caractères.');
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        }
        if ($passwordHash) {
            $profileUpdate = $pdo->prepare('UPDATE utilisateurs SET prenom = :prenom, nom = :nom, email = :email, telephone = :telephone, mot_de_passe = :password WHERE id = :id');
            $profileUpdate->execute(['prenom'=>$firstName, 'nom'=>$lastName, 'email'=>$email, 'telephone'=>$phone ?: null, 'password'=>$passwordHash, 'id'=>(int)$_SESSION['olano_user']['id']]);
        } else {
            $profileUpdate = $pdo->prepare('UPDATE utilisateurs SET prenom = :prenom, nom = :nom, email = :email, telephone = :telephone WHERE id = :id');
            $profileUpdate->execute(['prenom'=>$firstName, 'nom'=>$lastName, 'email'=>$email, 'telephone'=>$phone ?: null, 'id'=>(int)$_SESSION['olano_user']['id']]);
        }
        try {
            require_once __DIR__ . '/config/journal-evenement.php';
            olanoJournalEvenement($pdo, (int)$_SESSION['olano_user']['id'], 'profil_modifie', 'utilisateur', (int)$_SESSION['olano_user']['id'], ['ancien_nom' => trim($_SESSION['olano_user']['prenom'] . ' ' . $_SESSION['olano_user']['nom']), 'nouveau_nom' => trim($firstName . ' ' . $lastName), 'nouvel_email' => $email, 'mot_de_passe_change' => (bool)$passwordHash]);
        } catch (Throwable $journalException) { error_log('Olano owner profile journal error: ' . $journalException->getMessage()); }
        $_SESSION['olano_user']['prenom'] = $firstName; $_SESSION['olano_user']['nom'] = $lastName; $_SESSION['olano_user']['email'] = $email;
        $_SESSION['olano_csrf'] = bin2hex(random_bytes(32));
        header('Location: dashboard-proprietaire.php?profil=maj#profil'); exit;
    } catch (Throwable $exception) {
        $profileNotice = $exception instanceof RuntimeException ? $exception->getMessage() : 'La mise à jour du profil a échoué. Vérifiez que cet e-mail n’est pas déjà utilisé.';
    }
}
$accountProfile = ['prenom'=>$_SESSION['olano_user']['prenom'], 'nom'=>$_SESSION['olano_user']['nom'], 'email'=>$_SESSION['olano_user']['email'], 'telephone'=>'', 'date_creation'=>date('Y-m-d'), 'verification_statut'=>'non_concerne', 'verification_note'=>null];
try {
    require_once __DIR__ . '/config/database.php';
    $profileRead = olanoDatabase()->prepare('SELECT prenom, nom, email, telephone, date_creation, verification_statut, verification_note FROM utilisateurs WHERE id = :id');
    $profileRead->execute(['id' => (int)$_SESSION['olano_user']['id']]);
    $accountProfile = $profileRead->fetch() ?: $accountProfile;
} catch (Throwable $exception) { error_log('Olano account profile read error: ' . $exception->getMessage()); }
$activePlan = 'gratuit';
try {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/config/synchroniser-abonnement.php';
    $activePlan = olanoSynchroniserAbonnement(olanoDatabase(), (int)$_SESSION['olano_user']['id']);
} catch (Throwable $exception) { error_log('Olano active plan read error: ' . $exception->getMessage()); }
$planLabels = ['standard' => 'Standard', 'premium' => 'Premium'];
$ownerInitials = mb_strtoupper(mb_substr($_SESSION['olano_user']['prenom'], 0, 1) . mb_substr($_SESSION['olano_user']['nom'], 0, 1));
$properties = [];
try {
    require_once __DIR__ . '/config/database.php';
    $statement = olanoDatabase()->prepare("SELECT l.id, l.titre, l.ville, l.quartier, l.duree, l.prix, l.unite_prix, l.statut, (SELECT chemin FROM photos_logements WHERE logement_id = l.id ORDER BY ordre LIMIT 1) AS image FROM logements l WHERE l.proprietaire_id = :owner AND l.statut <> 'archive' ORDER BY l.date_creation DESC");
    $statement->execute(['owner' => (int)$_SESSION['olano_user']['id']]);
    foreach ($statement->fetchAll() as $listing) {
        $statusKey = $listing['statut'] === 'publie' ? 'online' : 'pending';
        $statusText = ['publie' => 'En ligne', 'en_attente' => 'En attente', 'suspendu' => 'Suspendu'][$listing['statut']] ?? 'En attente';
        $properties[] = [
            'id' => (int)$listing['id'],
            'name' => $listing['titre'], 'place' => $listing['ville'] . ' · ' . $listing['quartier'],
            'type' => $listing['duree'], 'price' => number_format((float)$listing['prix'], 0, ',', ' ') . ' FCFA / ' . $listing['unite_prix'],
            'status' => $statusText, 'status_key' => $statusKey, 'image' => $listing['image'], 'is_local' => true, 'views' => 0, 'requests' => 0,
        ];
    }
} catch (Throwable $exception) {
    error_log('Olano dashboard listing read error: ' . $exception->getMessage());
}
$propertyCount = count($properties);
// Les statistiques par annonce restent disponibles même si la migration des vues n'a pas encore été importée.
if ($properties) {
    try {
        $requestCountsQuery = olanoDatabase()->prepare('SELECT r.logement_id, COUNT(*) AS total FROM reservations r JOIN logements l ON l.id = r.logement_id WHERE l.proprietaire_id = :owner GROUP BY r.logement_id');
        $requestCountsQuery->execute(['owner' => (int)$_SESSION['olano_user']['id']]);
        $requestCounts = [];
        foreach ($requestCountsQuery->fetchAll() as $row) $requestCounts[(int)$row['logement_id']] = (int)$row['total'];
        foreach ($properties as &$property) $property['requests'] = $requestCounts[$property['id']] ?? 0;
        unset($property);
    } catch (Throwable $exception) { error_log('Olano listing request counts error: ' . $exception->getMessage()); }
    try {
        $viewCountsQuery = olanoDatabase()->prepare('SELECT v.logement_id, COUNT(*) AS total FROM vues_logements v JOIN logements l ON l.id = v.logement_id WHERE l.proprietaire_id = :owner GROUP BY v.logement_id');
        $viewCountsQuery->execute(['owner' => (int)$_SESSION['olano_user']['id']]);
        $viewCounts = [];
        foreach ($viewCountsQuery->fetchAll() as $row) $viewCounts[(int)$row['logement_id']] = (int)$row['total'];
        foreach ($properties as &$property) $property['views'] = $viewCounts[$property['id']] ?? 0;
        unset($property);
    } catch (Throwable $exception) { error_log('Olano listing view counts error: ' . $exception->getMessage()); }
}
$ownerMetrics = ['pending' => 0, 'accepted' => 0, 'confirmed_amount' => 0];
try {
    $metricQuery = olanoDatabase()->prepare("SELECT SUM(r.statut = 'demandee') AS pending, SUM(r.statut = 'acceptee') AS accepted, COALESCE(SUM(CASE WHEN p.statut = 'paye' THEN p.montant_net_proprietaire ELSE 0 END), 0) AS confirmed_amount FROM reservations r JOIN logements l ON l.id = r.logement_id LEFT JOIN paiements p ON p.reservation_id = r.id AND p.statut = 'paye' WHERE l.proprietaire_id = :owner");
    $metricQuery->execute(['owner' => (int)$_SESSION['olano_user']['id']]);
    $ownerMetrics = $metricQuery->fetch() ?: $ownerMetrics;
} catch (Throwable $exception) {
    error_log('Olano dashboard metrics error: ' . $exception->getMessage());
}
$withdrawals = [];
$withdrawalReadError = false;
$withdrawalBalance = (float)($ownerMetrics['confirmed_amount'] ?? 0);
$withdrawalReserved = 0.0;
try {
    $withdrawalRead = olanoDatabase()->prepare('SELECT id, montant, telephone_destination, operateur, statut, reference_paiement, note_admin, date_creation, date_traitement FROM retraits WHERE utilisateur_id = :user ORDER BY date_creation DESC LIMIT 20');
    $withdrawalRead->execute(['user' => (int)$_SESSION['olano_user']['id']]);
    $withdrawals = $withdrawalRead->fetchAll();
    $reservedQuery = olanoDatabase()->prepare("SELECT COALESCE(SUM(montant), 0) FROM retraits WHERE utilisateur_id = :user AND statut IN ('demandee','en_cours','payee')");
    $reservedQuery->execute(['user' => (int)$_SESSION['olano_user']['id']]);
    $withdrawalReserved = (float)$reservedQuery->fetchColumn();
} catch (Throwable $exception) {
    $withdrawalReadError = true;
    error_log('Olano owner withdrawals read error: ' . $exception->getMessage());
}
$withdrawalAvailable = max(0, $withdrawalBalance - $withdrawalReserved);
$withdrawalNotice = (string)($_SESSION['olano_withdrawal_error'] ?? '');
unset($_SESSION['olano_withdrawal_error']);
if (($_GET['retrait'] ?? '') === 'demande') $withdrawalNotice = 'Votre demande a été enregistrée. Le paiement sera effectué après vérification par Olano.';
$monthlyRevenue = [];
$monthNames = [1=>'janv.', 2=>'févr.', 3=>'mars', 4=>'avr.', 5=>'mai', 6=>'juin', 7=>'juil.', 8=>'août', 9=>'sept.', 10=>'oct.', 11=>'nov.', 12=>'déc.'];
$monthCursor = new DateTimeImmutable('first day of this month');
for ($offset = 5; $offset >= 0; $offset--) {
    $month = $monthCursor->modify('-' . $offset . ' months');
    $monthlyRevenue[$month->format('Y-m')] = ['label'=>$monthNames[(int)$month->format('n')], 'amount'=>0.0];
}
try {
    $monthStart = array_key_first($monthlyRevenue) . '-01';
    $monthEnd = $monthCursor->modify('first day of next month')->format('Y-m-d');
    $revenueQuery = olanoDatabase()->prepare("SELECT DATE_FORMAT(p.date_paiement, '%Y-%m') AS month_key, SUM(p.montant_net_proprietaire) AS total FROM paiements p JOIN reservations r ON r.id = p.reservation_id JOIN logements l ON l.id = r.logement_id WHERE l.proprietaire_id = :owner AND p.statut = 'paye' AND p.date_paiement >= :month_start AND p.date_paiement < :month_end GROUP BY month_key");
    $revenueQuery->execute(['owner'=>(int)$_SESSION['olano_user']['id'], 'month_start'=>$monthStart, 'month_end'=>$monthEnd]);
    foreach ($revenueQuery->fetchAll() as $monthTotal) if (isset($monthlyRevenue[$monthTotal['month_key']])) $monthlyRevenue[$monthTotal['month_key']]['amount'] = (float)$monthTotal['total'];
} catch (Throwable $exception) { error_log('Olano monthly revenue read error: ' . $exception->getMessage()); }
$monthlyMax = max(array_column($monthlyRevenue, 'amount') ?: [0]);
$notifications = [];
$unreadNotificationCount = 0;
try {
    $notificationQuery = olanoDatabase()->prepare('SELECT id, titre, message, lien, lu_at, date_creation FROM notifications WHERE utilisateur_id = :user_id ORDER BY date_creation DESC LIMIT 8');
    $notificationQuery->execute(['user_id' => (int)$_SESSION['olano_user']['id']]);
    $notifications = $notificationQuery->fetchAll();
    $unreadQuery = olanoDatabase()->prepare('SELECT COUNT(*) FROM notifications WHERE utilisateur_id = :user_id AND lu_at IS NULL');
    $unreadQuery->execute(['user_id' => (int)$_SESSION['olano_user']['id']]);
    $unreadNotificationCount = (int)$unreadQuery->fetchColumn();
} catch (Throwable $exception) { error_log('Olano notifications read error: ' . $exception->getMessage()); }
$requests = [];
require_once __DIR__ . '/config/durees.php';
try {
    $requestQuery = olanoDatabase()->prepare("SELECT r.id, r.date_debut, r.date_fin, r.unite_prix, r.voyageurs, r.statut, r.montant_estime, u.prenom, u.nom, l.titre FROM reservations r JOIN logements l ON l.id = r.logement_id JOIN utilisateurs u ON u.id = r.locataire_id WHERE l.proprietaire_id = :owner ORDER BY r.date_creation DESC LIMIT 8");
    $requestQuery->execute(['owner' => (int)$_SESSION['olano_user']['id']]);
    foreach ($requestQuery->fetchAll() as $request) {
        $units = olanoNombreUnites(strtotime($request['date_fin']) - strtotime($request['date_debut']), (string)$request['unite_prix'], new DateTimeImmutable($request['date_debut']), new DateTimeImmutable($request['date_fin']));
        $requests[] = [
            'id' => (int)$request['id'], 'name' => $request['prenom'] . ' ' . $request['nom'],
            'initials' => mb_strtoupper(mb_substr($request['prenom'], 0, 1) . mb_substr($request['nom'], 0, 1)),
            'property' => $request['titre'], 'date' => olanoFormatPlageReservation($request['date_debut'], $request['date_fin']),
            'duration' => $units . ' ' . olanoLibelleUnite((string)$request['unite_prix'], $units), 'status' => ['demandee' => 'À confirmer', 'acceptee' => 'Acceptée', 'refusee' => 'Refusée', 'annulee' => 'Annulée', 'terminee' => 'Terminée'][$request['statut']] ?? $request['statut'],
            'status_key' => $request['statut'], 'tone' => $request['statut'] === 'demandee' ? 'orange' : ($request['statut'] === 'acceptee' ? 'green' : 'blue'),
        ];
    }
} catch (Throwable $exception) {
    error_log('Olano dashboard reservation read error: ' . $exception->getMessage());
}
$reviews = [];
try {
    $reviewQuery = olanoDatabase()->prepare("SELECT a.note, a.commentaire, a.date_creation, u.prenom, u.nom, l.titre FROM avis a JOIN logements l ON l.id = a.logement_id JOIN utilisateurs u ON u.id = a.locataire_id WHERE l.proprietaire_id = :owner AND a.statut = 'publie' ORDER BY a.date_creation DESC LIMIT 10");
    $reviewQuery->execute(['owner' => (int)$_SESSION['olano_user']['id']]);
    $reviews = $reviewQuery->fetchAll();
} catch (Throwable $exception) { error_log('Olano dashboard reviews error: ' . $exception->getMessage()); }
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Espace <?= e($spaceLabel) ?> — Olano</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/dashboard.css?v=20261023-retraits" rel="stylesheet"><link href="assets/css/plan-badges.css" rel="stylesheet"><link href="assets/css/reservation-dashboard.css" rel="stylesheet"><link href="assets/css/notifications.css" rel="stylesheet"><link href="assets/css/dashboard-menu.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"><link href="assets/css/verification-admin.css" rel="stylesheet"></head>
<body class="dashboard-page">
<aside class="dash-sidebar" id="dashSidebar"><a class="navbar-brand brand dash-brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><div class="sidebar-label">ESPACE PROFESSIONNEL</div><nav class="dash-nav"><a class="dash-nav-link active" href="#overview"><i class="bi bi-grid-1x2"></i> Vue d’ensemble</a><a class="dash-nav-link" href="#annonces"><i class="bi bi-houses"></i> Mes logements <span class="nav-count"><?= $propertyCount ?></span></a><a class="dash-nav-link" href="messagerie.php"><i class="bi bi-chat-dots"></i> Messagerie</a><a class="dash-nav-link" href="reservations-professionnel.php"><i class="bi bi-calendar2-check"></i> Réservations <span class="nav-count hot"><?= (int)$ownerMetrics['pending'] ?></span></a><a class="dash-nav-link" href="#revenus"><i class="bi bi-wallet2"></i> Revenus</a><a class="dash-nav-link" href="#retraits"><i class="bi bi-cash-coin"></i> Retraits</a><a class="dash-nav-link" href="formules.php"><i class="bi bi-gem"></i> Abonnement</a><a class="dash-nav-link" href="#avis"><i class="bi bi-chat-square-heart"></i> Avis</a></nav><div class="sidebar-label tools-label">VOTRE COMPTE</div><nav class="dash-nav"><a class="dash-nav-link" href="#profil"><i class="bi bi-person-gear"></i> Mon profil</a><a class="dash-nav-link" href="contact.php?motif=assistance"><i class="bi bi-question-circle"></i> Centre d’aide</a><a class="dash-nav-link" href="deconnexion.php"><i class="bi bi-box-arrow-right"></i> Se déconnecter</a></nav><div class="sidebar-help"><span><i class="bi bi-stars"></i></span><strong>Besoin d’un coup de main ?</strong><small>Notre équipe est là pour vous.</small><a href="contact.php?motif=assistance">Contacter le support <i class="bi bi-arrow-up-right"></i></a></div><div class="sidebar-user"><span class="user-avatar"><?= e($ownerInitials) ?></span><span><strong><?= e($ownerName) ?></strong><small><?= e($spaceLabel) ?></small><?php if (isset($planLabels[$activePlan])): ?><a class="account-plan-badge <?= e($activePlan) ?>" href="formules.php"><i class="bi <?= $activePlan === 'premium' ? 'bi-stars' : 'bi-lightning-charge-fill' ?>"></i> <?= e($planLabels[$activePlan]) ?></a><?php endif; ?></span><details class="sidebar-user-options"><summary aria-label="Options du compte" title="Options du compte"><i class="bi bi-three-dots"></i></summary><div class="sidebar-user-menu"><a href="#profil"><i class="bi bi-person-gear"></i> Mon profil</a><a href="formules.php"><i class="bi bi-gem"></i> Mon abonnement</a><a href="contact.php?motif=assistance"><i class="bi bi-headset"></i> Contacter le support</a><a href="deconnexion.php"><i class="bi bi-box-arrow-right"></i> Se déconnecter</a></div></details></div></aside>
<div class="dash-main"><header class="dash-topbar"><button class="sidebar-toggle" id="sidebarToggle" aria-label="Ouvrir le menu"><i class="bi bi-list"></i></button><div class="topbar-breadcrumb"><a href="index.php">Olano</a><i class="bi bi-chevron-right"></i><span><?= e($spaceLabel) ?></span></div><div class="topbar-actions"><a class="view-site" href="index.php"><i class="bi bi-box-arrow-up-right"></i> Voir le site</a><button class="notification-button" id="notificationToggle" data-csrf="<?= e($_SESSION['olano_csrf']) ?>" type="button" aria-label="Notifications non lues : <?= $unreadNotificationCount ?>" aria-expanded="false" aria-controls="notificationPanel" title="Afficher les notifications"><i class="bi bi-bell"></i><?php if ($unreadNotificationCount > 0): ?><span class="notification-count"><?= $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount ?></span><?php endif; ?></button><section class="notification-panel" id="notificationPanel" aria-label="Notifications" hidden><div class="notification-panel-heading"><div><strong>Notifications</strong><small><?= $unreadNotificationCount ?> non lue<?= $unreadNotificationCount > 1 ? 's' : '' ?></small></div><?php if ($unreadNotificationCount > 0): ?><form method="post" action="notification-lire.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="action" value="tout_lire"><button type="submit">Tout lire</button></form><?php endif; ?></div><?php if (!$notifications): ?><p class="notification-empty">Aucune notification pour le moment.</p><?php else: ?><div class="notification-list"><?php foreach ($notifications as $notification): ?><form class="notification-item<?= $notification['lu_at'] === null ? ' unread' : '' ?>" method="post" action="notification-lire.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="notification_id" value="<?= (int)$notification['id'] ?>"><button type="submit"><span class="notification-item-icon"><i class="bi bi-calendar2-check"></i></span><span class="notification-item-copy"><strong><?= e($notification['titre']) ?></strong><small><?= e($notification['message']) ?></small><time><?= e(date('d/m/Y à H:i', strtotime($notification['date_creation']))) ?></time></span><?php if ($notification['lu_at'] === null): ?><i class="bi bi-circle-fill notification-unread-dot" aria-label="Non lue"></i><?php endif; ?></button></form><?php endforeach; ?></div><?php endif; ?></section><span class="topbar-avatar"><?= e($ownerInitials) ?></span></div></header>
<main class="dash-content" id="overview"><div class="dashboard-welcome"><div><span class="eyebrow">ESPACE PROFESSIONNEL · <?= date('d/m/Y') ?></span><h1>Bonjour <?= e($_SESSION['olano_user']['prenom']) ?> <span class="welcome-mark" aria-hidden="true"><i class="bi bi-sunrise"></i></span></h1><p>Voici ce qui se passe avec vos logements cette semaine.</p></div><a class="new-listing-button" href="publier-logement.php"><i class="bi bi-plus-lg"></i> Ajouter un logement</a></div>

<?php if (($_SESSION["olano_user"]["profil"] ?? "") === "proprietaire"): $verificationLabels = ["a_verifier"=>"Le compte doit être vérifié avant publication.", "en_attente"=>"Document reçu, analyse en cours.", "a_corriger"=>"Une correction est demandée pour votre document.", "verifie"=>"Votre compte propriétaire est vérifié."]; $verificationStatus = $accountProfile["verification_statut"] ?? "a_verifier"; ?><section class="owner-verification-banner <?= e($verificationStatus) ?>"><span><i class="bi bi-shield-check"></i><strong><?= e($verificationLabels[$verificationStatus] ?? "Vérification du compte") ?></strong><?php if ($verificationStatus === "a_corriger" && !empty($accountProfile["verification_note"])): ?><small><?= e($accountProfile["verification_note"]) ?></small><?php endif; ?></span><a href="verification-proprietaire.php"><?= $verificationStatus === "verifie" ? "Voir le statut" : "Ouvrir la vérification" ?> <i class="bi bi-arrow-right"></i></a></section><?php endif; ?><section class="metric-grid" aria-label="Indicateurs de votre activité"><article class="metric-card"><div class="metric-top"><span>Logements publiés</span><span class="metric-icon green"><i class="bi bi-houses"></i></span></div><strong class="metric-value"><?= (int)array_sum(array_map(fn($item) => $item['status_key'] === 'online' ? 1 : 0, $properties)) ?></strong><div class="metric-foot"><span>sur <?= $propertyCount ?> annonce<?= $propertyCount > 1 ? 's' : '' ?></span></div></article><article class="metric-card"><div class="metric-top"><span>Demandes à traiter</span><span class="metric-icon peach"><i class="bi bi-calendar2-check"></i></span></div><strong class="metric-value"><?= (int)$ownerMetrics['pending'] ?></strong><div class="metric-foot"><span>En attente de votre réponse</span></div></article><article class="metric-card"><div class="metric-top"><span>Réservations acceptées</span><span class="metric-icon blue"><i class="bi bi-check2-circle"></i></span></div><strong class="metric-value"><?= (int)$ownerMetrics['accepted'] ?></strong><div class="metric-foot"><span>Toutes périodes confondues</span></div></article><article class="metric-card"><div class="metric-top"><span>Revenus nets encaissés</span><span class="metric-icon yellow"><i class="bi bi-wallet2"></i></span></div><strong class="metric-value"><?= number_format((float)$ownerMetrics['confirmed_amount'], 0, ',', ' ') ?> <small>FCFA</small></strong><div class="metric-foot"><span>Après commission Olano</span></div></article></section>
<section class="dashboard-panels"><article class="dash-panel revenue-panel" id="revenus"><div class="panel-heading"><div><h2>Revenus encaissés</h2><p>Montants nets par mois de paiement, sur six mois.</p></div><i class="bi bi-wallet2"></i></div><div class="chart-summary"><strong><?= number_format((float)$ownerMetrics['confirmed_amount'], 0, ',', ' ') ?> <small>FCFA</small></strong></div><div class="monthly-revenue-chart" role="img" aria-label="Revenus nets des réservations payées, répartis selon le mois du paiement"><?php foreach ($monthlyRevenue as $monthData): $barHeight = $monthlyMax > 0 ? (int)round($monthData['amount'] / $monthlyMax * 100) : 0; ?><div class="monthly-revenue-column"><div class="monthly-revenue-track"><span class="monthly-revenue-fill" style="height:<?= $barHeight ?>%" title="<?= e(number_format($monthData['amount'], 0, ',', ' ')) ?> FCFA nets"></span></div><small><?= e($monthData['label']) ?></small></div><?php endforeach; ?></div><p class="revenue-chart-note">Montants nets regroupés par mois de paiement après commission Olano.</p></article><article class="dash-panel requests-panel" id="demandes"><div class="panel-heading"><div><h2>Demandes récentes <span class="requests-count"><?= count($requests) ?></span></h2><p>Ne laissez pas vos voyageurs attendre.</p></div><a href="reservations-professionnel.php" class="panel-more">Toutes les demandes <i class="bi bi-arrow-right"></i></a></div><div class="request-list"><?php if (!$requests): ?><div class="requests-empty">Aucune demande de réservation pour le moment.</div><?php endif; ?><?php foreach ($requests as $request): ?><div class="request-row"><span class="request-avatar <?= e($request['tone']) ?>"><?= e($request['initials']) ?></span><div class="request-info"><strong><?= e($request['name']) ?></strong><span><?= e($request['property']) ?></span><small><i class="bi bi-clock"></i> <?= e($request['date']) ?> · <?= e($request['duration']) ?></small></div><?php if ($request['status_key'] === 'demandee'): ?><div class="reservation-decisions"><form method="post" action="reservation-action.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>"><input type="hidden" name="action" value="accepter"><button class="decision-accept" aria-label="Accepter la demande de <?= e($request['name']) ?>"><i class="bi bi-check-lg"></i></button></form><form method="post" action="reservation-action.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>"><input type="hidden" name="action" value="refuser"><button class="decision-decline" aria-label="Refuser la demande de <?= e($request['name']) ?>"><i class="bi bi-x-lg"></i></button></form></div><?php else: ?><span class="request-status <?= e($request['tone']) ?>"><?= e($request['status']) ?></span><?php endif; ?></div><?php endforeach; ?></div></article></section>
<section class="dash-panel listings-panel" id="annonces"><div class="panel-heading"><div><h2>Vos logements <span class="listings-total"><?= $propertyCount ?></span></h2><p>Gérez vos annonces et suivez leur activité.</p></div><a class="panel-more" href="publier-logement.php"><i class="bi bi-plus-lg"></i> Ajouter</a></div><div class="table-responsive"><table class="property-table"><thead><tr><th>LOGEMENT</th><th>STATUT</th><th>PRIX</th><th>VUES</th><th>DEMANDES</th><th></th></tr></thead><tbody><?php if (!$properties): ?><tr><td colspan="6" class="empty-listing-cell">Vous n’avez pas encore publié de logement. <a href="publier-logement.php">Créer votre première annonce</a></td></tr><?php endif; ?><?php foreach ($properties as $property): ?><tr><td><div class="table-property"><img src="<?= !empty($property['is_local']) ? (!empty($property['image']) ? e($property['image']) : 'assets/images/logement-placeholder.svg') : 'https://images.unsplash.com/' . e($property['image']) . '?auto=format&fit=crop&w=180&q=75' ?>" alt=""><span><strong><?= e($property['name']) ?></strong><small><?= e($property['place']) ?></small></span></div></td><td><span class="status-pill <?= e($property['status_key']) ?>"><i></i><?= e($property['status']) ?></span></td><td class="table-price"><?= e($property['price']) ?><small><?= e($property['type']) ?></small></td><td><?= (int)$property['views'] ?></td><td><?= (int)$property['requests'] ?></td><td><a class="row-menu" href="modifier-logement.php?id=<?= (int)$property['id'] ?>" aria-label="Modifier cette annonce"><i class="bi bi-pencil-square"></i></a></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="dash-panel withdrawal-panel" id="retraits"><div class="panel-heading"><div><h2>Retirer mes revenus</h2><p>Solde calculé après commission Olano, à partir des paiements confirmés.</p></div><i class="bi bi-cash-coin"></i></div>
<?php if ($withdrawalNotice): ?><div class="profile-notice <?= ($_GET['retrait'] ?? '') === 'erreur' ? 'withdrawal-error' : '' ?>"><i class="bi bi-info-circle"></i><?= e($withdrawalNotice) ?></div><?php endif; ?>
<?php if ($withdrawalReadError): ?><div class="withdrawal-warning"><i class="bi bi-database-exclamation"></i> Importez la migration <strong>database/013_retraits.sql</strong> pour activer les demandes de retrait.</div><?php else: ?>
<div class="withdrawal-balance"><span>Disponible à demander</span><strong><?= number_format($withdrawalAvailable, 0, ',', ' ') ?> <small>FCFA</small></strong><small>Total net confirmé : <?= number_format($withdrawalBalance, 0, ',', ' ') ?> FCFA · demandes déjà réservées : <?= number_format($withdrawalReserved, 0, ',', ' ') ?> FCFA</small></div>
<form class="withdrawal-form" method="post" action="retrait-demander.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><label>Montant à retirer (FCFA)<input type="number" name="montant" min="1" max="<?= (int)floor($withdrawalAvailable) ?>" step="1" required <?= $withdrawalAvailable < 1 ? 'disabled' : '' ?>></label><label>Numéro de paiement mobile<input type="tel" name="telephone_destination" required minlength="8" maxlength="30" value="<?= e($accountProfile['telephone'] ?? '') ?>" placeholder="Ex. +229 01 00 00 00 00" <?= $withdrawalAvailable < 1 ? 'disabled' : '' ?>></label><label>Opérateur<select name="operateur" required <?= $withdrawalAvailable < 1 ? 'disabled' : '' ?>><option value="">Choisir un opérateur</option><option>MTN Mobile Money</option><option>Moov Money</option><option>Celtiis Cash</option><option>Autre</option></select></label><button class="new-listing-button" type="submit" <?= $withdrawalAvailable < 1 ? 'disabled' : '' ?>><i class="bi bi-arrow-up-right-circle"></i> Demander un retrait</button></form>
<p class="withdrawal-disclaimer">La demande ne déclenche pas un transfert automatique : l’équipe Olano vérifie le solde, effectue le paiement mobile, puis enregistre sa référence ici.</p>
<?php if ($withdrawals): ?><div class="withdrawal-history"><h3>Historique des demandes</h3><?php foreach ($withdrawals as $withdrawal): ?><article><div><strong><?= number_format((float)$withdrawal['montant'], 0, ',', ' ') ?> FCFA</strong><small><?= e($withdrawal['operateur']) ?> · <?= e($withdrawal['telephone_destination']) ?> · <?= e(date('d/m/Y', strtotime($withdrawal['date_creation']))) ?></small><?php if (!empty($withdrawal['reference_paiement'])): ?><small>Référence : <?= e($withdrawal['reference_paiement']) ?></small><?php endif; ?><?php if (!empty($withdrawal['note_admin'])): ?><small><?= e($withdrawal['note_admin']) ?></small><?php endif; ?></div><span class="withdrawal-status <?= e($withdrawal['statut']) ?>"><?= e(['demandee'=>'À traiter','en_cours'=>'En cours','payee'=>'Payée','refusee'=>'Refusée'][$withdrawal['statut']] ?? $withdrawal['statut']) ?></span></article><?php endforeach; ?></div><?php endif; ?>
<?php endif; ?></section><section class="dash-panel" id="avis"><div class="panel-heading"><div><h2>Avis des voyageurs</h2><p>Les retours laissés après un séjour terminé.</p></div><span class="requests-count"><?= count($reviews) ?></span></div><?php if (!$reviews): ?><div class="requests-empty">Aucun avis publié pour le moment. Les avis des clients apparaîtront ici après leur séjour.</div><?php else: ?><div class="request-list"><?php foreach ($reviews as $review): ?><article class="request-row"><span class="request-avatar green"><i class="bi bi-person"></i></span><div class="request-info"><strong><?= e($review['prenom'] . ' ' . $review['nom']) ?> <span class="review-stars" role="img" aria-label="Note <?= (int)$review['note'] ?> sur 5"><?php for ($star = 1; $star <= 5; $star++): ?><i class="bi <?= $star <= (int)$review['note'] ? 'bi-star-fill' : 'bi-star' ?>" aria-hidden="true"></i><?php endfor; ?></span></strong><span><?= e($review['titre']) ?></span><small><?= e($review['commentaire']) ?></small></div><time><?= e(date('d/m/Y', strtotime($review['date_creation']))) ?></time></article><?php endforeach; ?></div><?php endif; ?></section>
<section class="dash-panel" id="profil"><div class="panel-heading"><div><h2>Mon profil</h2><p>Mettez à jour vos coordonnées de compte.</p></div></div><?php if ($profileNotice || ($_GET['profil'] ?? '') === 'maj'): ?><div class="profile-notice"><i class="bi bi-info-circle"></i><?= e($profileNotice ?: 'Votre profil a bien été mis à jour.') ?></div><?php endif; ?><form method="post" action="dashboard-proprietaire.php#profil" class="professional-profile-form"><input type="hidden" name="action" value="update_profile"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><label>Prénom<input required minlength="2" name="prenom" value="<?= e($accountProfile['prenom']) ?>"></label><label>Nom<input required minlength="2" name="nom" value="<?= e($accountProfile['nom']) ?>"></label><label>E-mail<input required type="email" name="email" value="<?= e($accountProfile['email']) ?>"></label><label>Téléphone<input type="tel" maxlength="30" name="telephone" value="<?= e($accountProfile['telephone'] ?? '') ?>"></label><details class="professional-password"><summary>Modifier le mot de passe</summary><label>Mot de passe actuel<input type="password" name="current_password" autocomplete="current-password"></label><label>Nouveau mot de passe<input type="password" name="new_password" minlength="8" autocomplete="new-password"></label></details><button class="new-listing-button" type="submit">Enregistrer le profil</button></form><p class="profile-created">Compte créé le <?= e(date('d/m/Y', strtotime($accountProfile['date_creation']))) ?> · <?= e($spaceLabel) ?></p></section><footer class="dash-footer"><span>© <?= date('Y') ?> Olano · Espace <?= e($spaceLabel) ?></span><span>Besoin d’aide ? <a href="contact.php?motif=assistance">Contactez-nous</a></span></footer></main></div>
<div class="sidebar-scrim" id="sidebarScrim"></div><div class="toast-container position-fixed bottom-0 end-0 p-3"><div class="toast border-0 shadow" id="dashboardToast"><div class="toast-body"><i class="bi bi-info-circle me-2"></i><span>Votre espace Olano est à jour.</span></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="assets/js/dashboard.js"></script><script src="assets/js/notifications.js"></script></body></html>
