<?php
declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $isNew = !file_exists(DB_FILE);
            if (!is_dir(dirname(DB_FILE))) {
                mkdir(dirname(DB_FILE), 0775, true);
            }
            $pdo = new PDO('sqlite:' . DB_FILE);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL;');
            self::migrate($pdo);
            if ($isNew || (int)$pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn() === 0) {
                self::seed($pdo);
            }
            self::$pdo = $pdo;
        }
        return self::$pdo;
    }

    private static function migrate(PDO $pdo): void
    {
        $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS companies (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            slug             TEXT NOT NULL UNIQUE,
            name             TEXT NOT NULL,          -- Anzeigename im Select-Menü
            sort_order       INTEGER NOT NULL DEFAULT 0,
            active           INTEGER NOT NULL DEFAULT 1,
            logo_file        TEXT NOT NULL,          -- Dateiname ohne Endung, z. B. weber-rohrleitungsbau
            logo_width_mm    REAL NOT NULL,
            logo_height_mm   REAL NOT NULL,
            logo_x_mm        REAL NOT NULL,          -- Position oben links auf der Seite
            logo_y_mm        REAL NOT NULL,
            return_line      TEXT NOT NULL,          -- Absenderzeile über dem Adressfeld
            sidebar_name     TEXT NOT NULL,          -- fetter Firmenname in der Seitenleiste
            sidebar_json     TEXT NOT NULL,          -- JSON: Liste von Blöcken [{title?, lines[]}]
            footer_line1     TEXT NOT NULL DEFAULT '',
            footer_line2     TEXT NOT NULL DEFAULT '',
            footer_line3     TEXT NOT NULL DEFAULT '',
            accent_color     TEXT NOT NULL DEFAULT '#009ee3'
        );
        SQL);
    }

    private static function seed(PDO $pdo): void
    {
        $footer1 = 'Ein Unternehmen der Weber Unternehmensgruppe – **Know-how und Kontinuität im Dienste Ihrer Anlagen**';
        $footer2 = 'Industrieller Rohrleitungsbau & Anlagenbau | Engineering | EnergyService | Kerntechnik | Gerüstbau | Industrielle Beschichtung';
        $footer3 = 'www.weber-unternehmensgruppe.com';

        $weber = [
            ['lines' => ['Ladegaststraße 4', '06217 Merseburg', 'Tel. 03461 7302-0', 'Fax 03461 7302-44', 'info@weber-mers.de']],
            ['title' => 'Geschäftsleitung:', 'lines' => ['Frank Rüberg', '(Geschäftsführer)', 'Gunnar Stein', '(Techn. Ltg.)', 'René Janke', '(Kaufm. Ltg.)']],
            ['title' => 'Vorsitzender des Beirates:', 'lines' => ['Dierk Weber']],
            ['title' => 'Sitz und Registergericht:', 'lines' => ['Merseburg, KG', 'Stendal HRA 32506']],
            ['title' => 'Komplementär:', 'lines' => ['Weber Merseburg', 'Verwaltungs-GmbH', 'Stendal HRB 213253']],
            ['title' => 'Bankverbindungen:', 'lines' => [
                'Saalesparkasse', 'IBAN: DE90 8005 3762', '3310 0012 01', 'BIC: NOLADE21HAL',
                'Baden-Württembergische', 'Bank', 'IBAN: DE20 6005 0101', '0001 2289 77', 'BIC: SOLADEST600']],
        ];
        $sachs = [
            ['lines' => ['Lise-Meitner-Straße 1a', 'D-41515 Grevenbroich', 'Tel. 02181 22651-0', 'Fax 02181 22651-24', 'info@sachs-montage.de']],
            ['title' => 'Geschäftsleitung:', 'lines' => ['Stefan Elsner', '(Geschäftsführer)', 'Marcel Krahwinkel', '(Kaufm. Ltg.)', 'Sascha Kläs', '(techn. Ltg.)']],
            ['lines' => ['Sitz: Grevenbroich', 'Registergericht:', 'Mönchengladbach,', 'HRB 13498']],
            ['title' => 'Bankverbindung:', 'lines' => ['Commerzbank', 'IBAN: DE65 1404 0000', '0208 6130 00', 'BIC: COBADEFEXXX']],
        ];

        $st = $pdo->prepare(<<<SQL
            INSERT INTO companies
              (slug,name,sort_order,logo_file,logo_width_mm,logo_height_mm,logo_x_mm,logo_y_mm,
               return_line,sidebar_name,sidebar_json,footer_line1,footer_line2,footer_line3)
            VALUES (:slug,:name,:so,:logo,:lw,:lh,:lx,:ly,:ret,:sn,:sj,:f1,:f2,:f3)
        SQL);

        $st->execute([
            ':slug' => 'weber-merseburg', ':name' => 'Weber Rohrleitungsbau Merseburg', ':so' => 10,
            ':logo' => 'weber-rohrleitungsbau', ':lw' => 59.4, ':lh' => 17.4, ':lx' => 135.3, ':ly' => 9.8,
            ':ret' => 'Weber Rohrleitungsbau · Postfach 1754 · 06207 Merseburg',
            ':sn' => 'Weber Industrieller Rohrleitungsbau & Anlagenbau Merseburg GmbH & Co. KG',
            ':sj' => json_encode($weber, JSON_UNESCAPED_UNICODE),
            ':f1' => $footer1, ':f2' => $footer2, ':f3' => $footer3,
        ]);
        $st->execute([
            ':slug' => 'sachs-grevenbroich', ':name' => 'SACHS Montage- und Schweißtechnik Grevenbroich', ':so' => 20,
            ':logo' => 'sachs-montage', ':lw' => 40.7, ':lh' => 26.8, ':lx' => 163.7, ':ly' => 9.8,
            ':ret' => 'SACHS Montage- und Schweißtechnik GmbH · 41515 Grevenbroich',
            ':sn' => 'SACHS Montage- und Schweißtechnik GmbH',
            ':sj' => json_encode($sachs, JSON_UNESCAPED_UNICODE),
            ':f1' => $footer1, ':f2' => $footer2, ':f3' => $footer3,
        ]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function companies(bool $onlyActive = true): array
    {
        $sql = 'SELECT * FROM companies' . ($onlyActive ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, name';
        return self::pdo()->query($sql)->fetchAll();
    }

    public static function company(string $slug): ?array
    {
        $st = self::pdo()->prepare('SELECT * FROM companies WHERE slug = :s AND active = 1');
        $st->execute([':s' => $slug]);
        return $st->fetch() ?: null;
    }
}
