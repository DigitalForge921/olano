<?php
session_start();
$mode = ($_POST['mode'] ?? $_GET['mode'] ?? 'connexion') === 'inscription' ? 'inscription' : 'connexion';
$profile = in_array($_POST['profil'] ?? $_GET['profil'] ?? '', ['locataire','proprietaire','agent'], true) ? ($_POST['profil'] ?? $_GET['profil']) : 'locataire';
$returnTo = (string)($_POST['next'] ?? $_GET['next'] ?? '');
if (!preg_match('/^(?:logement\.php\?id=(?:db-[1-9][0-9]*|[1-9][0-9]*)|reservation\.php\?reprendre=1|visite-demander\.php\?reprendre=1|messagerie\.php(?:\?logement=db-[1-9][0-9]*)?)$/', $returnTo)) $returnTo = '';
$_SESSION['olano_csrf'] ??= bin2hex(random_bytes(32));
$errors = [];
$old = ['prenom' => '', 'nom' => '', 'email' => ''];
$success = ($_GET['etat'] ?? '') === 'inscription';
if (($_GET['suspendu'] ?? '') === '1' || !empty($_SESSION['olano_account_suspended'])) $errors[] = 'Ce compte a été suspendu par l’administration. Contactez Olano pour obtenir de l’aide.';
unset($_SESSION['olano_account_suspended']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['prenom'] = trim((string)($_POST['prenom'] ?? ''));
    $old['nom'] = trim((string)($_POST['nom'] ?? ''));
    $old['email'] = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $csrf = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['olano_csrf'], $csrf)) {
        $errors[] = 'Votre session a expiré. Rechargez la page puis réessayez.';
    } elseif (empty($_POST['terms'])) {
        $errors[] = 'Vous devez accepter les conditions d’utilisation et la politique de confidentialité pour continuer.';
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Saisissez une adresse e-mail valide.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    } else {
        try {
            require_once __DIR__ . '/config/database.php';
            $pdo = olanoDatabase();
            if ($mode === 'inscription') {
                if (mb_strlen($old['prenom']) < 2 || mb_strlen($old['nom']) < 2) {
                    $errors[] = 'Saisissez votre prénom et votre nom (au moins 2 caractères chacun).';
                } else {
                    $verificationStatus = $profile === 'proprietaire' ? 'a_verifier' : 'non_concerne';
                    $statement = $pdo->prepare('INSERT INTO utilisateurs (prenom, nom, email, mot_de_passe, profil, verification_statut) VALUES (:prenom, :nom, :email, :mot_de_passe, :profil, :verification_statut)');
                    $statement->execute([
                        'prenom' => $old['prenom'],
                        'nom' => $old['nom'],
                        'email' => $old['email'],
                        'mot_de_passe' => password_hash($password, PASSWORD_DEFAULT),
                        'profil' => $profile,
                        'verification_statut' => $verificationStatus,
                    ]);
                    $newUserId = (int)$pdo->lastInsertId();
                    if (in_array($profile, ['proprietaire', 'agent'], true)) {
                        try {
                            $freePlan = $pdo->prepare("INSERT INTO abonnements (utilisateur_id, formule, periode, montant, statut, date_debut) VALUES (:user, 'gratuit', 'mensuel', 0, 'actif', CURDATE())");
                            $freePlan->execute(['user' => $newUserId]);
                        } catch (Throwable $subscriptionException) {
                            // L’inscription reste possible si la migration abonnements n’a pas encore été importée.
                            error_log('Olano initial free plan creation error: ' . $subscriptionException->getMessage());
                        }
                    }
                    try {
                        require_once __DIR__ . '/config/journal-evenement.php';
                        olanoJournalEvenement($pdo, $newUserId, 'compte_cree', 'utilisateur', $newUserId, ['profil' => $profile, 'verification' => $verificationStatus]);
                    } catch (Throwable $journalException) { error_log('Olano account creation journal error: ' . $journalException->getMessage()); }
                    session_regenerate_id(true);
                    $_SESSION['olano_user'] = ['id' => $newUserId, 'prenom' => $old['prenom'], 'nom' => $old['nom'], 'email' => $old['email'], 'profil' => $profile];
                    $_SESSION['olano_csrf'] = bin2hex(random_bytes(32));
                    $_SESSION['olano_reservation_csrf'] ??= bin2hex(random_bytes(32));
                    $destination = $returnTo && $profile === 'locataire' ? $returnTo : (in_array($profile, ['proprietaire', 'agent'], true) ? 'formules.php?bienvenue=1' : ($profile === 'locataire' ? 'espace-locataire.php' : 'index.php?bienvenue=1'));
                    header('Location: ' . $destination);
                    exit;
                }
            } else {
                $statement = $pdo->prepare('SELECT id, prenom, nom, email, mot_de_passe, profil, statut FROM utilisateurs WHERE email = :email LIMIT 1');
                $statement->execute(['email' => $old['email']]);
                $user = $statement->fetch();
                if (!$user || !password_verify($password, $user['mot_de_passe'])) {
                    $errors[] = 'E-mail ou mot de passe incorrect.';
                } elseif ($user['statut'] !== 'actif') {
                    $errors[] = 'Ce compte est suspendu. Contactez notre équipe pour obtenir de l’aide.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['olano_user'] = ['id' => (int)$user['id'], 'prenom' => $user['prenom'], 'nom' => $user['nom'], 'email' => $user['email'], 'profil' => $user['profil']];
                    $_SESSION['olano_csrf'] = bin2hex(random_bytes(32));
                    $_SESSION['olano_reservation_csrf'] ??= bin2hex(random_bytes(32));
                    $destination = $returnTo && $user['profil'] === 'locataire' ? $returnTo : (['proprietaire' => 'dashboard-proprietaire.php', 'agent' => 'dashboard-proprietaire.php', 'administrateur' => 'administration.php', 'locataire' => 'espace-locataire.php'][ $user['profil'] ] ?? 'index.php?connexion=1');
                    header('Location: ' . $destination);
                    exit;
                }
            }
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $errors[] = 'Un compte existe déjà avec cette adresse e-mail. Essayez de vous connecter.';
            } else {
                error_log('Olano database error: ' . $exception->getMessage());
                $errors[] = 'La base de données Olano n’est pas encore accessible. Démarrez MySQL dans XAMPP et importez database/schema.sql dans phpMyAdmin.';
            }
        } catch (Throwable $exception) {
            error_log('Olano account error: ' . $exception->getMessage());
            $errors[] = 'Une erreur est survenue. Vérifiez la configuration de PHP et réessayez.';
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $mode === 'inscription' ? 'Créer un compte' : 'Connexion' ?> — Olano</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/account.css" rel="stylesheet"><link href="assets/css/account-feedback.css" rel="stylesheet"><link href="assets/css/account-actions.css" rel="stylesheet">
<link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head>
<body class="account-page" data-start-mode="<?= $mode ?>" data-start-profile="<?= $profile ?>">
<nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><a class="account-back" href="index.php"><i class="bi bi-arrow-left"></i> Retour à l’accueil</a></div></nav>
<main class="account-layout"><section class="account-visual"><div class="account-visual-photo"></div><div class="account-visual-shade"></div><div class="account-visual-content"><span class="eyebrow light"><span></span> LE BON LOGEMENT, AU BON MOMENT</span><h1>Votre prochain<br><em>chez-vous</em><br>vous attend.</h1><p>Explorez, réservez et vivez le Bénin à votre façon.</p><div class="visual-proof"><span class="proof-avatars"><i class="bi bi-person-fill"></i><i class="bi bi-person-fill"></i><i class="bi bi-person-fill"></i></span><span>Une communauté qui grandit<br><strong>autour du logement</strong></span></div></div><span class="visual-caption">Cotonou, Bénin</span></section>
<section class="account-form-side"><div class="account-form-wrap"><div class="account-heading"><span class="eyebrow">BIENVENUE CHEZ OLANO</span><h2 id="formHeading">Ravi de vous revoir.</h2><p id="formSubheading">Connectez-vous pour continuer votre expérience.</p></div>
  <div class="account-tabs" role="tablist"><button class="account-tab <?= $mode === 'connexion' ? 'active' : '' ?>" data-mode="connexion" role="tab" aria-selected="<?= $mode === 'connexion' ? 'true' : 'false' ?>">Connexion</button><button class="account-tab <?= $mode === 'inscription' ? 'active' : '' ?>" data-mode="inscription" role="tab" aria-selected="<?= $mode === 'inscription' ? 'true' : 'false' ?>">Créer un compte</button></div>
  <?php if ($success): ?><div class="account-feedback success"><i class="bi bi-check-circle-fill"></i> Votre compte a été créé. Vous pouvez maintenant vous connecter.</div><?php endif; ?>
  <?php if ($errors): ?><div class="account-feedback error" role="alert"><i class="bi bi-exclamation-circle-fill"></i><span><?= htmlspecialchars(implode(' ', $errors), ENT_QUOTES, 'UTF-8') ?></span></div><?php endif; ?>
  <form class="account-form" id="accountForm" method="post" action="connexion.php" novalidate>
    <input type="hidden" name="mode" value="<?= $mode ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['olano_csrf'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="next" value="<?= htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8') ?>">
    <div class="name-fields signup-only"><label class="form-field"><span>PRÉNOM</span><input type="text" name="prenom" value="<?= htmlspecialchars($old['prenom'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Ex. Aïcha" autocomplete="given-name" minlength="2"></label><label class="form-field"><span>NOM</span><input type="text" name="nom" value="<?= htmlspecialchars($old['nom'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Ex. Adjanohoun" autocomplete="family-name" minlength="2"></label></div>
    <div class="signup-only role-selector"><span class="role-label">JE SOUHAITE</span><div class="role-options"><label class="role-option"><input type="radio" name="profil" value="locataire" <?= $profile === 'locataire' ? 'checked' : '' ?>><span><i class="bi bi-search-heart"></i><strong>Louer</strong><small>Je cherche un logement</small></span></label><label class="role-option"><input type="radio" name="profil" value="proprietaire" <?= $profile === 'proprietaire' ? 'checked' : '' ?>><span><i class="bi bi-house-add"></i><strong>Proposer</strong><small>Je publie un logement</small></span></label><label class="role-option"><input type="radio" name="profil" value="agent" <?= $profile === 'agent' ? 'checked' : '' ?>><span><i class="bi bi-briefcase"></i><strong>Gérer</strong><small>Je suis agent immobilier</small></span></label></div></div>
    <label class="form-field"><span>ADRESSE E-MAIL</span><div class="input-with-icon"><i class="bi bi-envelope"></i><input required type="email" name="email" value="<?= htmlspecialchars($old['email'], ENT_QUOTES, 'UTF-8') ?>" placeholder="vous@exemple.com" autocomplete="email"></div><small class="field-error">Saisissez une adresse e-mail valide.</small></label>
    <label class="form-field"><span>MOT DE PASSE</span><div class="input-with-icon"><i class="bi bi-lock"></i><input required type="password" name="password" placeholder="8 caractères minimum" autocomplete="current-password" minlength="8"><button type="button" class="password-toggle" aria-label="Afficher le mot de passe"><i class="bi bi-eye"></i></button></div><small class="field-error">Le mot de passe doit contenir au moins 8 caractères.</small></label>
    <div class="password-hint signup-only"><i class="bi bi-shield-check"></i> Utilisez au moins 8 caractères pour protéger votre compte.</div>
    <div class="form-options login-only"><label><input type="checkbox" name="remember"> Se souvenir de moi</label><a class="account-help-link" href="contact.php?motif=compte">Mot de passe oublié ?</a></div>
    <label class="terms-check"><input type="checkbox" name="terms" value="1" required <?= !empty($_POST['terms']) ? 'checked' : '' ?>><span>J’accepte les <a href="conditions.php">conditions d’utilisation</a> et la <a href="confidentialite.php">politique de confidentialité</a>.</span></label>
    <button class="account-submit" type="submit"><span id="submitLabel">Se connecter</span><i class="bi bi-arrow-right"></i></button>
  </form>
  <p class="account-switch" id="accountSwitch">Nouveau sur Olano ? <button data-switch-mode="inscription">Créer un compte</button></p>
  <p class="account-legal">En continuant, vous acceptez notre <a href="confidentialite.php">politique de confidentialité</a>.</p>
</div></section></main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="assets/js/account.js"></script>
</body></html>
