# Briefbogen-Generator

Webanwendung zum Erstellen von Geschäftsbriefen und leeren Briefbögen. Die Anwendung verwendet hinterlegte Niederlassungsdaten und Logos und erzeugt Ausgaben als PDF, Word-Dokument oder ZIP-Datei.

**Live-Demo:** <https://briefbogen-generator.onrender.com/index.php>  
**GitHub:** <https://github.com/jensberg-cologne/briefbogen-generator>

## Funktionen

- Niederlassung bzw. Firma für den Briefbogen auswählen
- Empfängerdaten eingeben: Zusatz, Firma, Ansprechpartner sowie Straße und Hausnummer
- Bezugszeichen erfassen: Ihr Zeichen, Ihre Nachricht vom, unser Zeichen, Durchwahl und Datum
- Optional Betreff, Anrede, Brieftext, Grußformel, Absendername und Funktion ergänzen
- Textabsätze im Brieftext durch Leerzeilen trennen
- Einen leeren Briefbogen erstellen, indem der optionale Brieftext leer bleibt
- Dokument als PDF, Word-Datei (`.docx`) oder beides zusammen als ZIP herunterladen
- Niederlassungen und deren Briefbogendaten über eine optionale Admin-Oberfläche verwalten

## Installation mit Docker Compose

Voraussetzung: Docker und Docker Compose.

```bash
git clone https://github.com/jensberg-cologne/briefbogen-generator.git
cd briefbogen-generator
docker compose up -d --build
```

Anschließend ist die Anwendung lokal erreichbar unter:

<http://localhost:8989>

Zum Beenden:

```bash
docker compose down
```

## Verwendung

1. Im Formular die Niederlassung bzw. Firma auswählen.
2. Empfänger- und Bezugszeichenangaben eintragen.
3. Optional den Brieftext und die Absenderangaben ergänzen. Für einen leeren Briefbogen den Brieftext leer lassen.
4. Das gewünschte Ausgabeformat wählen: PDF, Word (`.docx`) oder ZIP mit beiden Formaten.

## Niederlassungen verwalten

Die Verwaltung erfolgt über `public/admin.php`. Dort lassen sich unter anderem Texte, Seitenleisten, Logo-Positionen und Logos pflegen. Ein neu hochgeladenes Logo wird für Word und die Vorschau automatisch als PNG erzeugt.

Die Admin-Oberfläche kann über `ADMIN_USER` und `ADMIN_PASS` in der `docker-compose.yml` geschützt werden. Vor einer Bereitstellung im Internet sollte ein individueller Zugang konfiguriert werden.

## Aufbau und Technologie

- **PHP 8.2 oder höher**
- **mPDF 8.2** für PDF-Erzeugung
- **PHPWord 1.3** für Word-Dateien
- **SQLite** für Niederlassungsdaten
- **Gotenberg** für die optionale PDF/A-2b-Konvertierung
- **Docker Compose** für den lokalen Start

Wichtige Dateien und Verzeichnisse:

| Pfad | Zweck |
|---|---|
| `public/index.php` | Eingabeformular für die Briefgenerierung |
| `public/generate.php` | Erzeugt PDF, DOCX oder ZIP |
| `public/admin.php` | Admin-Oberfläche zur Pflege der Niederlassungen |
| `data/briefbogen.sqlite` | SQLite-Datenbank; wird beim ersten Aufruf angelegt |
| `storage/templates/` | Vorlagen und Gestaltungselemente für die Dokumente |
| `docker-compose.yml` | Dienste und lokale Laufzeitkonfiguration |
| `Dockerfile` | Container-Build-Konfiguration |

Datenbank und hochgeladene Logos liegen im Docker-Volume `dbdata` und bleiben dadurch bei Container-Updates erhalten.

## Schriften

PDF-Dateien verwenden DejaVu Sans, Word-Dateien Arial. Die Hausschrift ist derzeit nicht eingebunden. Die PDF-Schrift wird in `PdfBuilder` über `default_font`, die Word-Schrift in `WordBuilder::FONT` festgelegt.

## PDF/A-2b

Die PDF/A-2b-Ausgabe benötigt den Gotenberg-Dienst. Ist Gotenberg nicht erreichbar, stehen PDF- und Word-Downloads weiterhin zur Verfügung; lediglich die PDF/A-2b-Konvertierung ist deaktiviert.

## Lizenz

Eine Lizenz ist im Repository derzeit nicht angegeben. Bitte vor Weiterverwendung oder Weitergabe die Nutzungsrechte mit dem Rechteinhaber klären.
