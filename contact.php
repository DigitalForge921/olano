<?php
declare(strict_types=1);
session_start();

$_SESSION['olano_contact_csrf'] ??= bin2hex(random_bytes(32));
$connectedUser = $_SESSION['olano_user'] ?? null;
$fields = [
    'prenom' => trim((string)($connectedUser['prenom'] ?? '')),
    'nom' => trim((string)($connectedUser['nom'] ?? '')),
    'email' => trim((string)($connectedUser['email'] ?? '')),
    'sujet' => '',
    'message' => '',
];
$contactMotif = (string)($_POST['motif'] ?? $_GET['motif'] ?? '');
if (!in_array($contactMotif, ['signalement', 'compte', 'assistance', 'annonce', 'paiement'], true)) $contactMotif = '';
$reportListingInput = trim((string)($_POST['logement_id'] ?? $_GET['logement'] ?? ''));
$reportListingId = null;
if (preg_match('/^(?:db-)?([1-9][0-9]*)$/', $reportListingInput, $reportMatch)) $reportListingId = (int)$reportMatch[1];
if ($contactMotif === 'compte') {
    $fields['sujet'] = 'Aide avec mon compte';
    $fields['message'] = 'Bonjour, j’ai besoin d’aide pour accéder à mon compte Olano.';
} elseif ($contactMotif === 'signalement') {
    $listingId = mb_substr(trim((string)($_GET['logement'] ?? '')), 0, 30);
    $listingTitle = mb_substr(trim((string)($_GET['titre'] ?? '')), 0, 120);
    $fields['sujet'] = 'Signalement d’une annonce';
    $fields['message'] = 'Bonjour, je souhaite signaler l’annonce ' . ($listingTitle !== '' ? '« ' . $listingTitle . ' »' : '') . ($listingId !== '' ? ' (référence ' . $listingId . ')' : '') . ".\n\nVoici le problème constaté :";
} elseif ($contactMotif === 'assistance') {
    $fields['sujet'] = 'Demande d’assistance';
} elseif ($contactMotif === 'annonce') {
    $listingId = mb_substr(trim((string)($_GET['logement'] ?? '')), 0, 30);
    $listingTitle = mb_substr(trim((string)($_GET['titre'] ?? '')), 0, 120);
    $fields['sujet'] = 'Question sur un logement';
    $fields['message'] = 'Bonjour, je souhaite obtenir des informations sur l’annonce ' . ($listingTitle !== '' ? '« ' . $listingTitle . ' »' : '') . ($listingId !== '' ? ' (référence ' . $listingId . ')' : '') . '.';
} elseif ($contactMotif === 'paiement') {
    $fields['sujet'] = 'Question sur un paiement';
    $fields['message'] = 'Bonjour, j’ai une question au sujet du règlement de ma réservation ou de mon abonnement.';
}
$errors = [];
$sent = ($_GET['envoye'] ?? '') === '1';
$databaseError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $key => $_) $fields[$key] = trim((string)($_POST[$key] ?? ''));

    if (!hash_equals($_SESSION['olano_contact_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Votre session a expiré. Rechargez la page et réessayez.';
    } elseif ((string)($_POST['website'] ?? '') !== '') {
        // Champ piège anti-robot : la soumission est ignorée sans révéler le mécanisme.
        header('Location: contact.php?envoye=1#contact-form');
        exit;
    } elseif (mb_strlen($fields['prenom']) < 2 || mb_strlen($fields['prenom']) > 80 || mb_strlen($fields['nom']) < 2 || mb_strlen($fields['nom']) > 100) {
        $errors[] = 'Indiquez votre prénom et votre nom.';
    } elseif (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($fields['email']) > 190) {
        $errors[] = 'Saisissez une adresse e-mail valide.';
    } elseif (mb_strlen($fields['sujet']) < 3 || mb_strlen($fields['sujet']) > 160) {
        $errors[] = 'Le sujet doit contenir entre 3 et 160 caractères.';
    } elseif (mb_strlen($fields['message']) < 10 || mb_strlen($fields['message']) > 5000) {
        $errors[] = 'Votre message doit contenir entre 10 et 5 000 caractères.';
    } elseif (isset($_SESSION['olano_contact_last_sent']) && time() - (int)$_SESSION['olano_contact_last_sent'] < 15) {
        $errors[] = 'Patientez quelques secondes avant d’envoyer un autre message.';
    } else {
        try {
            require_once __DIR__ . '/config/database.php';
            $pdo = olanoDatabase();
            $reportListingIdForDb = null;
            if ($contactMotif === 'signalement' && $reportListingId !== null) {
                $listingCheck = $pdo->prepare('SELECT id FROM logements WHERE id = :id');
                $listingCheck->execute(['id' => $reportListingId]);
                $reportListingIdForDb = $listingCheck->fetchColumn() ?: null;
            }
            $insert = $pdo->prepare('INSERT INTO messages_contact (utilisateur_id, nom, email, sujet, categorie, logement_id, message) VALUES (:user_id, :name, :email, :subject, :category, :listing_id, :message)');
            $insert->execute([
                'user_id' => isset($connectedUser['id']) ? (int)$connectedUser['id'] : null,
                'name' => $fields['prenom'] . ' ' . $fields['nom'],
                'email' => $fields['email'],
                'subject' => $fields['sujet'],
                'category' => $contactMotif === 'signalement' ? 'signalement' : 'contact',
                'listing_id' => $reportListingIdForDb,
                'message' => $fields['message'],
            ]);
            $_SESSION['olano_contact_last_sent'] = time();
            $_SESSION['olano_contact_csrf'] = bin2hex(random_bytes(32));
            header('Location: contact.php?envoye=1#contact-form');
            exit;
        } catch (Throwable $exception) {
            error_log('Olano contact form error: ' . $exception->getMessage());
            $databaseError = true;
        }
    }
}

$accountUrl = $connectedUser ? ([
    'locataire' => 'espace-locataire.php',
    'proprietaire' => 'dashboard-proprietaire.php',
    'agent' => 'dashboard-proprietaire.php',
    'administrateur' => 'administration.php',
][$connectedUser['profil'] ?? ''] ?? 'index.php') : 'connexion.php?mode=connexion';
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Contactez l’équipe Olano pour une question sur un logement, une réservation ou votre compte.">
  <title>Contact — Olano</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/contact.css" rel="stylesheet"><link href="assets/css/footer-layout.css" rel="stylesheet">
<link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head>
<body class="contact-page">
<nav class="navbar navbar-expand-lg site-nav">
  <div class="container-xl">
    <a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#contactNav" aria-label="Ouvrir le menu"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="contactNav">
      <div class="navbar-nav mx-auto nav-links"><a class="nav-link" href="index.php#logements">Explorer</a><a class="nav-link" href="index.php#comment-ca-marche">Comment ça marche</a><a class="nav-link" href="a-propos.php">À propos</a><a class="nav-link" href="index.php#hotes">Devenir hôte</a><a class="nav-link" href="formules.php">Formules</a><a class="nav-link active" href="contact.php">Contact</a></div>
      <div class="nav-actions"><a class="host-link" href="index.php#logements">Trouver un logement</a><a class="profile-btn" href="<?= $e($accountUrl) ?>" aria-label="<?= $connectedUser ? 'Mon espace' : 'Mon compte' ?>"><i class="bi <?= $connectedUser ? 'bi-person-check' : 'bi-person' ?>"></i></a></div>
    </div>
  </div>
</nav>
<main>
  <section class="contact-hero"><div class="container-xl contact-hero-inner"><span class="eyebrow"><i class="bi bi-chat-heart"></i> NOUS SOMMES À VOTRE ÉCOUTE</span><h1>Parlons de votre<br><em>projet de logement.</em></h1><p>Une question, un besoin d’aide ou une suggestion ? Écrivez-nous, l’équipe Olano vous répondra dès que possible.</p><a href="#contact-form" class="contact-hero-link">Écrire à Olano <i class="bi bi-arrow-down-right"></i></a><span class="contact-hero-mark" aria-hidden="true">olano.</span></div></section>
  <section class="contact-content"><div class="container-xl contact-grid">
    <aside class="contact-aside"><span class="eyebrow">COMMENT NOUS JOINDRE</span><h2>Un message, et on vous accompagne.</h2><p>Pour une demande de réservation, un compte ou une annonce, indiquez le sujet pour que nous puissions mieux vous orienter.</p><a class="contact-channel" href="#contact-form"><span class="contact-channel-icon"><i class="bi bi-envelope"></i></span><span><small>ÉCRIVEZ-NOUS</small><strong>Formulaire de contact</strong></span><i class="bi bi-arrow-up-right"></i></a><div class="contact-note"><i class="bi bi-shield-check"></i><span>Vos coordonnées servent uniquement à répondre à votre demande.</span></div></aside>
    <section class="contact-form-card" id="contact-form"><div class="contact-form-heading"><span class="eyebrow">FORMULAIRE DE CONTACT</span><h2>Comment pouvons-nous vous aider ?</h2><p>Les champs marqués d’un * sont obligatoires.</p></div>
      <?php if ($sent): ?><div class="contact-alert success" role="status"><i class="bi bi-check-circle-fill"></i><span><strong>Message envoyé.</strong> Il a bien été transmis à l’équipe Olano.</span></div><?php endif; ?>
      <?php if ($databaseError): ?><div class="contact-alert error" role="alert"><i class="bi bi-exclamation-circle-fill"></i><span>Le formulaire n’est pas encore activé. Importez <strong>database/012_messages_contact.sql</strong> dans la base <strong>olano</strong>, puis réessayez.</span></div><?php endif; ?>
      <?php if ($errors): ?><div class="contact-alert error" role="alert"><i class="bi bi-exclamation-circle-fill"></i><span><?= $e(implode(' ', $errors)) ?></span></div><?php endif; ?>
      <form method="post" action="contact.php#contact-form" class="contact-form" novalidate>
        <input type="hidden" name="motif" value="<?= $e($contactMotif) ?>"><input type="hidden" name="logement_id" value="<?= $e($reportListingInput) ?>">
        <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['olano_contact_csrf']) ?>">
        <div class="contact-honeypot" aria-hidden="true"><label for="website">Laissez ce champ vide</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
        <div class="contact-field-row"><label><span>PRÉNOM *</span><input required name="prenom" maxlength="80" autocomplete="given-name" value="<?= $e($fields['prenom']) ?>" placeholder="Votre prénom"></label><label><span>NOM *</span><input required name="nom" maxlength="100" autocomplete="family-name" value="<?= $e($fields['nom']) ?>" placeholder="Votre nom"></label></div>
        <label><span>ADRESSE E-MAIL *</span><input required type="email" name="email" maxlength="190" autocomplete="email" value="<?= $e($fields['email']) ?>" placeholder="vous@exemple.com"></label>
        <label><span>SUJET *</span><input required name="sujet" minlength="3" maxlength="160" value="<?= $e($fields['sujet']) ?>" placeholder="Ex. Question sur une réservation"></label>
        <label><span>VOTRE MESSAGE *</span><textarea required name="message" minlength="10" maxlength="5000" rows="6" placeholder="Expliquez-nous votre demande…"><?= $e($fields['message']) ?></textarea><small>10 caractères minimum · 5 000 maximum</small></label>
        <button type="submit">Envoyer mon message <i class="bi bi-arrow-right"></i></button><p class="contact-form-privacy"><i class="bi bi-lock"></i> Votre message est transmis de manière sécurisée.</p>
      </form>
    </section>
  </div></section>
</main>
<footer class="site-footer contact-footer"><div class="container-xl footer-main"><a class="brand footer-brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><p>Le bon logement, au bon moment.</p><div class="footer-links"><a href="index.php#logements">Explorer</a><a href="index.php#hotes">Devenir hôte</a><a href="a-propos.php">À propos</a><a href="contact.php">Contact</a></div></div><div class="container-xl footer-bottom"><span>© <?= date('Y') ?> Olano. Tous droits réservés.</span><span>Fait avec soin au Bénin <i class="bi bi-heart-fill"></i></span></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
