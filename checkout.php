<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
$_SESSION['olano_csrf'] ??= bin2hex(random_bytes(32));
$user = $_SESSION['olano_user'] ?? null;
if (!$user) {
    header('Location: connexion.php?mode=connexion');
    exit;
}
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
require_once __DIR__ . '/config/fedapay.php';
$kind = (string)($_GET['type'] ?? '');
$orderId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$checkout = null;
$payment = null;
$commission = ['rate' => 0.0, 'commission' => 0.0, 'net' => 0.0];
$pageError = '';
$successUrl = in_array($user['profil'] ?? '', ['proprietaire', 'agent'], true) ? 'formules.php' : 'espace-locataire.php#visites';

try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    if (!$orderId || !in_array($kind, ['reservation', 'abonnement', 'visite'], true)) {
        throw new RuntimeException('Cette commande est introuvable.');
    }

    if ($kind === 'reservation') {
        if (($user['profil'] ?? '') !== 'locataire') throw new RuntimeException('Seul le locataire concerné peut régler cette réservation.');
        $query = $pdo->prepare("SELECT r.id, r.locataire_id, r.montant_estime AS montant, r.statut, r.date_debut, r.date_fin, r.unite_prix, l.proprietaire_id, l.titre, l.ville, l.quartier, l.unite_prix AS unite_annonce, u.prenom AS hote_prenom, u.nom AS hote_nom FROM reservations r JOIN logements l ON l.id = r.logement_id JOIN utilisateurs u ON u.id = l.proprietaire_id WHERE r.id = :id AND r.locataire_id = :user LIMIT 1");
        $query->execute(['id' => $orderId, 'user' => (int)$user['id']]);
        $order = $query->fetch();
        if (!$order || $order['statut'] !== 'acceptee') throw new RuntimeException('Le paiement sera disponible après acceptation de la demande par le propriétaire.');
        $checkout = ['id' => (int)$order['id'], 'type' => 'reservation', 'title' => $order['titre'], 'detail' => $order['quartier'] . ', ' . $order['ville'], 'period' => date('d/m/Y à H:i', strtotime($order['date_debut'])) . ' – ' . date('d/m/Y à H:i', strtotime($order['date_fin'])), 'amount' => (float)$order['montant'], 'unit' => $order['unite_prix'], 'counterparty' => trim($order['hote_prenom'] . ' ' . $order['hote_nom'])];
        require_once __DIR__ . '/config/commissions.php';
        $commission = olanoCalculerCommissionReservation($pdo, (int)$order['proprietaire_id'], (float)$order['montant']);
        $paymentLookup = $pdo->prepare('SELECT id, reference, statut FROM paiements WHERE reservation_id = :id AND utilisateur_id = :user LIMIT 1');
        $paymentLookup->execute(['id' => $orderId, 'user' => (int)$user['id']]);
    } elseif ($kind === 'visite') {
        if (($user['profil'] ?? '') !== 'locataire') throw new RuntimeException('Seul le locataire concerné peut régler ces frais de visite.');
        require_once __DIR__ . '/config/visites.php';
        $query = $pdo->prepare("SELECT d.id, d.locataire_id, d.statut, d.rendez_vous, l.titre, l.ville, l.quartier, h.prenom AS hote_prenom, h.nom AS hote_nom FROM demandes_visite d JOIN logements l ON l.id = d.logement_id JOIN utilisateurs h ON h.id = l.proprietaire_id WHERE d.id = :id AND d.locataire_id = :user LIMIT 1");
        $query->execute(['id' => $orderId, 'user' => (int)$user['id']]);
        $order = $query->fetch();
        if (!$order || !in_array($order['statut'], ['acceptee', 'payee'], true) || empty($order['rendez_vous'])) throw new RuntimeException('Le propriétaire doit d’abord accepter la demande et fixer un rendez-vous.');
        $checkout = ['id' => (int)$order['id'], 'type' => 'visite', 'title' => 'Visite · ' . $order['titre'], 'detail' => $order['quartier'] . ', ' . $order['ville'], 'period' => 'Rendez-vous le ' . date('d/m/Y à H:i', strtotime($order['rendez_vous'])), 'amount' => OLANO_FRAIS_VISITE, 'unit' => '', 'counterparty' => trim($order['hote_prenom'] . ' ' . $order['hote_nom'])];
        $paymentLookup = $pdo->prepare('SELECT id, reference, statut FROM paiements WHERE visite_id = :id AND utilisateur_id = :user LIMIT 1');
        $paymentLookup->execute(['id' => $orderId, 'user' => (int)$user['id']]);
    } else {
        if (!in_array($user['profil'] ?? '', ['proprietaire', 'agent'], true)) throw new RuntimeException('Cette commande d’abonnement n’appartient pas à votre profil.');
        $query = $pdo->prepare("SELECT id, formule, periode, montant, statut FROM abonnements WHERE id = :id AND utilisateur_id = :user LIMIT 1");
        $query->execute(['id' => $orderId, 'user' => (int)$user['id']]);
        $order = $query->fetch();
        if (!$order || $order['statut'] !== 'en_attente_paiement' || !in_array($order['formule'], ['standard', 'premium'], true)) throw new RuntimeException('Cette demande d’abonnement n’attend pas de paiement.');
        $formulaNames = ['standard' => 'Standard', 'premium' => 'Premium'];
        $periodNames = ['mensuel' => '1 mois', 'trimestriel' => '3 mois', 'annuel' => '12 mois'];
        $checkout = ['id' => (int)$order['id'], 'type' => 'abonnement', 'title' => 'Formule ' . $formulaNames[$order['formule']], 'detail' => 'Olano · formule professionnelle', 'period' => $periodNames[$order['periode']] ?? $order['periode'], 'amount' => (float)$order['montant'], 'unit' => '', 'counterparty' => 'Olano'];
        $paymentLookup = $pdo->prepare('SELECT id, reference, statut FROM paiements WHERE abonnement_id = :id AND utilisateur_id = :user LIMIT 1');
        $paymentLookup->execute(['id' => $orderId, 'user' => (int)$user['id']]);
    }

    $payment = $paymentLookup->fetch() ?: null;
    if (!$payment) {
        $reference = 'OLN-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $insert = $pdo->prepare('INSERT INTO paiements (utilisateur_id, reservation_id, abonnement_id, visite_id, reference, montant, commission_taux, commission_montant, montant_net_proprietaire, devise, statut) VALUES (:user, :reservation, :subscription, :visit, :reference, :amount, :commission_rate, :commission_amount, :owner_net, \'XOF\', \'prepare\') ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
        $insert->execute(['user' => (int)$user['id'], 'reservation' => $kind === 'reservation' ? $orderId : null, 'subscription' => $kind === 'abonnement' ? $orderId : null, 'visit' => $kind === 'visite' ? $orderId : null, 'reference' => $reference, 'amount' => $checkout['amount'], 'commission_rate' => $commission['rate'], 'commission_amount' => $commission['commission'], 'owner_net' => $commission['net']]);
        $paymentById = $pdo->prepare('SELECT id, reference, statut FROM paiements WHERE id = :id LIMIT 1');
        $paymentById->execute(['id' => (int)$pdo->lastInsertId()]);
        $payment = $paymentById->fetch() ?: null;
    }
    if ($kind === 'reservation' && $payment && $payment['statut'] !== 'paye') {
        $saveCommission = $pdo->prepare("UPDATE paiements SET commission_taux = :rate, commission_montant = :commission, montant_net_proprietaire = :net WHERE id = :id AND statut <> 'paye'");
        $saveCommission->execute(['rate' => $commission['rate'], 'commission' => $commission['commission'], 'net' => $commission['net'], 'id' => (int)$payment['id']]);
    }
} catch (Throwable $exception) {
    error_log('Olano checkout initialization error: ' . $exception->getMessage());
    $pageError = $exception instanceof RuntimeException ? $exception->getMessage() : 'La page de paiement n’est pas encore initialisée. Vérifiez que les migrations 010_paiements.sql et 011_durees_et_commissions.sql sont appliquées.';
}

$statusNames = ['prepare' => 'À régler', 'en_attente' => 'Paiement en attente', 'paye' => 'Paiement confirmé', 'echec' => 'Paiement échoué', 'annule' => 'Paiement annulé', 'rembourse' => 'Remboursé'];
$formatPrice = static fn($amount) => number_format((float)$amount, 0, ',', ' ');
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Paiement sécurisé — Olano</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"><link href="assets/css/checkout.css" rel="stylesheet"><link href="assets/css/checkout-ux.css" rel="stylesheet"><link href="assets/css/olano-theme.css?v=20261022-interior" rel="stylesheet"></head><body class="checkout-page">
<nav class="navbar site-nav"><div class="container-xl"><a class="navbar-brand brand" href="index.php"><span class="brand-mark"><i class="bi bi-house-heart-fill"></i></span>olano<span class="brand-dot">.</span></a><a class="checkout-back" href="<?= e($successUrl) ?>"><i class="bi bi-arrow-left"></i> Retour à mon espace</a></div></nav>
<main class="checkout-main"><div class="checkout-heading"><span class="eyebrow">ÉTAPE FINALE · COMMANDE <?= $payment ? e($payment['reference']) : '' ?></span><h1>Votre paiement,<br><em>en toute sérénité.</em></h1><p>Vérifiez le récapitulatif avant de continuer.</p></div>
<?php if ($pageError): ?><div class="checkout-alert"><i class="bi bi-info-circle"></i><span><?= e($pageError) ?></span></div><?php elseif ($checkout && $payment): ?>
<?php if (($_GET['result'] ?? '') === 'success'): ?><div class="checkout-alert checkout-alert-success"><i class="bi bi-check-circle"></i><span>Paiement confirmé par FedaPay. Votre commande est réglée.</span></div><?php elseif (($_GET['result'] ?? '') === 'pending'): ?><div class="checkout-alert"><i class="bi bi-hourglass-split"></i><span>Le paiement est encore en cours de confirmation. Cette page se mettra à jour après le retour de FedaPay.</span></div><?php elseif (($_GET['result'] ?? '') === 'failed'): ?><div class="checkout-alert"><i class="bi bi-exclamation-circle"></i><span>Le paiement n’a pas abouti. Vous pouvez réessayer.</span></div><?php elseif (($_GET['result'] ?? '') === 'error'): ?><div class="checkout-alert"><i class="bi bi-exclamation-circle"></i><span>FedaPay n’a pas pu démarrer le paiement. Réessayez dans un instant ou contactez Olano si le problème persiste.</span></div><?php endif; ?>
<div class="checkout-layout"><section class="checkout-panel"><div class="checkout-panel-title"><div><span class="eyebrow">RÉCAPITULATIF</span><h2><?= e($checkout['title']) ?></h2><p><?= e($checkout['detail']) ?></p></div><span class="checkout-product-icon"><i class="bi <?= $checkout['type'] === 'abonnement' ? 'bi-gem' : ($checkout['type'] === 'visite' ? 'bi-calendar2-heart' : 'bi-house-heart') ?>"></i></span></div><dl class="checkout-details"><div><dt><?= in_array($checkout['type'], ['abonnement','visite'], true) ? 'Rendez-vous prévu' : 'Dates du séjour' ?></dt><dd><?= e($checkout['period']) ?></dd></div><?php if (in_array($checkout['type'], ['reservation','visite'], true)): ?><div><dt><?= $checkout['type'] === 'visite' ? 'Propriétaire' : 'Hôte' ?></dt><dd><?= e($checkout['counterparty']) ?></dd></div><?php else: ?><div><dt>Facturé</dt><dd><?= e(strtolower($checkout['period'])) ?></dd></div><?php endif; ?><div><dt>Référence Olano</dt><dd><?= e($payment['reference']) ?></dd></div></dl><div class="checkout-total"><span><?= $checkout['type'] === 'visite' ? 'Frais fixes de visite' : 'Total à régler' ?></span><strong><?= $formatPrice($checkout['amount']) ?> <small>FCFA</small></strong></div><?php if ($checkout['type'] === 'visite'): ?><p class="checkout-muted">Après confirmation du paiement, votre visite est réservée au rendez-vous indiqué. Ces frais de visite ne sont pas le loyer.</p><?php endif; ?><p class="checkout-status"><i class="bi bi-hourglass-split"></i> Statut : <?= e($statusNames[$payment['statut']] ?? $payment['statut']) ?></p></section>
<section class="checkout-panel checkout-methods"><span class="eyebrow">PAIEMENT SÉCURISÉ</span><h2>Réglez votre commande</h2><p class="checkout-muted">FedaPay vous redirige vers sa page sécurisée pour choisir le moyen de paiement disponible sur votre compte.</p><div class="checkout-method"><span class="method-icon mobile"><i class="bi bi-phone"></i></span><span><strong>Mobile Money</strong><small>Selon les moyens activés par FedaPay</small></span><span class="method-soon">FedaPay</span></div><div class="checkout-method"><span class="method-icon card"><i class="bi bi-credit-card"></i></span><span><strong>Autres moyens disponibles</strong><small>Proposés sur la page de paiement FedaPay</small></span><span class="method-soon">Sécurisé</span></div><div class="checkout-security"><i class="bi bi-shield-lock"></i><span>Vos informations bancaires sont saisies uniquement sur la page sécurisée de FedaPay. Olano vérifie la confirmation auprès du prestataire.</span></div><?php if ((int)($payment['statut'] === 'paye')): ?><div class="checkout-paid-confirmation"><i class="bi bi-check-circle-fill"></i> Cette commande est déjà réglée.</div><?php elseif (olanoFedapayDisponible()): ?><form method="post" action="fedapay-demarrer.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['olano_csrf']) ?>"><input type="hidden" name="payment_id" value="<?= (int)$payment['id'] ?>"><button class="checkout-pay-button" type="submit"><i class="bi bi-lock-fill"></i> Payer <?= $formatPrice($checkout['amount']) ?> FCFA <i class="bi bi-arrow-right"></i></button></form><?php else: ?><div class="checkout-setup-notice"><i class="bi bi-gear"></i><span>Le paiement sera disponible dès que la clé FedaPay sera ajoutée à la configuration du serveur.</span></div><button class="checkout-pay-disabled" type="button" disabled><i class="bi bi-lock"></i> Configuration FedaPay requise</button><?php endif; ?></section></div>
<?php endif; ?></main><footer class="checkout-footer"><span>© <?= date('Y') ?> Olano</span><span><i class="bi bi-shield-check"></i> <?= $payment ? e($statusNames[$payment['statut']] ?? '') : 'Commande sécurisée' ?></span></footer></body></html>
