<?php
declare(strict_types=1);

function olanoLireFormules(?PDO $pdo = null): array
{
    $plans = require __DIR__ . '/formules.php';
    try {
        if (!$pdo) {
            require_once __DIR__ . '/database.php';
            $pdo = olanoDatabase();
        }
        $rows = $pdo->query('SELECT formule, montant_mensuel, commission_taux FROM parametres_formules')->fetchAll();
        foreach ($rows as $row) {
            if (!isset($plans[$row['formule']])) continue;
            $plans[$row['formule']]['monthly'] = (float)$row['montant_mensuel'];
            $plans[$row['formule']]['commission'] = (float)$row['commission_taux'];
            foreach ($plans[$row['formule']]['features'] as &$feature) {
                if (str_contains($feature, 'Commission réduite')) $feature = 'Commission réduite à ' . rtrim(rtrim(number_format((float)$row['commission_taux'], 2, '.', ''), '0'), '.') . ' %';
            }
            unset($feature);
        }
    } catch (Throwable $exception) {
        error_log('Olano formula settings fallback: ' . $exception->getMessage());
    }
    return $plans;
}
