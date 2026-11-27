<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'] ?? '', ['locataire', 'proprietaire', 'agent'], true)) {
    header('Location: connexion.php?mode=connexion&next=' . rawurlencode('messagerie.php'));
    exit;
}
$_SESSION['olano_csrf'] ??= bin2hex(random_bytes(32));
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$user = $_SESSION['olano_user'];
$userId = (int)$user['id'];
$isTenant = ($user['profil'] ?? '') === 'locataire';
$pdo = null;
$threads = [];
$messages = [];
$selectedConversation = null;
$newListing = null;
$error = '';
$sentNotice = (($_GET['envoye'] ?? '') === '1');
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals((string)$_SESSION['olano_csrf'], (string)($_POST['csrf_token'] ?? ''))) throw new RuntimeException('Votre session a expiré. Rechargez la page.');
        $content = trim((string)($_POST['contenu'] ?? ''));
        if ($content === '' || mb_strlen($content) > 3000) throw new RuntimeException('Écrivez un message de 1 à 3 000 caractères.');
        $conversationId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $pdo->beginTransaction();
        if (!$conversationId) {
            if (!$isTenant) throw new RuntimeException('Seul un locataire peut démarrer une conversation depuis une annonce.');
            $rawListing = (string)($_POST['listing_id'] ?? '');
            if (!preg_match('/^db-([1-9][0-9]*)$/', $rawListing, $match)) throw new RuntimeException('Cette annonce ne permet pas d’ouvrir une conversation.');
            $listingQuery = $pdo->prepare("SELECT id, proprietaire_id FROM logements WHERE id = :id AND statut = 'publie' FOR UPDATE");
            $listingQuery->execute(['id' => (int)$match[1]]);
            $listing = $listingQuery->fetch();
            if (!$listing || (int)$listing['proprietaire_id'] === $userId) throw new RuntimeException('Cette annonce n’est pas disponible pour une nouvelle conversation.');
            $create = $pdo->prepare('INSERT INTO conversations_logements (logement_id, locataire_id) VALUES (:listing, :tenant) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
            $create->execute(['listing' => (int)$listing['id'], 'tenant' => $userId]);
            $conversationId = (int)$pdo->lastInsertId();
        }
        $access = $pdo->prepare('SELECT c.id, c.locataire_id, l.proprietaire_id, l.titre FROM conversations_logements c JOIN logements l ON l.id = c.logement_id WHERE c.id = :id FOR UPDATE');
        $access->execute(['id' => $conversationId]);
        $thread = $access->fetch();
        if (!$thread || ($userId !== (int)$thread['locataire_id'] && $userId !== (int)$thread['proprietaire_id'])) throw new RuntimeException('Cette conversation ne vous est pas accessible.');
        $insert = $pdo->prepare('INSERT INTO messages_conversation (conversation_id, auteur_id, contenu) VALUES (:conversation, :author, :content)');
        $insert->execute(['conversation' => $conversationId, 'author' => $userId, 'content' => $content]);
        $messageId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE conversations_logements SET derniere_activite = CURRENT_TIMESTAMP WHERE id = :id')->execute(['id' => $conversationId]);
        try {
            require_once __DIR__ . '/config/notifications.php';
            $recipientId = $userId === (int)$thread['locataire_id'] ? (int)$thread['proprietaire_id'] : (int)$thread['locataire_id'];
            olanoCreateNotification($pdo, $recipientId, null, 'message_' . $messageId, 'Nouveau message', mb_strimwidth($content, 0, 300, '…'), 'messagerie.php?conversation=' . $conversationId, null, $conversationId);
        } catch (Throwable $notificationException) { error_log('Olano internal message notification error: ' . $notificationException->getMessage()); }
        $pdo->commit();
        header('Location: messagerie.php?conversation=' . $conversationId . '&envoye=1');
        exit;
    }

    $listQuery = $pdo->prepare('SELECT c.id, c.derniere_activite, l.id AS logement_id, l.titre, l.ville, l.quartier, (SELECT chemin FROM photos_logements WHERE logement_id=l.id ORDER BY ordre LIMIT 1) AS image, CASE WHEN c.locataire_id=:tenant_label THEN CONCAT(h.prenom, \' \', h.nom) ELSE CONCAT(t.prenom, \' \', t.nom) END AS correspondant, (SELECT contenu FROM messages_conversation m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS dernier_message, (SELECT COUNT(*) FROM messages_conversation m WHERE m.conversation_id=c.id AND m.auteur_id<>:reader AND m.lu_at IS NULL) AS non_lus FROM conversations_logements c JOIN logements l ON l.id=c.logement_id JOIN utilisateurs h ON h.id=l.proprietaire_id JOIN utilisateurs t ON t.id=c.locataire_id WHERE (c.locataire_id=:tenant_where OR l.proprietaire_id=:owner_where) ORDER BY c.derniere_activite DESC');
    $listQuery->execute(['tenant_label' => $userId, 'reader' => $userId, 'tenant_where' => $userId, 'owner_where' => $userId]);
    $threads = $listQuery->fetchAll();
    $selectedId = filter_var($_GET['conversation'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    if ($selectedId) {
        $threadQuery = $pdo->prepare('SELECT c.id, c.locataire_id, l.proprietaire_id, l.titre, l.ville, l.quartier, CASE WHEN c.locataire_id=:tenant THEN CONCAT(h.prenom, \' \', h.nom) ELSE CONCAT(t.prenom, \' \', t.nom) END AS correspondant FROM conversations_logements c JOIN logements l ON l.id=c.logement_id JOIN utilisateurs h ON h.id=l.proprietaire_id JOIN utilisateurs t ON t.id=c.locataire_id WHERE c.id=:id AND (c.locataire_id=:tenant_access OR l.proprietaire_id=:owner_access)');
        $threadQuery->execute(['tenant' => $userId, 'id' => $selectedId, 'tenant_access' => $userId, 'owner_access' => $userId]);
        $selectedConversation = $threadQuery->fetch() ?: null;
        if ($selectedConversation) {
            $pdo->prepare('UPDATE messages_conversation SET lu_at=CURRENT_TIMESTAMP WHERE conversation_id=:id AND auteur_id<>:user AND lu_at IS NULL')->execute(['id' => $selectedId, 'user' => $userId]);
            $messagesQuery = $pdo->prepare('SELECT m.id, m.auteur_id, m.contenu, m.date_creation, u.prenom, u.nom FROM messages_conversation m JOIN utilisateurs u ON u.id=m.auteur_id WHERE m.conversation_id=:id ORDER BY m.id ASC');
            $messagesQuery->execute(['id' => $selectedId]);
            $messages = $messagesQuery->fetchAll();
        }
    }
    $listingRaw = (string)($_GET['logement'] ?? '');
    if ($isTenant && preg_match('/^db-([1-9][0-9]*)$/', $listingRaw, $match)) {
        $listingQuery = $pdo->prepare("SELECT id, titre, ville, quartier FROM logements WHERE id=:id AND statut='publie' AND proprietaire_id<>:tenant LIMIT 1");
        $listingQuery->execute(['id' => (int)$match[1], 'tenant' => $userId]);
        $newListing = $listingQuery->fetch() ?: null;
    }
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Olano internal messenger error: ' . $exception->getMessage());
    $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'La messagerie nécessite la migration database/019_messagerie_interne.sql.';
}
$backUrl = $isTenant ? 'espace-locataire.php' : 'dashboard-proprietaire.php';
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Messagerie — Olano</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/messagerie.css?v=20261116" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head><body class="messenger-page"><nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><a class="messenger-back" href="<?= e($backUrl) ?>"><i class="bi bi-arrow-left"></i> Retour à mon espace</a></div></nav><main class="messenger-main"><header><span class="eyebrow">ÉCHANGES SUR OLANO</span><h1>Messagerie</h1><p>Échangez au sujet d’une annonce avec son propriétaire ou son locataire.</p></header><?php if ($error): ?><div class="messenger-alert"><i class="bi bi-info-circle"></i><?= e($error) ?></div><?php endif; ?><div class="messenger-layout"><aside class="messenger-threads"><div class="messenger-threads-title"><strong>Conversations</strong><span><?= count($threads) ?></span></div><?php if (!$threads): ?><div class="messenger-empty-small">Aucune conversation pour le moment.</div><?php else: ?><?php foreach ($threads as $thread): ?><a class="messenger-thread<?= (int)($_GET['conversation'] ?? 0)===(int)$thread['id']?' active':'' ?>" href="messagerie.php?conversation=<?= (int)$thread['id'] ?>"><img src="<?= e($thread['image'] ?: 'assets/images/logement-placeholder.svg') ?>" alt=""><span><strong><?= e($thread['correspondant']) ?></strong><small><?= e($thread['titre']) ?> · <?= e($thread['ville']) ?></small><em><?= e(mb_strimwidth((string)($thread['dernier_message'] ?? ''),0,70,'…')) ?></em></span><?php if ((int)$thread['non_lus']>0): ?><b><?= (int)$thread['non_lus'] ?></b><?php endif; ?></a><?php endforeach; ?><?php endif; ?></aside><section class="messenger-chat"><?php if ($selectedConversation): ?><div class="messenger-chat-head"><span><strong><?= e($selectedConversation['correspondant']) ?></strong><small><?= e($selectedConversation['titre']) ?> · <?= e($selectedConversation['quartier']) ?>, <?= e($selectedConversation['ville']) ?></small></span></div><div class="messenger-messages" id="messengerMessages"><?php foreach ($messages as $message): ?><article class="messenger-bubble<?= (int)$message['auteur_id']===$userId?' mine':'' ?>"><p><?= nl2br(e($message['contenu'])) ?></p><time><?= e(date('d/m/Y à H:i',strtotime($message['date_creation']))) ?></time></article><?php endforeach; ?></div><form class="messenger-compose" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="conversation_id" value="<?= (int)$selectedConversation['id'] ?>"><label for="messageContent">Votre message</label><textarea id="messageContent" name="contenu" maxlength="3000" rows="3" required placeholder="Écrivez votre message…"></textarea><button type="submit"><i class="bi bi-send"></i> Envoyer</button></form><?php elseif ($newListing): ?><div class="messenger-new-head"><span class="eyebrow">CONTACTER LE PROPRIÉTAIRE</span><h2><?= e($newListing['titre']) ?></h2><p><?= e($newListing['quartier']) ?>, <?= e($newListing['ville']) ?></p></div><form class="messenger-compose new-message" method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="listing_id" value="db-<?= (int)$newListing['id'] ?>"><label for="messageContent">Votre message</label><textarea id="messageContent" name="contenu" maxlength="3000" rows="5" required placeholder="Présentez-vous ou posez une question au propriétaire…"></textarea><button type="submit"><i class="bi bi-send"></i> Envoyer le premier message</button></form><?php else: ?><div class="messenger-chat-empty"><i class="bi bi-chat-square-text"></i><h2>Vos échanges sur les logements</h2><p>Choisissez une conversation à gauche ou ouvrez une annonce pour contacter son propriétaire.</p></div><?php endif; ?></section></div><?php if ($sentNotice): ?><script>history.replaceState(null,'',location.pathname+location.search.replace(/&?envoye=1/,''));</script><?php endif; ?></main><script>const box=document.getElementById('messengerMessages');if(box)box.scrollTop=box.scrollHeight;</script></body></html>
