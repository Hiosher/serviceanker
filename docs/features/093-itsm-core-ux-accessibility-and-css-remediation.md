# [F-093] ITSM-Kern-UX, Bidirektionale Ticket↔CMDB-Sicht, KB-Suche/CRUD, Change-/Problem-Ergonomie & WCAG-2.1-AA-Barrierefreiheit (Phase 2)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Change Enablement, Problem Management, Service Configuration Management (CMDB), Knowledge Management, Continual Improvement
* **Verwandte Features:** F-008, F-012, F-018, F-023, F-024, F-031, F-038, F-040, F-041, F-046, F-071, F-076, F-078, F-092

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aufbauend auf Phase 0 und Phase 1 (`F-092`) adressiert Phase 2 die verbleibenden Kern-UX-, Prozess- und Barrierefreiheitsdefizite aus dem rollenbasierten Usability-Audit:
1. **Ticket- & Melder-Ergonomie:** In `/tickets` war der Tab *„Aktion erforderlich“* für Melder semantisch invertiert (`last_activity_is_requester = 1` statt `pending_customer`), verknüpfte CMDB-Assets (`$linkedAssets`) wurden in `tickets/show.php` und verknüpfte Tickets (`$recentTickets`) in `cmdb/show.php` trotz geladenem Datenbestand nicht gerendert, kritische Sidebar-Karten blieben eingeklappt, Öffentliche Antwort vs. Interne Notiz hatten keine klare visuelle/CTA-Trennung, und Service-Desk-Agents konnten keine Tickets *„Im Namen von“* anrufenden Benutzern erfassen.
2. **Wissensdatenbank, Change, Problem & Beschaffung:** Die KB-Suche ignorierte interne Runbooks für Bearbeiter, Kategorie-Filter, 2-Zeichen-Suchbegriffe (`AD`, `IP`, `2FA`) sowie `keywords`/`solution` und bot keine Bearbeiten-/Löschen-Oberfläche; Changes fehlten ein CAB-Fokus-Banner, Termin-/CI-Konfliktanzeige auf der Detailseite, Entwurfsbearbeitung (`/changes/{id}/edit`), E-Mail-Body-Einsicht sowie Kalender-Filtererhalt & Heute-Markierung; Problems konnten nach Erstellung nicht in den Stammdaten bearbeitet werden und enthielten unbestätigte, vorab angehakte öffentliche Massenaktionen; Beschaffungsrückfragen lagen ohne Sprunglink tief im Dossier.
3. **Barrierefreiheit (WCAG 2.1 AA) & CSS-Integrität:** Badges/Alerts nutzten zu helle Kontrastfarben statt `--*-text-strong`, klappbare `<summary>`-Elemente setzten `outline: none` ohne `:focus-visible`, Modals/Quick-Links fehlten Focus-Traps/Escape-Handler und i18n-Schlüssel, CSAT-Sterne funktionierten ohne JS nicht, Benachrichtigungs-Einstellungen zeigten Meldern 29 Events inkl. technischer Slugs ohne CSS-Switches, und mehrere im Markup genutzte CSS-Klassen (`.grid-cards`, `.switch-toggle`, `.flex-1`, `.flex-end`, `.deflection-*`) fehlten im Stylesheet.

### User Stories
* **Als Melder (`requester`)** möchte ich in `/tickets` unter *„Aktion erforderlich“* echte Support-Rückfragen (`pending_customer`) sehen, auf gelösten Tickets direkt *„Lösung bestätigen & schließen“* klicken, barrierefreie CSAT-Sterne und nur relevante Benachrichtigungs-Schalter erhalten sowie in Beschaffungen per 1-Klick zur offenen Rückfrage springen.
* **Als Bearbeiter (`agent`)** möchte ich verknüpfte CMDB-Assets direkt im Ticket sehen/verknüpfen, offene Tickets am CMDB-Asset einsehen, kritische SLA-/Subtask-Karten automatisch offen haben, Öffentliche Antworten klar von Internen Notizen unterscheiden, Tickets *„Im Namen von“* erfassen und interne KB-Runbooks auch nach 2-Zeichen-Begriffen durchsuchen sowie bearbeiten können.
* **Als Change-/Problem-Manager & CAB-Genehmiger** möchte ich einen CAB-Fokus-Banner inkl. Konflikthinweis, editierbare Change-Entwürfe, Kalender-Filtererhalt, editierbare Problem-Stammdaten und abgesicherte Massen-Broadcasts nutzen.
* **Als Tastatur- & Screenreader-Nutzer** erwarte ich WCAG-2.1-AA-Kontraste, sichtbare `:focus-visible`-Ringe, Focus-Traps in Modals, `role="alert"` für Fehlermeldungen und echte Radio-Steuerelemente bei der CSAT-Bewertung.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Erweiterung | Schutz / Guard |
| :--- | :--- | :--- |
| **Requester** | Korrigierte Ticket-Tab-Semantik, klare Lösungsbestätigung, gefilterte Benachrichtigungen, barrierefreie CSAT-Sterne, Beschaffungs-Rückfrage-Sprunglink | Kein Zugriff auf fremde Tickets oder Staff-Felder |
| **Agent / Teamlead** | „Im Namen von“-Ticketerfassung, Inline-CI-Verknüpfung am Ticket, interne KB-Suche & KB-Bearbeiten/-Löschen (`kb.manage`), Problem-Stammdaten & sichere Broadcasts | `ticket.work`, `kb.manage`, `problem.edit`, `problem.close`, `!is_revisor()` |
| **Approver / CAB** | CAB-Fokus-Banner & Konfliktanzeige auf `/changes/{id}` | Strikte Zuweisungspflicht (`F-079`), `!is_revisor()` |
| **Revisor** | Read-Only-Einsicht in verknüpfte Assets/Tickets, E-Mail-Bodies und Konflikthinweise ohne Schreib-UI | Durchgängig `Session::isReadOnlyRevisor()` / `is_revisor()` |

---

## 3. Datenbank-Design & Migrationen

Keine Schema-Änderungen oder neue SQL-Migrationen erforderlich; sämtliche Verbesserungen nutzen das bestehende Multi-DBMS-Schema (MySQL/MariaDB, PostgreSQL, MS SQL Server).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **`App\DTOs\TicketFilterDto`:** Erweiterung um optionales `bool $isRequesterPerspective = false` zur klaren Trennung von Melder- vs. Bearbeiter-Aktivitätsfiltern.
* **`App\DTOs\UpdateKbArticleDto`:** Neues `readonly class`-DTO für die revisionssichere Bearbeitung von Wissensdatenbank-Artikeln.
* **`App\DTOs\UpdateChangeRequestDto`:** Wiederverwendung des bestehenden DTOs über neue Web-Routen `GET/POST /changes/{id}/edit` für Entwurfs- und Änderungsbearbeitung (inkl. Direkt-Einreichen von Entwürfen).
* **`App\DTOs\SaveNotificationPreferencesDto`:** Erweiterung um optionales `array $userPermissions = []`, damit rollenfremde ausgeblendete Benachrichtigungs-Events beim Speichern ihre gespeicherte DB-Präferenz behalten.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`App\Services\KnowledgeBaseService`:** Erweiterte, Multi-DBMS-portable Suche (`searchArticles()`, `findDeflectionSuggestions()`, `ESCAPE '!'`, 2-Zeichen-Suchbegriffe, Kategorie-Filter, `keywords`/`solution`, interne Runbooks bei Staff/Berechtigung) sowie transaktionssichere `updateArticle()` und `deleteArticle()` mit atomarem Audit-Log.
* **`App\Services\CmdbService`:** Behebung eines fehlerhaften `$dto->status`-Zugriffs in `linkTicketToAsset()` (DIN-66399-Guard strikt in `updateCiStatusWithRecorrelation()` belassen); Ticket↔CMDB-Verknüpfung/-Trennung über `TicketController::linkAsset()`/`unlinkAsset()` mit Vertraulichkeits- & Modul-Prüfung.
* **`App\Services\ChangeManagementService`:** Wiederverwendung von `updateChange()` und `detectConflicts()` für `/changes/{id}/edit` und `/changes/{id}` sowie Behebung einer undefinierten `$inTx`-Variable in `assignChange()`.
* **`App\Services\NotificationPreferenceService`:** Rollen- und berechtigungsbasierte Filterung (`isEventRelevantForUser()`) mit Erhalt gespeicherter DB-Präferenzen für ausgeblendete Events.
* **`App\Services\UserUiPreferenceService`:** Kontextabhängige Standard-Ausblendung der `requester`-Spalte für Melder (`is_requester_view`).

---

## 6. Controller, Views & Frontend (CSS / Vanilla ES6 JS)

* **Controller & Routen (`app/Config/routes.php`):**
  * `TicketController`: `POST /tickets/{id}/assets/link`, `POST /tickets/{id}/assets/{ciId}/unlink`, Staff-„Im Namen von“-Auswahl & CI-Auswahl in `createIncident()`/`storeIncident()`/`createRequest()`/`storeRequest()`, Melder-Perspektive in `index()`.
  * `KnowledgeBaseController`: `GET/POST /kb/{id}/edit`, `POST /kb/{id}/delete`, verbesserte `index()`-Suche.
  * `ChangeController`: `GET/POST /changes/{id}/edit` (Entwürfe), Konfliktprüfung & CAB-Fokus in `show()`, Filter-Parameter in `calendar()`.
  * `ProfileNotificationController`: Rollen-/Modul-gefilterte Event-Liste für `views/profile/notifications.php`.
* **Views:** `views/tickets/{index,show,create_incident,create_request}.php`, `views/cmdb/show.php`, `views/kb/{index,show,edit}.php`, `views/changes/{show,edit,calendar}.php`, `views/problems/show.php`, `views/procurement/show.php`, `views/partials/flash_messages.php`, `views/feedback/show.php`, `views/profile/notifications.php`.
* **CSS & ES6-JS:** `public/assets/css/{main,components}.css`, `public/assets/js/modules/{modal,forms,topbar,tickets,deflection,portal_profile}.js`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & Mandanten-Isolation:** „Im Namen von“ ist serverseitig streng auf Staff (`ticket.work`, `!isReadOnlyRevisor()`) begrenzt; Ticket-CI-Linking prüft Ticket-Center-Berechtigung und `module:cmdb`; KB-Bearbeiten/-Löschen erzwingt `can:kb.manage` + `!isReadOnlyRevisor()`; Change-Entwurfsbearbeitung erzwingt `ChangePhase::DRAFT` + Ersteller-/Bearbeiter-Berechtigung + Center-Isolation.
- [x] **Multi-DBMS-Portabilität:** KB-Suche verwendet portables `LIKE ... ESCAPE '!'` und eindeutige benannte PDO-Parameter (kompatibel mit `ATTR_EMULATE_PREPARES=false`, MySQL, PostgreSQL, MS SQL Server).
- [x] **GUI-, CSP- & XSS-Sicherheit:** Keine Inline-Skripte/-Styles/`on*=`, keine `#hex`-Farben außerhalb `:root`, keine Bootstrap-Klassen, 100 % DE/EN-i18n-Parität.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen/geänderten PHP-Dateien.
- [x] Neue Regressionstest-Suite `tests/Unit/ItsmCoreUxAndAccessibilityTest.php` deckt alle Phase-2-Änderungen ab.
- [x] `php bin/verify_docs.php` (`[ERFOLG] Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
