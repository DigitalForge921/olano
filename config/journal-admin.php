<?php
declare(strict_types=1);

/** Enregistre une action administrative dans le journal d'audit. */
function olanoJournalAdmin(PDO $pdo, string $action, string $entityType, ?int $entityId, array $details = []): void
{
    $adminId = (int)($_SESSION['olano_user']['id'] ?? 0);
    if ($adminId < 1) throw new RuntimeException('Session administrateur invalide.');
    $statement = $pdo->prepare('INSERT INTO journal_activite_admin (administrateur_id, action, entite_type, entite_id, details) VALUES (:admin, :action, :entity_type, :entity_id, :details)');
    $statement->execute([
        'admin' => $adminId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : null,
    ]);
}
