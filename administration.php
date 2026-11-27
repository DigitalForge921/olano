<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || $_SESSION['olano_user']['profil'] !== 'administrateur') {
    header('Location: connexion.php?mode=connexion');
    exit;
}
$_SESSION['olano_admin_csrf'] ??= bin2hex(random_bytes(32));
$feedback = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    if (!hash_equals($_SESSION['olano_admin_csrf'], $csrf)) {
        $feedback = 'Votre session a expiré. Rechargez la page et réessayez.';
    } elseif ($action === 'update_user') {
        $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $firstName = trim((string)($_POST['prenom'] ?? ''));
        $lastName = trim((string)($_POST['nom'] ?? ''));
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['telephone'] ?? ''));
        $profile = (string)($_POST['profil'] ?? '');
        if (!$userId || mb_strlen($firstName) < 2 || mb_strlen($firstName) > 80 || mb_strlen($lastName) < 2 || mb_strlen($lastName) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || mb_strlen($phone) > 30 || !in_array($profile, ['locataire', 'proprietaire', 'agent', 'administrateur'], true)) {
            $feedback = 'Vérifiez le prénom, le nom, l’adresse e-mail, le téléphone et le profil.';
        } else {
            try {
                require_once __DIR__ . '/config/database.php';
                require_once __DIR__ . '/config/journal-admin.php';
                $pdo = olanoDatabase();
                $pdo->beginTransaction();
                $lockUser = $pdo->prepare('SELECT prenom, nom, email, telephone, profil FROM utilisateurs WHERE id = :id FOR UPDATE');
                $lockUser->execute(['id' => $userId]);
                $before = $lockUser->fetch();
                if (!$before) throw new RuntimeException('Ce compte n’existe plus.');
                if ($userId === (int)$_SESSION['olano_user']['id'] && $profile !== 'administrateur') throw new RuntimeException('Vous ne pouvez pas retirer votre propre profil administrateur.');
                if ($before['profil'] === 'administrateur' && $profile !== 'administrateur') {
                    $admins = $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE profil = 'administrateur' AND statut = 'actif'")->fetchColumn();
                    if ((int)$admins <= 1 && $before['profil'] !== $profile) throw new RuntimeException('Le dernier administrateur ne peut pas perdre ce profil.');
                }
                $saveUser = $pdo->prepare('UPDATE utilisateurs SET prenom = :prenom, nom = :nom, email = :email, telephone = :telephone, profil = :profil WHERE id = :id');
                $saveUser->execute(['prenom' => $firstName, 'nom' => $lastName, 'email' => $email, 'telephone' => $phone !== '' ? $phone : null, 'profil' => $profile, 'id' => $userId]);
                olanoJournalAdmin($pdo, 'compte_modifie', 'utilisateur', (int)$userId, ['avant' => $before, 'apres' => ['prenom' => $firstName, 'nom' => $lastName, 'email' => $email, 'telephone' => $phone, 'profil' => $profile]]);
                $pdo->commit();
                if ($userId === (int)$_SESSION['olano_user']['id']) {
                    $_SESSION['olano_user']['prenom'] = $firstName;
                    $_SESSION['olano_user']['nom'] = $lastName;
                    $_SESSION['olano_user']['email'] = $email;
                    $_SESSION['olano_user']['profil'] = $profile;
                }
                $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: administration.php?page=utilisateurs&utilisateur=modifie#utilisateurs');
                exit;
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Olano admin user edit error: ' . $exception->getMessage());
                $feedback = $exception instanceof PDOException && (int)($exception->errorInfo[1] ?? 0) === 1062 ? 'Cette adresse e-mail est déjà utilisée.' : ($exception instanceof RuntimeException ? $exception->getMessage() : 'Le compte n’a pas pu être modifié.');
            }
        }
    } elseif (in_array($action, ['suspend_user', 'activate_user'], true)) {
        $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $newUserStatus = $action === 'suspend_user' ? 'suspendu' : 'actif';
        if (!$userId) {
            $feedback = 'Ce compte utilisateur est invalide.';
        } elseif ($userId === (int)$_SESSION['olano_user']['id'] && $newUserStatus === 'suspendu') {
            $feedback = 'Vous ne pouvez pas suspendre votre propre compte administrateur.';
        } else {
            try {
                require_once __DIR__ . '/config/database.php';
                $pdo = olanoDatabase();
                $pdo->beginTransaction();
                $accountLock = $pdo->prepare('SELECT profil, statut FROM utilisateurs WHERE id = :id FOR UPDATE');
                $accountLock->execute(['id' => $userId]);
                $targetAccount = $accountLock->fetch();
                if (!$targetAccount) throw new RuntimeException('Ce compte n’existe plus.');
                if ($targetAccount['profil'] === 'administrateur' && $newUserStatus === 'suspendu') {
                    $adminCount = $pdo->prepare("SELECT COUNT(*) FROM utilisateurs WHERE profil = 'administrateur' AND statut = 'actif' AND id <> :id");
                    $adminCount->execute(['id' => $userId]);
                    if ((int)$adminCount->fetchColumn() < 1) throw new RuntimeException('Le dernier compte administrateur actif ne peut pas être suspendu.');
                }
                $updateAccount = $pdo->prepare('UPDATE utilisateurs SET statut = :new_status WHERE id = :id AND statut <> :old_status');
                $updateAccount->execute(['new_status' => $newUserStatus, 'old_status' => $newUserStatus, 'id' => $userId]);
                $changed = $updateAccount->rowCount() > 0;
                if ($changed) {
                    require_once __DIR__ . '/config/journal-admin.php';
                    olanoJournalAdmin($pdo, $newUserStatus === 'suspendu' ? 'compte_suspendu' : 'compte_reactive', 'utilisateur', (int)$userId, ['profil' => $targetAccount['profil']]);
                }
                $pdo->commit();
                $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
                $result = $changed ? $newUserStatus : 'inchangé';
                header('Location: administration.php?utilisateur=' . rawurlencode($result) . '#utilisateurs');
                exit;
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Olano admin user status update error: ' . $exception->getMessage());
                $feedback = $exception instanceof RuntimeException ? $exception->getMessage() : 'Le statut du compte n’a pas pu être modifié.';
            }
        }
    } elseif ($action === 'save_plan_settings') {
        $monthlyValues = is_array($_POST['monthly'] ?? null) ? $_POST['monthly'] : [];
        $commissionValues = is_array($_POST['commission'] ?? null) ? $_POST['commission'] : [];
        $validPlanSettings = true;
        foreach (['gratuit', 'standard', 'premium'] as $planKey) {
            $monthly = filter_var($monthlyValues[$planKey] ?? null, FILTER_VALIDATE_FLOAT);
            $commissionRate = filter_var($commissionValues[$planKey] ?? null, FILTER_VALIDATE_FLOAT);
            if ($monthly === false || $monthly < 0 || $monthly > 100000000 || ($planKey === 'gratuit' && $monthly != 0) || $commissionRate === false || $commissionRate < 0 || $commissionRate > 30) $validPlanSettings = false;
        }
        if (!$validPlanSettings) {
            $feedback = 'Vérifiez les tarifs et taux : tarif de base gratuit à 0 FCFA, commission entre 0 et 30 %.';
        } else {
            try {
                require_once __DIR__ . '/config/database.php';
                require_once __DIR__ . '/config/journal-admin.php';
                $pdo = olanoDatabase();
                $pdo->beginTransaction();
                $savePlan = $pdo->prepare('INSERT INTO parametres_formules (formule, montant_mensuel, commission_taux) VALUES (:plan, :monthly, :commission) ON DUPLICATE KEY UPDATE montant_mensuel = VALUES(montant_mensuel), commission_taux = VALUES(commission_taux)');
                foreach (['gratuit', 'standard', 'premium'] as $planKey) {
                    $savePlan->execute(['plan' => $planKey, 'monthly' => (float)$monthlyValues[$planKey], 'commission' => (float)$commissionValues[$planKey]]);
                }
                olanoJournalAdmin($pdo, 'formules_tarifs_modifies', 'parametres', null);
                $pdo->commit();
                $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: administration.php?formules=maj#finances');
                exit;
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Olano admin plan settings error: ' . $exception->getMessage());
                $feedback = 'Les tarifs n’ont pas pu être enregistrés. Vérifiez les migrations 016 et 018.';
            }
        }
    } elseif (in_array($action, ['add_category', 'toggle_category', 'edit_category', 'delete_category'], true)) {
        $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
        $categoryName = trim((string)($_POST['category_name'] ?? ''));
        if ((in_array($action, ['add_category', 'edit_category'], true) && (mb_strlen($categoryName) < 2 || mb_strlen($categoryName) > 60 || preg_match('/[\x00-\x1F]/u', $categoryName))) || (in_array($action, ['toggle_category', 'edit_category', 'delete_category'], true) && !$categoryId)) {
            $feedback = 'Saisissez un nom de catégorie de 2 à 60 caractères ou sélectionnez une catégorie valide.';
        } else {
            try {
                require_once __DIR__ . '/config/database.php';
                require_once __DIR__ . '/config/journal-admin.php';
                $pdo = olanoDatabase();
                $pdo->beginTransaction();
                if ($action === 'add_category') {
                    $insertCategory = $pdo->prepare('INSERT INTO categories_logements (nom) VALUES (:nom)');
                    $insertCategory->execute(['nom' => $categoryName]);
                    $categoryId = (int)$pdo->lastInsertId();
                    olanoJournalAdmin($pdo, 'categorie_ajoutee', 'categorie', $categoryId, ['nom' => $categoryName]);
                } elseif ($action === 'toggle_category') {
                    $lockCategory = $pdo->prepare('SELECT nom, actif FROM categories_logements WHERE id = :id FOR UPDATE');
                    $lockCategory->execute(['id' => $categoryId]);
                    $category = $lockCategory->fetch();
                    if (!$category) throw new RuntimeException('Cette catégorie n’existe plus.');
                    $nextActive = (int)!((int)$category['actif']);
                    $changeCategory = $pdo->prepare('UPDATE categories_logements SET actif = :active WHERE id = :id');
                    $changeCategory->execute(['active' => $nextActive, 'id' => $categoryId]);
                    olanoJournalAdmin($pdo, $nextActive ? 'categorie_reactivee' : 'categorie_desactivee', 'categorie', (int)$categoryId, ['nom' => $category['nom']]);
                } elseif ($action === 'edit_category') {
                    $lockCategory = $pdo->prepare('SELECT nom FROM categories_logements WHERE id = :id FOR UPDATE');
                    $lockCategory->execute(['id' => $categoryId]);
                    $category = $lockCategory->fetch();
                    if (!$category) throw new RuntimeException('Cette catégorie n’existe plus.');
                    $renameCategory = $pdo->prepare('UPDATE categories_logements SET nom = :nom WHERE id = :id');
                    $renameCategory->execute(['nom' => $categoryName, 'id' => $categoryId]);
                    $renameListings = $pdo->prepare('UPDATE logements SET type = :new_name WHERE type = :old_name');
                    $renameListings->execute(['new_name' => $categoryName, 'old_name' => $category['nom']]);
                    olanoJournalAdmin($pdo, 'categorie_modifiee', 'categorie', (int)$categoryId, ['ancien_nom' => $category['nom'], 'nouveau_nom' => $categoryName, 'annonces_mises_a_jour' => $renameListings->rowCount()]);
                } else {
                    $lockCategory = $pdo->prepare('SELECT nom FROM categories_logements WHERE id = :id FOR UPDATE');
                    $lockCategory->execute(['id' => $categoryId]);
                    $category = $lockCategory->fetch();
                    if (!$category) throw new RuntimeException('Cette catégorie n’existe plus.');
                    $usageQuery = $pdo->prepare('SELECT COUNT(*) FROM logements WHERE type = :category');
                    $usageQuery->execute(['category' => $category['nom']]);
                    $usageCount = (int)$usageQuery->fetchColumn();
                    if ($usageCount > 0) throw new RuntimeException('Suppression impossible : ' . $usageCount . ' annonce(s) utilisent encore cette catégorie. Désactivez-la ou modifiez d’abord ces annonces.');
                    $pdo->prepare('DELETE FROM categories_logements WHERE id = :id')->execute(['id' => $categoryId]);
                    olanoJournalAdmin($pdo, 'categorie_supprimee', 'categorie', (int)$categoryId, ['nom' => $category['nom']]);
                }
                $pdo->commit();
                $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
                $categoryResult = ['add_category' => 'ajoutee', 'edit_category' => 'modifiee', 'delete_category' => 'supprimee', 'toggle_category' => 'etat'][$action] ?? 'ok';
                header('Location: administration.php?page=categories&categorie=' . $categoryResult . '#categories');
                exit;
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Olano admin category action error: ' . $exception->getMessage());
                $feedback = $exception instanceof PDOException && $exception->getCode() === '23000' ? 'Cette catégorie existe déjà.' : ($exception instanceof RuntimeException ? $exception->getMessage() : 'La catégorie n’a pas pu être modifiée. Vérifiez les migrations 016 et 017.');
            }
        }
    } elseif ($action === 'verify_owner') {
        $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $decision = (string)($_POST['decision'] ?? '');
        $note = trim((string)($_POST['verification_note'] ?? ''));
        if (!$userId || !in_array($decision, ['verifie', 'a_corriger'], true) || ($decision === 'a_corriger' && ($note === '' || mb_strlen($note) > 500))) {
            $feedback = 'Choisissez une décision valide et indiquez le motif de correction (500 caractères maximum).';
        } else {
            try {
                require_once __DIR__ . '/config/database.php';
                $pdo = olanoDatabase();
                $pdo->beginTransaction();
                $documentQuery = $pdo->prepare("SELECT verification_document FROM utilisateurs WHERE id = :id AND profil = 'proprietaire' AND verification_statut = 'en_attente'");
                $documentQuery->execute(['id' => $userId]);
                $documentName = $documentQuery->fetchColumn();
                if (!$documentName) throw new RuntimeException('Cette demande a déjà été traitée ou le justificatif est indisponible.');
                $update = $pdo->prepare("UPDATE utilisateurs SET verification_statut = :decision, verification_note = :note, verification_document = NULL, verification_date = NOW() WHERE id = :id AND profil = 'proprietaire' AND verification_statut = 'en_attente'");
                $update->execute(['decision' => $decision, 'note' => $decision === 'a_corriger' ? $note : null, 'id' => $userId]);
                if ($update->rowCount() !== 1) throw new RuntimeException('Cette demande a déjà été traitée ou le justificatif est indisponible.');
                require_once __DIR__ . '/config/journal-admin.php';
                olanoJournalAdmin($pdo, $decision === 'verifie' ? 'proprietaire_verifie' : 'correction_verification_demandee', 'utilisateur', (int)$userId, $decision === 'a_corriger' ? ['motif' => $note] : []);
                $pdo->commit();
                if (preg_match('/^[a-f0-9]{48}\\.(jpg|png|webp|pdf)$/', (string)$documentName)) @unlink(__DIR__ . '/uploads/identites/' . $documentName);
                try {
                    require_once __DIR__ . '/config/notifications.php';
                    $isVerified = $decision === 'verifie';
                    olanoCreateNotification($pdo, (int)$userId, null, $isVerified ? 'compte_verifie' : 'verification_a_corriger', $isVerified ? 'Compte propriétaire vérifié' : 'Correction demandée', $isVerified ? 'Votre compte propriétaire est vérifié. Vous pouvez maintenant publier des annonces.' : 'Votre justificatif doit être corrigé : ' . $note, 'verification-proprietaire.php');
                } catch (Throwable $notificationException) {
                    error_log('Olano owner verification notification error: ' . $notificationException->getMessage());
                }
                $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: administration.php?verification=' . $decision . '#verification');
                exit;
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Olano admin owner verification action error: ' . $exception->getMessage());
                $feedback = $exception instanceof RuntimeException ? $exception->getMessage() : ($exception instanceof PDOException && (int)($exception->errorInfo[1] ?? 0) === 1146 ? 'La table du journal d’activité manque. Importez 016_journal_activite_admin.sql puis réessayez.' : 'La décision de vérification n’a pas pu être enregistrée. Vérifiez les migrations 014 et 016.');
            }
        }
    } else {
      $listingId = filter_var($_POST['listing_id'] ?? null, FILTER_VALIDATE_INT);
      if (!$listingId || !in_array($action, ['approve', 'reject'], true)) {
        $feedback = 'Cette action n’est pas valide.';
      } else {
        try {
            require_once __DIR__ . '/config/database.php';
            $pdo = olanoDatabase();
            $pdo->beginTransaction();
            $newStatus = $action === 'approve' ? 'publie' : 'suspendu';
            $statement = $pdo->prepare("UPDATE logements SET statut = :status WHERE id = :id AND statut = 'en_attente'");
                        $statement->execute(['status' => $newStatus, 'id' => $listingId]);
            if ($statement->rowCount()) {
                require_once __DIR__ . '/config/journal-admin.php';
                olanoJournalAdmin($pdo, $action === 'approve' ? 'annonce_approuvee' : 'annonce_renvoyee_pour_correction', 'logement', (int)$listingId);
                $pdo->commit();
                try {
                    $ownerQuery = $pdo->prepare('SELECT proprietaire_id, titre FROM logements WHERE id = :id');
                    $ownerQuery->execute(['id' => $listingId]);
                    $listing = $ownerQuery->fetch();
                    if ($listing) {
                        require_once __DIR__ . '/config/notifications.php';
                        $approved = $action === 'approve';
                        olanoCreateNotification($pdo, (int)$listing['proprietaire_id'], null, $approved ? 'annonce_publiee' : 'annonce_a_corriger', $approved ? 'Annonce publiée' : 'Annonce à corriger', $approved ? 'Votre annonce « ' . $listing['titre'] . ' » est maintenant visible.' : 'Votre annonce « ' . $listing['titre'] . ' » doit être corrigée avant publication.', 'dashboard-proprietaire.php#annonces');
                    }
                } catch (Throwable $notificationException) { error_log('Olano moderation notification error: ' . $notificationException->getMessage()); }
                $_SESSION['olano_admin_csrf'] = bin2hex(random_bytes(32));
                header('Location: administration.php?etat=' . $newStatus);
                exit;
            }

            $pdo->commit();

            $feedback = 'Cette annonce a déjà été traitée ou n’existe plus.';
        } catch (Throwable $exception) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
            error_log('Olano admin moderation error: ' . $exception->getMessage());
            $feedback = 'Impossible de mettre à jour cette annonce. Vérifiez la connexion à la base de données.';
        }
      }
    }
}
if (!$feedback) {
    $state = $_GET['etat'] ?? '';
    $feedback = $state === 'publie' ? 'Annonce approuvée et publiée.' : ($state === 'suspendu' ? 'Annonce renvoyée au propriétaire pour correction.' : '');
    if (($_GET['abonnement'] ?? '') === 'active') $feedback = 'Formule activée. La période commence aujourd’hui.';
    elseif (($_GET['abonnement'] ?? '') === 'erreur') $feedback = 'La formule n’a pas pu être activée. Vérifiez le paiement et importez les migrations abonnements.';
    if (($_GET['retrait'] ?? '') === 'paye') $feedback = 'Retrait enregistré comme payé. La référence du transfert est conservée.';
    elseif (($_GET['retrait'] ?? '') === 'refuse') $feedback = 'Demande de retrait refusée. Le montant est de nouveau disponible pour l’hôte.';
    elseif (($_GET['retrait'] ?? '') === 'erreur') $feedback = (string)($_SESSION['olano_withdrawal_admin_error'] ?? 'Le retrait n’a pas pu être traité.');
    if (($_GET['utilisateur'] ?? '') === 'actif') $feedback = 'Compte réactivé. Le titulaire peut se reconnecter.';
    elseif (($_GET['utilisateur'] ?? '') === 'modifie') $feedback = 'Les informations du compte ont été mises à jour.';
    elseif (($_GET['utilisateur'] ?? '') === 'suspendu') $feedback = 'Compte suspendu. Les prochaines connexions seront refusées.';
    elseif (($_GET['utilisateur'] ?? '') === 'inchangé') $feedback = 'Le compte avait déjà ce statut.';
    elseif (($_GET['utilisateur'] ?? '') === 'supprime') $feedback = 'Le compte a été supprimé. Les actions antérieures restent dans le journal.';
    elseif (($_GET['utilisateur'] ?? '') === 'erreur') $feedback = (string)($_SESSION['olano_user_delete_error'] ?? 'Le compte n’a pas pu être supprimé.');
    if (($_GET['verification'] ?? '') === 'verifie') $feedback = 'Compte propriétaire vérifié. La publication est maintenant autorisée.';
    if (($_GET['categorie'] ?? '') === 'ajoutee') $feedback = 'La catégorie a été ajoutée.';
    elseif (($_GET['categorie'] ?? '') === 'modifiee') $feedback = 'Le nom de la catégorie et celui des annonces associées ont été mis à jour.';
    elseif (($_GET['categorie'] ?? '') === 'supprimee') $feedback = 'La catégorie a été supprimée.';
    elseif (($_GET['categorie'] ?? '') === 'etat') $feedback = 'L’état de la catégorie a été modifié.';
    elseif (($_GET['categorie'] ?? '') === 'ok') $feedback = 'Catégorie mise à jour.';
    elseif (($_GET['formules'] ?? '') === 'maj') $feedback = 'Les tarifs et commissions des formules ont été mis à jour. Les paiements déjà enregistrés conservent leur taux initial.';
    elseif (($_GET['verification'] ?? '') === 'a_corriger') $feedback = 'Une correction a été demandée au propriétaire.';
    if (isset($_SESSION['olano_payment_sync_result'])) {
        $syncStatus = (string)$_SESSION['olano_payment_sync_result'];
        $feedback = 'Statut FedaPay actualisé : ' . ucfirst(str_replace('_', ' ', $syncStatus)) . '.';
        unset($_SESSION['olano_payment_sync_result']);
    } elseif (isset($_SESSION['olano_payment_sync_error'])) {
        $feedback = (string)$_SESSION['olano_payment_sync_error'];
        unset($_SESSION['olano_payment_sync_error']);
    }
    unset($_SESSION['olano_withdrawal_admin_error']);
    unset($_SESSION['olano_user_delete_error']);
}
$adminPageTitles = ['overview'=>'Vue d’ensemble', 'logements'=>'Annonces', 'reservations'=>'Réservations', 'utilisateurs'=>'Utilisateurs', 'verification'=>'Vérifications', 'finances'=>'Finances', 'paiements'=>'Paiements', 'retraits'=>'Retraits', 'abonnements'=>'Abonnements', 'statistiques'=>'Statistiques', 'categories'=>'Catégories', 'journal'=>'Journal'];
$adminPage = (string)($_GET['page'] ?? '');
if (!isset($adminPageTitles[$adminPage])) {
    foreach (['etat'=>'logements', 'utilisateur'=>'utilisateurs', 'users_page'=>'utilisateurs', 'verification'=>'verification', 'formules'=>'finances', 'categorie'=>'categories', 'retrait'=>'retraits', 'abonnement'=>'abonnements'] as $resultParam => $targetPage) {
        if (isset($_GET[$resultParam])) { $adminPage = $targetPage; break; }
    }
}
if (!isset($adminPageTitles[$adminPage])) $adminPage = 'overview';
$pending = [];
$pendingSubscriptions = [];
$subscriptionReadError = false;
$counts = ['pending' => 0, 'published' => 0, 'users' => 0, 'reservations' => 0];
$adminStats = ['profiles' => [], 'listings' => [], 'reservations' => [], 'categories' => []];
$recentUsers = [];
$pendingOwners = [];
$userCount = 0;
$userTotalPages = 1;
$userPage = max(1, (int)($_GET['users_page'] ?? 1));
$usersPerPage = 25;
$userSearch = trim(mb_substr(is_string($_GET['q'] ?? null) ? $_GET['q'] : '', 0, 100));
$userRoleFilter = in_array($_GET['profil'] ?? '', ['locataire', 'proprietaire', 'agent', 'administrateur'], true) ? (string)$_GET['profil'] : '';
$userStatusFilter = in_array($_GET['statut'] ?? '', ['actif', 'suspendu'], true) ? (string)$_GET['statut'] : '';
$recentReservations = [];
$reservationHistory = [];
$recentActivity = [];
$activityPage = max(1, (int)($_GET['activity_page'] ?? 1));
$activityPerPage = 10;
$activityTotal = 0;
$activityTotalPages = 1;
$monthlyReservations = [];
$recentPayments = [];
$withdrawalRequests = [];
$withdrawalReadError = false;
$adminJournal = [];
$journalPage = max(1, (int)($_GET['journal_page'] ?? 1));
$journalPerPage = 20;
$journalTotal = 0;
$journalTotalPages = 1;
$adminJournalReadError = false;
$listingCategories = [];
$categoriesReadError = false;
$finance = ['gross' => 0.0, 'commission' => 0.0, 'provider_fees' => 0.0, 'owner_net' => 0.0, 'waiting' => 0];
$financeReadError = false;
require_once __DIR__ . '/config/lire-formules.php';
$commissionPlans = olanoLireFormules();
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $counts['pending'] = (int)$pdo->query("SELECT COUNT(*) FROM logements WHERE statut = 'en_attente'")->fetchColumn();
    $counts['published'] = (int)$pdo->query("SELECT COUNT(*) FROM logements WHERE statut = 'publie'")->fetchColumn();
    $counts['users'] = (int)$pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE statut = 'actif'")->fetchColumn();
    $counts['reservations'] = (int)$pdo->query('SELECT COUNT(*) FROM reservations')->fetchColumn();
    $adminStats['profiles'] = $pdo->query('SELECT profil, COUNT(*) AS total FROM utilisateurs GROUP BY profil ORDER BY profil')->fetchAll();
    $adminStats['listings'] = $pdo->query('SELECT statut, COUNT(*) AS total FROM logements GROUP BY statut ORDER BY statut')->fetchAll();
    $adminStats['reservations'] = $pdo->query('SELECT statut, COUNT(*) AS total FROM reservations GROUP BY statut ORDER BY statut')->fetchAll();
    $adminStats['categories'] = $pdo->query('SELECT type, COUNT(*) AS total FROM logements GROUP BY type ORDER BY total DESC, type LIMIT 10')->fetchAll();
    $userConditions = [];
    $userParams = [];
    if ($userSearch !== '') {
        $userConditions[] = '(prenom LIKE :q_prenom OR nom LIKE :q_nom OR email LIKE :q_email)';
        $like = '%' . $userSearch . '%';
        $userParams += ['q_prenom' => $like, 'q_nom' => $like, 'q_email' => $like];
    }
    if ($userRoleFilter !== '') { $userConditions[] = 'profil = :role_filter'; $userParams['role_filter'] = $userRoleFilter; }
    if ($userStatusFilter !== '') { $userConditions[] = 'statut = :status_filter'; $userParams['status_filter'] = $userStatusFilter; }
    $userWhere = $userConditions ? ' WHERE ' . implode(' AND ', $userConditions) : '';
    $userCountQuery = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs' . $userWhere);
    $userCountQuery->execute($userParams);
    $userCount = (int)$userCountQuery->fetchColumn();
    $userTotalPages = max(1, (int)ceil($userCount / $usersPerPage));
    $userPage = min($userPage, $userTotalPages);
    $userOffset = ($userPage - 1) * $usersPerPage;
    $usersQuery = $pdo->prepare('SELECT id, prenom, nom, email, telephone, profil, statut, date_creation FROM utilisateurs' . $userWhere . ' ORDER BY date_creation DESC LIMIT ' . $usersPerPage . ' OFFSET ' . $userOffset);
    $usersQuery->execute($userParams);
    $recentUsers = $usersQuery->fetchAll();
    $userDeleteBlocked = [];
    $userDeleteReasonLabels = ['abonnements'=>'abonnements payants', 'avis'=>'avis', 'logements'=>'annonces', 'paiements'=>'paiements', 'reservations'=>'réservations', 'retraits'=>'retraits'];
    if ($recentUsers) {
        try {
            $visibleUserIds = array_map(static fn(array $row): int => (int)$row['id'], $recentUsers);
            require_once __DIR__ . '/config/compte-suppression.php';
            $userDeleteBlocked = olanoCompteBlocagesSuppression($pdo, $visibleUserIds);
            $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE profil = 'administrateur'")->fetchColumn();
            if ($adminCount <= 1) foreach ($recentUsers as $row) if ($row['profil'] === 'administrateur') $userDeleteBlocked[(int)$row['id']][] = 'dernier compte administrateur';
        } catch (Throwable $deleteAvailabilityException) {
            error_log('Olano admin delete availability read error: ' . $deleteAvailabilityException->getMessage());
            foreach ($recentUsers as $row) $userDeleteBlocked[(int)$row['id']] = ['données liées'];
        }
    }
    try {
        $pendingOwnerQuery = $pdo->query("SELECT id, prenom, nom, email, telephone, verification_document, date_creation FROM utilisateurs WHERE profil = 'proprietaire' AND verification_statut = 'en_attente' AND verification_document IS NOT NULL ORDER BY verification_date IS NULL DESC, date_creation ASC");
        $pendingOwners = $pendingOwnerQuery->fetchAll();
    } catch (Throwable $verificationException) {
        error_log('Olano admin verification queue read error: ' . $verificationException->getMessage());
    }
    $recentReservations = $pdo->query('SELECT r.id, r.date_debut, r.date_fin, r.montant_estime, r.unite_prix, r.voyageurs, r.message, r.statut, r.date_creation, r.date_modification, l.id AS logement_id, l.titre, l.ville, l.quartier, loc.prenom AS locataire_prenom, loc.nom AS locataire_nom, loc.email AS locataire_email, loc.telephone AS locataire_telephone, h.prenom AS hote_prenom, h.nom AS hote_nom, h.email AS hote_email, h.telephone AS hote_telephone FROM reservations r JOIN logements l ON l.id = r.logement_id JOIN utilisateurs loc ON loc.id = r.locataire_id JOIN utilisateurs h ON h.id = l.proprietaire_id ORDER BY r.date_creation DESC LIMIT 10')->fetchAll();
    if ($recentReservations) {
        try {
            $reservationIds = array_map(static fn(array $row): int => (int)$row['id'], $recentReservations);
            $historyPlaceholders = implode(',', array_fill(0, count($reservationIds), '?'));
            $historyQuery = $pdo->prepare("SELECT j.entite_id, j.action, j.details, j.date_creation, u.prenom, u.nom, u.profil FROM journal_activite_admin j LEFT JOIN utilisateurs u ON u.id = j.administrateur_id WHERE j.entite_type = 'reservation' AND j.entite_id IN ($historyPlaceholders) ORDER BY j.date_creation ASC, j.id ASC");
            $historyQuery->execute($reservationIds);
            foreach ($historyQuery->fetchAll() as $historyEntry) $reservationHistory[(int)$historyEntry['entite_id']][] = $historyEntry;
        } catch (Throwable $reservationHistoryException) { error_log('Olano admin reservation history read error: ' . $reservationHistoryException->getMessage()); }
    }
    $monthlyReservations = $pdo->query("SELECT DATE_FORMAT(date_creation, '%Y-%m') AS mois, COUNT(*) AS total FROM reservations WHERE date_creation >= DATE_FORMAT(DATE_SUB(CURRENT_DATE, INTERVAL 5 MONTH), '%Y-%m-01') GROUP BY DATE_FORMAT(date_creation, '%Y-%m') ORDER BY mois")->fetchAll();
    $activityUnionSql = "SELECT u.date_creation, 'Compte créé' AS action, CONCAT(u.prenom, ' ', u.nom, ' a créé un compte (', u.profil, ').') AS resume, 'utilisateur' AS entite_type, u.id AS entite_id FROM utilisateurs u WHERE NOT EXISTS (SELECT 1 FROM journal_activite_admin j WHERE j.action = 'compte_cree' AND j.entite_type = 'utilisateur' AND j.entite_id = u.id) UNION ALL SELECT r.date_creation, 'Réservation demandée' AS action, CONCAT('Demande #', r.id, ' pour « ', l.titre, ' » par ', loc.prenom, ' ', loc.nom, '.') AS resume, 'reservation' AS entite_type, r.id AS entite_id FROM reservations r JOIN logements l ON l.id = r.logement_id JOIN utilisateurs loc ON loc.id = r.locataire_id WHERE NOT EXISTS (SELECT 1 FROM journal_activite_admin j WHERE j.entite_type = 'reservation' AND j.entite_id = r.id) UNION ALL SELECT l.date_creation, 'Annonce déposée' AS action, CONCAT('« ', l.titre, ' » déposée par ', u.prenom, ' ', u.nom, ' (', l.statut, ').') AS resume, 'logement' AS entite_type, l.id AS entite_id FROM logements l JOIN utilisateurs u ON u.id = l.proprietaire_id WHERE NOT EXISTS (SELECT 1 FROM journal_activite_admin j WHERE j.action = 'annonce_deposee' AND j.entite_type = 'logement' AND j.entite_id = l.id) UNION ALL SELECT j.date_creation, REPLACE(j.action, '_', ' ') AS action, CONCAT(j.entite_type, IF(j.entite_id IS NULL, '', CONCAT(' #', j.entite_id)), IF(j.details IS NULL, '', CONCAT(' · ', CAST(j.details AS CHAR)))) AS resume, j.entite_type, j.entite_id FROM journal_activite_admin j";
    try {
        $activityTotal = (int)$pdo->query('SELECT COUNT(*) FROM (' . $activityUnionSql . ') activity_count')->fetchColumn();
        $activityTotalPages = max(1, (int)ceil($activityTotal / $activityPerPage));
        $activityPage = min($activityPage, $activityTotalPages);
        $activityOffset = ($activityPage - 1) * $activityPerPage;
        $recentActivity = $pdo->query('SELECT * FROM (' . $activityUnionSql . ') activities ORDER BY date_creation DESC, entite_type ASC, entite_id DESC LIMIT ' . $activityPerPage . ' OFFSET ' . $activityOffset)->fetchAll();
    } catch (Throwable $activityException) {
        error_log('Olano admin activity feed read error: ' . $activityException->getMessage());
        try {
            $activityUnionSql = "SELECT u.date_creation, 'Compte créé' AS action, CONCAT(u.prenom, ' ', u.nom, ' a créé un compte (', u.profil, ').') AS resume, 'utilisateur' AS entite_type, u.id AS entite_id FROM utilisateurs u UNION ALL SELECT r.date_creation, 'Réservation demandée' AS action, CONCAT('Demande #', r.id, ' pour « ', l.titre, ' » par ', loc.prenom, ' ', loc.nom, '.') AS resume, 'reservation' AS entite_type, r.id AS entite_id FROM reservations r JOIN logements l ON l.id = r.logement_id JOIN utilisateurs loc ON loc.id = r.locataire_id UNION ALL SELECT l.date_creation, 'Annonce déposée' AS action, CONCAT('« ', l.titre, ' » déposée par ', u.prenom, ' ', u.nom, ' (', l.statut, ').') AS resume, 'logement' AS entite_type, l.id AS entite_id FROM logements l JOIN utilisateurs u ON u.id = l.proprietaire_id";
            $activityTotal = (int)$pdo->query('SELECT COUNT(*) FROM (' . $activityUnionSql . ') activity_count')->fetchColumn();
            $activityTotalPages = max(1, (int)ceil($activityTotal / $activityPerPage));
            $activityPage = min($activityPage, $activityTotalPages);
            $activityOffset = ($activityPage - 1) * $activityPerPage;
            $recentActivity = $pdo->query('SELECT * FROM (' . $activityUnionSql . ') activities ORDER BY date_creation DESC, entite_type ASC, entite_id DESC LIMIT ' . $activityPerPage . ' OFFSET ' . $activityOffset)->fetchAll();
        } catch (Throwable $fallbackActivityException) { error_log('Olano admin activity fallback error: ' . $fallbackActivityException->getMessage()); }
    }    $statement = $pdo->query("SELECT l.id, l.titre, l.description, l.type, l.ville, l.quartier, l.adresse, l.duree, l.prix, l.unite_prix, l.equipe, l.meuble, l.date_creation, u.prenom, u.nom, u.email, (SELECT chemin FROM photos_logements WHERE logement_id = l.id ORDER BY ordre LIMIT 1) AS image FROM logements l JOIN utilisateurs u ON u.id = l.proprietaire_id WHERE l.statut = 'en_attente' ORDER BY l.date_creation ASC");
    $pending = $statement->fetchAll();
    try {
        $financeRow = $pdo->query("SELECT COALESCE(SUM(CASE WHEN statut = 'paye' THEN montant ELSE 0 END), 0) AS gross, COALESCE(SUM(CASE WHEN statut = 'paye' THEN commission_montant ELSE 0 END), 0) AS commission, COALESCE(SUM(CASE WHEN statut = 'paye' THEN frais_prestataire ELSE 0 END), 0) AS provider_fees, COALESCE(SUM(CASE WHEN statut = 'paye' THEN montant_net_proprietaire ELSE 0 END), 0) AS owner_net, COALESCE(SUM(statut IN ('prepare','en_attente')), 0) AS waiting FROM paiements WHERE reservation_id IS NOT NULL")->fetch();
        foreach (['gross', 'commission', 'provider_fees', 'owner_net', 'waiting'] as $key) $finance[$key] = (float)($financeRow[$key] ?? 0);
    } catch (Throwable $financeException) {
        $financeReadError = true;
        error_log('Olano admin finance read error: ' . $financeException->getMessage());
    }
    try {
        $recentPayments = $pdo->query('SELECT p.id, p.reference, p.reference_fournisseur, p.fournisseur, p.montant, p.devise, p.statut, p.date_creation, u.prenom, u.nom, p.reservation_id, p.abonnement_id, p.visite_id FROM paiements p JOIN utilisateurs u ON u.id = p.utilisateur_id ORDER BY p.date_creation DESC LIMIT 8')->fetchAll();
    } catch (Throwable $paymentException) {
        error_log('Olano admin recent payments read error: ' . $paymentException->getMessage());
    }
    try {
        $withdrawalRequests = $pdo->query("SELECT r.id, r.montant, r.telephone_destination, r.operateur, r.statut, r.date_creation, u.prenom, u.nom, u.email FROM retraits r JOIN utilisateurs u ON u.id = r.utilisateur_id WHERE r.statut IN ('demandee','en_cours') ORDER BY r.date_creation ASC")->fetchAll();
    } catch (Throwable $withdrawalException) {
        $withdrawalReadError = true;
        error_log('Olano admin withdrawals read error: ' . $withdrawalException->getMessage());
    }
    try {
        $subscriptionQuery = $pdo->query("SELECT a.id, a.formule, a.periode, a.montant, a.date_creation, u.prenom, u.nom, u.email FROM abonnements a JOIN utilisateurs u ON u.id = a.utilisateur_id WHERE a.statut = 'en_attente_paiement' ORDER BY a.date_creation ASC");
        $pendingSubscriptions = $subscriptionQuery->fetchAll();
    } catch (Throwable $subscriptionException) {
        $subscriptionReadError = true;
        error_log('Olano admin subscription read error: ' . $subscriptionException->getMessage());
    }
    $journalUnionSql = "SELECT u.date_creation, 'compte_cree' AS action, 'utilisateur' AS entite_type, u.id AS entite_id, JSON_OBJECT('email', u.email, 'profil', u.profil) AS details, u.prenom, u.nom, u.profil AS acteur_profil FROM utilisateurs u WHERE NOT EXISTS (SELECT 1 FROM journal_activite_admin j WHERE j.action = 'compte_cree' AND j.entite_type = 'utilisateur' AND j.entite_id = u.id) UNION ALL SELECT l.date_creation, 'annonce_deposee' AS action, 'logement' AS entite_type, l.id AS entite_id, JSON_OBJECT('titre', l.titre, 'statut', l.statut, 'ville', l.ville, 'quartier', l.quartier) AS details, u.prenom, u.nom, u.profil AS acteur_profil FROM logements l JOIN utilisateurs u ON u.id = l.proprietaire_id WHERE NOT EXISTS (SELECT 1 FROM journal_activite_admin j WHERE j.action = 'annonce_deposee' AND j.entite_type = 'logement' AND j.entite_id = l.id) UNION ALL SELECT r.date_creation, 'reservation_demandee' AS action, 'reservation' AS entite_type, r.id AS entite_id, JSON_OBJECT('logement', l.titre, 'statut', r.statut, 'montant_estime', r.montant_estime, 'date_debut', r.date_debut, 'date_fin', r.date_fin) AS details, u.prenom, u.nom, u.profil AS acteur_profil FROM reservations r JOIN logements l ON l.id = r.logement_id JOIN utilisateurs u ON u.id = r.locataire_id WHERE NOT EXISTS (SELECT 1 FROM journal_activite_admin j WHERE j.entite_type = 'reservation' AND j.entite_id = r.id) UNION ALL SELECT j.date_creation, j.action, j.entite_type, j.entite_id, j.details, a.prenom, a.nom, COALESCE(a.profil, 'compte supprimé') AS acteur_profil FROM journal_activite_admin j LEFT JOIN utilisateurs a ON a.id = j.administrateur_id";
    try {
        $journalTotal = (int)$pdo->query('SELECT COUNT(*) FROM (' . $journalUnionSql . ') journal_count')->fetchColumn();
        $journalTotalPages = max(1, (int)ceil($journalTotal / $journalPerPage));
        $journalPage = min($journalPage, $journalTotalPages);
        $journalOffset = ($journalPage - 1) * $journalPerPage;
        $adminJournal = $pdo->query('SELECT * FROM (' . $journalUnionSql . ') journal_entries ORDER BY date_creation DESC, entite_type ASC, entite_id DESC LIMIT ' . $journalPerPage . ' OFFSET ' . $journalOffset)->fetchAll();
    } catch (Throwable $journalException) {
        $adminJournalReadError = true;
        error_log('Olano admin journal read error: ' . $journalException->getMessage());
    }    try {
        require_once __DIR__ . '/config/categories-logements.php';
        $listingCategories = olanoCategoriesLogements($pdo, false);
    } catch (Throwable $categoryException) {
        $categoriesReadError = true;
        error_log('Olano admin categories read error: ' . $categoryException->getMessage());
    }
} catch (Throwable $exception) {
    error_log('Olano admin read error: ' . $exception->getMessage());
    $feedback = $feedback ?: 'La base Olano est indisponible. Vérifiez MySQL et importez le schéma mis à jour.';
}
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Administration — Olano</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/admin.css" rel="stylesheet"><link href="assets/css/admin-subscriptions.css" rel="stylesheet"><link href="assets/css/admin-finance.css?v=20261023-retraits" rel="stylesheet"><link href="assets/css/admin-contact-link.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"><link href="assets/css/admin-console.css?v=20261024-admin-pagination" rel="stylesheet"><link href="assets/css/verification-admin.css" rel="stylesheet"></head><body class="admin-page admin-page-<?= e($adminPage) ?>">
<nav class="navbar site-nav"><div class="container-xl"><button class="admin-menu-toggle" id="adminMenuToggle" type="button" aria-label="Ouvrir le menu" aria-expanded="false"><i class="bi bi-list"></i></button><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><div class="admin-nav-right"><a class="admin-label" href="messages-contact.php"><i class="bi bi-envelope"></i> Messages de contact</a><span class="admin-label"><i class="bi bi-shield-lock-fill"></i> Administration</span><span class="admin-user"><?= e(mb_strtoupper(mb_substr($_SESSION['olano_user']['prenom'], 0, 1) . mb_substr($_SESSION['olano_user']['nom'], 0, 1))) ?></span><a href="deconnexion.php" aria-label="Se déconnecter"><i class="bi bi-box-arrow-right"></i></a></div></div></nav>
<div class="admin-shell"><aside class="admin-sidebar" id="adminSidebar"><div class="admin-sidebar-heading"><span>ESPACE ADMIN</span><strong>Gestion Olano</strong></div><nav aria-label="Menu administrateur"><a href="administration.php?page=overview"><i class="bi bi-grid-1x2"></i><span>Vue d’ensemble</span></a><a href="administration.php?page=logements"><i class="bi bi-buildings"></i><span>Annonces</span><b><?= $counts['pending'] ?></b></a><a href="administration.php?page=reservations"><i class="bi bi-calendar2-check"></i><span>Réservations</span></a><a href="administration.php?page=utilisateurs"><i class="bi bi-people"></i><span>Utilisateurs</span></a><a href="administration.php?page=verification"><i class="bi bi-person-vcard"></i><span>Vérifications</span><b><?= count($pendingOwners) ?></b></a><a href="administration.php?page=finances"><i class="bi bi-wallet2"></i><span>Finances</span></a><a href="administration.php?page=paiements"><i class="bi bi-receipt"></i><span>Paiements</span></a><a href="administration.php?page=retraits"><i class="bi bi-cash-coin"></i><span>Retraits</span><b><?= count($withdrawalRequests) ?></b></a><a href="administration.php?page=abonnements"><i class="bi bi-gem"></i><span>Abonnements</span><b><?= count($pendingSubscriptions) ?></b></a><a href="administration.php?page=statistiques"><i class="bi bi-bar-chart-line"></i><span>Statistiques</span></a><a href="administration.php?page=categories"><i class="bi bi-tags"></i><span>Categories</span></a><a href="administration.php?page=journal"><i class="bi bi-clock-history"></i><span>Journal</span></a><a href="messages-contact.php"><i class="bi bi-chat-left-text"></i><span>Messages</span></a></nav><div class="admin-sidebar-bottom"><a href="index.php"><i class="bi bi-arrow-up-right-square"></i><span>Voir le site</span></a><a href="deconnexion.php"><i class="bi bi-box-arrow-right"></i><span>Déconnexion</span></a></div></aside><button class="admin-sidebar-backdrop" id="adminSidebarBackdrop" type="button" aria-label="Fermer le menu"></button>
<main class="admin-main"><div class="admin-welcome" id="overview"><div><span class="eyebrow">CENTRE DE CONTRÔLE</span><h1><?= e($adminPageTitles[$adminPage]) ?></h1><p>Rubrique administrative : <?= e(mb_strtolower($adminPageTitles[$adminPage])) ?>.</p></div><span class="admin-date"><i class="bi bi-calendar3"></i> <?= date('d/m/Y') ?></span></div>
<?php if ($feedback): ?><div class="admin-feedback <?= str_contains($feedback, 'approuvée') ? 'success' : '' ?>" role="status"><i class="bi bi-info-circle"></i><?= e($feedback) ?></div><?php endif; ?>
<section class="admin-metrics"><article><span class="admin-metric-icon amber"><i class="bi bi-hourglass-split"></i></span><div><small>Annonces à vérifier</small><strong><?= $counts['pending'] ?></strong></div></article><article><span class="admin-metric-icon green"><i class="bi bi-house-check"></i></span><div><small>Annonces publiées</small><strong><?= $counts['published'] ?></strong></div></article><article><span class="admin-metric-icon blue"><i class="bi bi-people"></i></span><div><small>Comptes actifs</small><strong><?= $counts['users'] ?></strong></div></article><article><span class="admin-metric-icon violet"><i class="bi bi-calendar2-check"></i></span><div><small>Réservations reçues</small><strong><?= $counts['reservations'] ?></strong></div></article></section>
<?php require __DIR__ . "/admin-recent-activity-section.php"; ?>
<section class="admin-data-card" id="reservations"><div class="admin-section-title"><div><h2>Suivi des réservations</h2><p>Chaque demande affiche son état, les personnes concernées, le séjour et les informations utiles. « Détails » ouvre sa fiche complète.</p></div><span class="admin-data-count"><?= $counts['reservations'] ?> au total · 10 récentes</span></div>
<?php if (!$recentReservations): ?><div class="admin-table-empty"><i class="bi bi-calendar2"></i><span>Aucune réservation enregistrée.</span></div><?php else: ?><div class="admin-table-scroll"><table class="admin-table admin-reservation-table"><thead><tr><th>Référence / logement</th><th>Voyageur</th><th>Propriétaire</th><th>Séjour</th><th>Montant estimé</th><th>Statut actuel</th><th>Fiche</th></tr></thead><tbody><?php foreach ($recentReservations as $reservation): $reservationStatus = ['demandee'=>'En attente de réponse du propriétaire','acceptee'=>'Acceptée par le propriétaire','refusee'=>'Refusée','annulee'=>'Annulée','terminee'=>'Séjour terminé'][$reservation['statut']] ?? ucfirst($reservation['statut']); ?>
<tr><td><strong>#<?= (int)$reservation['id'] ?> · <?= e($reservation['titre']) ?></strong><small><?= e($reservation['quartier'] . ', ' . $reservation['ville']) ?></small></td><td><?= e($reservation['locataire_prenom'] . ' ' . $reservation['locataire_nom']) ?><small><?= e($reservation['locataire_email']) ?></small></td><td><?= e($reservation['hote_prenom'] . ' ' . $reservation['hote_nom']) ?><small><?= e($reservation['hote_email']) ?></small></td><td><?= e(date('d/m/Y H:i', strtotime($reservation['date_debut']))) ?><small>au <?= e(date('d/m/Y H:i', strtotime($reservation['date_fin']))) ?></small></td><td><strong><?= number_format((float)$reservation['montant_estime'], 0, ',', ' ') ?> FCFA</strong></td><td><span class="admin-status <?= e($reservation['statut']) ?>" title="<?= e($reservationStatus) ?>"><?= e($reservationStatus) ?></span></td><td><details class="admin-detail-toggle"><summary><i class="bi bi-eye"></i> Détails</summary><div class="admin-detail-panel"><h3>Réservation #<?= (int)$reservation['id'] ?></h3><p><strong>État :</strong> <?= e($reservationStatus) ?>. Cette page conserve l’état actuel et les dates enregistrées ; elle n’invente pas d’étapes antérieures si elles n’ont pas été journalisées.</p><dl><div><dt>Logement</dt><dd><?= e($reservation['titre']) ?> · <?= e($reservation['quartier'] . ', ' . $reservation['ville']) ?> · annonce #<?= (int)$reservation['logement_id'] ?></dd></div><div><dt>Voyageur</dt><dd><?= e($reservation['locataire_prenom'] . ' ' . $reservation['locataire_nom']) ?> · <?= e($reservation['locataire_email']) ?><?= $reservation['locataire_telephone'] ? ' · ' . e($reservation['locataire_telephone']) : '' ?></dd></div><div><dt>Propriétaire</dt><dd><?= e($reservation['hote_prenom'] . ' ' . $reservation['hote_nom']) ?> · <?= e($reservation['hote_email']) ?><?= $reservation['hote_telephone'] ? ' · ' . e($reservation['hote_telephone']) : '' ?></dd></div><div><dt>Dates</dt><dd>Du <?= e(date('d/m/Y à H:i', strtotime($reservation['date_debut']))) ?> au <?= e(date('d/m/Y à H:i', strtotime($reservation['date_fin']))) ?></dd></div><div><dt>Voyageurs</dt><dd><?= (int)$reservation['voyageurs'] ?></dd></div><div><dt>Estimation</dt><dd><?= number_format((float)$reservation['montant_estime'], 0, ',', ' ') ?> FCFA · <?= e(str_replace('_', ' ', $reservation['unite_prix'])) ?></dd></div><div><dt>Demande créée</dt><dd><?= e(date('d/m/Y à H:i:s', strtotime($reservation['date_creation']))) ?></dd></div><div><dt>Dernière modification</dt><dd><?= e(date('d/m/Y à H:i:s', strtotime($reservation['date_modification']))) ?></dd></div><?php if ($reservation['message']): ?><div><dt>Message du voyageur</dt><dd><?= nl2br(e($reservation['message'])) ?></dd></div><?php endif; ?></dl><h4>Historique disponible</h4><?php if (!empty($reservationHistory[(int)$reservation['id']])): ?><ol class="admin-reservation-timeline"><?php foreach ($reservationHistory[(int)$reservation['id']] as $reservationEvent): $eventDetails = json_decode((string)$reservationEvent['details'], true) ?: []; ?><li><strong><?= e(ucfirst(str_replace('_', ' ', $reservationEvent['action']))) ?></strong><small><?= e(date('d/m/Y à H:i:s', strtotime($reservationEvent['date_creation']))) ?> · <?= e(trim(($reservationEvent['prenom'] ?? '') . ' ' . ($reservationEvent['nom'] ?? '')) ?: 'Compte supprimé') ?> (<?= e($reservationEvent['profil'] ?? 'utilisateur') ?>)</small><?php if ($eventDetails): ?><span><?= e(implode(' · ', array_map(static fn($key, $value) => ucfirst(str_replace('_', ' ', (string)$key)) . ': ' . (is_scalar($value) ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE)), array_keys($eventDetails), array_values($eventDetails)))) ?></span><?php endif; ?></li><?php endforeach; ?></ol><?php else: ?><p>Aucun changement de statut n’est encore enregistré pour cette réservation.</p><?php endif; ?><p class="admin-detail-note">Les nouvelles étapes sont historisées à partir de l’activation de ce journal ; la date de création et la dernière modification restent affichées ci-dessus.</p></div></details></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<section class="admin-data-card admin-users" id="utilisateurs"><div class="admin-section-title"><div><h2>Gestion des comptes <span><?= $userCount ?></span></h2><p>Recherchez les comptes et contrôlez leur accès à la plateforme.</p></div><span class="admin-data-count"><?= $counts['users'] ?> actifs</span></div><form class="admin-user-filters" method="get" action="administration.php?page=utilisateurs#utilisateurs"><label>Nom ou e-mail<input type="search" name="q" value="<?= e($userSearch) ?>" placeholder="Rechercher un compte"></label><label>Profil<select name="profil"><option value="">Tous les profils</option><?php foreach (['locataire'=>'Locataire','proprietaire'=>'Propriétaire','agent'=>'Agent','administrateur'=>'Administrateur'] as $roleKey=>$roleLabel): ?><option value="<?= e($roleKey) ?>" <?= $userRoleFilter === $roleKey ? 'selected' : '' ?>><?= e($roleLabel) ?></option><?php endforeach; ?></select></label><label>Statut<select name="statut"><option value="">Tous les statuts</option><option value="actif" <?= $userStatusFilter === 'actif' ? 'selected' : '' ?>>Actif</option><option value="suspendu" <?= $userStatusFilter === 'suspendu' ? 'selected' : '' ?>>Suspendu</option></select></label><button type="submit"><i class="bi bi-search"></i> Filtrer</button><?php if ($userSearch !== '' || $userRoleFilter !== '' || $userStatusFilter !== ''): ?><a href="administration.php?page=utilisateurs#utilisateurs">Effacer</a><?php endif; ?></form><?php if (!$recentUsers): ?><div class="admin-table-empty"><i class="bi bi-people"></i><span>Aucun compte ne correspond à ces filtres.</span></div><?php else: ?><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Utilisateur</th><th>Adresse e-mail</th><th>Profil</th><th>Inscription</th><th>Statut</th><th>Modifier</th><th>Accès</th></tr></thead><tbody><?php foreach ($recentUsers as $account): ?><tr><td><strong><?= e($account['prenom'] . ' ' . $account['nom']) ?></strong><small>Compte #<?= (int)$account['id'] ?></small></td><td><a class="admin-table-email" href="mailto:<?= e($account['email']) ?>"><?= e($account['email']) ?></a></td><td><?= e(['locataire'=>'Locataire','proprietaire'=>'Propriétaire','agent'=>'Agent immobilier','administrateur'=>'Administrateur'][$account['profil']] ?? ucfirst($account['profil'])) ?></td><td><?= e(date('d/m/Y', strtotime($account['date_creation']))) ?></td><td><span class="admin-status <?= e($account['statut']) ?>"><?= $account['statut'] === 'actif' ? 'Actif' : 'Suspendu' ?></span></td><td class="admin-user-actions"><details class="admin-detail-toggle admin-user-edit"><summary title="Modifier le compte"><i class="bi bi-pencil-square"></i> Modifier</summary><form method="post" action="administration.php?page=utilisateurs#utilisateurs" class="admin-user-edit-form"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_admin_csrf']) ?>"><input type="hidden" name="action" value="update_user"><input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>"><label>Prénom<input name="prenom" value="<?= e($account['prenom']) ?>" maxlength="80" required></label><label>Nom<input name="nom" value="<?= e($account['nom']) ?>" maxlength="100" required></label><label>E-mail<input type="email" name="email" value="<?= e($account['email']) ?>" maxlength="190" required></label><label>Téléphone<input name="telephone" value="<?= e($account['telephone'] ?? '') ?>" maxlength="30"></label><label>Profil<select name="profil"><?php foreach (['locataire'=>'Locataire','proprietaire'=>'Propriétaire','agent'=>'Agent immobilier','administrateur'=>'Administrateur'] as $editRole=>$editLabel): ?><option value="<?= e($editRole) ?>" <?= $account['profil'] === $editRole ? 'selected' : '' ?>><?= e($editLabel) ?></option><?php endforeach; ?></select></label><button type="submit"><i class="bi bi-save"></i> Enregistrer</button></form></details></td><td><?php if ((int)$account['id'] === (int)$_SESSION['olano_user']['id']): ?><span class="admin-user-self">Votre compte</span><?php else: ?><form method="post" action="administration.php?page=utilisateurs#utilisateurs" onsubmit="return confirm('<?= $account['statut'] === 'actif' ? 'Suspendre' : 'Réactiver' ?> le compte de <?= e($account['prenom'] . ' ' . $account['nom']) ?> ?');"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_admin_csrf']) ?>"><input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>"><button class="admin-user-action <?= $account['statut'] === 'actif' ? 'is-suspend' : 'is-activate' ?>" name="action" value="<?= $account['statut'] === 'actif' ? 'suspend_user' : 'activate_user' ?>" type="submit"><i class="bi <?= $account['statut'] === 'actif' ? 'bi-person-x' : 'bi-person-check' ?>"></i><?= $account['statut'] === 'actif' ? 'Suspendre' : 'Réactiver' ?></button></form><?php if (empty($userDeleteBlocked[(int)$account["id"]])): ?><form method="post" action="administration-supprimer-compte.php" onsubmit="return confirm(&quot;Supprimer définitivement ce compte ? Cette action est irréversible.&quot;)"><input type="hidden" name="csrf_token" value="<?= e($_SESSION["olano_admin_csrf"]) ?>"><input type="hidden" name="user_id" value="<?= (int)$account["id"] ?>"><button class="admin-user-action is-suspend" type="submit"><i class="bi bi-trash"></i> Supprimer</button></form><?php else: ?><span class="admin-user-self" title="Données liées : <?= e(implode(", ", array_map(static fn(string $item): string => $userDeleteReasonLabels[$item] ?? $item, array_unique($userDeleteBlocked[(int)$account["id"]])))) ?>">Suppression bloquée · historique lié</span><?php endif; ?><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><?php if ($userTotalPages > 1): ?><nav class="admin-users-pagination" aria-label="Pages des comptes"><?php if ($userPage > 1): ?><a href="administration.php?<?= e(http_build_query(['q'=>$userSearch,'profil'=>$userRoleFilter,'statut'=>$userStatusFilter,'users_page'=>$userPage-1])) ?>#utilisateurs"><i class="bi bi-chevron-left"></i> Précédent</a><?php endif; ?><span>Page <?= $userPage ?> / <?= $userTotalPages ?></span><?php if ($userPage < $userTotalPages): ?><a href="administration.php?<?= e(http_build_query(['q'=>$userSearch,'profil'=>$userRoleFilter,'statut'=>$userStatusFilter,'users_page'=>$userPage+1])) ?>#utilisateurs">Suivant <i class="bi bi-chevron-right"></i></a><?php endif; ?></nav><?php endif; ?></section>
<?php require __DIR__ . "/admin-verification-section.php"; ?><section class="admin-finance" id="finances"><div class="admin-section-title"><div><h2>Commissions et encaissements</h2><p>Les taux appliqués aux réservations suivent la formule active du propriétaire.</p></div><span class="subscription-review-hint"><i class="bi bi-shield-check"></i> Aucun supplément au locataire</span></div>
<div class="admin-finance-totals"><article><small>Réservations payées</small><strong><?= number_format($finance['gross'], 0, ',', ' ') ?> <em>FCFA</em></strong></article><article><small>Commission Olano</small><strong><?= number_format($finance['commission'], 0, ',', ' ') ?> <em>FCFA</em></strong></article><article><small>Frais du prestataire</small><strong><?= number_format($finance['provider_fees'], 0, ',', ' ') ?> <em>FCFA</em></strong></article><article><small>Net propriétaires</small><strong><?= number_format($finance['owner_net'], 0, ',', ' ') ?> <em>FCFA</em></strong></article></div>
<div class="admin-commission-rates"><?php foreach (['gratuit', 'standard', 'premium'] as $planKey): $plan = $commissionPlans[$planKey]; ?><article><span><?= e($plan['name']) ?></span><strong><?= e((string)$plan['commission']) ?> %</strong><small>Commission sur réservation</small></article><?php endforeach; ?></div>
<form method="post" action="administration.php?page=finances#finances" class="admin-user-filters"><input type="hidden" name="csrf_token" value="<?= e($_SESSION["olano_admin_csrf"]) ?>"><input type="hidden" name="action" value="save_plan_settings"><?php foreach ($commissionPlans as $planKey => $plan): ?><label><?= e($plan["name"]) ?> - Tarif mensuel<input type="number" name="monthly[<?= e($planKey) ?>]" min="0" max="100000000" step="500" value="<?= e((string)$plan["monthly"]) ?>" <?= $planKey === "gratuit" ? "readonly" : "required" ?>></label><label>Taux de commission %<input type="number" name="commission[<?= e($planKey) ?>]" min="0" max="30" step="0.1" value="<?= e((string)$plan["commission"]) ?>" required></label><?php endforeach; ?><button type="submit"><i class="bi bi-save"></i> Enregistrer tarifs et taux</button></form><p class="admin-finance-note"><?php if ($financeReadError): ?>Importez la migration 011 pour consulter les commissions et paiements.<?php elseif ($finance['waiting'] > 0): ?><?= (int)$finance['waiting'] ?> paiement<?= $finance['waiting'] > 1 ? 's' : '' ?> attend<?= $finance['waiting'] > 1 ? 'ent' : '' ?> encore la confirmation du prestataire.<?php elseif ($finance['gross'] <= 0): ?>Les montants apparaîtront ici après l’activation du prestataire de paiement et la confirmation des premières transactions.<?php else: ?>La commission est calculée et déduite du net propriétaire dans Olano. Le paiement FedaPay est encaissé sur le solde marchand : aucun reversement automatique vers les hôtes n'est configuré. Les fonds et commissions Olano se retirent depuis le tableau de bord marchand FedaPay.<?php endif; ?></p></section>
<section class="admin-data-card admin-payment-history" id="paiements"><div class="admin-section-title"><div><h2>Derniers paiements</h2><p>Réservations, visites et abonnements suivis par la plateforme.</p></div><span class="admin-data-count"><?= count($recentPayments) ?> récents</span></div><p class="admin-finance-note">Pour rembourser, ouvrez le tableau marchand FedaPay, recherchez l’ID de transaction ci-dessous et effectuez l’opération là-bas. Cliquez ensuite sur « Actualiser » pour confirmer le nouveau statut dans Olano. Le bouton ne déclenche jamais un remboursement lui-même.</p><?php if (!$recentPayments): ?><div class="admin-table-empty"><i class="bi bi-wallet2"></i><span>Aucun paiement enregistré.</span></div><?php else: ?><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Référence Olano</th><th>Compte</th><th>Type</th><th>Date</th><th>Montant</th><th>Statut</th><th>Transaction FedaPay</th><th>Action</th></tr></thead><tbody><?php foreach ($recentPayments as $recentPayment): ?><tr><td><strong><?= e($recentPayment['reference']) ?></strong></td><td><?= e($recentPayment['prenom'] . ' ' . $recentPayment['nom']) ?></td><td><?= !empty($recentPayment['visite_id']) ? 'Frais de visite' : ($recentPayment['reservation_id'] ? 'Réservation' : 'Abonnement') ?></td><td><?= e(date('d/m/Y', strtotime($recentPayment['date_creation']))) ?></td><td><strong><?= number_format((float)$recentPayment['montant'], 0, ',', ' ') ?> <?= e($recentPayment['devise']) ?></strong></td><td><span class="admin-status <?= e($recentPayment['statut']) ?>"><?= e(ucfirst($recentPayment['statut'])) ?></span></td><td><?= $recentPayment['fournisseur'] === 'fedapay' && $recentPayment['reference_fournisseur'] ? '<strong>#' . e($recentPayment['reference_fournisseur']) . '</strong>' : '—' ?></td><td><?php if ($recentPayment['fournisseur'] === 'fedapay' && $recentPayment['reference_fournisseur']): ?><form method="post" action="administration-synchroniser-paiement.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_admin_csrf']) ?>"><input type="hidden" name="payment_id" value="<?= (int)$recentPayment['id'] ?>"><button class="admin-user-action" type="submit"><i class="bi bi-arrow-repeat"></i> Actualiser</button></form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><p class="admin-finance-note"><a href="https://fedapay.com/" target="_blank" rel="noopener noreferrer">Ouvrir le tableau de bord FedaPay</a> · FedaPay indique que les remboursements s’effectuent depuis son tableau marchand et qu’ils ne sont actuellement possibles que pour MTN Mobile Money. <a href="https://support.fedapay.com/portal/fr/kb/articles/comment-effectuer-un-remboursement-sur-fedapay-20-3-2025" target="_blank" rel="noopener noreferrer">Consulter les consignes FedaPay</a>.</p></section>
<section class="admin-data-card admin-withdrawals" id="retraits"><div class="admin-section-title"><div><h2>Retraits des hôtes <span><?= count($withdrawalRequests) ?></span></h2><p>Vérifiez la demande, effectuez le transfert mobile hors d’Olano, puis confirmez sa référence.</p></div><span class="subscription-review-hint"><i class="bi bi-shield-check"></i> Validation manuelle</span></div>
<?php if ($withdrawalReadError): ?><div class="subscription-empty"><i class="bi bi-database-exclamation"></i> Importez la migration <strong>013_retraits.sql</strong> pour gérer les retraits.</div><?php elseif (!$withdrawalRequests): ?><div class="admin-table-empty"><i class="bi bi-cash-coin"></i><span>Aucune demande de retrait en attente.</span></div><?php else: ?><div class="withdrawal-admin-list"><?php foreach ($withdrawalRequests as $withdrawal): ?><article><div class="withdrawal-admin-person"><strong><?= e($withdrawal['prenom'] . ' ' . $withdrawal['nom']) ?></strong><a href="mailto:<?= e($withdrawal['email']) ?>"><?= e($withdrawal['email']) ?></a><small>Demande du <?= e(date('d/m/Y à H:i', strtotime($withdrawal['date_creation']))) ?></small></div><div class="withdrawal-admin-destination"><strong><?= number_format((float)$withdrawal['montant'], 0, ',', ' ') ?> FCFA</strong><span><?= e($withdrawal['operateur']) ?> · <?= e($withdrawal['telephone_destination']) ?></span></div><form method="post" action="retrait-admin-action.php" class="withdrawal-admin-form"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_admin_csrf']) ?>"><input type="hidden" name="withdrawal_id" value="<?= (int)$withdrawal['id'] ?>"><label>Référence du transfert<input name="reference_paiement" maxlength="120" placeholder="Requise pour confirmer le paiement"></label><label>Note (facultatif)<input name="note_admin" maxlength="500" placeholder="Suivi interne"></label><div><button name="action" value="payer" type="submit" onclick="return confirm('Confirmez-vous que le transfert a réussi et que sa référence est exacte ?')"><i class="bi bi-check2-circle"></i> Confirmer payé</button><button class="withdrawal-reject" name="action" value="refuser" type="submit" onclick="return confirm('Refuser cette demande et libérer le solde ?')"><i class="bi bi-x-circle"></i> Refuser</button></div></form></article><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="administration.php?page=finances#finances" class="admin-user-filters"><input type="hidden" name="csrf_token" value="<?= e($_SESSION["olano_admin_csrf"]) ?>"><input type="hidden" name="action" value="save_plan_settings"><?php foreach ($commissionPlans as $planKey => $plan): ?><label><?= e($plan["name"]) ?> - Tarif mensuel<input type="number" name="monthly[<?= e($planKey) ?>]" min="0" max="100000000" step="500" value="<?= e((string)$plan["monthly"]) ?>" <?= $planKey === "gratuit" ? "readonly" : "required" ?>></label><label>Taux de commission %<input type="number" name="commission[<?= e($planKey) ?>]" min="0" max="30" step="0.1" value="<?= e((string)$plan["commission"]) ?>" required></label><?php endforeach; ?><button type="submit"><i class="bi bi-save"></i> Enregistrer tarifs et taux</button></form><p class="admin-finance-note">Le clic sur « Confirmer payé » ne lance aucun transfert FedaPay : utilisez le canal de paiement choisi et confirmez uniquement après réussite. Pour retirer les commissions Olano vers votre propre compte, connectez-vous au tableau de bord marchand FedaPay et demandez-y le versement.</p></section><section class="admin-subscriptions" id="abonnements"><div class="admin-section-title"><div><h2>Demandes d’abonnement <span><?= count($pendingSubscriptions) ?></span></h2><p>Vérifiez les demandes professionnelles en attente.</p></div><span class="subscription-review-hint"><i class="bi bi-shield-check"></i> Paiements à contrôler</span></div>
<?php if ($subscriptionReadError): ?><div class="subscription-empty"><i class="bi bi-database-exclamation"></i> Importez les migrations <strong>008_abonnements.sql</strong> et <strong>009_suspendre_annonces_abonnement.sql</strong> pour gérer les abonnements.</div><?php elseif (!$pendingSubscriptions): ?><div class="subscription-empty"><i class="bi bi-check-circle"></i> Aucune demande payante en attente.</div><?php else: ?><div class="subscription-request-list"><?php foreach ($pendingSubscriptions as $subscription): ?><article class="subscription-request"><div class="subscription-request-icon <?= e($subscription['formule']) ?>"><i class="bi <?= $subscription['formule'] === 'premium' ? 'bi-stars' : 'bi-lightning-charge-fill' ?>"></i></div><div class="subscription-request-main"><strong><?= e(ucfirst($subscription['formule'])) ?> · <?= e($subscription['periode']) ?></strong><span><?= e($subscription['prenom'] . ' ' . $subscription['nom']) ?> · <a href="mailto:<?= e($subscription['email']) ?>"><?= e($subscription['email']) ?></a></span><small>Demandée le <?= e(date('d/m/Y à H:i', strtotime($subscription['date_creation']))) ?></small></div><div class="subscription-request-total"><?= number_format((float)$subscription['montant'], 0, ',', ' ') ?><small> FCFA</small></div><form method="post" action="abonnement-admin-action.php" onsubmit="return confirm('Confirmez-vous que le paiement a bien été reçu et vérifié ?');"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_admin_csrf']) ?>"><input type="hidden" name="subscription_id" value="<?= (int)$subscription['id'] ?>"><button type="submit"><i class="bi bi-check2-circle"></i> Paiement vérifié, activer</button></form></article><?php endforeach; ?></div><?php endif; ?></section>
<section class="admin-listings" id="logements"><div class="admin-section-title"><div><h2>Annonces à vérifier <span><?= $counts['pending'] ?></span></h2><p>Vérifiez les détails et les photos avant publication.</p></div><div class="review-legend"><i></i> En attente de validation</div></div>
<?php if (!$pending): ?><div class="admin-empty"><span><i class="bi bi-check2-circle"></i></span><h3>Tout est à jour</h3><p>Aucune nouvelle annonce n’attend votre validation.</p></div><?php else: ?>
<div class="review-list"><?php foreach ($pending as $listing): ?><article class="review-card"><div class="review-photo"><?php if ($listing['image']): ?><img src="<?= e($listing['image']) ?>" alt="Photo de <?= e($listing['titre']) ?>"><?php else: ?><i class="bi bi-image"></i><?php endif; ?><span><?= e($listing['type']) ?></span></div><div class="review-details"><div class="review-title-row"><div><span class="review-time"><i class="bi bi-clock"></i> Soumise le <?= e(date('d/m/Y à H:i', strtotime($listing['date_creation']))) ?></span><h3><?= e($listing['titre']) ?></h3><p class="review-location"><i class="bi bi-geo-alt"></i> <?= e($listing['quartier']) ?>, <?= e($listing['ville']) ?> · <?= e($listing['duree']) ?></p></div><strong class="review-price"><?= number_format((float)$listing['prix'], 0, ',', ' ') ?><small> FCFA / <?= e($listing['unite_prix']) ?></small></strong></div><p class="review-description"><?= e(mb_strimwidth($listing['description'], 0, 230, '…')) ?></p><div class="review-meta"><span><i class="bi bi-person"></i> <?= e($listing['prenom'] . ' ' . $listing['nom']) ?></span><a href="mailto:<?= e($listing['email']) ?>"><i class="bi bi-envelope"></i> <?= e($listing['email']) ?></a><span><i class="bi bi-stars"></i> <?= $listing['meuble'] ? 'Meublé' : 'Non meublé' ?></span></div><div class="review-equipment"><?php foreach (array_slice((array)json_decode($listing['equipe'], true), 0, 6) as $equipment): ?><span><?= e($equipment) ?></span><?php endforeach; ?></div><div class="review-actions"><a href="uploads/logements/" class="view-images" data-image="<?= e($listing['image'] ?? '') ?>"><i class="bi bi-images"></i> Voir la photo</a><div class="decision-buttons"><form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_admin_csrf']) ?>"><input type="hidden" name="listing_id" value="<?= (int)$listing['id'] ?>"><input type="hidden" name="action" value="reject"><button class="reject-listing" type="submit"><i class="bi bi-x-lg"></i> Renvoyer pour correction</button></form><form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_admin_csrf']) ?>"><input type="hidden" name="listing_id" value="<?= (int)$listing['id'] ?>"><input type="hidden" name="action" value="approve"><button class="approve-listing" type="submit"><i class="bi bi-check-lg"></i> Approuver et publier</button></form></div></div></div></article><?php endforeach; ?></div><?php endif; ?></section>
<?php require __DIR__ . "/admin-statistiques-section.php"; ?><?php require __DIR__ . "/admin-categories-section.php"; ?><?php require __DIR__ . "/admin-journal-section.php"; ?></main></div><div class="admin-photo-modal" id="adminPhotoModal" aria-hidden="true"><button id="closeAdminPhoto" aria-label="Fermer"><i class="bi bi-x-lg"></i></button><img id="adminPhoto" alt="Photo principale du logement"></div><script src="assets/js/admin.js"></script><script src="assets/js/admin-console.js"></script></body></html>
