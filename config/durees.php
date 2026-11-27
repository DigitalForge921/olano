<?php
declare(strict_types=1);

function olanoSecondesParUnite(string $unit): int
{
    return ['heure' => 3600, '3_heures' => 10800, 'journee' => 86400, 'nuit' => 86400, 'semaine' => 604800, 'mois' => 2592000][$unit] ?? 86400;
}

function olanoAjouterMoisCalendaires(DateTimeImmutable $date, int $months): DateTimeImmutable
{
    $monthIndex = ((int)$date->format('Y') * 12) + ((int)$date->format('n') - 1) + $months;
    $year = intdiv($monthIndex, 12);
    $month = ($monthIndex % 12) + 1;
    $firstOfMonth = $date->setDate($year, $month, 1);
    return $firstOfMonth->setDate($year, $month, min((int)$date->format('j'), (int)$firstOfMonth->format('t')));
}

function olanoNombreUnites(int $durationSeconds, string $unit, ?DateTimeImmutable $start = null, ?DateTimeImmutable $end = null): int
{
    if ($unit === 'mois' && $start && $end && $end > $start) {
        $wholeMonths = max(0, ((int)$end->format('Y') - (int)$start->format('Y')) * 12 + (int)$end->format('n') - (int)$start->format('n'));
        while ($wholeMonths > 0 && olanoAjouterMoisCalendaires($start, $wholeMonths) > $end) $wholeMonths--;
        while (olanoAjouterMoisCalendaires($start, $wholeMonths + 1) <= $end) $wholeMonths++;
        return max(1, $wholeMonths + ($end > olanoAjouterMoisCalendaires($start, $wholeMonths) ? 1 : 0));
    }
    return max(1, (int)ceil(max(0, $durationSeconds) / olanoSecondesParUnite($unit)));
}

function olanoLibelleUnite(string $unit, int $quantity): string
{
    $labels = [
        'heure' => ['heure', 'heures'],
        '3_heures' => ['forfait de 3 heures', 'forfaits de 3 heures'],
        'journee' => ['journée', 'journées'],
        'nuit' => ['nuit', 'nuits'],
        'semaine' => ['semaine', 'semaines'],
        'mois' => ['mois', 'mois'],
    ];
    return $labels[$unit][$quantity === 1 ? 0 : 1] ?? ($quantity === 1 ? 'unité' : 'unités');
}

function olanoFormatPlageReservation(string $start, string $end): string
{
    return date('d/m/Y à H:i', strtotime($start)) . ' – ' . date('d/m/Y à H:i', strtotime($end));
}
