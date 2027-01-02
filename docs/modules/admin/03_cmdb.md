# Modul-Handbuch (Administration): 03. CMDB, Inventarverwaltung & SACM

> **Version:** 1.7.0  
> **Zielgruppe:** Systemadministratoren (`admin`), Asset- & Configuration-Manager (`asset_manager`), Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::CMDB` (`cmdb`) – Schalter: `module.cmdb.enabled` · `.env`: `MODULE_CMDB_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: CMDB & SACM](../user/03_cmdb.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **CMDB, Inventarverwaltung & SACM (`cmdb`)** bildet die technische Konfigurationsdatenbank von ServiceAnker. Administrativ umfasst es die Verwaltung **dynamischer CI-Typ-Vorlagen**, die **Discovery-Ingest-API** (für Scanner wie Lansweeper, Intune, Ansible), das **Service Configuration Management (SACM)** mit Baselines, Drift-Detection und Compliance-Policies sowie den **bidirektionalen externen CMDB-Connector (i-doit JSON-RPC)**.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **CMDB-Typ-Vorlagen, Nummernkreise & Attribut-Schemata** | `/admin/cmdb/templates` | `CmdbTemplateController` | `CmdbService`, `CmdbNumberingService` (`cmdb_type_templates`, `cmdb_number_sequences`) |
| **Discovery-API-Keys (Scanner-Ingest)** | `/admin/cmdb-api-keys` | `CmdbApiKeyController`, `CmdbDiscoveryApiController` | `CmdbDiscoveryService` (`cmdb_api_keys`) |
| **Externe CMDB-Connectoren (i-doit Sync)** | `/admin/external-cmdb` | `ExternalCmdbController`, `ExternalCmdbApiController` | `ExternalCmdbSyncService`, `IdoitConnectorService` (`external_cmdb_connectors`, `cmdb_sync_queue`) |
| **SACM: Baselines, Drifts & Health-Regeln** | `/cmdb/baselines`, `/cmdb/drifts`, `/cmdb/health` | `SacmController`, `CiTopologyApiController` | `SacmService` (`cmdb_baselines`, `cmdb_drifts`, `sacm_policies`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Dynamische CI-Typ-Vorlagen, eigene Gerätetypen & Nummernkreise konfigurieren (`/admin/cmdb/templates`)
Unter `/admin/cmdb/templates` verwaltest du die 6 Standard-Gerätetypen (*Server*, *Workstation*, *Netzwerk*, *Software*, *Cloud-Service*, *Datenbank*) und legst über *„+ Neuer Gerätetyp“* (`/admin/cmdb/templates/create`) beliebige **benutzerdefinierte Gerätetypen** (z. B. *Drucker*, *Smartphone*, *Monitor*, *USV*) mit eigenem Anzeigenamen, technischem Schlüssel, Symbol, **automatischen Nummernkreisen** und Zusatzattributen an:
1. **Eigene Gerätetypen & Löschschutz:** Jeder neue benutzerdefinierte Gerätetyp erhält einen eindeutigen technischen Schlüssel (nach Anlage unveränderlich) sowie ein frei wählbares Symbol und steht sofort im gesamten Inventar, auf QR-Etiketten, bei Discovery-API-Keys, beim CSV/JSON-Import, in der Beschaffung und in der Topologie bereit. Unbenutzte eigene Gerätetypen können revisionssicher gelöscht werden; Standard-Typen sowie Typen mit zugeordneten CIs sind geschützt.
2. **Nummernkreise für CI-Nummer & Inventarnummer:** Hinterlege Muster mit Datums-Platzhaltern (`{JJ}`/`{YY}`, `{JJJJ}`/`{YYYY}`, `{MM}`, `{TT}`/`{DD}`) und einer `#`-Laufnummer (z. B. `CI-SRV-{JJ}####`, max. 32 Zeichen für CI-Nummer bzw. 60 für Inventarnummer). Eine Live-Vorschau prüft Syntax, Feldlänge und Reset-Kompatibilität (*Nie*, *Jährlich*, *Monatlich*).
3. **Persistente Zähler, Startwert & gemeinsamer Inventar-Zählerkreis:** Der Zählerstand wird atomar in `cmdb_number_sequences` geführt (automatischer Kollisions-Skip bei manuell vorbelegten Nummern, Startwert jederzeit revisionssicher anpassbar). Für die Inventarnummer kannst du pro Typ zwischen *Typ-eigenem Zähler* und einem *Gemeinsamen Inventar-Zählerkreis* wählen, bei dem Reset-Modus und Zählerstand zentral geteilt werden.
4. **Sperre & Anlagewege:** Bestimme pro Feld, ob manuelle Überschreibungen bei Neuanlage zulässig sind, und steuere optional, ob Inventarnummern auch auf automatischen Anlagewegen (Discovery-API, CSV-Import, Anwendungsbeschaffung, Schwachstellen-Scanner) vergeben werden.
5. **Zusatzattribute:** Definiere die JSON-gestützten Attributfelder (z. B. `cpu_cores`, `ram_gb`, `os`, `firmware_version`, `toner_model`) inklusive Datentyp, Pflichtfeld-Status und Auswahloptionen. Diese Felder stehen sofort in den CMDB-Formularen, im SACM-Baseline-Snapshot und beim CSV/JSON-Import zur Verfügung.

### 2.2 Automatisierte Discovery-Scanner anbinden (`/admin/cmdb-api-keys`)
1. Erstelle unter `/admin/cmdb-api-keys` einen dedizierten API-Schlüssel für deinen Netzwerk- oder Endpoint-Scanner (z. B. *Microsoft Intune*, *Lansweeper*, *OCS Inventory*).
2. Das Klartext-Token wird nur einmalig bei der Erstellung angezeigt und in der Datenbank ausschließlich als **SHA-256-Hash** gespeichert.
3. Der Scanner sendet Inventardaten per `POST /api/v1/cmdb/ingest` mit `Authorization: Bearer <TOKEN>` bzw. `X-API-Key: <TOKEN>`. Dieselben API-Schlüssel (inkl. `allowed_ci_types`-Beschränkung) werden auch für die automatisierte Linux-SBOM-Anbindung genutzt (`POST /api/v1/cmdb/cis/{id}/sbom` für feste CI-IDs sowie `POST /api/v1/cmdb/sbom/ingest` als flottenfähiger Endpunkt für Cron/Ansible mit deterministischer Host-Auflösung und optionaler `gzip`-Komprimierung).
4. **SACM-Drift-Prüfung beim Ingest:** Besitzt ein aktualisiertes CI eine aktive SACM-Baseline und weichen gemeldete Attribute (inkl. optional aus einer Linux-SBOM synchronisierter OS-/Kernel-Daten) außerhalb eines genehmigten Change-Wartungsfensters vom Soll-Zustand ab, protokolliert der `SacmService` automatisch einen Configuration Drift (`/cmdb/drifts`).

### 2.3 Bidirektionaler externer CMDB-Connector – i-doit (`/admin/external-cmdb`)
1. **Connector einrichten:** Hinterlege die JSON-RPC-API-URL deiner i-doit-Instanz, den API-Key (AES-256-GCM verschlüsselt), optionale Mandanten-Zugangsdaten sowie das Objekt-Typ-Mapping.
2. **Inbound-Delta-Sync:** Synchronisiert externe Objekte als lokalen Shadow-Cache (`external_id`, `external_source = 'idoit'`), damit Tickets, Changes und Beschaffungen verzögerungsfrei verknüpft werden können.
3. **Outbound-Write-Back:** Werden in ServiceAnker durch genehmigte Changes oder Go-Live-Transitionen Attribute oder Lebenszyklus-Status geändert, reiht ServiceAnker einen Write-Back-Job in `cmdb_sync_queue` ein und überträgt die Änderung revisionssicher zurück an i-doit.

### 2.4 Konfigurierbare Configuration Health & Policies (`/cmdb/health`)
1. **Regel-Baukasten & Standardregeln:** Das Health-Cockpit umfasst 10 Prüfregel-Typen (*Fehlender Verantwortlicher*, *Inaktiver Verantwortlicher / Vakante Stelle*, *Keine CI-Beziehungen*, *Fehlender Wartungsvertrag*, *Veralteter Lebenszyklus*, *Fehlendes Pflichtfeld / Custom-Attribut*, *Fehlende freigegebene Baseline*, *Offener Configuration Drift*, *Ungeklärter Zugriffskontroll-Status* und *Exponiertes / hochkritisches CI ohne Absicherung*). Vorinstallierte Standardregeln sind gegen versehentliches Löschen geschützt, können aber jederzeit bearbeitet und aktiviert/deaktiviert werden (6 erweiterte Standardregeln starten initial deaktiviert).
2. **Mehrfach-Gerätetyp- & Status-Filter:** Pro Regel lassen sich beliebig viele Standard- und benutzerdefinierte Gerätetypen sowie ein optionaler aktiver CI-Status (*Produktiv*, *Eingeschränkt*, *Wartung*) einschränken; ausgemusterte CIs sind stets ausgeschlossen. Wird ein benutzerdefinierter Gerätetyp gelöscht, werden betroffene Regeln automatisch bereinigt (und deaktiviert, falls es der einzige Filtertyp war).
3. **Sofortige Auswertung:** Regel-Anlagen, Bearbeitungen, Aktivierungen sowie Einzeländerungen an CIs, Beziehungen, Verträgen, Baselines und Drifts werden unmittelbar ausgewertet; beim Deaktivieren einer Regel schließen sich ihre offenen Verstöße sofort.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `cmdb.view` | CMDB-Inventar, SACM-Topologie, Baselines und Health-Dashboard (lesend) einsehen | `agent`, `teamlead`, `approver`, `asset_manager`, `revisor`, `admin` |
| `cmdb.manage` | CIs anlegen, bearbeiten, Beziehungen pflegen, Typ-Vorlagen & Discovery-Keys verwalten | `asset_manager`, `agent`, `teamlead`, `admin` |
| `cmdb.policy_manage` | CMDB-Prüfregeln unter `/cmdb/health` anlegen, bearbeiten, deaktivieren, löschen und Audits ausführen | `teamlead`, `asset_manager`, `admin` |
| `cmdb.baseline_manage` | SACM-Baselines einfrieren, freigeben und vergleichen | `teamlead`, `approver`, `asset_manager`, `admin` |
| `cmdb.drift_manage` | Erkannte Configuration Drifts auflösen, übernehmen oder zurücksetzen | `asset_manager`, `admin` |
| `cmdb.external.manage` | Externe CMDB-Connectoren (i-doit) konfigurieren | `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_sacm_policy_audit.php` | Täglich | Prüft den gesamten CMDB-Bestand gegen aktive SACM-Compliance-Regeln (z. B. fehlende Owner, veraltete OS-Stände) und aktualisiert den Health-Score (`/cmdb/health`). |
| `cli/cron_external_cmdb_sync.php` | Alle 15–60 Minuten | Führt den inkrementellen Inbound-Delta-Sync aus externen CMDB-Systemen (i-doit) durch. |
| `cli/worker_cmdb_sync_queue.php` | Alle 2 Minuten | Verarbeitet ausstehende Outbound-Write-Back-Aufträge aus `cmdb_sync_queue` mit Retry-Logik und Konflikterkennung. |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Troubleshooting – Konflikt beim Outbound-Write-Back nach i-doit (`conflict`):**  
  Wurde ein Attribut im externen System zwischenzeitlich manuell geändert, während ein Write-Back aus ServiceAnker anstand, markiert `ExternalCmdbSyncService` den Queue-Eintrag als Konflikt. Unter `/admin/external-cmdb` kannst du den Diff einsehen und entscheiden, ob der ServiceAnker-Wert erzwungen oder verworfen wird.
* **Troubleshooting – Discovery-API liefert `HTTP 401 Unauthorized`:**  
  Prüfe unter `/admin/cmdb-api-keys`, ob der verwendete API-Schlüssel aktiv (`is_active = 1`) und noch nicht abgelaufen (`expires_at`) ist.
