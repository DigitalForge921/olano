<?php
declare(strict_types=1);

/** Termine la session d’un compte suspendu avant qu’une page protégée ne traite sa requête. */
function olanoVerifierCompteSessionActif(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['olano_user']['id'])) return;

    try {
        require_once __DIR__ . '/database.php';
        $check = olanoDatabase()->prepare('SELECT profil, statut FROM utilisateurs WHERE id = :id LIMIT 1');
        $check->execute(['id' => (int)$_SESSION['olano_user']['id']]);
        $account = $check->fetch();
        if ($account && $account['statut'] === 'actif' && $account['profil'] === ($_SESSION['olano_user']['profil'] ?? '')) return;

        unset($_SESSION['olano_user']);
        $_SESSION['olano_account_suspended'] = true;
        session_regenerate_id(true);
    } catch (Throwable $exception) {
        // Les pages protégées effectueront leur propre contrôle de base de données.
        error_log('Olano session account status check error: ' . $exception->getMessage());
    }
}

olanoVerifierCompteSessionActif();
