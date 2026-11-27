<?php
declare(strict_types=1);

/** Calcule la commission Olano et le net du propriétaire, en FCFA entiers. */
function olanoCalculerCommissionReservation(PDO $pdo, int $listingOwnerId, float $grossAmount): array
{
    $planQuery = $pdo->prepare("SELECT formule FROM abonnements WHERE utilisateur_id = :user AND statut = 'actif' AND (date_fin IS NULL OR date_fin >= CURDATE()) ORDER BY date_creation DESC LIMIT 1");
    $planQuery->execute(['user' => $listingOwnerId]);
    $planKey = (string)($planQuery->fetchColumn() ?: 'gratuit');
    require_once __DIR__ . '/lire-formules.php';
    $plans = olanoLireFormules($pdo);
    $plan = $plans[$planKey] ?? $plans['gratuit'];
    $rate = (float)$plan['commission'];
    $commission = (float)round(max(0, $grossAmount) * $rate / 100, 0, PHP_ROUND_HALF_UP);

    return [
        'plan' => $planKey,
        'rate' => $rate,
        'gross' => (float)$grossAmount,
        'commission' => $commission,
        'net' => max(0, (float)$grossAmount - $commission),
    ];
}
