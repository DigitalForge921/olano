<?php
declare(strict_types=1);

function olanoCategoriesLogements(PDO $pdo, bool $activesSeulement = true): array
{
    $sql = 'SELECT c.id, c.nom, c.actif, (SELECT COUNT(*) FROM logements l WHERE l.type = c.nom) AS annonces_count FROM categories_logements c';
    if ($activesSeulement) $sql .= ' WHERE actif = 1';
    $sql .= ' ORDER BY c.nom';
    return $pdo->query($sql)->fetchAll();
}
