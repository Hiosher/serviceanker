# ServiceAnker – Projektkontext & Architekturregeln

**ServiceAnker** ist ein schlankes, webbasiertes IT Service Management (ITSM) System nach **ITIL v4** (Incident Management, Service Request Fulfillment, Change Enablement, Problem Management, CMDB, Netto-SLA-Management, Revisionssicherheit & DSGVO-Pseudonymisierung).
Die vollständige Projektkonzeption befindet sich in `docs/specifications_v3.md`, die detaillierten Architekturentscheidungen in `docs/architecture_decisions.md`.

## Tech Stack
* **Backend:** PHP 8.2+ (Objektorientiert, `declare(strict_types=1)`, PSR-Standards, eigenständiges erweitertes MVC-Pattern mit Service-Layer und Event-Dispatcher, ohne schwere Drittanbieter-Frameworks).
* **Datenbank:** MySQL 8.x (InnoDB, 3NF, Foreign Keys, JSON-Spalten für dynamische Service-Katalog-Felder, Fulltext-Indizes, PDO mit Prepared Statements).
* **Frontend:** Semantisches HTML5, modernes CSS (Custom Properties, Grid/Flexbox), modulares Vanilla JS (ES6+) mit Fetch API.
* **Hintergrundprozesse:** CLI-basierte PHP-Worker (Cronjobs) für SLA-Überwachung, IMAP-Ingest, SMTP-Queue und DSGVO-Pseudonymisierung.

---

## Verbindliche Architektur- & Coding-Regeln

### 1. Strikte Typisierung & Verbot von „Magic Arrays“ (DTOs)
* **`strict_types`-Pflicht:** Jede PHP-Datei (mit Ausnahme reiner HTML-View-Templates) **muss** in der ersten Zeile `declare(strict_types=1);` deklarieren.
* **Kapselung von Superglobals:** Auf `$_GET`, `$_POST`, `$_FILES`, `$_SERVER` und `$_SESSION` darf ausschließlich in der HTTP-/Controller-Schicht (bzw. einem Request-Wrapper) zugegriffen werden. Im Service- oder Repository-Layer sind Superglobals strikt verboten.
* **Typisierte DTOs statt loser Arrays:** Daten werden zwischen Controller und Service-Layer nicht als unstrukturierte Arrays (`array $data`), sondern über typisierte, unveränderliche **Data Transfer Objects (`readonly class`)** übergeben (z. B. `CreateTicketRequestDto`, `ChangeTicketStatusDto`).

### 2. PHP 8.2+ Backed Enums für feste ITIL-Zustände
* Lose Strings wie `'pending_customer'` dürfen niemals im Code verstreut werden.
* Alle Domänen-Zustände (Ticket-Status, Priorität, Impact, Urgency, Ticket-Typ, Benutzerrolle, Approval-Status) werden als native PHP Backed Enums unter `App\Enums\` definiert.
* Einfache, zustandsspezifische Regeln (z. B. `pausesSla(): bool`) werden direkt als Methoden im jeweiligen Enum gekapselt.

### 3. Strikte Trennung: Models vs. Repositories vs. Services
* **Model (`App\Models\*`):**
  * Repräsentiert die fachliche Entität und ihre Eigenschaften (ID, Titel, Status-Enum, Zeitstempel).
  * Enthält **kein SQL** und keine Datenbank-Abhängigkeiten (`PDO`).
  * Nutzt wo möglich `readonly`-Properties (insbesondere bei unveränderlichen Entitäten wie `AuditLog` oder `SlaPause`) und vermeidet ungeschützte Setter, damit Zustandsänderungen nicht am Service-Layer vorbei erfolgen können.
* **Repository (`App\Repositories\*`):**
  * Kapselt ausschließlich den Datenbankzugriff via `PDO` und Prepared Statements (`findById()`, `save()`, `findOpenChildTickets()`).
  * Nimmt Entitäten entgegen oder gibt Entitäten (bzw. typisierte Collections) zurück.
  * Enthält **keine Geschäftslogik**: Berechnet keine SLAs, prüft keine Statusübergänge und löst keine Events aus.
* **Service (`App\Services\*`):**
  * Enthält die gesamte ITIL-Geschäftslogik.
  * Prüft über die `TicketStateMachine`, ob ein Statuswechsel für die aktuelle Rolle erlaubt ist und alle Pflichtfelder (z. B. Lösungstext bei Schließung) vorliegen.
  * Berechnet SLA-Zeiten, steuert Datenbank-Transaktionen, ruft Repositories zum Persistieren auf und feuert anschließend Domain-Events über den `EventDispatcher`.

### 4. Trennung von Web-Controllern und API-Controllern
* Controller prüfen Berechtigungen (RBAC & CSRF), validieren den Request, überführen die Eingaben in ein DTO und rufen den passenden Service auf.
* **Klassische Controller (`App\Controllers\*`):** Verarbeiten vollständige Seitenaufrufe und geben gerendertes HTML über `views/` (bzw. HTTP-Redirects nach dem Post/Redirect/Get-Pattern) zurück.
* **API-Controller (`App\Controllers\Api\*`):** Bedienen asynchrone Fetch-Requests (Agent Collision Detection, Ticket Deflection, Inline-Updates) und geben ausschließlich `application/json` zurück.
* Alle API-Endpunkte nutzen ein einheitliches JSON-Envelope-Format sowie semantisch korrekte HTTP-Statuscodes (`200`, `201`, `400`, `403`, `409 Conflict` bei Optimistic Locking, `422` bei Validierungsfehlern):
  ```json
  {
    "success": true,
    "data": {},
    "error": null
  }
  ```

### 5. Transaktionsgrenzen & Revisionssicherheit (Audit-Trail-Zwang)
* **Transaktionshoheit im Service-Layer:** `beginTransaction()`, `commit()` und `rollBack()` dürfen **ausschließlich im Service-Layer** aufgerufen werden – niemals innerhalb einzelner Repository-Methoden oder im Controller.
* **Atomare Ausführung mit Audit-Log:** Jede relevante Änderung an einem Ticket, Asset oder Workflow (Statuswechsel, Prioritätsänderung, Zuweisung, SLA-Pause, Freigabe) muss **in derselben Datenbank-Transaktion** wie der zugehörige Eintrag im `AuditLogRepository` gespeichert werden. Schlägt das Schreiben des Audit-Logs fehl, muss die gesamte Transaktion per `rollBack()` verworfen werden.
* **Append-Only für `AuditLogRepository`:** Das `AuditLogRepository` darf ausschließlich `insert()`- und Lese-Methoden implementieren (`UPDATE` und `DELETE` sind verboten).

### 6. Zeitberechnung, Zeitzonen & `DateTimeImmutable`
* **Verbot von `DateTime` (mutable):** Im gesamten Code darf ausschließlich `DateTimeImmutable` verwendet werden.
* **UTC als Standard:** Alle Zeitstempel werden in der Datenbank und in der gesamten Backend-Logik in **UTC** geführt. Die Umrechnung in lokale Zeitzonen erfolgt nur zur Darstellung in der View oder explizit innerhalb des `SlaCalculatorService` auf Basis des jeweiligen Service-Zeitzonen-Profils.
* **Entkopplung der Systemzeit (`ClockInterface`):** Services dürfen nicht direkt `new DateTimeImmutable('now')` oder `time()` aufrufen, sondern beziehen die aktuelle Zeit über ein injiziertes `ClockInterface` (analog PSR-20), um SLA-Eskalationen, Feiertage und Wochenend-Pausen in Unit-Tests deterministisch zu testen.

### 7. Event-Dispatcher & Entkopplung von I/O-Operationen
* **Keine blockierenden Netzwerk-Aufrufe in Event-Listenern:** Ein Event-Listener, der während eines HTTP-Requests läuft, darf **niemals** direkt SMTP-Verbindungen aufbauen oder externe Systeme synchron aufrufen.
* **Asynchrone DB-Queue:** Ausgehende E-Mails werden vom Listener lediglich als Datensatz in die Datenbank-Warteschlange (`mail_queue`) eingereiht und anschließend asynchron vom CLI-Worker versendet.

### 8. Sicherheit in Views & Dateianhängen (Security by Design)
* **Logikfreie Views:** View-Templates dürfen weder SQL-Abfragen absetzen noch Services oder Repositories aufrufen.
* **Konsequentes Output-Escaping (XSS-Schutz):** Jede dynamische Ausgabe in HTML-Templates muss über den zentralen Escaping-Helper (`e($value)` $\rightarrow$ `htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`) ausgegeben werden.
* **Sicheres Dateianhang-Handling:**
  * Prüfung der tatsächlichen Magic-Bytes (`finfo_file`) auf erlaubte MIME-Types.
  * Speicherung **außerhalb des `public/`-Webroots** unter einem zufällig generierten UUID-Dateinamen (Original-Dateiname nur in der DB).
  * Auslieferung ausschließlich über einen authentifizierten/autorisierten Controller-Endpunkt mit `Content-Disposition: attachment` und `X-Content-Type-Options: nosniff`.

### 9. CLI-Worker: Idempotenz & Überlappungsschutz
* **Keine eigene Fachlogik im CLI-Skript:** CLI-Worker sind reine Einstiegspunkte und rufen dieselben Services (`SlaCalculatorService`, `GdprAnonymizerService`, `ImapIngestService`) auf wie die Web-Anwendung.
* **Locking gegen parallele Ausführung:** Jeder CLI-Worker muss beim Start einen exklusiven Lock (z. B. via `flock()` oder Advisory Database Lock) erwerben, um überlappende Läufe zu verhindern.
* **Idempotenz:** Worker-Läufe müssen so gestaltet sein, dass ein erneuter Lauf nach einem Abbruch keine inkonsistenten Daten oder Duplikate erzeugt.

### 10. GUI Design- & Gestaltungsregeln
* **Detailspezifikation in `docs/gui_guidelines.md`:** Das Dokument `docs/gui_guidelines.md` ist für alle UI-Änderungen verbindlich.
* **Kein CSS-/Icon-CDN (Datenschutz & Offline-Fähigkeit):** Reines semantisches HTML5 mit nativen CSS Custom Properties (`--bg-surface`, `--primary`, `--radius` usw.).
* **Fokus & Entschlackung:** Kurze Überschriften (1–3 Wörter), keine redundanten Erklärabsätze unter Titeln, keine Füll- und Hilfetexte für selbsterklärende Formularfelder.
* **Verbindliches Glossar:** Fachbegriffe auf verständliches Deutsch übersetzen (Störung statt Incident, Anfrage statt Service Request, Frist statt SLA, Inventar statt CMDB).
* **Komponenten-Konsistenz:** Verwendung einheitlicher CSS-Klassen für Karten (`.card`), Raster (`.grid-stats`, `.grid-two-col`), Tabellen (`.table`, `.table-hover`) und Status-Badges (`.badge`).
* **SVG-Pflicht statt Emojis / Icon-CDNs:** In der gesamten GUI sind Emojis (z. B. 🔍, ✏️, 🗑️, ⏸️, 🔒, ⚓) und externe Icon-CDNs streng verboten. Alle UI-Icons werden ausschließlich als saubere, skalierbare native Vektorgrafiken (**SVGs**) über `App\Core\IconHelper` bzw. die Hilfsfunktion `svg_icon('name')` (mit standardisierter CSS-Klasse `.icon`) eingebunden. In HTML-`<select>`-Optionen wird ausschließlich reiner Text (`$enum->label()`) verwendet. (Interne Markdown-Dateien wie Konzeptions- und Roadmappapiere sind hiervon ausgeschlossen.)


