# Briefbogen-Generator (PHP, mPDF, PHPWord, Gotenberg, SQLite)

## Start
    docker compose up -d --build
    -> http://localhost:8989

## Aufbau
- `public/index.php`    Formular: Select (Niederlassung) -> Logo/Seitenleiste aus SQLite, persoenliche Angaben aus dem Formular
- `public/generate.php` erzeugt PDF (mPDF), Word (.docx, PHPWord) oder ZIP; "PDF/A-2b" konvertiert das mPDF-PDF ueber Gotenberg
- `public/admin.php`    Niederlassungen pflegen (optional per ADMIN_USER/ADMIN_PASS in docker-compose.yml schuetzen)
- `data/briefbogen.sqlite` wird beim ersten Aufruf angelegt und mit Weber Merseburg und SACHS Grevenbroich befuellt (Volume `dbdata`)
- `storage/templates/` background.pdf (Streifen, Falzmarken), logo-<name>.pdf (Vektor), band_*.png (Word)
- `public/logos/<name>.png` Logo fuer Word und Vorschau

## Neue Niederlassung
In `admin.php` anlegen: Texte, Seitenleiste (JSON), Logo-Position und das Logo als PDF hochladen.
Das PNG fuer Word und Vorschau wird automatisch erzeugt. Hochgeladene Logos liegen im Volume `dbdata` (`data/logos`) und bleiben bei Updates erhalten.

## Hinweise
- Schrift: PDF nutzt DejaVu Sans, Word nutzt Arial (Hausschrift nicht eingebunden). Aenderbar in PdfBuilder (default_font) und WordBuilder::FONT.
- Gotenberg wird nicht nach aussen veroeffentlicht.
