<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'] ?? '', ['proprietaire', 'agent', 'locataire'], true)) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$dashboard = $_SESSION['olano_user']['profil'] === 'locataire' ? 'espace-locataire.php' : 'dashboard-proprietaire.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    header('Location: ' . $dashboard . '?notification=erreur');
    exit;
}
require_once __DIR__ . '/config/database.php';
$userId = (int)$_SESSION['olano_user']['id'];
try {
    $pdo = olanoDatabase();
    if (($_POST['action'] ?? '') === 'tout_lire') {
        $statement = $pdo->prepare('UPDATE notifications SET lu_at = NOW() WHERE utilisateur_id = :user_id AND lu_at IS NULL');
        $statement->execute(['user_id' => $userId]);
        header('Location: ' . $dashboard . '?notification=lues');
        exit;
    }
    $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$notificationId) {
        header('Location: ' . $dashboard . '?notification=erreur');
        exit;
    }
    $select = $pdo->prepare('SELECT lien FROM notifications WHERE id = :id AND utilisateur_id = :user_id');
    $select->execute(['id' => $notificationId, 'user_id' => $userId]);
    $link = $select->fetchColumn();
    if (!is_string($link)) {
        header('Location: ' . $dashboard . '?notification=erreur');
        exit;
    }
    $mark = $pdo->prepare('UPDATE notifications SET lu_at = COALESCE(lu_at, NOW()) WHERE id = :id AND utilisateur_id = :user_id');
    $mark->execute(['id' => $notificationId, 'user_id' => $userId]);
    if (!preg_match('/^[a-zA-Z0-9_-]+\.php(?:\?[a-zA-Z0-9_=&-]+)?(?:#[a-zA-Z0-9_-]+)?$/', $link)) $link = $dashboard;
    header('Location: ' . $link);
} catch (Throwable $exception) {
    error_log('Olano notification update error: ' . $exception->getMessage());
    header('Location: ' . $dashboard . '?notification=erreur');
}
exit;
