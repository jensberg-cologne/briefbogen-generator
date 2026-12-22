<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/config.php';

// Optionaler HTTP-Basic-Schutz (ADMIN_USER / ADMIN_PASS in docker-compose.yml)
if (ADMIN_USER !== '') {
    $u = $_SERVER['PHP_AUTH_USER'] ?? ''; $p = $_SERVER['PHP_AUTH_PW'] ?? '';
    if (!hash_equals(ADMIN_USER, $u) || !hash_equals(ADMIN_PASS, $p)) {
        header('WWW-Authenticate: Basic realm="Briefbogen-Verwaltung"');
        http_response_code(401); exit('Anmeldung erforderlich.');
    }
}


/** Nimmt ein hochgeladenes Logo-PDF an, prüft es und erzeugt das PNG für Word und Vorschau. */
function store_logo_upload(array $up, string $name): void
{
    if ($up['error'] !== UPLOAD_ERR_OK) { throw new RuntimeException('Upload fehlgeschlagen (Code ' . (int)$up['error'] . ').'); }
    if ($up['size'] > 10 * 1024 * 1024) { throw new RuntimeException('Logo-PDF ist größer als 10 MB.'); }
    $head = (string)file_get_contents($up['tmp_name'], false, null, 0, 5);
    if ($head !== '%PDF-') { throw new RuntimeException('Die Datei ist kein PDF.'); }
    if (!is_dir(LOGO_DIR) && !@mkdir(LOGO_DIR, 0775, true)) { throw new RuntimeException('Logo-Verzeichnis ist nicht beschreibbar.'); }
    $dst = LOGO_DIR . "/logo-$name.pdf";
    if (!move_uploaded_file($up['tmp_name'], $dst)) { throw new RuntimeException('Logo-PDF konnte nicht gespeichert werden.'); }
    @unlink(LOGO_DIR . "/$name.png");
    make_logo_png($name);
}

/** Rastert die erste Seite des Logo-PDF mit pdftoppm zu einem transparenten PNG (Word/Vorschau). */
function make_logo_png(string $name): void
{
    $pdf = logo_pdf_path($name);
    if (!$pdf) { throw new RuntimeException('Logo-PDF nicht gefunden.'); }
    if (!is_dir(LOGO_DIR)) { @mkdir(LOGO_DIR, 0775, true); }
    $base = LOGO_DIR . "/$name";
    $cmd = 'pdftoppm -png -r 300 -singlefile -f 1 -l 1 ' . escapeshellarg($pdf) . ' ' . escapeshellarg($base) . ' 2>&1';
    exec($cmd, $out, $rc);
    if ($rc !== 0 || !is_file("$base.png")) {
        throw new RuntimeException('PNG-Erzeugung aus dem Logo-PDF fehlgeschlagen: ' . implode(' ', $out));
    }
    // Weißen Hintergrund transparent machen (pdftoppm liefert ohne Alpha)
    $im = @imagecreatefrompng("$base.png");
    if ($im) {
        imagepalettetotruecolor($im);
        imagealphablending($im, false); imagesavealpha($im, true);
        $w = imagesx($im); $h = imagesy($im);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($im, $x, $y);
                $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
                $min = min($r, $g, $b);
                if ($min >= 250) { imagesetpixel($im, $x, $y, 0x7F000000); continue; }
                if ($min > 200) {
                    // weiche Kanten: aus Hellgrau Alpha ableiten, Farbe leicht entmischen
                    $a = (int)round(127 * ($min - 200) / 55);
                    imagesetpixel($im, $x, $y, ($a << 24) | ($r << 16) | ($g << 8) | $b);
                }
            }
        }
        imagepng($im, "$base.png", 6); imagedestroy($im);
    }
}

session_start();
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
$pdo = Database::pdo();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('CSRF'); }
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            $sidebar = json_decode((string)$_POST['sidebar_json'], true);
            if (!is_array($sidebar)) { throw new RuntimeException('Seitenleiste: kein gültiges JSON.'); }
            $logoFile = preg_replace('/[^a-z0-9_-]/i', '', (string)$_POST['logo_file']);
            if ($logoFile === '') { throw new RuntimeException('Logo-Dateiname fehlt.'); }
            $up = $_FILES['logo_upload'] ?? null;
            if ($up && ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                store_logo_upload($up, $logoFile);
            }
            if (!logo_pdf_path($logoFile)) { throw new RuntimeException('Kein Logo vorhanden: Bitte unten ein Logo-PDF hochladen.'); }
            if (!logo_png_path($logoFile)) { make_logo_png($logoFile); }
            $fields = ['name','slug','sort_order','active','logo_file','logo_width_mm','logo_height_mm','logo_x_mm','logo_y_mm',
                       'return_line','sidebar_name','footer_line1','footer_line2','footer_line3','accent_color'];
            $v = [];
            foreach ($fields as $k) { $v[$k] = trim((string)($_POST[$k] ?? '')); }
            $v['logo_file'] = $logoFile;
            $v['active'] = isset($_POST['active']) ? 1 : 0;
            $v['slug'] = Letterhead::safeName($v['slug'] !== '' ? $v['slug'] : $v['name']);
            $v['sidebar_json'] = json_encode($sidebar, JSON_UNESCAPED_UNICODE);
            if ($v['name'] === '') { throw new RuntimeException('Name fehlt.'); }
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $set = implode(',', array_map(fn($k) => "$k = :$k", array_keys($v)));
                $pdo->prepare("UPDATE companies SET $set WHERE id = :id")->execute($v + ['id' => $id]);
            } else {
                $cols = implode(',', array_keys($v)); $ph = implode(',', array_map(fn($k) => ":$k", array_keys($v)));
                $pdo->prepare("INSERT INTO companies ($cols) VALUES ($ph)")->execute($v);
            }
            $msg = 'Gespeichert.';
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM companies WHERE id = :id')->execute(['id' => (int)$_POST['id']]);
            $msg = 'Gelöscht.';
        }
    } catch (Throwable $e) { $err = $e->getMessage(); }
}

$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM companies WHERE id = :id'); $st->execute(['id' => $editId]); $edit = $st->fetch() ?: null;
}
$isNew = isset($_GET['new']);
if ($isNew) {
    $edit = ['id'=>0,'slug'=>'','name'=>'','sort_order'=>100,'active'=>1,'logo_file'=>'','logo_width_mm'=>59.4,'logo_height_mm'=>17.4,
             'logo_x_mm'=>135.3,'logo_y_mm'=>9.8,'return_line'=>'','sidebar_name'=>'','sidebar_json'=>'[{"lines":["Straße 1","12345 Ort","Tel. ","info@"]}]',
             'footer_line1'=>'','footer_line2'=>'','footer_line3'=>'','accent_color'=>'#009ee3'];
}
$all = Database::companies(false);
$csrf = $_SESSION['csrf'];
?>
<!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Niederlassungen verwalten</title><link rel="stylesheet" href="assets/style.css"></head>
<body>
<header class="top"><h1>Niederlassungen verwalten</h1><a class="adminlink" href="index.php">← zum Generator</a></header>
<main>
<?php if ($msg): ?><p class="ok"><?= h($msg) ?></p><?php endif; ?>
<?php if ($err): ?><p class="err"><?= h($err) ?></p><?php endif; ?>

<?php if ($edit): ?>
<form method="post" class="card" enctype="multipart/form-data">
  <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
  <h2><?= $edit['id'] ? 'Bearbeiten' : 'Neue Niederlassung' ?></h2>
  <div class="grid">
    <div><label>Name (Select-Menü)</label><input name="name" value="<?= h($edit['name']) ?>" required></div>
    <div><label>Kürzel (URL/Dateiname)</label><input name="slug" value="<?= h($edit['slug']) ?>"></div>
    <div><label>Reihenfolge</label><input name="sort_order" type="number" value="<?= (int)$edit['sort_order'] ?>"></div>
    <div><label>Akzentfarbe Fußzeile</label><input name="accent_color" value="<?= h($edit['accent_color']) ?>"></div>
  </div>
  <label><input type="checkbox" name="active" style="width:auto" <?= $edit['active'] ? 'checked' : '' ?>> aktiv (im Select-Menü sichtbar)</label>
  <h2 style="margin-top:18px">Logo</h2>
  <p class="hint" style="text-align:left">Logo als <strong>PDF</strong> (Vektor) hochladen. Das PNG für Word und Vorschau wird automatisch daraus erzeugt. Ohne neuen Upload bleibt das vorhandene Logo erhalten.</p>
  <div class="grid">
    <div><label>Logo-Dateiname (ohne „logo-“ und Endung)</label><input name="logo_file" value="<?= h($edit['logo_file']) ?>" required></div>
    <div><label>Breite mm</label><input name="logo_width_mm" value="<?= h((string)$edit['logo_width_mm']) ?>"></div>
    <div><label>Höhe mm</label><input name="logo_height_mm" value="<?= h((string)$edit['logo_height_mm']) ?>"></div>
    <div><label>Position X mm</label><input name="logo_x_mm" value="<?= h((string)$edit['logo_x_mm']) ?>"></div>
    <div><label>Position Y mm</label><input name="logo_y_mm" value="<?= h((string)$edit['logo_y_mm']) ?>"></div>
  </div>
  <label>Logo-PDF hochladen (<?= logo_pdf_path((string)$edit['logo_file']) ? 'vorhanden – nur zum Ersetzen wählen' : 'noch keins vorhanden' ?>)</label>
  <input type="file" name="logo_upload" accept="application/pdf,.pdf">
  <h2 style="margin-top:18px">Texte</h2>
  <label>Absenderzeile über Adressfeld</label><input name="return_line" value="<?= h($edit['return_line']) ?>">
  <label>Firmenname Seitenleiste (fett)</label><input name="sidebar_name" value="<?= h($edit['sidebar_name']) ?>">
  <label>Seitenleiste (JSON: Liste von Blöcken <code>{"title":"…","lines":["…"]}</code>)</label>
  <textarea class="mono" name="sidebar_json" rows="14"><?= h(json_encode(json_decode($edit['sidebar_json'], true), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) ?></textarea>
  <label>Fußzeile Zeile 1 (<code>**fett**</code> möglich)</label><input name="footer_line1" value="<?= h($edit['footer_line1']) ?>">
  <label>Fußzeile Zeile 2 (Akzentfarbe)</label><input name="footer_line2" value="<?= h($edit['footer_line2']) ?>">
  <label>Fußzeile Zeile 3</label><input name="footer_line3" value="<?= h($edit['footer_line3']) ?>">
  <p style="margin-top:16px"><button class="btn" type="submit">Speichern</button> <a href="admin.php" class="adminlink">Abbrechen</a></p>
</form>
<?php else: ?>
<p><a class="btn" href="admin.php?new=1" style="text-decoration:none;display:inline-block">+ Neue Niederlassung</a></p>
<table>
<tr><th>Name</th><th>Kürzel</th><th>Logo</th><th>Status</th><th></th></tr>
<?php foreach ($all as $c): ?>
<tr><td><?= h($c['name']) ?></td><td><?= h($c['slug']) ?></td><td><?= h($c['logo_file']) ?></td><td><?= $c['active'] ? 'aktiv' : 'inaktiv' ?></td>
<td><a href="admin.php?edit=<?= (int)$c['id'] ?>">bearbeiten</a>
<form method="post" style="display:inline" onsubmit="return confirm('Wirklich löschen?')">
<input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
<button type="submit" style="background:none;border:0;color:#b42318;cursor:pointer;font:inherit">löschen</button></form></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
</main></body></html>
