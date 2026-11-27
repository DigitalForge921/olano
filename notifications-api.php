<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (empty($_SESSION['olano_user']) || !in_array($_SESSION['olano_user']['profil'] ?? '', ['proprietaire', 'agent', 'locataire'], true)) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
}
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $userId = (int)$_SESSION['olano_user']['id'];
    $count = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE utilisateur_id = :user_id AND lu_at IS NULL');
    $count->execute(['user_id' => $userId]);
    $list = $pdo->prepare('SELECT id, titre, message, lu_at, date_creation FROM notifications WHERE utilisateur_id = :user_id ORDER BY date_creation DESC LIMIT 8');
    $list->execute(['user_id' => $userId]);
    $items = array_map(static fn($item) => [
        'id' => (int)$item['id'], 'titre' => $item['titre'], 'message' => $item['message'],
        'date' => date('d/m/Y à H:i', strtotime($item['date_creation'])), 'non_lue' => $item['lu_at'] === null,
    ], $list->fetchAll());
    echo json_encode(['non_lues' => (int)$count->fetchColumn(), 'notifications' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    http_response_code(503);
    error_log('Olano notification polling error: ' . $exception->getMessage());
    echo json_encode(['error' => 'unavailable']);
}
