<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['olano_user']) || ($_SESSION['olano_user']['profil'] ?? '') !== 'administrateur') {
    http_response_code(403);
    exit('Accès refusé.');
}
try {
    $ownerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$ownerId || $ownerId < 1) {
        http_response_code(404);
        exit('Justificatif introuvable.');
    }
    require_once __DIR__ . '/config/database.php';
    $query = olanoDatabase()->prepare("SELECT verification_document FROM utilisateurs WHERE id = :id AND profil = 'proprietaire' AND verification_statut = 'en_attente'");
    $query->execute(['id' => $ownerId]);
    $filename = $query->fetchColumn();
    if (!$filename || !preg_match('/^[a-f0-9]{48}\\.(jpg|png|webp|pdf)$/', (string)$filename)) {
        http_response_code(404);
        exit('Justificatif introuvable.');
    }
    $path = __DIR__ . '/uploads/identites/' . $filename;
    if (!is_file($path)) {
        http_response_code(404);
        exit('Justificatif introuvable.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string)filesize($path));
    header('Content-Disposition: attachment; filename="justificatif-proprietaire-' . $ownerId . '.' . pathinfo($filename, PATHINFO_EXTENSION) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($path);
} catch (Throwable $exception) {
    error_log('Olano private verification document read error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Le document est temporairement indisponible.');
}
