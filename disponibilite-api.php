<?php
session_start();
require_once __DIR__ . '/config/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
function olanoAvailabilityReply(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$listingId = filter_var($_GET['logement_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$startRaw = (string)($_GET['arrivee'] ?? '');
$endRaw = (string)($_GET['depart'] ?? '');
$start = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $startRaw);
$end = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $endRaw);
$startErrors = DateTimeImmutable::getLastErrors();
$endErrors = DateTimeImmutable::getLastErrors();
$invalid = !$listingId || !$start || !$end || ($startErrors && ($startErrors['warning_count'] || $startErrors['error_count'])) || ($endErrors && ($endErrors['warning_count'] || $endErrors['error_count'])) || $start->format('Y-m-d\\TH:i') !== $startRaw || $end->format('Y-m-d\\TH:i') !== $endRaw || $start < new DateTimeImmutable() || $end <= $start || ($end->getTimestamp() - $start->getTimestamp()) > 315360000;
if ($invalid) olanoAvailabilityReply(400, ['error' => 'invalid_dates']);
try {
    $pdo = olanoDatabase();
    $listing = $pdo->prepare("SELECT id FROM logements WHERE id = :id AND statut = 'publie'");
    $listing->execute(['id' => $listingId]);
    if (!$listing->fetchColumn()) olanoAvailabilityReply(404, ['error' => 'listing_unavailable']);
    $query = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE logement_id = :id AND statut IN ('demandee','acceptee') AND date_debut < :end_date AND date_fin > :start_date");
    $query->execute(['id' => $listingId, 'end_date' => $end->format('Y-m-d H:i:s'), 'start_date' => $start->format('Y-m-d H:i:s')]);
    olanoAvailabilityReply(200, ['available' => (int)$query->fetchColumn() === 0]);
} catch (Throwable $exception) {
    error_log('Olano availability check error: ' . $exception->getMessage());
    olanoAvailabilityReply(503, ['error' => 'unavailable']);
}
