# Architektur- & Projektregeln (ServiceAnker)

Dieses Dokument definiert die verbindlichen Architektur-, Code- und Sicherheitsregeln für **ServiceAnker**. Ziel ist es, die komplexe ITIL-v4-Domänenlogik (State-Machine, Netto-SLA-Berechnung, Revisionssicherheit, DSGVO-Pseudonymisierung) langfristig wartbar, testbar und strikt getrennt von Infrastruktur- und Darstellungslogik zu halten.

---

## 1. Strikte Typisierung & Verbot von „Magic Arrays“ (DTOs)

* **`strict_types`-Pflicht:** Jede PHP-Datei (mit Ausnahme reiner HTML-View-Templates) **muss** in der ersten Zeile `declare(strict_types=1);` deklarieren.
* **Kapselung von Superglobals:** Auf `$_GET`, `$_POST`, `$_FILES`, `$_SERVER` und `$_SESSION` darf ausschließlich in der HTTP-/Controller-Schicht (bzw. einem Request-Wrapper) zugegriffen werden. Im Service- oder Repository-Layer sind Superglobals strikt verboten.
* **Typisierte DTOs statt loser Arrays:** Daten werden zwischen Controller und Service-Layer nicht als unstrukturierte Arrays (`array $data`), sondern über typisierte, unveränderliche **Data Transfer Objects (`readonly class`)** übergeben (z. B. `CreateTicketRequestDto`, `ChangeTicketStatusDto`).

---

## 2. PHP 8.2+ Backed Enums für feste ITIL-Zustände

In einem ITSM-System existieren zahlreiche feste Zustände und Klassifizierungen (Ticket-Status, Priorität, Impact, Urgency, Ticket-Typ, Benutzerrolle, Approval-Status). Lose Strings wie `'pending_customer'` dürfen niemals im Code verstreut werden.

* **Nutzung nativer Backed Enums:** Alle Domänen-Zustände werden als native PHP `enum` unter `App\Enums\` definiert.
* **Kapselung zustandsbezogener Regeln:** Einfache, zustandsspezifische Eigenschaften werden direkt als Methoden im Enum gekapselt.

```php
<?php
declare(strict_types=1);

namespace App\Enums;

enum TicketStatus: string
{
    case NEW = 'new';
    case ASSIGNED = 'assigned';
    case IN_PROGRESS = 'in_progress';
    case PENDING_CUSTOMER = 'pending_customer';
    case PENDING_VENDOR = 'pending_vendor';
    case RESOLVED = 'resolved';
    case CLOSED = 'closed';

    public function pausesSla(): bool
    {
        return match($this) {
            self::PENDING_CUSTOMER, self::PENDING_VENDOR => true,
            default => false,
        };
    }
}
```

---

## 3. Strikte Trennung: Models vs. Repositories vs. Services

Um bei wachsender Projektgröße Spaghetticode zu verhindern, gilt eine strikte Dreiteilung der Verantwortlichkeiten:

* **Model (`App\Models\Ticket`):**
  * Repräsentiert die fachliche Entität und ihre Eigenschaften (ID, Titel, `TicketStatus`-Enum, Zeitstempel).
  * Enthält **kein SQL** und keine Datenbank-Abhängigkeiten (`PDO`).
  * Nutzt wo möglich `readonly`-Properties (insbesondere bei unveränderlichen Entitäten wie `AuditLog` oder `SlaPause`) und vermeidet ungeschützte Setter, damit Zustandsänderungen nicht am Service-Layer vorbei erfolgen können.
* **Repository (`App\Repositories\TicketRepository`):**
  * Kapselt ausschließlich den Datenbankzugriff via `PDO` und Prepared Statements (`findById()`, `save()`, `findOpenChildTickets()`).
  * Nimmt Entitäten entgegen oder gibt Entitäten (bzw. typisierte Collections) zurück.
  * Enthält **keine Geschäftslogik**: Berechnet keine SLAs, prüft keine Statusübergänge und löst keine Events aus.
* **Service (`App\Services\TicketService`, `SlaCalculatorService`):**
  * Enthält die gesamte ITIL-Geschäftslogik.
  * Prüft über die `TicketStateMachine`, ob ein Statuswechsel für die aktuelle Rolle erlaubt ist und alle Pflichtfelder (z. B. Lösungstext bei Schließung) vorliegen.
  * Berechnet SLA-Zeiten, steuert Datenbank-Transaktionen, ruft Repositories zum Persistieren auf und feuert anschließend Domain-Events über den `EventDispatcher`.

---

## 4. Trennung von Web-Controllern und API-Controllern

Controller sind schlanke Vermittler: Sie prüfen Berechtigungen (RBAC & CSRF), validieren den Request, überführen die Eingaben in ein DTO und rufen den passenden Service auf.

* **Klassische Controller (`App\Controllers\TicketController`):**
  * Verarbeiten vollständige Seitenaufrufe und geben gerendertes HTML über `views/` (bzw. HTTP-Redirects nach Formular-Submits nach dem Post/Redirect/Get-Pattern) zurück.
* **API-Controller (`App\Controllers\Api\CollisionController`):**
  * Bedienen asynchrone Fetch-Requests (Agent Collision Detection, Ticket Deflection, Inline-Updates) und geben ausschließlich `application/json` zurück.
  * Alle API-Endpunkte nutzen ein einheitliches JSON-Envelope-Format sowie semantisch korrekte HTTP-Statuscodes (`200 OK`, `201 Created`, `400 Bad Request`, `403 Forbidden`, `409 Conflict` bei Optimistic Locking, `422 Unprocessable Entity` bei Validierungsfehlern):

```json
{
  "success": true,
  "data": {},
  "error": null
}
```

---

## 5. Transaktionsgrenzen & Revisionssicherheit (Audit-Trail-Zwang)

Um die geforderte Revisionssicherheit (Append-Only Audit-Log) zu garantieren, gelten für Datenbank-Transaktionen und Historisierung folgende Regeln:

* **Transaktionshoheit im Service-Layer:** `beginTransaction()`, `commit()` und `rollBack()` dürfen **ausschließlich im Service-Layer** aufgerufen werden – niemals innerhalb einzelner Repository-Methoden oder im Controller.
* **Atomare Ausführung mit Audit-Log:** Jede relevante Änderung an einem Ticket, Asset oder Workflow (Statuswechsel, Prioritätsänderung, Zuweisung, SLA-Pause, Freigabe) muss **in derselben Datenbank-Transaktion** wie der zugehörige Eintrag im `AuditLogRepository` gespeichert werden. Schlägt das Schreiben des Audit-Logs fehl, muss die gesamte Transaktion per `rollBack()` verworfen werden.
* **Append-Only für `AuditLogRepository`:** Das `AuditLogRepository` darf ausschließlich `insert()`- und Lese-Methoden implementieren. `UPDATE`- oder `DELETE`-Operationen auf der Audit-Log-Tabelle sind architektonisch (und idealerweise auch über DB-Rechte) ausgeschlossen.

---

## 6. Zeitberechnung, Zeitzonen & `DateTimeImmutable`

Für die präzise Berechnung von Netto-SLAs (inklusive Geschäftszeiten, Feiertagskalendern und Pausen-Tracking) ist ein deterministischer Umgang mit Datums- und Zeitwerten zwingend:

* **Verbot von `DateTime` (mutable):** Im gesamten Code darf ausschließlich `DateTimeImmutable` verwendet werden. Das veränderliche `DateTime`-Objekt ist verboten, da es bei SLA-Intervallberechnungen zu schwer auffindbaren Seiteneffekten führt.
* **UTC als Standard:** Alle Zeitstempel werden in der Datenbank und in der gesamten Backend-Logik in **UTC** geführt. Die Umrechnung in lokale Zeitzonen erfolgt nur zur Darstellung in der View oder explizit innerhalb des `SlaCalculatorService` auf Basis des jeweiligen Service-Zeitzonen-Profils.
* **Entkopplung der Systemzeit (`ClockInterface`):** Services dürfen nicht direkt `new DateTimeImmutable('now')` oder `time()` aufrufen, sondern beziehen die aktuelle Zeit über ein injiziertes `ClockInterface` (analog PSR-20). Dadurch lassen sich SLA-Eskalationen, Feiertage und Wochenend-Pausen in Unit-Tests exakt simulieren.

---

## 7. Event-Dispatcher & Entkopplung von I/O-Operationen

Der `EventDispatcher` entkoppelt Kernprozesse (z. B. `TicketStatusChangedEvent`) von Folgeaktionen (Child-Ticket-Vererbung, Benachrichtigungen, Sub-Task-Erzeugung).

* **Keine blockierenden Netzwerk-Aufrufe in Event-Listenern:** Ein Event-Listener, der während eines HTTP-Requests läuft, darf **niemals** direkt SMTP-Verbindungen aufbauen oder externe Systeme synchron aufrufen.
* **Asynchrone DB-Queue:** Ausgehende E-Mails werden vom Listener lediglich als Datensatz in die Datenbank-Warteschlange (`mail_queue`) eingereiht und anschließend asynchron vom CLI-Worker versendet.

---

## 8. Sicherheit in Views & Dateianhängen (Security by Design)

* **Logikfreie Views:** View-Templates dürfen weder SQL-Abfragen absetzen noch Services oder Repositories aufrufen. Sie rendern ausschließlich die vom Controller übergebenen View-Daten.
* **Konsequentes Output-Escaping (XSS-Schutz):** Jede dynamische Ausgabe in HTML-Templates muss über einen zentralen Escaping-Helper (`e($value)` $\rightarrow$ `htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`) ausgegeben werden.
* **Sicheres Dateianhang-Handling:**
  * Hochgeladene Dateien werden anhand ihrer tatsächlichen Magic-Bytes (`finfo_file`) auf erlaubte MIME-Types geprüft.
  * Die Speicherung erfolgt **außerhalb des `public/`-Webroots** unter einem zufällig generierten UUID-Dateinamen. Der Original-Dateiname wird nur in der Datenbank gespeichert.
  * Der Abruf erfolgt ausschließlich über einen authentifizierten und autorisierten Controller-Endpunkt mit den sicheren Headern `Content-Disposition: attachment` und `X-Content-Type-Options: nosniff`.

---

## 9. CLI-Worker: Idempotenz & Überlappungsschutz

Die Hintergrundprozesse (SLA-Überwachung, IMAP-Ingest, SMTP-Queue, DSGVO-Pseudonymisierung) laufen als CLI-Skripte über Cronjobs:

* **Keine eigene Fachlogik im CLI-Skript:** CLI-Worker sind genau wie Controller reine Einstiegspunkte. Sie instanziieren und rufen dieselben Services (`SlaCalculatorService`, `GdprAnonymizerService`, `ImapIngestService`) auf wie die Web-Anwendung.
* **Locking gegen parallele Ausführung:** Jeder CLI-Worker muss beim Start einen exklusiven Lock (z. B. via `flock()` oder Advisory Database Lock) erwerben. Läuft bereits eine Instanz desselben Workers, beendet sich der neue Prozess sofort kontrolliert, um Race-Conditions (z. B. doppelten E-Mail-Import oder doppelten Versand) zu verhindern.
* **Idempotenz:** Worker-Läufe müssen so gestaltet sein, dass ein erneuter Lauf nach einem Abbruch keine inkonsistenten Daten oder Duplikate erzeugt.

---

## 10. GUI Design- & Gestaltungsregeln

Die Benutzeroberfläche folgt den in [`docs/gui_guidelines.md`](docs/gui_guidelines.md) definierten Gestaltungs- und Usability-Richtlinien:
* **Kein CSS- oder Icon-CDN:** Ausschließlich semantisches HTML5 und native CSS Custom Properties (`--bg-surface`, `--primary`, `--radius` etc.) zur Gewährleistung von Barrierefreiheit, Offline-Fähigkeit und vollständiger DSGVO-Konformität.
* **Reduktion auf das Wesentliche:** Kurze, klare Überschriften (1–3 Wörter), keine redundanten Erklärabsätze unter Titeln, Verzicht auf offensichtliche Formular-Hilfetexte.
* **Verbindliches Fachglossar:** Konsequente Verwendung von verständlichem Deutsch (z. B. Störung statt Incident, Anfrage statt Service Request, Frist statt SLA, Inventar statt CMDB).
* **Einheitliche Komponenten:** Feste Standard-Klassen für Karten (`.card`), Raster (`.grid-stats`, `.grid-two-col`), Tabellen (`.table-hover`) und Status-Badges (`.badge`).

