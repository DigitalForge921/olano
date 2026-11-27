<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || ($_SESSION['olano_user']['profil'] ?? '') !== 'proprietaire') {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$_SESSION['olano_verification_csrf'] ??= bin2hex(random_bytes(32));
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$error = '';
$status = 'a_verifier';
$note = '';
$pendingUploadPath = null;
$success = (($_GET['envoye'] ?? '') === '1');

try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $read = $pdo->prepare("SELECT verification_statut, verification_note FROM utilisateurs WHERE id = :id AND profil = 'proprietaire'");
    $read->execute(['id' => (int)$_SESSION['olano_user']['id']]);
    $account = $read->fetch();
    if (!$account) throw new RuntimeException('Compte propriétaire introuvable.');
    $status = (string)$account['verification_statut'];
    $note = (string)($account['verification_note'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['olano_verification_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Votre session a expiré. Rechargez la page puis réessayez.');
        }
        if (($_POST['consent'] ?? '') !== '1') throw new RuntimeException('Votre accord est nécessaire pour transmettre le justificatif à l’administration.');
        if (!in_array($status, ['a_verifier', 'a_corriger'], true)) {
            throw new RuntimeException('Votre demande est déjà en cours ou votre compte est vérifié.');
        }
        $file = $_FILES['justificatif'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Sélectionnez une pièce d’identité lisible au format JPG, PNG, WEBP ou PDF.');
        }
        if ((int)$file['size'] < 1 || (int)$file['size'] > 10 * 1024 * 1024) {
            throw new RuntimeException('Le justificatif doit peser 10 Mo au maximum.');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if (!is_uploaded_file($tmp)) throw new RuntimeException('Le fichier transmis n’est pas valide.');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $extensions = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp', 'application/pdf'=>'pdf'];
        if (!is_string($mime) || !isset($extensions[$mime])) {
            throw new RuntimeException('Utilisez uniquement un fichier JPG, PNG, WEBP ou PDF.');
        }
        $directory = __DIR__ . '/uploads/identites';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Le stockage sécurisé des justificatifs est indisponible.');
        }
        $filename = bin2hex(random_bytes(24)) . '.' . $extensions[$mime];
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($tmp, $destination)) throw new RuntimeException('Le justificatif n’a pas pu être enregistré.');
        $pendingUploadPath = $destination;
        @chmod($destination, 0600);
        $update = $pdo->prepare("UPDATE utilisateurs SET verification_statut = 'en_attente', verification_document = :document, verification_note = NULL, verification_date = NOW() WHERE id = :id AND profil = 'proprietaire' AND verification_statut IN ('a_verifier', 'a_corriger')");
        $update->execute(['document' => $filename, 'id' => (int)$_SESSION['olano_user']['id']]);
        if ($update->rowCount() !== 1) {
            @unlink($destination);
            $pendingUploadPath = null;
            throw new RuntimeException('La demande a changé. Rechargez la page avant de réessayer.');
        }
        $pendingUploadPath = null;
        $_SESSION['olano_verification_csrf'] = bin2hex(random_bytes(32));
        header('Location: verification-proprietaire.php?envoye=1');
        exit;
    }
} catch (Throwable $exception) {
    if ($pendingUploadPath && is_file($pendingUploadPath)) @unlink($pendingUploadPath);
    error_log('Olano owner verification page error: ' . $exception->getMessage());
    $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Impossible de charger la vérification. Importez database/014_verification_proprietaires.sql puis réessayez.';
}
$labels = ['a_verifier'=>'Justificatif à transmettre', 'en_attente'=>'Demande en cours d’examen', 'verifie'=>'Compte vérifié', 'a_corriger'=>'Justificatif à corriger'];
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Vérification du compte — Olano</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"><style>.verify-wrap{max-width:760px;margin:54px auto;padding:0 20px 70px}.verify-card{margin-top:22px;padding:28px;border:1px solid #e5e8df;border-radius:14px;background:#fff}.verify-card h1{font:800 30px Manrope,sans-serif;color:#253d30}.verify-card p{color:#667166}.verify-status{display:inline-flex;gap:8px;align-items:center;padding:9px 13px;border-radius:24px;background:#f2f5ef;color:#47684e;font-weight:700}.verify-warning{padding:13px 15px;border-radius:8px;background:#fbf4e8;color:#826238}.verify-error{padding:12px 14px;border-radius:8px;background:#fbefed;color:#934f45}.verify-form{display:grid;gap:14px;margin-top:22px}.verify-form input[type=file]{padding:11px;border:1px solid #dfe5dc;border-radius:7px}.verify-form button{justify-self:start;padding:11px 16px;border:0;border-radius:7px;background:#315b48;color:#fff;font-weight:700}.verify-note{white-space:pre-wrap;padding:13px;border-left:3px solid #d3b46c;background:#faf8f0;color:#5e5748}</style></head><body>
<nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><a class="btn btn-sm btn-outline-success" href="dashboard-proprietaire.php">Retour à mon espace</a></div></nav>
<main class="verify-wrap"><span class="eyebrow">SÉCURITÉ DU COMPTE</span><article class="verify-card"><span class="verify-status"><i class="bi bi-shield-check"></i><?= $e($labels[$status] ?? 'État indisponible') ?></span><h1 class="mt-3">Vérifiez votre compte propriétaire</h1><p>Transmettez une pièce d’identité lisible. Elle sera consultable uniquement par l’équipe d’administration pour vérifier votre compte.</p>
<?php if ($success): ?><div class="alert alert-success">Votre justificatif a été envoyé. Vous pourrez publier de nouvelles annonces après validation.</div><?php endif; ?>
<?php if ($error !== ''): ?><div class="verify-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
<?php if ($status === 'verifie'): ?><div class="alert alert-success">Votre compte est vérifié. Vous pouvez publier des annonces.</div>
<?php elseif ($status === 'en_attente'): ?><div class="verify-warning">Votre demande est en cours d’examen. Vous recevrez la décision dans votre espace.</div>
<?php else: ?>
<?php if ($status === 'a_corriger' && $note !== ''): ?><div class="verify-note"><strong>Correction demandée par l’administration</strong><br><?= $e($note) ?></div><?php endif; ?>
<form class="verify-form" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= $e($_SESSION['olano_verification_csrf']) ?>"><label for="justificatif"><strong>Pièce d’identité</strong><small class="d-block text-muted">Recto et verso dans un PDF ou une image lisible · JPG, PNG, WEBP ou PDF · 10 Mo maximum</small></label><input id="justificatif" name="justificatif" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required><label class="form-check"><input class="form-check-input" type="checkbox" name="consent" value="1" required><span class="form-check-label">J’autorise Olano à consulter ce document pour vérifier mon compte.</span></label><button type="submit"><i class="bi bi-send"></i> Envoyer pour vérification</button></form>
<?php endif; ?></article></main></body></html>
