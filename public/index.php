<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/config.php';

$companies = Database::companies();
$data = [];
foreach ($companies as $c) {
    $data[$c['slug']] = [
        'name'       => $c['name'],
        'logo'       => 'logo.php?n=' . rawurlencode($c['logo_file']) . '&v=' . (int)@filemtime((string)logo_png_path($c['logo_file'])),
        'return'     => $c['return_line'],
        'sidebarName'=> $c['sidebar_name'],
        'sidebar'    => Letterhead::sidebar($c),
    ];
}
$gotenberg = Gotenberg::healthy();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Briefbogen-Generator</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="top">
  <h1>Briefbogen-Generator</h1>
  <a class="adminlink" href="admin.php">Niederlassungen verwalten</a>
</header>

<main>
<form id="form" method="post" action="generate.php" autocomplete="off">

  <section class="card">
    <h2>1 · Niederlassung / Firma</h2>
    <label for="company">Briefbogen für</label>
    <select id="company" name="company" required>
      <option value="">– bitte wählen –</option>
      <?php foreach ($companies as $c): ?>
        <option value="<?= h($c['slug']) ?>"><?= h($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </section>

  <div id="rest" class="hidden">
  <div class="layout">
    <div class="fields">

      <section class="card">
        <h2>2 · Empfänger</h2>
        <div class="grid">
          <div><label>Zusatz (z. B. „Per E-Mail“, „Persönlich“)</label><input name="versandart"></div>
          <div><label>Firma</label><input name="empfaenger_firma"></div>
          <div><label>Ansprechpartner</label><input name="empfaenger_name"></div>
          <div><label>Straße, Nr.</label><input name="empfaenger_strasse"></div>
          <div class="g2"><div><label>PLZ</label><input name="empfaenger_plz" maxlength="10"></div>
          <div><label>Ort</label><input name="empfaenger_ort"></div></div>
        </div>
      </section>

      <section class="card">
        <h2>3 · Bezugszeichen</h2>
        <div class="grid g5">
          <div><label>Ihr Zeichen</label><input name="ihr_zeichen"></div>
          <div><label>Ihre Nachricht vom</label><input name="ihre_nachricht" type="date"></div>
          <div><label>Unser Zeichen</label><input name="unser_zeichen"></div>
          <div><label>Durchwahl</label><input name="durchwahl" placeholder="z. B. -12"></div>
          <div><label>Datum</label><input name="datum" type="date" value="<?= date('Y-m-d') ?>"></div>
        </div>
      </section>

      <section class="card">
        <h2>4 · Brieftext <span class="opt">(optional – leer lassen für leeren Briefbogen)</span></h2>
        <label>Betreff</label><input name="betreff">
        <label>Anrede</label><input name="anrede" placeholder="Sehr geehrte Damen und Herren,">
        <label>Text <span class="opt">(Absätze durch Leerzeile trennen)</span></label>
        <textarea name="text" rows="7"></textarea>
        <div class="grid">
          <div><label>Grußformel</label><input name="grussformel" placeholder="Mit freundlichen Grüßen"></div>
          <div><label>Name Absender</label><input name="absender_name"></div>
          <div><label>Funktion Absender</label><input name="absender_funktion"></div>
        </div>
      </section>

      <section class="card">
        <h2>5 · Download</h2>
        <div class="actions">
          <button type="submit" name="format" value="pdf" class="btn">PDF herunterladen</button>
          <button type="submit" name="format" value="docx" class="btn alt">Word (.docx) herunterladen</button>
          <button type="submit" name="format" value="both" class="btn ghost">Beides (ZIP)</button>
          <?php if ($gotenberg): ?>
          <button type="submit" name="format" value="pdfa" class="btn ghost" title="PDF in Archivformat PDF/A-2b (Konvertierung per Gotenberg)">PDF/A-2b herunterladen</button>
          <?php endif; ?>
        </div>
        <?php if (!$gotenberg): ?>
          <p class="warn">Hinweis: Gotenberg ist derzeit nicht erreichbar. PDF und Word funktionieren dennoch; nur der Download als PDF/A-2b ist deaktiviert.</p>
        <?php endif; ?>
      </section>
    </div>

    <aside class="preview" aria-label="Vorschau">
      <div class="sheet">
        <img id="pv-logo" alt="Logo">
        <div id="pv-return" class="pv-return"></div>
        <div id="pv-address" class="pv-address"></div>
        <div id="pv-side" class="pv-side"></div>
      </div>
      <p class="hint">Vorschau: Logo und Seitenleiste werden aus der Datenbank gefüllt.</p>
    </aside>
  </div>
  </div>
</form>
</main>

<script>
const COMPANIES = <?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const sel  = document.getElementById('company');
const rest = document.getElementById('rest');
const esc  = s => s.replace(/[&<>"]/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]));

function updateAddress() {
  const f = document.getElementById('form');
  const v = n => (f.elements[n]?.value || '').trim();
  const lines = [v('versandart') && '<b>'+esc(v('versandart'))+'</b>', v('empfaenger_firma'), v('empfaenger_name'),
                 v('empfaenger_strasse'), (v('empfaenger_plz')+' '+v('empfaenger_ort')).trim()].filter(Boolean);
  document.getElementById('pv-address').innerHTML = lines.map(l => l.startsWith('<b>') ? l : esc(l)).join('<br>');
}

sel.addEventListener('change', () => {
  const c = COMPANIES[sel.value];
  rest.classList.toggle('hidden', !c);
  if (!c) return;
  document.getElementById('pv-logo').src = c.logo;
  document.getElementById('pv-return').textContent = c.return;
  let html = '<b>' + esc(c.sidebarName) + '</b><br><br>';
  c.sidebar.forEach((b, i) => {
    if (i) html += '<br>';
    if (b.title) html += esc(b.title) + '<br>';
    html += b.lines.map(esc).join('<br>') + '<br>';
  });
  document.getElementById('pv-side').innerHTML = html;
});
document.getElementById('form').addEventListener('input', updateAddress);
</script>
</body>
</html>
