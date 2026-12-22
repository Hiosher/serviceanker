# [F-098] Dateisystem-Härtungsprüfung (Read-Only-Schutz) & Vollständige Storage-Diagnose

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Infrastructure and Platform Management, Monitoring and Event Management, Continual Improvement
* **Verwandte Features:** F-020 (Bare-Metal-Setup), F-030 (Produktions-Härtung), F-059 (Windows/IIS-Support), F-073 (Demo-Modus), F-096 (Log-Rotation & Überlaufschutz)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Unter `/admin/settings?tab=system` prüfte die Karte **„Dateisystem & Speicherplatz“** bislang ausschließlich, ob sieben ausgewählte Verzeichnisse unter `storage/` für den Webserver beschreibbar sind. Zwei zentrale Diagnose- und Sicherheitslücken blieben dadurch unentdeckt:

1. **Unvollständige Abdeckung produktiver `storage/`-Unterverzeichnisse:** Weitere produktiv genutzte Laufzeitverzeichnisse (`storage/cache/rate_limits`, `storage/imports`, `storage/install`, `storage/procurement_attachments`, `storage/uploads`) fehlten in der Übersicht und teilweise in der Docker-Image-Vorbereitung.
2. **Fehlende Sichtbarkeit des Read-Only-Code- & Konfigurationsschutzes:** Gemäß dem Härtungsmodell von ServiceAnker (`docs/hardening.md`) darf der Webserver-Prozess (`www-data` bzw. `IIS AppPool\...`) im Produktivbetrieb ausschließlich unter `storage/` schreiben – sämtliche Code-, Template-, CLI-, Migrations-, Sprachpaket- und Konfigurationspfade (`.`, `public/`, `public/index.php`, `public/.htaccess`, `public/web.config`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env`) müssen schreibgeschützt bzw. im Container gar nicht erst vorhanden sein. Fehlkonfigurationen (z. B. ein unachtsames `chown -R www-data:www-data .`, zu weite Dateirechte oder produktiver Betrieb mit Host-Bind-Mount statt `docker-compose.prod.yml` mit `read_only: true`) waren bisher in der System-Diagnose nicht erkennbar.

### User Stories
* **Als Systemadministrator** möchte ich in `/admin/settings?tab=system` alle produktiven `storage/`-Unterverzeichnisse übersichtlich geprüft sehen (ohne Fehlalarme für on-demand erzeugte Verzeichnisse bei beschreibbarem `storage/`), damit fehlende Schreibrechte sofort lokalisiert werden.
* **Als IT-Sicherheitsbeauftragter oder Revisor** möchte ich auf einen Blick verifizieren können, dass der Webserver-Prozess auf Anwendungs-Code, CLI-Skripte, Datenbank-Migrationen, Sprachpakete und `.env` lediglich lesend (oder gar nicht) zugreifen kann, damit Persistenz- und Privilege-Escalation-Risiken (Webshell-Injection, Manipulation von Cron-/Migrations-Skripten) unmittelbar auffallen.
* **Als Betriebsteam** möchte ich bei erkannten Schreibrechten auf geschützten Code- oder Konfigurationspfaden im Produktivbetrieb konkrete, umgebungsspezifische Härtungsbefehle (Docker `docker-compose.prod.yml`, Linux Bare-Metal `chown`/`chmod`, Windows IIS `icacls`) erhalten, während lokale Entwicklungsumgebungen (`local`, `dev`, `development`, `testing`) nur einen neutralen Hinweis statt eines Fehlalarms anzeigen.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Web-Routen oder neuen RBAC-Berechtigungen eingeführt. Die erweiterte Dateisystem-Diagnose nutzt unverändert die bestehende Berechtigung `system.settings` auf `/admin/settings?tab=system`.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollständige Einsicht in Storage-Schreibrechte, Read-Only-Härtungsprüfung & Handlungsschritte (`/admin/settings?tab=system`) | – *(nutzt `system.settings`)* |
| **Teamlead** | – | – |
| **Agent** | – | – |
| **Approver** | – | – |
| **Requester** | – | – |
| **Revisor** | Unverändert schreibgeschützte Audit-/Systemeinsicht gemäß bestehender RBAC-Matrix | – |

---

## 3. Datenbank-Design & Migrationen

**Keine Datenbank-Migration erforderlich.**  
Sämtliche Prüfungen erfolgen ausschließlich lesend zur Laufzeit über Dateisystem-Metadaten (`is_dir()`, `is_file()`, `is_readable()`, `is_writable()`, `disk_free_space()`, `disk_total_space()`) ohne Datenbank- oder Schreibabhängigkeit.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`):

* **Backed Enums (`App\Enums\*`):** –
* **Models (`App\Models\*`):** –
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):** – *(Erweiterung der bestehenden strukturierten Diagnose-Rückgabe in `SystemHealthService::getStorageInfo()`, abwärtskompatibel zu bestehenden Schlüsseln wie `status`, `paths`, `unwritable_paths`.)*
* **Repositories (`App\Repositories\*`):** –

---

## 5. Service-Layer, Transaktionen & Infrastruktur-Synchronisation

* **Erweiterte Services (`App\Services\*`):**
  * `App\Services\SystemHealthService`:
    * **Vollständige `storage/`-Diagnose (12 Pfade):** Prüft die 7 Kernverzeichnisse (`storage`, `storage/appearance`, `storage/attachments`, `storage/exports`, `storage/locks`, `storage/logs`, `storage/ssl`) sowie die 5 weiteren produktiven Unterverzeichnisse (`storage/cache/rate_limits`, `storage/imports`, `storage/install`, `storage/procurement_attachments`, `storage/uploads`).
    * **On-Demand-Erkennung ohne GET-Seiteneffekte:** Existiert ein optionales/on-demand Unterverzeichnis noch nicht, prüft der Service das nächstgelegene vorhandene Elternverzeichnis unter `storage/`. Ist dieses beschreibbar, wird der Pfad als `state = 'on_demand'` (`writable = true`, kein Fehlalarm) ausgewiesen; fehlt dem Elternverzeichnis das Schreibrecht, greift regulär `state = 'unwritable'` (`danger`).
    * **Code- & Konfigurationsschutz (Read-Only-Härtung):** Prüft 12 geschützte Anwendungs- und Konfigurationspfade: `.` (Anwendungs-Stammverzeichnis), `public/`, `public/index.php`, `public/.htaccess` (sofern vorhanden), `public/web.config` (sofern vorhanden), `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/` sowie `.env` (optional; wenn im gehärteten Container nicht vorhanden → `state = 'absent_protected'`; wenn vorhanden und weder les- noch schreibbar → `state = 'restricted_protected'`; wenn nur lesbar → `state = 'readonly'`).
    * **Umgebungs- & Demo-Modus-Awareness:**
      * Nutzt die projektweite Fail-Closed-Positivliste für Entwicklungs-/Testumgebungen (`local`, `dev`, `development`, `testing`). Nur außerhalb dieser Modi eskalieren beschreibbare Code-/Konfigurationspfade `hardening_status` (und damit `storage.status` / `overall_status`) auf `warning` und erzeugen einen konkreten Handlungsschritt in `buildActionItems()` (mit Docker-`docker-compose.prod.yml`-, Linux-`chown`/`chmod`- und Windows-IIS-`icacls`-Befehlen sowie `.env`-Hinweis). Im Dev-Modus werden beschreibbare Pfade neutral als `state = 'writable_dev'` ausgewiesen.
      * Bei aktivem öffentlichen Demo-Modus (`DemoMode::isEnabled()`) wird die Detailprüfung der Host-Code-Berechtigungen bewusst ausgeblendet (`hardening_hidden_in_demo = true`), um auf Shared-Hosting-Demo-Instanzen keine Host-Dateirechte an anonyme Demo-Besucher offenzulegen.
      * Liefert ein Flag `is_windows` (`PHP_OS_FAMILY === 'Windows'`), damit die UI unter Windows/IIS auf die eingeschränkte NTFS-ACL-Aussagekraft von PHP `is_writable()` hinweist.
  * `App\Services\BareMetalSetupService`: Ergänzt `$directoriesToCheck` um `storage/cache/rate_limits`, `storage/locks`, `storage/procurement_attachments`, `storage/ssl` und `storage/uploads`, sodass Bare-Metal-/IIS-Installationen synchron zum Docker-Setup alle benötigten Laufzeitverzeichnisse anlegen und prüfen.
* **Infrastruktur (`Dockerfile`):**
  * Ergänzt `storage/imports` im Entrypoint (`mkdir -p`) sowie `storage/cache/rate_limits`, `storage/imports` und `storage/procurement_attachments` im Image-Build (`RUN mkdir -p`), sodass alle 12 `storage/`-Verzeichnisse bereits im Image konsistent vorhanden sind.
* **Audit-Trail:** Rein lesende Diagnose-Abfrage – keine Zustandsänderungen, kein Audit-Write erforderlich.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller:** `App\Controllers\Admin\SystemSettingsController::index()` (unverändert `GET /admin/settings?tab=system`, geschützt durch `can:system.settings`).
* **View (`views/admin/settings/index.php`):**
  * Gliedert die Karte **„Dateisystem & Speicherplatz“** klar in zwei visuell und semantisch getrennte Unterbereiche:
    1. **Laufzeit- & Speicherverzeichnisse (Soll: Beschreibbar):** Tabelle aller 12 `storage/`-Pfade mit `badge-success` (*Beschreibbar*), `badge-neutral` (*Wird bei Bedarf erstellt*) bzw. `badge-danger` (*Schreibgeschützt / Fehlt*).
    2. **Code- & Konfigurationsschutz (Soll: Nur lesend):** Eigener Unterbereich mit Zusammenfassungs-Badge und Tabelle der geschützten Anwendungs- und Konfigurationspfade (`badge-success` für *Nur lesend (geschützt)*, *Gesperrt (geschützt)* und *Nicht vorhanden (geschützt)*; `badge-warning` für *Beschreibbar (Risiko)* in Produktion; `badge-neutral` für *Beschreibbar (Entwicklung)* im Dev-Modus). Zeigt im Demo-Modus einen kompakten Ausblendungs-Hinweis sowie bei `.env` bzw. Windows/IIS kontextuelle Hinweise.
  * Strikte Einhaltung von `docs/gui_guidelines.md`: keine Inline-Skripte/-Styles, keine `#hex`-Farben, keine Bootstrap-Klassen, ausschließlich `svg_icon()` und CSS-Tokens in `public/assets/css/components.css`.
  * Vollständige DE/EN-Lokalisierung in `lang/de/admin_settings.php` und `lang/en/admin_settings.php`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Zugriff ausschließlich über die bestehende `can:system.settings`-geschützte Admin-Route; keine neuen ungeschützten Endpunkte.
- [x] **Keine Offenlegung absoluter Serverpfade:** Die UI rendert ausschließlich relative Projektnamen (`app/`, `public/index.php`, `.env`), niemals absolute Host-/Container-Dateisystempfade.
- [x] **Demo-Modus-Härtung:** Im öffentlichen Demo-Modus (`APP_DEMO_MODE=true`) wird die Host-Code-Schreibschutzprüfung serverseitig maskiert (`hardening_hidden_in_demo = true`), um kein Infrastruktur-Fingerprinting auf Shared-Hosting-Umgebungen zu ermöglichen.
- [x] **Fail-Closed-Umgebungserkennung:** Identische explizite Dev-/Test-Positivliste (`local`, `dev`, `development`, `testing`) wie in `Crypto`, `Database` und `Dockerfile`; unbekannte oder leere `APP_ENV`-Werte werden konservativ als Produktivumgebung bewertet.
- [x] **Keine Schreib-Seiteneffekte bei GET:** Die Read-Only- und On-Demand-Storage-Prüfungen führen keine mutierenden Dateisystemoperationen aus.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) und kompakte Why-Kommentare in allen geänderten PHP-Dateien.
- [x] Alle 12 `storage/`-Pfade werden in `SystemHealthService::getStorageInfo()` geprüft; fehlende On-Demand-Unterverzeichnisse erzeugen bei beschreibbarem Elternverzeichnis keinen `danger`-Fehlalarm, bei schreibgeschütztem Elternverzeichnis jedoch `danger` + Handlungsschritt.
- [x] Geschützte Code- und Konfigurationspfade werden vollständig geprüft (`.`, `public/`, `public/index.php`, `public/.htaccess`, `public/web.config`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env`), inkl. Unterscheidung `readonly`, `restricted_protected`, `absent_protected`, `writable_risk` (Produktion → `warning` + `action_items`) und `writable_dev` (Dev → neutral, kein `warning`).
- [x] Bei aktivem `APP_DEMO_MODE=true` wird die Hardening-Prüfung maskiert (`hardening_hidden_in_demo === true`, keine `writable_protected_paths`, kein Hardening-Action-Item).
- [x] 100 % DE/EN-i18n-Parität in `lang/{de,en}/admin_settings.php` sowie 0 Verstöße gegen `docs/gui_guidelines.md`.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
