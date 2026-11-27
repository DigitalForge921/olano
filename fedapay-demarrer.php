<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
$user = $_SESSION['olano_user'] ?? null;
$payment = null;
if (!$user) { header('Location: connexion.php?mode=connexion'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(400); exit('Demande invalide. Rechargez la page puis réessayez.');
}

try {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/config/fedapay.php';
    $pdo = olanoDatabase();
    $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$paymentId) throw new RuntimeException('Le paiement demandé est introuvable.');
    $lookup = $pdo->prepare('SELECT p.*, u.prenom, u.nom, u.email, u.telephone FROM paiements p JOIN utilisateurs u ON u.id = p.utilisateur_id WHERE p.id = :id AND p.utilisateur_id = :user LIMIT 1');
    $lookup->execute(['id' => $paymentId, 'user' => (int)$user['id']]);
    $payment = $lookup->fetch();
    if (!$payment) throw new RuntimeException('Ce paiement ne vous appartient pas.');
    if ($payment['statut'] === 'paye') {
        if (!empty($payment['abonnement_id'])) { header('Location: formules.php?paiement=confirme'); exit; }
        $target = $payment['reservation_id'] ? 'reservation' : (!empty($payment['visite_id']) ? 'visite' : 'abonnement');
        $targetId = (int)($payment['reservation_id'] ?: ($payment['visite_id'] ?: $payment['abonnement_id']));
        header('Location: checkout.php?type=' . $target . '&id=' . $targetId . '&result=success'); exit;
    }
    if ($payment['reservation_id']) {
        $order = $pdo->prepare("SELECT statut FROM reservations WHERE id = :id AND locataire_id = :user LIMIT 1");
        $order->execute(['id' => (int)$payment['reservation_id'], 'user' => (int)$user['id']]);
        if ($order->fetchColumn() !== 'acceptee') throw new RuntimeException('Le propriétaire doit accepter la réservation avant son paiement.');
    } elseif ($payment['abonnement_id']) {
        $order = $pdo->prepare("SELECT statut FROM abonnements WHERE id = :id AND utilisateur_id = :user LIMIT 1");
        $order->execute(['id' => (int)$payment['abonnement_id'], 'user' => (int)$user['id']]);
        if ($order->fetchColumn() !== 'en_attente_paiement') throw new RuntimeException('Cet abonnement n’attend plus de paiement.');
    } elseif ($payment['visite_id']) {
        $order = $pdo->prepare("SELECT statut, rendez_vous FROM demandes_visite WHERE id = :id AND locataire_id = :user LIMIT 1");
        $order->execute(['id' => (int)$payment['visite_id'], 'user' => (int)$user['id']]);
        $visitOrder = $order->fetch();
        if (!$visitOrder || $visitOrder['statut'] !== 'acceptee' || empty($visitOrder['rendez_vous'])) throw new RuntimeException('Le propriétaire doit accepter la demande et fixer le rendez-vous avant le paiement des frais de visite.');
        require_once __DIR__ . '/config/visites.php';
        if ((float)$payment['montant'] !== (float)OLANO_FRAIS_VISITE) throw new RuntimeException('Le montant des frais de visite ne correspond pas au tarif Olano.');
    }
    if (!olanoFedapayDisponible()) throw new RuntimeException('Le paiement FedaPay n’est pas encore configuré. Ajoutez la clé secrète dans les variables du serveur.');

    $providerId = (string)($payment['reference_fournisseur'] ?? '');
    if ($payment['fournisseur'] === 'fedapay' && $providerId !== '') {
        $existing = olanoFedapayRecord(olanoFedapayRequest('GET', 'transactions/' . rawurlencode($providerId)));
        $providerStatus = strtolower((string)($existing['status'] ?? ''));
        if (in_array($providerStatus, ['approved', 'transferred'], true)) {
            require_once __DIR__ . '/config/traiter-paiement-fedapay.php';
            olanoFedapayReconcile($pdo, $existing);
            if (!empty($payment['abonnement_id'])) { header('Location: formules.php?paiement=confirme'); exit; }
            $target = $payment['reservation_id'] ? 'reservation' : (!empty($payment['visite_id']) ? 'visite' : 'abonnement');
            $targetId = (int)($payment['reservation_id'] ?: ($payment['visite_id'] ?: $payment['abonnement_id']));
            header('Location: checkout.php?type=' . $target . '&id=' . $targetId . '&result=success'); exit;
        }
        if (!in_array($providerStatus, ['pending', ''], true)) {
            $providerId = '';
        }
    }

    if ($providerId === '') {
        $amount = (int)round((float)$payment['montant']);
        if ($amount < 1 || abs($amount - (float)$payment['montant']) > 0.001) throw new RuntimeException('Le montant doit être un nombre entier en FCFA.');
        $phone = trim((string)($payment['telephone'] ?? ''));
        $phoneData = $phone !== '' ? ['number' => $phone, 'country' => 'bj'] : null;
        $customer = ['firstname' => (string)$payment['prenom'], 'lastname' => (string)$payment['nom'], 'email' => (string)$payment['email']];
        if ($phoneData) $customer['phone_number'] = $phoneData;
        $description = $payment['reservation_id'] ? 'Réservation Olano ' . $payment['reference'] : (!empty($payment['visite_id']) ? 'Frais de visite Olano ' . $payment['reference'] : 'Abonnement Olano ' . $payment['reference']);
        $created = olanoFedapayRecord(olanoFedapayRequest('POST', 'transactions', [
            'description' => $description,
            'amount' => $amount,
            'currency' => ['iso' => 'XOF'],
            'callback_url' => olanoFedapayCallbackUrl((string)$payment['reference']),
            'merchant_reference' => (string)$payment['reference'],
            'customer' => $customer,
        ]));
        $providerId = (string)($created['id'] ?? '');
        if ($providerId === '') throw new RuntimeException('FedaPay n’a pas renvoyé de référence de transaction.');
        $save = $pdo->prepare("UPDATE paiements SET fournisseur = 'fedapay', reference_fournisseur = :provider, statut = 'en_attente' WHERE id = :id AND statut <> 'paye'");
        $save->execute(['provider' => $providerId, 'id' => $paymentId]);
    }

    $tokenResponse = olanoFedapayRecord(olanoFedapayRequest('POST', 'transactions/' . rawurlencode($providerId) . '/token'));
    $paymentUrl = (string)($tokenResponse['url'] ?? $tokenResponse['payment_url'] ?? $tokenResponse['token']['url'] ?? '');
    if ($paymentUrl === '' || !filter_var($paymentUrl, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($paymentUrl), 'https://')) {
        throw new RuntimeException('FedaPay n’a pas renvoyé de lien de paiement sécurisé.');
    }
    $saveUrl = $pdo->prepare('UPDATE paiements SET fournisseur = \'fedapay\', reference_fournisseur = :provider, url_paiement = :url, statut = \'en_attente\' WHERE id = :id AND statut <> \'paye\'');
    $saveUrl->execute(['provider' => $providerId, 'url' => $paymentUrl, 'id' => $paymentId]);
    header('Location: ' . $paymentUrl, true, 303); exit;
} catch (Throwable $exception) {
    error_log('Olano FedaPay start error: ' . $exception->getMessage());
    $target = is_array($payment) ? (!empty($payment['reservation_id']) ? 'reservation' : (!empty($payment['visite_id']) ? 'visite' : 'abonnement')) : 'abonnement';
    $targetId = is_array($payment) ? (int)($payment['reservation_id'] ?: ($payment['visite_id'] ?: $payment['abonnement_id'])) : 0;
    if ($targetId) { header('Location: checkout.php?type=' . $target . '&id=' . $targetId . '&result=error'); exit; }
    http_response_code(400);
    echo htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8');
}
