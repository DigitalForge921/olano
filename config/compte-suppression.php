<?php
declare(strict_types=1);

/** Returns business-history relations that must prevent permanent account deletion. */
function olanoCompteBlocagesSuppression(PDO $pdo, array $userIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
    $blocked = array_fill_keys($ids, []);
    if (!$ids) return $blocked;

    $ignored = ['journal_activite_admin', 'notifications', 'favoris', 'messages_contact'];
    $relations = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'utilisateurs' AND REFERENCED_COLUMN_NAME = 'id'")->fetchAll();
    $params = [];
    foreach ($ids as $index => $id) $params['user' . $index] = $id;
    $placeholders = implode(',', array_map(static fn(string $key): string => ':' . $key, array_keys($params)));

    foreach ($relations as $relation) {
        $tableName = (string)$relation['TABLE_NAME'];
        if (in_array($tableName, $ignored, true)) continue;
        $table = '`' . str_replace('`', '``', $tableName) . '`';
        $column = '`' . str_replace('`', '``', (string)$relation['COLUMN_NAME']) . '`';
        $condition = '';
        if ($tableName === 'abonnements') $condition = " AND (formule <> 'gratuit' OR montant > 0)";
        $query = $pdo->prepare('SELECT DISTINCT ' . $column . ' FROM ' . $table . ' WHERE ' . $column . ' IN (' . $placeholders . ')' . $condition);
        $query->execute($params);
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $userId) $blocked[(int)$userId][] = $tableName;
    }

    return $blocked;
}
