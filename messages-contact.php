<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || ($_SESSION['olano_user']['profil'] ?? '') !== 'administrateur') {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$_SESSION['olano_admin_csrf'] ??= bin2hex(random_bytes(32));
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$feedback = '';
$error = '';
$messages = [];
$reports = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_var($_POST['message_id'] ?? null, FILTER_VALIDATE_INT);
    $status = (string)($_POST['statut'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    if (!hash_equals($_SESSION['olano_admin_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        $feedback = 'Votre session a expiré. Rechargez la page et réessayez.';
    } elseif ($action === 'suspend_listing' && $id) {
        try {
            require_once __DIR__ . '/config/database.php';
            $pdo = olanoDatabase();
            $pdo->beginTransaction();
            $report = $pdo->prepare("SELECT logement_id FROM messages_contact WHERE id = :id AND categorie = 'signalement' FOR UPDATE");
            $report->execute(['id' => $id]);
            $listingId = $report->fetchColumn();
            if (!$listingId) throw new RuntimeException('Ce signalement ne correspond pas à une annonce enregistrée.');
            $suspend = $pdo->prepare("UPDATE logements SET statut = 'suspendu' WHERE id = :id AND statut = 'publie'");
            $suspend->execute(['id' => (int)$listingId]);
            if ($suspend->rowCount() !== 1) throw new RuntimeException('Cette annonce n’est plus publiée ou a déjà été suspendue.');
            $handled = $pdo->prepare("UPDATE messages_contact SET statut = 'traite', date_traitement = NOW() WHERE id = :id");
            $handled->execute(['id' => $id]);
            require_once __DIR__ . '/config/journal-admin.php';
            olanoJournalAdmin($pdo, 'annonce_suspendue_apres_signalement', 'logement', (int)$listingId, ['signalement_id' => (int)$id]);
            $pdo->commit();
            $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: messages-contact.php?etat=suspendu#signalements');
            exit;
        } catch (Throwable $exception) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
            error_log('Olano reported listing suspension error: ' . $exception->getMessage());
            $feedback = $exception instanceof RuntimeException ? $exception->getMessage() : 'Le signalement n’a pas pu être traité.';
        }
    } elseif (!$id || !in_array($status, ['nouveau', 'traite'], true)) {
        $feedback = 'Cette action n’est pas valide.';
    } else {
        try {
            require_once __DIR__ . '/config/database.php';
            $pdo = olanoDatabase();
            $pdo->beginTransaction();
            $update = $pdo->prepare('UPDATE messages_contact SET statut = :status, date_traitement = :handled_at WHERE id = :id');
            $update->execute(['status' => $status, 'handled_at' => $status === 'traite' ? date('Y-m-d H:i:s') : null, 'id' => $id]);
            require_once __DIR__ . '/config/journal-admin.php';
            olanoJournalAdmin($pdo, $status === 'traite' ? 'signalement_traite' : 'signalement_rouvert', 'signalement', (int)$id);
            $pdo->commit();
            header('Location: messages-contact.php?etat=maj');
            exit;
        } catch (Throwable $exception) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
            error_log('Olano admin contact update error: ' . $exception->getMessage());
            $error = 'La boîte de réception des signalements n’est pas activée. Importez les migrations 012 et 015.';
        }
    }
}

if (($_GET['etat'] ?? '') === 'maj') $feedback = 'État du message mis à jour.';
elseif (($_GET['etat'] ?? '') === 'suspendu') $feedback = 'Annonce suspendue et signalement marqué comme traité.';
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $allMessages = $pdo->query('SELECT m.id, m.nom, m.email, m.sujet, m.categorie, m.logement_id, m.message, m.statut, m.date_creation, l.titre AS logement_titre, l.statut AS logement_statut FROM messages_contact m LEFT JOIN logements l ON l.id = m.logement_id ORDER BY (m.statut = \'nouveau\') DESC, m.date_creation DESC')->fetchAll();
    $reports = array_values(array_filter($allMessages, static fn($message) => $message['categorie'] === 'signalement'));
    $messages = array_values(array_filter($allMessages, static fn($message) => $message['categorie'] !== 'signalement'));
} catch (Throwable $exception) {
    error_log('Olano admin contact read error: ' . $exception->getMessage());
    $error = 'La boîte de réception des signalements n’est pas activée. Importez database/015_signalements.sql après la migration 012.';
}
$newCount = count(array_filter([...$messages, ...$reports], static fn($message) => $message['statut'] === 'nouveau'));
$newReportCount = count(array_filter($reports, static fn($message) => $message['statut'] === 'nouveau'));
$totalMessageCount = count($messages) + count($reports);
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Messages de contact — Olano</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/contact.css" rel="stylesheet"><link href="assets/css/admin-messages.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"><link href="assets/css/admin-console.css?v=20261024-admin-pagination" rel="stylesheet"><link href="assets/css/verification-admin.css" rel="stylesheet"></head><body class="contact-inbox-page admin-page">
<nav class="navbar site-nav"><div class="container-xl"><button class="admin-menu-toggle" id="adminMenuToggle" type="button" aria-label="Ouvrir le menu" aria-expanded="false"><i class="bi bi-list"></i></button><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><div class="admin-nav-right"><a class="inbox-admin-link" href="administration.php"><i class="bi bi-arrow-left"></i> Administration</a><span class="admin-label"><i class="bi bi-shield-lock-fill"></i> <?= $newCount ?> nouveau<?= $newCount > 1 ? 'x' : '' ?></span><a href="deconnexion.php" aria-label="Se déconnecter"><i class="bi bi-box-arrow-right"></i></a></div></div></nav>
<div class="admin-shell"><aside class="admin-sidebar" id="adminSidebar"><div class="admin-sidebar-heading"><span>ESPACE ADMIN</span><strong>Gestion Olano</strong></div><nav aria-label="Menu administrateur"><a href="administration.php?page=overview#overview"><i class="bi bi-grid-1x2"></i><span>Vue d’ensemble</span></a><a href="administration.php?page=logements#logements"><i class="bi bi-buildings"></i><span>Annonces</span></a><a href="administration.php?page=reservations#reservations"><i class="bi bi-calendar2-check"></i><span>Réservations</span></a><a href="administration.php?page=utilisateurs#utilisateurs"><i class="bi bi-people"></i><span>Utilisateurs</span></a><a href="administration.php?page=finances#finances"><i class="bi bi-wallet2"></i><span>Finances</span></a><a href="administration.php?page=paiements#paiements"><i class="bi bi-receipt"></i><span>Paiements</span></a><a href="administration.php?page=abonnements#abonnements"><i class="bi bi-gem"></i><span>Abonnements</span></a><a href="messages-contact.php#signalements"><i class="bi bi-flag"></i><span>Signalements</span><b><?= $newReportCount ?></b></a><a class="is-current" href="messages-contact.php"><i class="bi bi-chat-left-text"></i><span>Messages</span><b><?= $newCount ?></b></a></nav><div class="admin-sidebar-bottom"><a href="index.php"><i class="bi bi-arrow-up-right-square"></i><span>Voir le site</span></a><a href="deconnexion.php"><i class="bi bi-box-arrow-right"></i><span>Déconnexion</span></a></div></aside><button class="admin-sidebar-backdrop" id="adminSidebarBackdrop" type="button" aria-label="Fermer le menu"></button>
<main class="inbox-main"><div class="inbox-heading"><div><span class="eyebrow">CENTRE DE CONTACT</span><h1>Messages reçus</h1><p>Les demandes envoyées depuis la page Contact apparaissent ici.</p></div><span class="inbox-count"><i class="bi bi-envelope"></i> <?= $totalMessageCount ?> message<?= $totalMessageCount > 1 ? 's' : '' ?></span></div>
<?php if ($feedback): ?><div class="inbox-feedback" role="status"><i class="bi bi-check-circle"></i><?= $e($feedback) ?></div><?php endif; ?>
<?php if (!$error && $reports): require __DIR__ . "/admin-signalements-section.php"; endif; ?><?php if ($error): ?><div class="inbox-feedback error" role="alert"><i class="bi bi-database-exclamation"></i><?= $e($error) ?></div><?php elseif (!$messages && !$reports): ?><section class="inbox-empty"><i class="bi bi-inbox"></i><h2>Aucun message pour le moment</h2><p>Les prochains messages du formulaire s’afficheront ici.</p></section><?php else: ?>
<section class="inbox-list"><?php foreach ($messages as $message): ?><article class="inbox-card <?= $message['statut'] === 'nouveau' ? 'is-new' : '' ?>"><div class="inbox-card-top"><div><span class="inbox-status <?= $e($message['statut']) ?>"><?= $message['statut'] === 'nouveau' ? 'Nouveau' : 'Traité' ?></span><h2><?= $e($message['sujet']) ?></h2></div><time><?= $e(date('d/m/Y · H:i', strtotime($message['date_creation']))) ?></time></div><div class="inbox-sender"><strong><?= $e($message['nom']) ?></strong><a href="mailto:<?= $e($message['email']) ?>"><?= $e($message['email']) ?></a></div><p class="inbox-message"><?= nl2br($e($message['message'])) ?></p><form method="post" class="inbox-action"><input type="hidden" name="csrf_token" value="<?= $e($_SESSION['olano_admin_csrf']) ?>"><input type="hidden" name="message_id" value="<?= (int)$message['id'] ?>"><input type="hidden" name="statut" value="<?= $message['statut'] === 'nouveau' ? 'traite' : 'nouveau' ?>"><button type="submit"><i class="bi <?= $message['statut'] === 'nouveau' ? 'bi-check2-circle' : 'bi-arrow-counterclockwise' ?>"></i> <?= $message['statut'] === 'nouveau' ? 'Marquer comme traité' : 'Rouvrir le message' ?></button></form></article><?php endforeach; ?></section><?php endif; ?></main>
</div><script src="assets/js/admin-console.js"></script></body></html>
