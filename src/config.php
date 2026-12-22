<?php
declare(strict_types=1);

// Pfade
define('BASE_DIR',      dirname(__DIR__));
define('TEMPLATE_DIR',  BASE_DIR . '/storage/templates');
define('OUTPUT_DIR',    BASE_DIR . '/storage/output');
// Hochgeladene Logos (liegen im Volume neben der Datenbank und bleiben bei Updates erhalten)
define('LOGO_DIR',      getenv('LOGO_DIR') ?: BASE_DIR . '/data/logos');
define('DB_FILE',       getenv('DB_FILE') ?: BASE_DIR . '/data/briefbogen.sqlite');
define('GOTENBERG_URL', rtrim(getenv('GOTENBERG_URL') ?: 'http://gotenberg:3000', '/'));

// Optionaler Schutz der Verwaltungsseite (leer = kein Schutz, z. B. nur intern betreiben)
define('ADMIN_USER', getenv('ADMIN_USER') ?: '');
define('ADMIN_PASS', getenv('ADMIN_PASS') ?: '');

require_once BASE_DIR . '/vendor/autoload.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Letterhead.php';
require_once __DIR__ . '/PdfBuilder.php';
require_once __DIR__ . '/WordBuilder.php';
require_once __DIR__ . '/Gotenberg.php';

/** Pfad zur Logo-PDF: zuerst hochgeladene Logos, dann die mitgelieferten */
function logo_pdf_path(string $name): ?string
{
    foreach ([LOGO_DIR . "/logo-$name.pdf", TEMPLATE_DIR . "/logo-$name.pdf"] as $f) { if (is_file($f)) { return $f; } }
    return null;
}
/** Pfad zum Logo-PNG (Word) */
function logo_png_path(string $name): ?string
{
    foreach ([LOGO_DIR . "/$name.png", BASE_DIR . "/public/logos/$name.png"] as $f) { if (is_file($f)) { return $f; } }
    return null;
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
