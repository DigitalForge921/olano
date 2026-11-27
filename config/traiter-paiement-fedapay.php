<?php
declare(strict_types=1);

/** Reconcile a provider transaction against the immutable local order amount. */
function olanoFedapayReconcile(PDO $pdo, array $transaction): string
{
    $tx = olanoFedapayRecord($transaction);
    $providerId = (string)($tx['id'] ?? '');
    $merchantReference = (string)($tx['merchant_reference'] ?? '');
    if ($providerId === '' || $merchantReference === '') throw new RuntimeException('La transaction FedaPay est incomplète.');

    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare('SELECT * FROM paiements WHERE reference = :reference AND fournisseur = \'fedapay\' LIMIT 1 FOR UPDATE');
        $find->execute(['reference' => $merchantReference]);
        $payment = $find->fetch();
        if (!$payment) throw new RuntimeException('Aucun paiement Olano ne correspond à cette transaction.');
        if ((string)$payment['reference_fournisseur'] !== $providerId) throw new RuntimeException('La référence FedaPay ne correspond pas au paiement Olano.');

        $amount = (float)($tx['amount'] ?? -1);
        $currency = strtoupper((string)($tx['currency']['iso'] ?? $tx['currency'] ?? ''));
        if ($amount !== (float)$payment['montant'] || $currency !== 'XOF') throw new RuntimeException('Le montant ou la devise de la transaction ne correspond pas à la commande.');

        $providerStatus = strtolower((string)($tx['status'] ?? ''));
        $providerStatus = strtolower((string)($tx['status'] ?? ''));
        $current = (string)$payment['statut'];
        if ($current === 'paye' && $providerStatus !== 'refunded') {
            $pdo->commit();
            return 'paye';
        }
        $next = match ($providerStatus) {
            'approved', 'transferred' => 'paye',
            'declined', 'expired' => 'echec',
            'canceled', 'cancelled' => 'annule',
            'refunded' => 'rembourse',
            default => 'en_attente',
        };
        $save = $pdo->prepare('UPDATE paiements SET statut = :status, date_paiement = CASE WHEN :paid = 1 THEN COALESCE(date_paiement, NOW()) ELSE date_paiement END WHERE id = :id');
        $save->execute(['status' => $next, 'paid' => $next === 'paye' ? 1 : 0, 'id' => (int)$payment['id']]);

        if ($next === 'paye' && !empty($payment['abonnement_id'])) {
            require_once __DIR__ . '/activer-abonnement-paye.php';
            olanoActiverAbonnementPaye($pdo, (int)$payment['abonnement_id']);
        } elseif (!empty($payment['visite_id'])) {
            $visitStatus = $next === 'paye' ? 'payee' : ($next === 'rembourse' ? 'acceptee' : null);
            if ($visitStatus !== null) {
                $visitUpdate = $pdo->prepare("UPDATE demandes_visite SET statut = :status WHERE id = :id AND statut IN ('acceptee','payee')");
                $visitUpdate->execute(['status' => $visitStatus, 'id' => (int)$payment['visite_id']]);
                if ($next === 'paye' && $visitUpdate->rowCount() > 0) {
                    try {
                        $visitDetails = $pdo->prepare('SELECT d.locataire_id, d.rendez_vous, l.titre FROM demandes_visite d JOIN logements l ON l.id = d.logement_id WHERE d.id = :id');
                        $visitDetails->execute(['id' => (int)$payment['visite_id']]);
                        $visit = $visitDetails->fetch();
                        if ($visit) {
                            require_once __DIR__ . '/notifications.php';
                            olanoCreateNotification($pdo, (int)$visit['locataire_id'], null, 'visite_payee', 'Visite confirmée', 'Votre paiement est confirmé. Rendez-vous le ' . date('d/m/Y à H:i', strtotime($visit['rendez_vous'])) . ' pour visiter « ' . $visit['titre'] . ' ».', 'espace-locataire.php#visites', (int)$payment['visite_id']);
                        }
                    } catch (Throwable $notificationException) { error_log('Olano visit payment notification error: ' . $notificationException->getMessage()); }
                }
            }
        }
        $pdo->commit();
        return $next;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
