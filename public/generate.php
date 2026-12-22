<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }

$company = Database::company((string)($_POST['company'] ?? ''));
if (!$company) { http_response_code(400); exit('Unbekannte Niederlassung.'); }

function post(string $k, int $max = 5000): string
{
    $v = trim((string)($_POST[$k] ?? ''));
    $v = preg_replace('/[^\P{C}\n\t]+/u', '', $v) ?? '';   // Steuerzeichen entfernen
    return mb_substr($v, 0, $max);
}
function deDate(string $iso): string
{
    $d = DateTime::createFromFormat('Y-m-d', $iso);
    return $d ? $d->format('d.m.Y') : $iso;
}

$f = [
    'versandart' => post('versandart', 80),
    'empfaenger_firma' => post('empfaenger_firma', 120), 'empfaenger_name' => post('empfaenger_name', 120),
    'empfaenger_strasse' => post('empfaenger_strasse', 120), 'empfaenger_plz' => post('empfaenger_plz', 10),
    'empfaenger_ort' => post('empfaenger_ort', 80),
    'ihr_zeichen' => post('ihr_zeichen', 40), 'ihre_nachricht' => deDate(post('ihre_nachricht', 10)),
    'unser_zeichen' => post('unser_zeichen', 40), 'durchwahl' => post('durchwahl', 30),
    'datum' => deDate(post('datum', 10)),
    'betreff' => post('betreff', 200), 'anrede' => post('anrede', 200), 'text' => post('text', 20000),
    'grussformel' => post('grussformel', 100), 'absender_name' => post('absender_name', 100),
    'absender_funktion' => post('absender_funktion', 100),
];

$format = (string)($_POST['format'] ?? 'pdf');
$base   = 'Briefbogen_' . Letterhead::safeName($company['slug']) . '_' . date('Ymd');

try {
    if (!is_dir(OUTPUT_DIR)) { mkdir(OUTPUT_DIR, 0775, true); }

    $pdf = $docxPath = null;
    if ($format === 'pdf' || $format === 'pdfa' || $format === 'both') {
        $pdf = PdfBuilder::build($company, $f);
    }
    if ($format === 'docx' || $format === 'both') {
        $docxPath = OUTPUT_DIR . '/' . bin2hex(random_bytes(8)) . '.docx';
        WordBuilder::build($company, $f, $docxPath);
    }

    if ($format === 'pdfa') {
        // mPDF-PDF unverändert im Layout, nur als PDF/A-2b über Gotenberg konvertiert
        $pdf = Gotenberg::toPdfA($pdf, $base . '.pdf');
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $base . '_PDFA-2b.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf; exit;
    }
    if ($format === 'pdf') {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $base . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf; exit;
    }
    if ($format === 'docx') {
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $base . '.docx"');
        header('Content-Length: ' . filesize($docxPath));
        readfile($docxPath); unlink($docxPath); exit;
    }
    // ZIP mit beidem
    $zipPath = OUTPUT_DIR . '/' . bin2hex(random_bytes(8)) . '.zip';
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE);
    $zip->addFromString($base . '.pdf', $pdf);
    $zip->addFile($docxPath, $base . '.docx');
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $base . '.zip"');
    header('Content-Length: ' . filesize($zipPath));
    readfile($zipPath); unlink($zipPath); unlink($docxPath); exit;
} catch (Throwable $e) {
    http_response_code(500);
    error_log('Briefbogen-Fehler: ' . $e);
    echo '<!DOCTYPE html><meta charset="utf-8"><p>Fehler beim Erzeugen des Dokuments: ' . h($e->getMessage()) . '</p><p><a href="index.php">Zurück</a></p>';
}
