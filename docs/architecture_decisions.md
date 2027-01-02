# Architektur- & Projektregeln (ServiceAnker)

> **Version:** 1.8.0  
> **Zielgruppe:** Entwickler, Softwarearchitekten, Reviewer & KI-Coding-Agenten  
> **Gültigkeitsbereich:** Verbindliche Architektur-, Code-, Transaktions-, Multi-DBMS- und Sicherheitsregeln  
> **Verwandte Dokumente:** [Technische Gesamtdokumentation](TECHNICAL_DOCUMENTATION.md) · [GUI Design- & Gestaltungsrichtlinien](gui_guidelines.md) · [KI- & LLM-Leitplanken](ai_guidelines.md) · [Produkt-Roadmap](roadmap.md)

---

Dieses Dokument definiert die verbindlichen Architektur-, Code- und Sicherheitsregeln für **ServiceAnker**. Ziel ist es, die komplexe ITIL-v4-Domänenlogik (State-Machine, Netto-SLA-Berechnung, Revisionssicherheit, DSGVO-Pseudonymisierung) langfristig wartbar, testbar und strikt getrennt von Infrastruktur- und Darstellungslogik zu halten.

---

## 1. Strikte Typisierung & Verbot von „Magic Arrays“ (DTOs)

* **`strict_types`-Pflicht:** Jede PHP-Datei (einschließlich View-Templates) **muss** in der ersten Zeile `declare(strict_types=1);` deklarieren.
* **Kapselung von Superglobals:** Auf `$_GET`, `$_POST`, `$_FILES`, `$_SERVER` und `$_SESSION` darf ausschließlich in der HTTP-/Controller-Schicht (bzw. einem Request-Wrapper) zugegriffen werden. Im Service- oder Repository-Layer sind Superglobals strikt verboten.
* **Typisierte DTOs statt loser Arrays:** Daten werden zwischen Controller und Service-Layer nicht als unstrukturierte Arrays (`array $data`), sondern über typisierte, unveränderliche **Data Transfer Objects (`readonly class`)** übergeben (z. B. `CreateIncidentDto`, `CreateServiceRequestDto`, `ChangeTicketStatusDto`).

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
  * **Multi-DBMS-Portabilität & PDO-Kompatibilität:** SQL-Abfragen müssen über MySQL/MariaDB, PostgreSQL und Microsoft SQL Server (über `QueryNormalizer`) lauffähig bleiben. Dialekt-Lock-ins (`ON DUPLICATE KEY UPDATE`, `INSERT IGNORE`, `JSON_EXTRACT`, `DATE_ADD`/`DATE_SUB`, `TIMESTAMPDIFF`, `IF(c,a,b)`) sowie mehrfach verwendete benannte PDO-Parameter in derselben Query (inkompatibel mit nativen Prepared Statements) sind verboten. Schema-Migrationen werden synchron für `database/migrations/`, `pgsql/` und `sqlsrv/` (inkl. Vermeidung mehrerer Kaskadenpfade / Msg 1785 und Pflege von `DatabaseMigrationService::TRANSFER_ORDER`) bereitgestellt.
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

* **Globale Sicherheits-Header, Strikte CSP, Trusted Proxies & gehärtete Cookies:**
  Jeder HTTP-Response muss über die globale Middleware-Pipeline bzw. Webserver-Konfiguration (`Response::sendSecurityHeaders()`, `docker/apache-security.conf`, `public/.htaccess`, `public/web.config`) mit zentralen Schutzheadern (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()`, `Cross-Origin-Opener-Policy: same-origin`, `Cross-Origin-Resource-Policy: same-origin` sowie strikter `Content-Security-Policy` mit `script-src 'self'` ohne `'unsafe-inline'` und `frame-ancestors 'none'`) ausgeliefert werden. Session-Cookies (`Session::start()`) tragen ausnahmslos die Schutzattribute `HttpOnly`, `SameSite=Strict` und in Produktions- bzw. HTTPS-Umgebungen `Secure`; Proxy-Header wie `X-Forwarded-Proto` werden in `Request` und `Session` ausschließlich für in `TRUSTED_PROXIES` definierte Reverse Proxies ausgewertet. Fehlende Session-IDs werden niemals mit Standard-Benutzer-IDs (`1`) ersetzt, sondern strikt fail-closed mit `HTTP 403` / `401` abgewiesen.

---

## 5. Transaktionsgrenzen & Revisionssicherheit (Audit-Trail-Zwang)

Um die geforderte Revisionssicherheit (Append-Only Audit-Log) zu garantieren, gelten für Datenbank-Transaktionen und Historisierung folgende Regeln:

* **Transaktionshoheit im Service-Layer:** `beginTransaction()`, `commit()` und `rollBack()` dürfen **ausschließlich im Service-Layer** aufgerufen werden – niemals innerhalb einzelner Repository-Methoden oder im Controller.
* **Atomare Ausführung mit Audit-Log:** Jede relevante Änderung an einem Ticket, Asset oder Workflow (Statuswechsel, Prioritätsänderung, Zuweisung, SLA-Pause, Freigabe) muss **in derselben Datenbank-Transaktion** wie der zugehörige Eintrag im `AuditLogRepository` gespeichert werden. Schlägt das Schreiben des Audit-Logs fehl, muss die gesamte Transaktion per `rollBack()` verworfen werden.
* **Append-Only für `AuditLogRepository`:** Das `AuditLogRepository` darf ausschließlich `insert()`- und Lese-Methoden implementieren. `UPDATE`- oder `DELETE`-Operationen auf der Audit-Log-Tabelle sind architektonisch (und idealerweise auch über DB-Rechte) ausgeschlossen.
* **Geheimnisschutz im Audit-Trail (Schutz vor Credential-Leaks):** In `old_values` und `new_values` des `AuditLogRepository` dürfen **niemals** Passwörter, kryptografische Hashes, private Schlüssel oder Session-Tokens im Klartext protokolliert werden. Modifizierte Geheimnisse werden im Log maskiert (z. B. `[GEÄNDERT]`) oder rein über Metadaten/Fingerprints erfasst.
* **Schutz vor administrativem Lockout (Self-Lockout-Prevention):** Im Service-Layer (`UserService`, `RoleService`) muss softwareseitig strikt garantiert sein, dass der letzte aktive Systemadministrator (Mindestbestand `UserService::MIN_ACTIVE_ADMINS`, geprüft in derselben Transaktion) weder gelöscht, deaktiviert noch in seinen Administrationsrechten degradiert werden kann.
* **Unveränderlichkeit nach Freigabe (Post-Approval Immutability):** Sicherheits- und risikorelevante Fachfelder dürfen nach erfolgter Freigabe nicht still nachbearbeitet werden (z. B. Schreibschutz auf `risk_level`, `impact_analysis`, `implementation_plan`, `backout_plan`, `service_center_id`, `category` und `change_type` nach CAB-Genehmigung in `SCHEDULED`/`IMPLEMENTING`/`PIR_REVIEW` sowie Löschsperre für IRM-Snapshots, die von Kampagnen referenziert werden). Atomare Entscheidungs-Updates (`WHERE status = 'pending'`) werfen bei `rowCount() === 0` eine `ConflictException`.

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

## 8. Sicherheit in Views, Ein-/Ausgaben & Dateianhängen (Security by Design)

* **Logikfreie Views:** View-Templates dürfen weder SQL-Abfragen absetzen noch Services oder Repositories aufrufen. Sie rendern ausschließlich die vom Controller übergebenen View-Daten.
* **Konsequentes Output-Escaping & Link-Schutz (XSS-Schutz):** Jede dynamische Textausgabe in HTML-Templates muss über `e($value)` escaped und jede dynamische URL in `href="..."` ausschließlich über `safe_href($url)` (`View::safeHref()`) gerendert werden; JavaScript-Escaping maskiert auch `'`.
* **Strikte Trennung von HTML, CSS und JavaScript:**
  In PHP-View-Templates unter `views/` sind `<script>`-Tags, `<style>`-Tags, Inline-Event-Handler (`onclick=`, `onerror=`, `onload=`, `onchange=`, `onsubmit=`, `oninput=` etc.) sowie neue Inline-`style="..."`-Attribute strikt verboten (automatisiert geprüft durch Check 11 in `bin/verify_docs.php`). Dynamische Werte für JavaScript werden ausschließlich über mit `e($value)` bzw. `e((string) json_encode(...))` maskierte `data-*`-Attribute übergeben und durch ES6-Module unter `public/assets/js/modules/` verarbeitet.
* **Schutz vor Server-Side Request Forgery (SSRF) & Anti-Credential-Rebinding:**
  Alle Services mit ausgehenden HTTP-/Netzwerk-Verbindungen (Webhooks, OIDC-Discovery/JWKS, externe CMDB-Connectors, LDAP/LDAPS, Mail-Accounts, DB-Migrationstests, LLM-Clients) müssen Zieladressen bzw. Hosts zwingend über [`App\Core\UrlSafetyValidator`](../app/Core/UrlSafetyValidator.php) (`assertSafeOutgoingUrl()` / `assertSafeHost()`) validieren, dessen gehärtete cURL-Optionen (`CURLOPT_FOLLOWLOCATION = false`, Schema-Sperre auf `HTTP`/`HTTPS`, `CURLOPT_RESOLVE` IP-Pinning gegen DNS-Rebinding) nutzen und `CURLOPT_SSL_VERIFYPEER = true` sowie `CURLOPT_SSL_VERIFYHOST = 2` strikt erzwingen. Cloud-Metadaten-/Link-Local-/Tunnel-Ziele (`169.254.0.0/16`, `fd00:ec2::254`, `fe80::/10`, `::ffff:127.0.0.1`, NAT64 `64:ff9b::/96`, 6to4, Teredo, `fec0::/10`, `metadata.google.internal`), eingebettete URL-Credentials, Trailing-Dot-Hostnamen sowie oktale/hexadezimale/dezimale IPv4-Kodierungen werden konsequent geprüft bzw. blockiert; private On-Premise-Netze lassen sich ausschließlich explizit über `ALLOW_PRIVATE_NETWORK_URLS` oder gezielt per `PRIVATE_NETWORK_ALLOWLIST` freischalten (`allowPrivate` gilt nur für lokales Ollama). Werden Ziel-Host, URL, Port oder TLS-Einstellungen einer Integration geändert, dürfen gespeicherte verschlüsselte Secrets niemals stillschweigend weiterverwendet werden (**Anti-Credential-Rebinding**).
* **Schutz vor CSV Formula Injection (CWE-1236) & LIKE-Wildcard-Escaping:**
  Beim Generieren sämtlicher CSV- oder Excel-Exporte muss [`App\Core\CsvSafetyHelper`](../app/Core/CsvSafetyHelper.php) angewendet werden, der Zellinhalte beginnend mit `['=', '+', '-', '@', "\t", "\r", "\n"]` (auch nach führenden NUL-Bytes oder Unicode-Leerzeichen) durch ein führendes Apostroph (`'`) neutralisiert; sämtliche `fgetcsv()`/`fputcsv()`-Aufrufe setzen explizit `escape: ''`. SQL-`LIKE`-Suchfilter nutzen Multi-DBMS-portables `ESCAPE '!'` und maskieren `!`, `%` und `_`.
* **Sicheres Dateianhang-Handling, Ingest- & Parser-Grenzen (Anti-DoS):**
  * Hochgeladene Dateien werden anhand ihrer tatsächlichen Magic-Bytes (`finfo_file`) sowie einer strikten Endungs-Sperrliste (kein `.php`, `.svg`, `.html`, `.js` etc.) und Größenobergrenzen **vor** dem Einlesen in den Speicher geprüft.
  * Die Speicherung erfolgt **außerhalb des `public/`-Webroots** unter einem zufällig generierten UUID-Dateinamen mit Dateimodus `0640`. Der Original-Dateiname wird nur in der Datenbank gespeichert.
  * Der Abruf erfolgt nach `realpath()`-Containment-Prüfung ausschließlich über einen authentifizierten und autorisierten Controller-Endpunkt mit den sicheren Headern `Content-Disposition: attachment`, `Content-Security-Policy: sandbox` und `X-Content-Type-Options: nosniff`.
  * Alle Ingest-, Import- und API-Endpunkte erzwingen harte Ressourcen- und Missbrauchsgrenzen: `Request::MAX_JSON_BODY_BYTES` (5 MB), Streaming-ZIP-Extraktion (`getStreamIndex`), kumulatives PDF-Stream-Budget (10 MB / 100 Streams), `JsonParser`-Größen-/Tiefen-/Zeilenlimits, Same-Origin-Bindung für Feed-Discovery/Pagination (Auth-Header werden bei Origin-Wechsel entfernt) sowie `App\Core\RateLimiter` auf sämtlichen öffentlichen und API-Key-Endpunkten.
* **Datenherkunft bei Verzeichnis- & Drittsystem-Syncs (Provenienz-Schutz):**
  Externe Synchronisationen (LDAP, SCIM, External CMDB) dokumentieren die Herkunft von Zuordnungen explizit (z. B. `service_center_users.source` mit `manual` | `ldap` | `scim`, Migration `098`), dürfen ausschließlich eigene verwaltete Einträge prunen und niemals manuelle Mitgliedschaften oder vertrauliche Service-Center (`is_confidential = 1`) automatisch überschreiben bzw. zuweisen.

---

## 9. CLI-Worker: Idempotenz & Überlappungsschutz

Die Hintergrundprozesse (SLA-Überwachung, IMAP-Ingest, SMTP-Queue, DSGVO-Pseudonymisierung) laufen als CLI-Skripte über Cronjobs:

* **Strikter CLI-SAPI-Schutz (`App\Core\CliGuard`):** Sämtliche Skripte unter `cli/` und `bin/` erzwingen zu Beginn `CliGuard::assertCli()` (bzw. binden `cli/bootstrap_cli.php` ein). Native CLI-SAPIs (`cli`, `phpdbg`) sind erlaubt; reine Web-SAPIs (`apache2handler`, `fpm-fcgi`, `litespeed`, `cli-server`) werden stets blockiert, während `cgi`/`cgi-fcgi` (typisch für `php` auf Shared-Webhosting per SSH/Cron) ausschließlich ohne gesetzte HTTP-/CGI-Request-Variablen (`REMOTE_ADDR`, `REQUEST_METHOD`, `HTTP_HOST`, `SERVER_PROTOCOL`, `REQUEST_URI`, `GATEWAY_INTERFACE`, `SERVER_SOFTWARE`) zugelassen ist.
* **Keine eigene Fachlogik im CLI-Skript:** CLI-Worker sind genau wie Controller reine Einstiegspunkte. Sie instanziieren und rufen dieselben Services (`SlaCalculatorService`, `GdprAnonymizerService`, `ImapIngestService`) auf wie die Web-Anwendung.
* **Locking gegen parallele Ausführung:** Jeder CLI-Worker muss beim Start einen exklusiven Lock (z. B. via `flock()` oder Advisory Database Lock) erwerben. Läuft bereits eine Instanz desselben Workers, beendet sich der neue Prozess sofort kontrolliert, um Race-Conditions (z. B. doppelten E-Mail-Import oder doppelten Versand) zu verhindern.
* **Idempotenz:** Worker-Läufe müssen so gestaltet sein, dass ein erneuter Lauf nach einem Abbruch keine inkonsistenten Daten oder Duplikate erzeugt.

---

## 10. GUI Design- & Gestaltungsregeln

Die Benutzeroberfläche folgt den in [`docs/gui_guidelines.md`](gui_guidelines.md) definierten Gestaltungs- und Usability-Richtlinien:
* **Kein CSS- oder Icon-CDN:** Ausschließlich semantisches HTML5 und native CSS Custom Properties (`--bg-surface`, `--primary`, `--radius` etc.) zur Gewährleistung von Barrierefreiheit, Offline-Fähigkeit und vollständiger DSGVO-Konformität.
* **Reduktion auf das Wesentliche:** Kurze, klare Überschriften (1–3 Wörter), keine redundanten Erklärabsätze unter Titeln, Verzicht auf offensichtliche Formular-Hilfetexte.
* **Verbindliches Fachglossar:** Konsequente Verwendung von verständlichem Deutsch (z. B. Störung statt Incident, Anfrage statt Service Request, Frist statt SLA, Inventar statt CMDB).
* **Einheitliche Komponenten:** Feste Standard-Klassen für Karten (`.card`), Raster (`.grid-stats`, `.grid-two-col`), Tabellen (`.table-hover`) und Status-Badges (`.badge`).

---

## 11. Kryptografie, Secrets-Management & Transportverschlüsselung

Der vertrauliche Umgang mit Drittsystem-Zugangsdaten, kryptografischen Schlüsseln und die Sicherstellung einer lückenlosen Transportverschlüsselung sind verbindliche Kernbestandteile der ServiceAnker-Architektur:

* **Verschlüsselung sensibler Secrets (AES-256-GCM) & zweckgebundene Schlüsselableitung:**
  Alle sensiblen Zugangsdaten (SMTP- und IMAP-Passwörter, LDAP-Bind-Passwörter, Microsoft 365 OAuth-Client-Secrets, Webhook-Secrets, LLM-API-Keys, CMDB-Webhook-Secrets `webhook_secret_encrypted` sowie private SSL/TLS-Schlüssel) dürfen **niemals im Klartext** in der Datenbank gespeichert werden. Sie müssen vor dem Persistieren über [`App\Core\Crypto::encrypt()`](../app/Core/Crypto.php#L17) mit AES-256-GCM verschlüsselt werden; zweckgebundene Hashes/HMACs (z. B. TOTP-Recovery-Hashes, Webhook-Signaturen) nutzen abgeleitete Schlüssel via `Crypto::derivePurposeKey()`.
* **Verpflichtender kryptografischer `APP_KEY` & Verbot schwacher Produktions-Defaults:**
  Der für `Crypto::encrypt()` und `decrypt()` genutzte `APP_KEY` muss mindestens 32 Bytes (256 Bit Entropie) aufweisen. Ein statischer Default-Schlüssel ist außerhalb expliziter Dev-/Test-Umgebungen (`local`, `dev`, `development`, `testing`) strikt verboten – `Crypto` bricht bei fehlendem Schlüssel (inkl. leerem `APP_ENV` oder `staging`) fail-closed mit einer `RuntimeException` ab. Ebenso verweigern [`Database::createConnection()`](../app/Core/Database.php), Seeder und der Container-Entrypoint in Produktion bekannte Entwicklungs-Defaults (`secret_password`, `root_secret`) und leere DB-Passwörter; `DatabaseSeeder` vergibt ohne `ADMIN_INITIAL_PASSWORD` ein zufälliges Einmalpasswort mit `must_change_password = 1`.
* **Kryptografisches Token-Hashing & Verifikation von ID-Tokens / Webhooks:**
  Sicherheitsrelevante Einmal-Tokens (Passwort-Reset-Tokens, CSAT-Feedback-Links, CMDB-API-Keys, Inbound-Webhook-Monitoring-Tokens) werden niemals im Klartext in der Datenbank gespeichert; persistiert wird ausnahmslos der SHA-256-Hash (`hash('sha256', $token)`). OIDC ID-Tokens werden in `OidcAuthService` kryptografisch gegen das JWKS verifiziert (`RS256`/`ES256`, `iss`/`aud`/`exp`/`nbf`/`nonce`), eingehende CMDB-Webhooks in `ExternalCmdbApiController` per HMAC-SHA256 bzw. Bearer-Secret über `hash_equals()`.
* **Transportverschlüsselung & HTTPS-Erzwingung (HSTS):**
  * Das Einbinden von SSL/TLS-Zertifikaten (PEM) erfordert zwingend einen kryptografischen Schlüsselabgleich (`openssl_x509_check_private_key()`) vor dem Speichern, um versehentliche Fehlkonfigurationen auszuschließen.
  * Private Schlüsseldateien im Dateisystem (`storage/ssl/privkey.pem`) müssen mit den restriktiven Dateirechten `0600` geschützt werden.
  * Bei aktiver HTTPS-Erzwingung leitet [`HttpsEnforcementMiddleware`](../app/Middleware/HttpsEnforcementMiddleware.php) alle unverschlüsselten HTTP-Anfragen per HTTP 301 Permanent Redirect auf HTTPS um und sendet den HSTS-Header (`Strict-Transport-Security: max-age=...; includeSubDomains`).
  * Die HTTPS-Erzwingung darf nur aktivierbar sein, wenn ein gültiges, nicht-abgelaufenes Zertifikat hinterlegt ist. Beim Entfernen des Zertifikats wird die Erzwingung automatisch deaktiviert, um Denial-of-Service / Lockout zu verhindern.

---

## 12. Documentation-as-Code & Synchronisationspflicht bei Code-Änderungen

Die technische Dokumentation ist in ServiceAnker gleichberechtigter Bestandteil des Quellcodes (**Documentation-as-Code**):

* **Verpflichtende Synchronisation:** Bei jeder Modifikation, Hinzufügung oder Löschung von Klassen (Controller, Services, Models, Repositories), Migrationen (`database/migrations/`), CLI-Skripten (`cli/`, `bin/`), Konfigurationsoptionen (`.env.example`) oder Berechtigungen **muss** im selben Commit die zentrale Dokumentation in [`docs/TECHNICAL_DOCUMENTATION.md`](TECHNICAL_DOCUMENTATION.md), bei administrativen Funktionen das Administrator-Handbuch in [`docs/ADMIN_MANUAL.md`](ADMIN_MANUAL.md), bei Endanwender-/Bearbeiterfunktionen das Benutzer-Handbuch in [`docs/USER_MANUAL.md`](USER_MANUAL.md) und den Rollen-Handbüchern (`docs/user_manual/`) sowie bei RBAC-Berechtigungen [`docs/PERMISSIONS.md`](PERMISSIONS.md) nachgeführt werden.
* **Automatisierte Integritätsprüfung (16 Prüfungen):** Das Projekt stellt mit [`bin/verify_docs.php`](../bin/verify_docs.php) und dem Unit-Test [`tests/Unit/DocumentationIntegrityTest.php`](../tests/Unit/DocumentationIntegrityTest.php) automatisierte Validierungs-Tools für alle 16 Dokumentations-, RBAC-, GUI-, Security-, i18n-, Versions-, MkDocs-Anker- und Import-/Export-Schema-Drift-Checks (`App\Core\ImportExportSchemaSyncValidator`) bereit. Commits oder PRs mit undokumentierten Komponenten, unabgedeckten Fachbereichs-Spalten/Enums im Import/Export oder Verstößen gegen [`docs/gui_guidelines.md`](gui_guidelines.md) bzw. [`.agents/rules/security_guidelines.md`](../.agents/rules/security_guidelines.md) schlagen automatisch fehl.
* **Prä-Commit- & CI-Enforcement:** Über Git-Hooks (`.githooks/pre-commit`, installiert via `bin/install-hooks.sh`) und CI-Workflows (`.github/workflows/documentation-check.yml`) wird die Einhaltung dieser Regel technisch garantiert.

---

## 13. Modulare Architektur & Deaktivierbarkeit von Funktionsbereichen (Module Toggles)

Um ServiceAnker in Organisationen schrittweise einführen zu können (z. B. Start als reines IRM-System ohne Ticketing, oder Start als reines Incident-Ticketing ohne CMDB), unterliegt die Systemarchitektur dem Prinzip der **konditionalen Modularität**:

* **Entkopplung & Domänen-Zuordnung (`SystemModule`-Enum):**
  Jede funktionale Erweiterung wird einem der 16 Module aus [`App\Enums\SystemModule`](../app/Enums/SystemModule.php) zugeordnet (`TICKETING`, `CHANGE_MANAGEMENT`, `CMDB`, `IRM`, `KNOWLEDGE_BASE`, `REPORTING_CSAT`, `STATUS_PAGE`, `AI_ASSISTANT`, `PROBLEM_MANAGEMENT`, `MAJOR_INCIDENTS`, `CANNED_RESPONSES_MACROS`, `CONTRACT_AND_LICENSE_MANAGEMENT`, `APP_PROCUREMENT`, `SCIM`, `SELF_SERVICE_ORDERS`, `VULNERABILITY_MANAGEMENT`).
  Ausgenommen hiervon ist der unverzichtbare System-Kern (Authentifizierung, Benutzer/Rollen, Service-Center, Audit-Log, Systemeinstellungen).
* **Verbot harter Quermodul-Kopplungen (Defensive Cross-Linking):**
  Kein Modul darf die dauerhafte Aktivität eines anderen Moduls voraussetzen. Wenn ein Modul Bezüge zu einem Nachbarmodul herstellt (z. B. Auswahl eines CIs in einem Ticket, Generierung eines Tickets aus einem IRM-Antrag oder Verknüpfung von Wissensartikeln), müssen UI-Elemente, Verarbeitungszweige und API-Calls konditional geschützt sein (`ModuleManagementService::isEnabled(...)`).
* **Zentraler Routing-Schutz (`ModuleEnabledMiddleware`):**
  Routen eines Moduls werden durch eine Middleware (`ModuleEnabledMiddleware`) gesichert. Der Aufruf eines inaktiven Moduls liefert eine informative HTTP 403-Seite („Modul derzeit nicht aktiviert“), anstatt mit Fehlern abzubrechen.
* **Hintergrund- & Worker-Respekt:**
  CLI-Worker und periodische Ingest-Prozesse (z. B. E-Mail-Abruf via `ImapIngestService`) prüfen vor der Ausführung, ob das zugehörige Modul aktiv ist, und pausieren die Verarbeitung bei inaktivem Modul kontrolliert unter Ausgabe eines Loghinweises.
* **Governance durch technisches Vier-Augen-Prinzip (Dual Control):**
  Das Aktivieren und Deaktivieren von Modulen im laufenden Betrieb greift tief in Geschäftsprozesse ein. Statusänderungen über das Admin-Cockpit erfordern daher zwingend ein technisches Vier-Augen-Prinzip: Ein Administrator stellt den Antrag mit Begründung, ein zweiter Administrator genehmigt die Änderung.
* **Vorrang der Serverkonfiguration (`.env`-Override):**
  In Server- oder Multi-Tenant-Umgebungen gesetzte Umgebungsvariablen (z. B. `MODULE_TICKETING_ENABLED=false`) besitzen strikten Vorrang vor Datenbank-Einstellungen und sperren die entsprechenden Steuerelemente in der Web-GUI gegen Manipulation.

---

## 14. KI- & LLM-Integration: Leitplanken, Datenschutz & Human-in-the-Loop

Für alle bestehenden und zukünftigen KI- und Large-Language-Model-(LLM)-Funktionalitäten in ServiceAnker gelten die verbindlichen Governance- und Architekturvorgaben aus [`docs/ai_guidelines.md`](ai_guidelines.md):

* **Human-in-the-Loop-Doktrin (Human Primacy):** KI agiert im System ausschließlich als beratender Assistent. Es ist strikt verboten, dass KI-Modelle ohne menschliche Freigabe E-Mails an Melder versenden oder Tickets schließen, eskalieren oder genehmigen. Sämtliche generierten Texte werden als editierbare Entwürfe (*Drafts*) vorgelegt.
* **On-Premise-First & DSGVO-Konformität:** Primärer Provider ist die lokale Ausführung via Ollama (z. B. `llama3.2`, `mistral`). Bei optionaler Anbindung externer Cloud-APIs müssen personenbezogene Daten (PII) vor der Übertragung zwingend pseudonymisiert oder maskiert werden. Externe Schnittstellen erfordern vertragliche No-Training-Garantien.
* **Resilienz & Graceful Degradation (Zero-Dependency):** Das Gesamtsystem muss bei deaktiviertem, überlastetem oder ausgefallenem LLM ohne Funktionsverlust oder Fehlermeldungen auf Standardverfahren (heuristische Suche, manuelle Formulare) zurückfallen. Synchrone Aufrufe unterliegen einem strikten Timeout von maximal 2–3 Sekunden.
* **Schutz vor Prompt Injection & Untrusted Input:** Ticket-Texte und Melder-E-Mails gelten als unvertrauenswürdig und müssen im Prompt-Assembly strikt durch Delimiter von Steuerbefehlen getrennt sein. KI-Ausgaben dürfen niemals ungeprüft in Shells, Dateisysteme oder dynamische SQL-Statements geleitet werden.
* **Kennzeichnung & Revisionssicherheit:** KI-generierte Inhalte müssen in der WebGUI optisch eindeutig deklariert sein (*„KI-Entwurf“*). Werden Vorschläge vom Bearbeiter übernommen, wird dies im Revisions-Log (`audit_logs`) festgehalten.
* **Granulare Steuerbarkeit & Bereichs-Governance:** Jede KI-Funktion muss global einzeln schaltbar sein. Service-Center (z. B. HR bei sensiblen Personaldaten) können KI-Funktionen für ihren Bereich mandantenspezifisch deaktivieren.

---

## 15. Kommentar-Konvention („Why-Only & Architecture-Referenced Commenting“)

Da ServiceAnker durch `declare(strict_types=1)`, typisierte `readonly class` DTOs, PHP 8.2+ Backed Enums und [`docs/`](TECHNICAL_DOCUMENTATION.md) bereits stark selbstdokumentierend ist, gelten für Code-Kommentare folgende Regeln gegen „Kommentar-Rauschen“ (Comment Rot):

* **Verbot von „What“-Rauschen:** Selbsterklärende Methoden, einfache Getter/Delegationen oder bereits durch PHP-Typen ausgedrückte Parameter (`@param int $id`) werden nicht redundant im Text wiederholt. PHPDoc-Typannotationen (`@param list<...>`, `@return array{...}`) werden dort eingesetzt, wo native PHP-Typen (Generics/Array-Shapes) nicht ausreichen.
* **Verbindlicher Klassen-Docblock im Service-Layer (`app/Services/`):** Jede Service-Klasse besitzt einen kompakten Klassen-Docblock, der die fachliche Domänenverantwortung, zugehörige Feature-/Architektur-Referenzen (z. B. `F-0XX`, `Architekturregel 5`, `ai_guidelines.md`) sowie zentrale Invarianten (Transaktionshoheit, Append-Only Audit-Log, Mandantentrennung) benennt.
* **Visuelle Sektions-Trenner in großen Klassen:** Klassen ab ca. 400–500 Zeilen werden durch einheitliche Sektions-Banner (`// =========================================================================`) in fachliche Funktionsblöcke gegliedert, um die Navigation für Entwickler und KI-Agenten zu beschleunigen.
* **Gezielte „Why-Only“-Kommentare an kritischen Stellen:** Kommentiert wird dort, wo das *Warum* nicht aus der Signatur hervorgeht:
  1. **Transaktions- & Reihenfolge-Invarianten:** Warum Operationen in einer bestimmten Reihenfolge erfolgen müssen (z. B. Vergabe temporärer Ticketnummern vor dem `INSERT`, Versand von Domain-Events erst *nach* erfolgreichem `commit()`).
  2. **Security- & Mandantengrenzen:** Warum Zugriffe blockiert oder gefiltert werden (z. B. Self-Lockout-Prevention des letzten Systemadministrators, Vertraulichkeitssperren für Service-Center, PII-Sanitization und XML-Delimiter-Isolation bei LLM-Prompts, SSRF-/Path-Traversal-/CSV-Injection-Schutz).
  3. **Nicht-triviale Algorithmen & Domänen-Edge-Cases:** Fachliche Berechnungslogik wie Netto-SLA-Kalkulation über Zeitzonen, Feiertage und pausierende Wartungsfenster, DAG-Zykluserkennung in Genehmigungsworkflows oder Optimistic Locking & Agent Collision Detection.

