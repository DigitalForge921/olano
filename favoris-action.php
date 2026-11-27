<?php
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
header('Content-Type: application/json; charset=utf-8');
function jsonResponse($status, $data) { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['olano_user']) || $_SESSION['olano_user']['profil'] !== 'locataire') jsonResponse(401, ['error'=>'Connectez-vous avec un compte client pour gérer vos favoris.']);
try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    $userId = (int)$_SESSION['olano_user']['id'];
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'list') {
        $query = $pdo->prepare('SELECT logement_ref FROM favoris WHERE utilisateur_id = :user ORDER BY date_creation DESC');
        $query->execute(['user'=>$userId]);
        jsonResponse(200, ['favorites'=>array_column($query->fetchAll(), 'logement_ref')]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['olano_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) jsonResponse(419, ['error'=>'Votre session a expiré. Rechargez la page.']);
    $reference = (string)($_POST['logement_ref'] ?? '');
    if (!preg_match('/^(?:db-[1-9][0-9]*|[1-6])$/', $reference)) jsonResponse(422, ['error'=>'Cette annonce ne peut pas être ajoutée aux favoris.']);
    if (str_starts_with($reference, 'db-')) {
        $listing = $pdo->prepare("SELECT COUNT(*) FROM logements WHERE id = :id AND statut = 'publie'");
        $listing->execute(['id'=>(int)substr($reference, 3)]);
        if (!(int)$listing->fetchColumn()) jsonResponse(404, ['error'=>'Ce logement n’est plus publié.']);
    }
    $exists = $pdo->prepare('SELECT id FROM favoris WHERE utilisateur_id = :user AND logement_ref = :reference');
    $exists->execute(['user'=>$userId, 'reference'=>$reference]);
    if ($exists->fetchColumn()) {
        $delete = $pdo->prepare('DELETE FROM favoris WHERE utilisateur_id = :user AND logement_ref = :reference');
        $delete->execute(['user'=>$userId, 'reference'=>$reference]);
        jsonResponse(200, ['favorite'=>false]);
    }
    $insert = $pdo->prepare('INSERT INTO favoris (utilisateur_id, logement_ref) VALUES (:user, :reference)');
    $insert->execute(['user'=>$userId, 'reference'=>$reference]);
    jsonResponse(200, ['favorite'=>true]);
} catch (Throwable $exception) {
    error_log('Olano favorite action error: '.$exception->getMessage());
    jsonResponse(500, ['error'=>'Impossible d’enregistrer ce favori. Vérifiez que la migration 005 est importée.']);
}
