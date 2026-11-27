<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/verifier-compte-actif.php';
if (empty($_SESSION['olano_user']) || ($_SESSION['olano_user']['profil'] ?? '') !== 'administrateur') {
    header('Location: connexion.php?mode=connexion');
    exit;
}

$reports = [
    'utilisateurs' => ['olano_utilisateurs', 'Utilisateurs', 'SELECT id, prenom, nom, email, telephone, profil, statut, date_creation FROM utilisateurs ORDER BY date_creation DESC'],
    'logements' => ['olano_logements', 'Annonces', 'SELECT id, proprietaire_id, type, titre, ville, quartier, prix, unite_prix, statut, date_creation FROM logements ORDER BY date_creation DESC'],
    'reservations' => ['olano_reservations', 'Reservations', 'SELECT id, logement_id, locataire_id, date_debut, date_fin, montant_estime, statut, date_creation FROM reservations ORDER BY date_creation DESC'],
    'paiements' => ['olano_paiements', 'Paiements', 'SELECT id, utilisateur_id, reservation_id, abonnement_id, reference, montant, devise, commission_taux, commission_montant, frais_prestataire, montant_net_proprietaire, statut, date_creation, date_paiement FROM paiements ORDER BY date_creation DESC'],
    'journal' => ['olano_journal_activite', 'Journal_admin', 'SELECT j.id, j.date_creation, u.email AS administrateur, j.action, j.entite_type, j.entite_id, j.details FROM journal_activite_admin j LEFT JOIN utilisateurs u ON u.id = j.administrateur_id ORDER BY j.date_creation DESC, j.id DESC'],
];

function olanoXml(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/** Builds a small XLSX archive using PHP's zlib functions, so ext-zip is not required. */
function olanoZip(array $files): string
{
    $body = '';
    $directory = '';
    foreach ($files as $name => $contents) {
        $name = (string)$name;
        $contents = (string)$contents;
        $compressed = gzdeflate($contents, 6);
        if ($compressed === false) throw new RuntimeException('Compression XLSX impossible.');
        $crc = crc32($contents);
        $offset = strlen($body);
        $body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, 0, 0, $crc, strlen($compressed), strlen($contents), strlen($name), 0) . $name . $compressed;
        $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, 0, 0, $crc, strlen($compressed), strlen($contents), strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
    }
    $count = count($files);
    return $body . $directory . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($directory), strlen($body), 0);
}

function olanoCreateXlsx(string $title, array $headers, array $rows): string
{
    $allRows = array_merge([$headers], $rows);
    $sheetRows = '';
    foreach ($allRows as $rowIndex => $row) {
        $cells = '';
        foreach (array_values($row) as $columnIndex => $value) {
            $column = '';
            $n = $columnIndex + 1;
            while ($n > 0) { $n--; $column = chr(65 + ($n % 26)) . $column; $n = intdiv($n, 26); }
            $text = (string)($value ?? '');
            $cells .= '<c r="' . $column . ($rowIndex + 1) . '" t="inlineStr"><is><t xml:space="preserve">' . olanoXml($text) . '</t></is></c>';
        }
        $sheetRows .= '<row r="' . ($rowIndex + 1) . '">' . $cells . '</row>';
    }
    $safeTitle = olanoXml($title);
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $safeTitle . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheetRows . '</sheetData></worksheet>',
    ];
    return olanoZip($files);
}

function olanoPdfText(string $value): string
{
    $value = preg_replace('/[\r\n\t]+/u', ' ', $value) ?? $value;
    $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);
    if ($converted === false) $converted = preg_replace('/[^\x20-\x7E]/', '?', $value) ?? '';
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
}

function olanoCreatePdf(string $title, array $headers, array $rows): string
{
    $lines = [$title, 'Genere le ' . date('d/m/Y H:i'), implode(' | ', array_map('strval', $headers)), str_repeat('-', 112)];
    foreach ($rows as $row) {
        $line = implode(' | ', array_map(static fn($value): string => (string)($value ?? ''), array_values($row)));
        $wrapped = explode("\n", wordwrap(preg_replace('/\s+/u', ' ', $line) ?? $line, 112, "\n", true));
        foreach ($wrapped as $part) $lines[] = $part;
    }
    if (count($lines) === 4) $lines[] = 'Aucune donnee.';
    $pages = array_chunk($lines, 48);
    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $pageRefs = [];
    $fontId = 3 + count($pages) * 2;
    foreach ($pages as $index => $pageLines) {
        $pageId = 3 + $index * 2;
        $contentId = $pageId + 1;
        $pageRefs[] = $pageId . ' 0 R';
        $stream = "BT\n/F1 8 Tf\n40 800 Td\n11 TL\n";
        foreach ($pageLines as $line) $stream .= '(' . olanoPdfText($line) . ") Tj\nT*\n";
        $stream .= "ET\n";
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 ' . $fontId . ' 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
        $objects[$contentId] = '<< /Length ' . strlen($stream) . ">>\nstream\n" . $stream . 'endstream';
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageRefs) . '] /Count ' . count($pages) . ' >>';
    $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $id => $object) { $offsets[$id] = strlen($pdf); $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n"; }
    $xref = strlen($pdf);
    $maxId = max(array_keys($objects));
    $pdf .= "xref\n0 " . ($maxId + 1) . "\n0000000000 65535 f \n";
    for ($id = 1; $id <= $maxId; $id++) $pdf .= sprintf('%010d 00000 n ', $offsets[$id] ?? 0) . "\n";
    return $pdf . 'trailer << /Size ' . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
}

$reportKey = (string)($_GET['rapport'] ?? '');
$format = strtolower((string)($_GET['format'] ?? 'csv'));
if (!isset($reports[$reportKey])) { http_response_code(400); exit('Rapport invalide.'); }
if (!in_array($format, ['csv', 'xlsx', 'pdf'], true)) { http_response_code(400); exit('Format invalide.'); }

try {
    require_once __DIR__ . '/config/database.php';
    $pdo = olanoDatabase();
    require_once __DIR__ . '/config/journal-admin.php';
    olanoJournalAdmin($pdo, 'rapport_exporte', 'rapport', null, ['rapport' => $reportKey, 'format' => $format]);
    $statement = $pdo->query($reports[$reportKey][2]);
    $first = $statement->fetch(PDO::FETCH_ASSOC);
    $headers = $first === false ? [] : array_keys($first);
    $rows = $first === false ? [] : [$first];
    while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) $rows[] = $row;
    $stamp = date('Ymd_His');
    $baseName = $reports[$reportKey][0] . '_' . $stamp;
    header('Cache-Control: no-store, private');
    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $baseName . '.csv"');
        $output = fopen('php://output', 'wb');
        fwrite($output, "\xEF\xBB\xBF");
        if ($headers !== []) fputcsv($output, $headers, ';', '"', '\\');
        foreach ($rows as $row) {
            foreach ($row as &$value) if (is_string($value) && preg_match('/^[=+\-@\t\r]/u', $value)) $value = "'" . $value;
            unset($value);
            fputcsv($output, array_values($row), ';', '"', '\\');
        }
        fclose($output);
    } elseif ($format === 'xlsx') {
        $binary = olanoCreateXlsx($reports[$reportKey][1], $headers, $rows);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $baseName . '.xlsx"');
        echo $binary;
    } else {
        $binary = olanoCreatePdf('Olano - ' . $reports[$reportKey][1], $headers, $rows);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $baseName . '.pdf"');
        echo $binary;
    }
} catch (Throwable $exception) {
    error_log('Olano admin report export error: ' . $exception->getMessage());
    if (!headers_sent()) { http_response_code(503); header('Content-Type: text/plain; charset=UTF-8'); }
    echo 'Le rapport est indisponible. Vérifiez les migrations nécessaires.';
}
