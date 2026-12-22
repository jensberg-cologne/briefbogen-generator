<?php
declare(strict_types=1);

/**
 * Gemeinsame Geometrie (alle Maße in mm, DIN A4) – abgeleitet aus dem Original-Briefbogen.
 */
final class Letterhead
{
    public const PAGE_W = 210.0;
    public const PAGE_H = 297.0;

    // Seitenleiste rechts
    public const SIDEBAR_X = 178.0;
    public const SIDEBAR_Y = 51.4;
    public const SIDEBAR_W = 28.0;

    // Absenderzeile + Adressfeld (DIN 5008)
    public const RETURN_X = 22.0;
    public const RETURN_Y = 51.4;
    public const ADDRESS_Y = 56.0;
    public const ADDRESS_W = 85.0;

    // Bezugszeichenzeile
    public const REF_Y = 98.9;
    public const REF_X = 22.0;

    // Textbereich
    public const BODY_X = 22.0;
    public const BODY_W = 140.0;
    public const BODY_Y_FIRST = 114.0;
    public const BODY_Y_NEXT  = 40.0;
    public const BODY_BOTTOM  = 28.0; // Abstand zum Seitenende

    // Fußzeile: Position der Mittellinie 1..3
    public const FOOTER_Y = 283.8;

    public const REF_LABELS = ['Ihr Zeichen', 'Ihre Nachricht vom', 'Unser Zeichen', 'Durchwahl', 'Datum'];
    // x-Positionen der Spalten (mm), wie im Original
    public const REF_COLS_X = [22.0, 52.0, 82.0, 112.0, 142.0];

    /** Markierung **fett** im Fußzeilentext → Segmente. */
    public static function parseBold(string $s): array
    {
        $out = [];
        foreach (preg_split('/(\*\*.+?\*\*)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if (str_starts_with($part, '**') && str_ends_with($part, '**')) {
                $out[] = [substr($part, 2, -2), true];
            } else {
                $out[] = [$part, false];
            }
        }
        return $out;
    }

    public static function sidebar(array $company): array
    {
        return json_decode($company['sidebar_json'], true) ?: [];
    }

    /** Dateiname-sicherer Slug. */
    public static function safeName(string $s): string
    {
        $s = preg_replace('/[^A-Za-z0-9_-]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s);
        return trim($s, '-') ?: 'briefbogen';
    }
}
