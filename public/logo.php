<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/config.php';
$name = preg_replace('/[^a-z0-9_-]/i', '', (string)($_GET['n'] ?? ''));
$f = $name !== '' ? logo_png_path($name) : null;
if (!$f) { http_response_code(404); exit; }
header('Content-Type: image/png');
header('Cache-Control: no-cache');
readfile($f);
