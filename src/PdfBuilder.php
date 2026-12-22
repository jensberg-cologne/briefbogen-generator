<?php
declare(strict_types=1);

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * mPDF-Subklasse: zeichnet auf jeder neuen Seite Hintergrund (Vektor-PDF), Logo, Fußzeile
 * und – auf Seite 1 – Seitenleiste, Absenderzeile, Adressfeld und Bezugszeichenzeile.
 */
final class LetterheadMpdf extends Mpdf
{
    public array $company = [];
    public array $form = [];
    private bool $drawing = false;

    /** mPDF ruft beim automatischen Seitenumbruch AddPage() auf; ab Seite 2 gilt der kleinere obere Rand. */
    public function AddPage($orientation = '', $condition = '', $resetpagenum = '', $pagenumstyle = '', $suppress = '', $mgl = '', $mgr = '', $mgt = '', $mgb = '', $mgh = '', $mgf = '', $ohname = '', $ehname = '', $ofname = '', $efname = '', $ohvalue = 0, $ehvalue = 0, $ofvalue = 0, $efvalue = 0, $pagesel = '', $newformat = '')
    {
        if ($this->page >= 1 && $mgt === '') { $mgt = Letterhead::BODY_Y_NEXT; }
        parent::AddPage($orientation, $condition, $resetpagenum, $pagenumstyle, $suppress, $mgl, $mgr, $mgt, $mgb, $mgh, $mgf, $ohname, $ehname, $ofname, $efname, $ohvalue, $ehvalue, $ofvalue, $efvalue, $pagesel, $newformat);
        $this->decoratePage();
    }

    private function decoratePage(): void
    {
        if ($this->drawing || !$this->company) { return; }
        $this->drawing = true;
        $c = $this->company;
        $first = ($this->page === 1);

        $x = $this->x; $y = $this->y;

        // Hintergrund + Logo als Vektor-Templates
        $this->setSourceFile(TEMPLATE_DIR . '/background.pdf');
        $this->useTemplate($this->importPage(1), 0, 0, 210, 297);
        $this->setSourceFile(logo_pdf_path($c['logo_file']) ?? throw new RuntimeException('Logo-PDF fehlt: ' . $c['logo_file']));
        $this->useTemplate($this->importPage(1), (float)$c['logo_x_mm'], (float)$c['logo_y_mm'], (float)$c['logo_width_mm'], (float)$c['logo_height_mm']);

        $this->WriteFixedPosHTML(PdfBuilder::footerHtml($c), 0, Letterhead::FOOTER_Y - 1.0, 210, 14, 'visible');

        if ($first) {
            $this->WriteFixedPosHTML(PdfBuilder::sidebarHtml($c), Letterhead::SIDEBAR_X, Letterhead::SIDEBAR_Y, 31, 200, 'visible');
            $this->WriteFixedPosHTML(PdfBuilder::returnLineHtml($c), Letterhead::RETURN_X, Letterhead::RETURN_Y, 120, 5, 'visible');
            $this->WriteFixedPosHTML(PdfBuilder::addressHtml($this->form), Letterhead::RETURN_X, Letterhead::ADDRESS_Y, Letterhead::ADDRESS_W, 40, 'visible');
            $this->WriteFixedPosHTML(PdfBuilder::refLineHtml($this->form), Letterhead::REF_X, Letterhead::REF_Y, 154, 14, 'visible');
        }
        $this->x = $x; $this->y = $y;
        $this->drawing = false;
    }
}

final class PdfBuilder
{
    public static function build(array $company, array $f): string
    {
        $tmp = sys_get_temp_dir() . '/mpdf';
        if (!is_dir($tmp)) { mkdir($tmp, 0775, true); }

        $mpdf = new LetterheadMpdf([
            'mode' => 'utf-8', 'format' => 'A4',
            'margin_left' => 22, 'margin_right' => 48,
            'margin_top' => Letterhead::BODY_Y_FIRST, 'margin_bottom' => Letterhead::BODY_BOTTOM,
            'margin_header' => 0, 'margin_footer' => 0,
            'tempDir' => $tmp,
            'default_font' => 'dejavusans',
        ]);
        $mpdf->company = $company;
        $mpdf->form = $f;
        $mpdf->SetTitle('Briefbogen – ' . $company['name']);
        $mpdf->SetCreator('Briefbogen-Generator');
        $mpdf->SetDisplayMode('fullpage');

        // Seite 1 (Hook zeichnet Hintergrund etc.)
        $mpdf->AddPage();
        $mpdf->WriteHTML(self::bodyHtml($f, $company));

        // Folgeseiten brauchen kleineren oberen Rand: über @page-Regel ab Seite 2 nicht nötig,
        // da mPDF-Seitenumbrüche den oberen Rand der Seite 1 verwenden. Daher Rand für Folgeseiten setzen:
        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    public static function css(): string
    {
        return 'body{font-family:dejavusans;font-size:9.5pt;color:#000;line-height:1.35}';
    }

    public static function footerHtml(array $c): string
    {
        $l1 = '';
        foreach (Letterhead::parseBold($c['footer_line1']) as [$t, $b]) {
            $l1 .= $b ? '<b>' . h($t) . '</b>' : h($t);
        }
        return '<div style="text-align:center;font-size:6pt;line-height:1.45;width:210mm;">'
            . $l1 . '<br>'
            . '<b style="color:' . h($c['accent_color']) . ';font-size:6.4pt;">' . h($c['footer_line2']) . '</b><br>'
            . h($c['footer_line3']) . '</div>';
    }

    public static function sidebarHtml(array $c): string
    {
        $html = '<div style="font-size:5.4pt;line-height:1.49;width:30mm;">';
        $html .= '<b>' . h($c['sidebar_name']) . '</b><br><div style="font-size:5.4pt;line-height:1.49;">&nbsp;</div>';
        foreach (Letterhead::sidebar($c) as $i => $block) {
            if ($i > 0) { $html .= '<div style="font-size:5.4pt;line-height:1.49;">&nbsp;</div>'; }
            if (!empty($block['title'])) { $html .= h($block['title']) . '<br>'; }
            $html .= implode('<br>', array_map('h', $block['lines'])) . '<br>';
        }
        return $html . '</div>';
    }

    public static function returnLineHtml(array $c): string
    {
        return '<div style="font-size:5.4pt;white-space:nowrap;">' . h($c['return_line']) . '</div>';
    }

    public static function addressHtml(array $f): string
    {
        $lines = array_filter([
            $f['empfaenger_firma'] ?? '', $f['empfaenger_name'] ?? '',
            $f['empfaenger_strasse'] ?? '', trim(($f['empfaenger_plz'] ?? '') . ' ' . ($f['empfaenger_ort'] ?? '')),
        ], fn($x) => trim((string)$x) !== '');
        $zusatz = trim((string)($f['versandart'] ?? ''));
        $html = '<div style="font-size:9.5pt;line-height:1.35;">';
        if ($zusatz !== '') { $html .= '<b>' . h($zusatz) . '</b><br>'; }
        return $html . implode('<br>', array_map('h', $lines)) . '</div>';
    }

    public static function refLineHtml(array $f): string
    {
        $vals = [$f['ihr_zeichen'] ?? '', $f['ihre_nachricht'] ?? '', $f['unser_zeichen'] ?? '', $f['durchwahl'] ?? '', $f['datum'] ?? ''];
        $x = Letterhead::REF_COLS_X;
        $w = [];
        for ($i = 0; $i < 5; $i++) { $w[$i] = ($x[$i + 1] ?? 176.0) - $x[$i]; }
        $row1 = $row2 = '';
        foreach (Letterhead::REF_LABELS as $i => $label) {
            $row1 .= '<td style="width:' . $w[$i] . 'mm;font-size:5.4pt;white-space:nowrap;padding:0;">' . h($label) . '</td>';
            $row2 .= '<td style="width:' . $w[$i] . 'mm;font-size:8.5pt;padding:0;">' . h((string)$vals[$i]) . '</td>';
        }
        return '<table cellspacing="0" cellpadding="0" style="width:154mm;border-collapse:collapse;"><tr>' . $row1 . '</tr><tr>' . $row2 . '</tr></table>';
    }

    public static function bodyHtml(array $f, array $c): string
    {
        $h = '<style>' . self::css() . '</style>';
        if (!empty($f['betreff'])) {
            $h .= '<p style="font-weight:bold;font-size:10.5pt;margin:0 0 6mm 0;">' . h($f['betreff']) . '</p>';
        }
        if (!empty($f['anrede'])) {
            $h .= '<p style="margin:0 0 3mm 0;">' . h($f['anrede']) . '</p>';
        }
        $text = trim((string)($f['text'] ?? ''));
        if ($text !== '') {
            foreach (preg_split('/\R{2,}/u', $text) as $para) {
                $h .= '<p style="margin:0 0 3mm 0;">' . nl2br(h(trim($para))) . '</p>';
            }
        }
        if (!empty($f['grussformel'])) {
            $h .= '<p style="margin:6mm 0 0 0;">' . h($f['grussformel']) . '</p>';
            $sig = array_filter([$f['absender_name'] ?? '', $f['absender_funktion'] ?? '']);
            if ($sig) {
                $h .= '<p style="margin:14mm 0 0 0;">' . implode('<br>', array_map('h', $sig)) . '</p>';
            }
        }
        return $h;
    }
}
