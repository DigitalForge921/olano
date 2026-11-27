<?php
$homes = [];
$reviewStats = [];
try {
    require_once __DIR__ . '/../config/database.php';
    $reviewQuery = olanoDatabase()->query("SELECT logement_id, AVG(note) AS moyenne, COUNT(*) AS total FROM avis WHERE statut = 'publie' GROUP BY logement_id");
    foreach ($reviewQuery->fetchAll() as $reviewStat) $reviewStats[(int)$reviewStat['logement_id']] = $reviewStat;
} catch (Throwable $exception) { error_log('Olano public review summary error: ' . $exception->getMessage()); }
try {
    require_once __DIR__ . '/../config/database.php';
    $pdo = olanoDatabase();
    $planStatement = null;
    try {
        $planStatement = $pdo->prepare("SELECT formule FROM abonnements WHERE utilisateur_id = :owner AND statut = 'actif' AND (date_fin IS NULL OR date_fin >= CURDATE()) ORDER BY date_creation DESC LIMIT 1");
    } catch (Throwable $exception) {
        error_log('Olano subscription badge lookup unavailable: ' . $exception->getMessage());
    }
    $statement = $pdo->query("SELECT l.id, l.proprietaire_id, l.titre, l.description, l.type, l.ville, l.quartier, l.duree, l.prix, l.unite_prix, l.chambres, l.voyageurs, l.equipe, l.meuble, (SELECT chemin FROM photos_logements WHERE logement_id = l.id ORDER BY ordre LIMIT 1) AS photo FROM logements l JOIN utilisateurs h ON h.id = l.proprietaire_id AND h.statut = 'actif' WHERE l.statut = 'publie' ORDER BY l.date_creation DESC");
    $photoStatement = $pdo->prepare('SELECT chemin FROM photos_logements WHERE logement_id = :id ORDER BY ordre');
    foreach ($statement->fetchAll() as $listing) {
        $photoStatement->execute(['id' => (int)$listing['id']]);
        $listingImages = array_column($photoStatement->fetchAll(), 'chemin');
        $reviewStat = $reviewStats[(int)$listing['id']] ?? null;
        $ownerPlan = '';
        if ($planStatement) {
            $planStatement->execute(['owner' => (int)$listing['proprietaire_id']]);
            $ownerPlan = (string)($planStatement->fetchColumn() ?: 'gratuit');
        }
        $homes[] = [
            'id' => 'db-' . (int)$listing['id'], 'title' => $listing['titre'], 'city' => $listing['ville'], 'description' => $listing['description'],
            'district' => $listing['quartier'], 'type' => $listing['type'], 'mode' => $listing['duree'],
            'price' => (int)$listing['prix'], 'unit' => $listing['unite_prix'], 'rooms' => (int)$listing['chambres'], 'max_guests' => (int)$listing['voyageurs'],
            'badge' => 'Annonce vérifiée', 'plan_badge' => in_array($ownerPlan, ['standard', 'premium'], true) ? $ownerPlan : '', 'image' => '', 'image_url' => $listing['photo'] ?: 'assets/images/logement-placeholder.svg', 'images' => $listingImages,
            'rating' => $reviewStat ? number_format((float)$reviewStat['moyenne'], 2, ',', '') : 'Nouveau',
            'reviews' => $reviewStat ? (int)$reviewStat['total'] : 0, 'features' => (array)json_decode($listing['equipe'], true),
        ];
    }
} catch (Throwable $exception) {
    error_log('Olano public listing read error: ' . $exception->getMessage());
}
if (!function_exists('e')) { function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); } }
