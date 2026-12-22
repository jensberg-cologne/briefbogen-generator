<?php
declare(strict_types=1);

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Font;

/**
 * Erzeugt den Briefbogen als editierbare .docx (PHPWord).
 *  - Kopfzeile Seite 1 + Folgeseiten: Streifenband, Logo
 *  - Fußzeile: Textzeilen + Streifenband
 *  - Seitenleiste, Absenderzeile, Adressfeld und Bezugszeichen als frei positionierte Textrahmen
 */
final class WordBuilder
{
    private const MM = 56.6929; // twips pro mm
    private const FONT = 'Arial';

    private static function tw(float $mm): int { return (int)round($mm * self::MM); }
    private static function pt(float $mm): float { return $mm * 2.83465; }

    public static function build(array $company, array $f, string $outPath): void
    {
        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
        $w = new PhpWord();
        $w->getSettings()->setThemeFontLang(new \PhpOffice\PhpWord\Style\Language('de-DE'));
        $w->setDefaultFontName(self::FONT);
        $w->setDefaultFontSize(10);
        $w->getDocInfo()->setTitle('Briefbogen – ' . $company['name'])->setCreator('Briefbogen-Generator');
        $w->setDefaultParagraphStyle(['spaceAfter' => 0, 'spaceBefore' => 0, 'lineHeight' => 1.15]);

        $section = $w->addSection([
            'pageSizeW' => self::tw(210), 'pageSizeH' => self::tw(297),
            'marginLeft' => self::tw(22), 'marginRight' => self::tw(48),
            'marginTop' => self::tw(Letterhead::BODY_Y_FIRST),
            'marginBottom' => self::tw(28),
            'headerHeight' => 0, 'footerHeight' => self::tw(8),
            'differentFirstPageHeaderFooter' => true,
        ]);

        // ---------- Header (Seite 1: voll, Folgeseiten: Band + Logo) ----------
        foreach (['first' => $section->addHeader('first'), 'default' => $section->addHeader()] as $type => $hdr) {
            self::addTopBand($hdr);
            self::addLogo($hdr, $company);
            if ($type === 'first') {
                self::addFirstPageBlocks($hdr, $company, $f);
            }
        }

        // ---------- Footer ----------
        foreach ([$section->addFooter('first'), $section->addFooter()] as $ft) {
            self::addFooter($ft, $company);
        }

        // ---------- Inhalt ----------
        if (!empty($f['betreff'])) {
            $section->addText($f['betreff'], ['bold' => true, 'size' => 11], ['spaceAfter' => 240]);
        }
        if (!empty($f['anrede'])) {
            $section->addText($f['anrede'], [], ['spaceAfter' => 120]);
        }
        $text = trim((string)($f['text'] ?? ''));
        if ($text !== '') {
            foreach (preg_split('/\R{2,}/u', $text) as $para) {
                $run = $section->addTextRun(['spaceAfter' => 120]);
                $lines = preg_split('/\R/u', trim($para));
                foreach ($lines as $i => $line) {
                    $run->addText($line);
                    if ($i < count($lines) - 1) { $run->addTextBreak(); }
                }
            }
        }
        if (!empty($f['grussformel'])) {
            $section->addText($f['grussformel'], [], ['spaceBefore' => 240]);
            $sig = array_values(array_filter([$f['absender_name'] ?? '', $f['absender_funktion'] ?? '']));
            if ($sig) {
                $section->addTextBreak(2);
                foreach ($sig as $line) { $section->addText($line); }
            }
        }

        \PhpOffice\PhpWord\IOFactory::createWriter($w, 'Word2007')->save($outPath);
    }

    private static function addTopBand($hdr): void
    {
        $hdr->addImage(TEMPLATE_DIR . '/band_top.png', [
            'width' => self::pt(210), 'height' => self::pt(8),
            'positioning' => 'absolute', 'posHorizontalRel' => 'page', 'posVerticalRel' => 'page',
            'posHorizontal' => 'absolute', 'posVertical' => 'absolute',
            'marginLeft' => 0, 'marginTop' => 0, 'wrappingStyle' => 'behind',
        ]);
    }

    private static function addLogo($hdr, array $c): void
    {
        $hdr->addImage(logo_png_path($c['logo_file']) ?? throw new RuntimeException('Logo-PNG fehlt: ' . $c['logo_file']), [
            'width' => self::pt((float)$c['logo_width_mm']), 'height' => self::pt((float)$c['logo_height_mm']),
            'positioning' => 'absolute', 'posHorizontalRel' => 'page', 'posVerticalRel' => 'page',
            'posHorizontal' => 'absolute', 'posVertical' => 'absolute',
            'marginLeft' => self::pt((float)$c['logo_x_mm']), 'marginTop' => self::pt((float)$c['logo_y_mm']),
            'wrappingStyle' => 'infront',
        ]);
    }

    /** Frei positionierter Textrahmen (w:framePr). */
    private static function frame(array $x, float $leftMm, float $topMm, float $wMm): array
    {
        return [
            'framePr' => true,
        ];
    }

    private static function textbox($hdr, float $xMm, float $yMm, float $wMm, float $hMm, callable $fill): void
    {
        $tb = $hdr->addTextBox([
            'width' => self::pt($wMm), 'height' => self::pt($hMm),
            'positioning' => 'absolute', 'posHorizontalRel' => 'page', 'posVerticalRel' => 'page',
            'posHorizontal' => 'absolute', 'posVertical' => 'absolute',
            'marginLeft' => self::pt($xMm - 1.5), 'marginTop' => self::pt($yMm - 1.2),
            'borderSize' => 0, 'borderColor' => 'FFFFFF',
            'innerMarginTop' => 0, 'innerMarginLeft' => 0, 'innerMarginRight' => 0, 'innerMarginBottom' => 0,
            'wrappingStyle' => 'infront',
        ]);
        $fill($tb);
    }

    private static function addFirstPageBlocks($hdr, array $c, array $f): void
    {
        $small = ['size' => 6.5, 'name' => self::FONT];
        $tight = ['spaceAfter' => 0, 'spaceBefore' => 0, 'spacing' => 161, 'spacingLineRule' => 'exact'];

        // Absenderzeile
        self::textbox($hdr, Letterhead::RETURN_X, Letterhead::RETURN_Y + 0.4, 120, 4, function ($tb) use ($c, $small, $tight) {
            $tb->addText($c['return_line'], ['size' => 5.5], $tight);
        });

        // Adressfeld
        self::textbox($hdr, Letterhead::RETURN_X, Letterhead::ADDRESS_Y + 0.6, Letterhead::ADDRESS_W, 40, function ($tb) use ($f, $tight) {
            $zusatz = trim((string)($f['versandart'] ?? ''));
            if ($zusatz !== '') { $tb->addText($zusatz, ['bold' => true, 'size' => 10], $tight); }
            foreach ([
                $f['empfaenger_firma'] ?? '', $f['empfaenger_name'] ?? '',
                $f['empfaenger_strasse'] ?? '', trim(($f['empfaenger_plz'] ?? '') . ' ' . ($f['empfaenger_ort'] ?? '')),
            ] as $line) {
                if (trim((string)$line) !== '') { $tb->addText($line, ['size' => 10], $tight); }
            }
        });

        // Bezugszeichenzeile: 5 kleine Textfelder
        $vals = [$f['ihr_zeichen'] ?? '', $f['ihre_nachricht'] ?? '', $f['unser_zeichen'] ?? '', $f['durchwahl'] ?? '', $f['datum'] ?? ''];
        $cols = Letterhead::REF_COLS_X;
        $widths = [36.5, 23.5, 29.5, 34.5, 26];
        foreach (Letterhead::REF_LABELS as $i => $label) {
            self::textbox($hdr, $cols[$i], Letterhead::REF_Y + 0.6, $widths[$i], 12, function ($tb) use ($label, $vals, $i, $tight) {
                $tb->addText($label, ['size' => 5.5], $tight);
                $tb->addText((string)$vals[$i], ['size' => 9], ['spaceBefore' => 60] + $tight);
            });
        }

        // Seitenleiste
        self::textbox($hdr, Letterhead::SIDEBAR_X, Letterhead::SIDEBAR_Y + 0.6, 30.0, 200, function ($tb) use ($c, $tight) {
            $tb->addText($c['sidebar_name'], ['bold' => true, 'size' => 5.5], ['spaceAfter' => 161] + $tight);
            foreach (Letterhead::sidebar($c) as $i => $block) {
                $first = true;
                if (!empty($block['title'])) {
                    $tb->addText($block['title'], ['size' => 5.5], ['spaceBefore' => $i > 0 ? 161 : 0] + $tight);
                    $first = false;
                }
                foreach ($block['lines'] as $k => $line) {
                    $sb = ($i > 0 && $first && $k === 0) ? 161 : 0;
                    $tb->addText($line, ['size' => 5.5], ['spaceBefore' => $sb] + $tight);
                }
            }
        });
    }

    private static function addFooter($ft, array $c): void
    {
        $center = ['alignment' => Jc::CENTER, 'spaceAfter' => 0, 'spaceBefore' => 0, 'lineHeight' => 1.0, 'indentation' => ['left' => -self::tw(22), 'right' => -self::tw(48)]];
        $run = $ft->addTextRun($center);
        foreach (Letterhead::parseBold($c['footer_line1']) as [$t, $b]) {
            $run->addText($t, ['size' => 6.5, 'bold' => $b]);
        }
        $ft->addText($c['footer_line2'], ['size' => 6.5, 'bold' => true, 'color' => ltrim($c['accent_color'], '#')], $center);
        $ft->addText($c['footer_line3'], ['size' => 6.5], $center);
        $ft->addImage(TEMPLATE_DIR . '/band_bottom.png', [
            'width' => self::pt(210), 'height' => self::pt(10),
            'positioning' => 'absolute', 'posHorizontalRel' => 'page', 'posVerticalRel' => 'page',
            'posHorizontal' => 'absolute', 'posVertical' => 'absolute',
            'marginLeft' => 0, 'marginTop' => self::pt(287), 'wrappingStyle' => 'behind',
        ]);
    }
}
