<?php
declare(strict_types=1);

/** Activate a paid plan only after a verified provider confirmation; safe to call repeatedly. */
function olanoActiverAbonnementPaye(PDO $pdo, int $subscriptionId): bool
{
    require_once __DIR__ . '/synchroniser-abonnement.php';
    $lookup = $pdo->prepare('SELECT id, utilisateur_id, formule, periode, statut FROM abonnements WHERE id = :id LIMIT 1 FOR UPDATE');
    $lookup->execute(['id' => $subscriptionId]);
    $subscription = $lookup->fetch();
    if (!$subscription) throw new RuntimeException('Abonnement introuvable.');
    if ($subscription['statut'] === 'actif') return false;
    if ($subscription['statut'] !== 'en_attente_paiement' || !in_array($subscription['formule'], ['standard', 'premium'], true)) {
        throw new RuntimeException('Cet abonnement n’attend plus de paiement.');
    }
    $months = ['mensuel' => 1, 'trimestriel' => 3, 'annuel' => 12][$subscription['periode']] ?? 0;
    if (!$months) throw new RuntimeException('La période de cet abonnement est invalide.');

    $start = new DateTimeImmutable('today');
    $targetMonth = $start->modify('first day of this month')->modify('+' . $months . ' months');
    $day = min((int)$start->format('d'), (int)$targetMonth->format('t'));
    $end = $targetMonth->setDate((int)$targetMonth->format('Y'), (int)$targetMonth->format('m'), $day);
    $close = $pdo->prepare("UPDATE abonnements SET statut = 'expire', date_fin = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE utilisateur_id = :user AND statut = 'actif'");
    $close->execute(['user' => (int)$subscription['utilisateur_id']]);
    $activate = $pdo->prepare("UPDATE abonnements SET statut = 'actif', date_debut = :start, date_fin = :end WHERE id = :id AND statut = 'en_attente_paiement'");
    $activate->execute(['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'), 'id' => $subscriptionId]);
    if ($activate->rowCount() !== 1) throw new RuntimeException('L’abonnement n’a pas pu être activé.');
    $cancel = $pdo->prepare("UPDATE abonnements SET statut = 'annule' WHERE utilisateur_id = :user AND statut = 'en_attente_paiement' AND id <> :id");
    $cancel->execute(['user' => (int)$subscription['utilisateur_id'], 'id' => $subscriptionId]);
    olanoSynchroniserAbonnement($pdo, (int)$subscription['utilisateur_id']);
    return true;
}
