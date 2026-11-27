<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || ($_SESSION['olano_user']['profil'] ?? '') !== 'administrateur') {
    header('Location: connexion.php?mode=connexion');
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_admin_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
        throw new RuntimeException('Votre session a expiré. Rechargez la page et réessayez.');
    }
    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $adminId = (int)$_SESSION['olano_user']['id'];
    if (!$userId || $userId === $adminId) throw new RuntimeException('Ce compte ne peut pas être supprimé depuis cette session.');

    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT prenom, nom, email, profil, verification_document FROM utilisateurs WHERE id = :id FOR UPDATE');
    $lock->execute(['id' => $userId]);
    $account = $lock->fetch();
    if (!$account) throw new RuntimeException('Ce compte n’existe plus.');
    if ($account['profil'] === 'administrateur') {
        $admins = (int)$pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE profil = 'administrateur'")->fetchColumn();
        if ($admins <= 1) throw new RuntimeException('Le dernier compte administrateur ne peut pas être supprimé.');
    }

    require_once __DIR__ . '/config/compte-suppression.php';
    $blockingRelations = olanoCompteBlocagesSuppression($pdo, [(int)$userId])[(int)$userId] ?? [];
    if ($blockingRelations) {
        $labels = ['avis'=>'des avis', 'logements'=>'des annonces', 'paiements'=>'des paiements', 'reservations'=>'des réservations', 'retraits'=>'des retraits', 'abonnements'=>'un abonnement payant'];
        $reasons = array_unique(array_map(static fn(string $table): string => $labels[$table] ?? 'des données d’historique', $blockingRelations));
        throw new RuntimeException('Suppression bloquée : ce compte possède ' . implode(', ', $reasons) . '. Suspendez le compte pour conserver cet historique.');
    }

    require_once __DIR__ . '/config/journal-admin.php';
    olanoJournalAdmin($pdo, 'compte_supprime', 'utilisateur', (int)$userId, ['profil' => $account['profil'], 'email' => $account['email']]);
    $delete = $pdo->prepare('DELETE FROM utilisateurs WHERE id = :id');
    $delete->execute(['id' => $userId]);
    if ($delete->rowCount() !== 1) throw new RuntimeException('Le compte n’a pas pu être supprimé.');
    $pdo->commit();
    if ($account['verification_document'] && preg_match('/^[a-f0-9]{48}\.(jpg|png|webp|pdf)$/', $account['verification_document'])) {
        @unlink(__DIR__ . '/uploads/identites/' . $account['verification_document']);
    }
    $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
    header('Location: administration.php?utilisateur=supprime#utilisateurs');
    exit;
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Olano admin user deletion error: ' . $exception->getMessage());
    $_SESSION['olano_user_delete_error'] = $exception instanceof RuntimeException ? $exception->getMessage() : 'Le compte n’a pas pu être supprimé. Importez les migrations 016 et vérifiez les dépendances en base.';
    header('Location: administration.php?utilisateur=erreur#utilisateurs');
    exit;
}
