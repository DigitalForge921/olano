<?php
declare(strict_types=1);

/** Enregistre une activité plateforme avec l'identité de l'utilisateur qui l'a déclenchée. */
function olanoJournalEvenement(PDO $pdo, int $actorId, string $action, string $entityType, ?int $entityId, array $details = []): void
{
    if ($actorId < 1) return;
    $statement = $pdo->prepare('INSERT INTO journal_activite_admin (administrateur_id, action, entite_type, entite_id, details) VALUES (:actor, :action, :entity_type, :entity_id, :details)');
    $statement->execute([
        'actor' => $actorId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : null,
    ]);
}
