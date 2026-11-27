<?php
declare(strict_types=1);

/** Expire les formules échues et respecte la limite en conservant les annonces en base. */
function olanoSynchroniserAbonnement(PDO $pdo, int $userId): string
{
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();

    try {
        $expire = $pdo->prepare("UPDATE abonnements SET statut = 'expire' WHERE utilisateur_id = :user AND statut = 'actif' AND formule <> 'gratuit' AND date_fin < CURDATE()");
        $expire->execute(['user' => $userId]);

        $active = $pdo->prepare("SELECT formule FROM abonnements WHERE utilisateur_id = :user AND statut = 'actif' AND (date_fin IS NULL OR date_fin >= CURDATE()) ORDER BY date_creation DESC LIMIT 1");
        $active->execute(['user' => $userId]);
        $formula = (string)($active->fetchColumn() ?: '');
        if ($formula === '') {
            $free = $pdo->prepare("INSERT INTO abonnements (utilisateur_id, formule, periode, montant, statut, date_debut) VALUES (:user, 'gratuit', 'mensuel', 0, 'actif', CURDATE())");
            $free->execute(['user' => $userId]);
            $formula = 'gratuit';
        }

        require_once __DIR__ . '/lire-formules.php';
        $plans = olanoLireFormules($pdo);
        $plan = $plans[$formula] ?? $plans['gratuit'];
        $limit = array_key_exists('limit', $plan) ? $plan['limit'] : $plans['gratuit']['limit'];
        $listings = $pdo->prepare("SELECT id, statut FROM logements WHERE proprietaire_id = :user AND statut IN ('publie', 'en_attente') ORDER BY date_creation ASC, id ASC");
        $listings->execute(['user' => $userId]);
        $rows = $listings->fetchAll();
        if ($limit !== null) {
            foreach (array_slice($rows, (int)$limit) as $listing) {
                $suspend = $pdo->prepare("UPDATE logements SET statut_avant_abonnement = :previous_status, abonnement_suspendu = 1, statut = 'suspendu' WHERE id = :id AND abonnement_suspendu = 0");
                $suspend->execute(['previous_status' => $listing['statut'], 'id' => (int)$listing['id']]);
            }
            $capacity = max(0, (int)$limit - min(count($rows), (int)$limit));
        } else {
            $capacity = PHP_INT_MAX;
        }

        if ($capacity > 0) {
            $restore = $pdo->prepare("SELECT id, statut_avant_abonnement FROM logements WHERE proprietaire_id = :user AND abonnement_suspendu = 1 ORDER BY date_creation ASC, id ASC");
            $restore->execute(['user' => $userId]);
            $restoreListing = $pdo->prepare("UPDATE logements SET statut = :previous_status, statut_avant_abonnement = NULL, abonnement_suspendu = 0 WHERE id = :id AND abonnement_suspendu = 1");
            foreach (array_slice($restore->fetchAll(), 0, $capacity) as $listing) {
                $restoreListing->execute(['previous_status' => $listing['statut_avant_abonnement'], 'id' => (int)$listing['id']]);
            }
        }

        if ($ownsTransaction) $pdo->commit();
        return $formula;
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
