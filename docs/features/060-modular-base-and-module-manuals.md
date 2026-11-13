# [F-060] Detaillierte Handbücher für Anwendungs-Basis und pro Modul (Benutzer & Administration)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Knowledge Management, Service Desk, Architecture Management, Continual Improvement
* **Verwandte Features:** F-019 (Modulare Architektur), F-037 (Einheitliches, rollenbasiertes Dokumentations-Center)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Neben der Gesamtreferenz (`docs/USER_MANUAL.md`, `docs/ADMIN_MANUAL.md`) und den vier rollenbasierten Kompakt-Leitfäden (`docs/user_manual/01..04`) benötigen Anwender, Fachbearbeiter, Prüfer, Revisoren und Administratoren tiefgehende, eigenständige Handbücher für die **Anwendungs-Basis** (`00_base`) sowie **für jedes einzelne der 15 Systemmodule** (`App\Enums\SystemModule`). Durch eine konsequente Zweiteilung in je ein **Benutzer-Handbuch** (`docs/modules/user/00..15`) und ein **Administrator-Handbuch** (`docs/modules/admin/00..15`) pro Einheit (insgesamt 32 Handbücher) erhalten alle Zielgruppen eine fokussierte, modulgenaue Dokumentation, die im Dokumentations-Center (`/documentation`) dynamisch nach Modulstatus und Benutzerrolle bereitgestellt wird.

### User Stories
* **Als Endanwender (Requester)** möchte ich im Dokumentations-Center (`/documentation/user`) gezielt das Handbuch für die Anwendungs-Basis sowie die für mich relevanten, aktivierten Module (z. B. Ticketing, IRM, Wissensdatenbank, Anwendungsbeschaffung) öffnen können, damit ich nicht durch deaktivierte oder rein interne Fachmodule abgelenkt werde.
* **Als Bearbeiter, Teamleiter, Freigabeberechtigter oder Asset Manager** möchte ich für jedes aktive Systemmodul ein dediziertes, tiefgehendes Benutzer-Handbuch nach einheitlichem 5-Kapitel-Raster einsehen können, damit ich komplexe Workflows, Statusübergänge und Modul-Schnittstellen im Detail nachschlagen kann.
* **Als Administrator oder Revisor** möchte ich für die Anwendungs-Basis und jedes der 15 Systemmodule sowohl das Benutzer-Handbuch als auch das korrespondierende Admin-Handbuch (inkl. 1-Klick-Umschalter im Dokumentations-Viewer und direkter Verlinkung in den Modul-Einstellungen `/admin/settings?tab=modules`) aufrufen können, um Konfiguration, RBAC-Berechtigungen, CLI-Worker und Troubleshooting an einer Stelle griffbereit zu haben.

---

## 2. Rollen & Berechtigungen (RBAC)

Welche Systemrollen (`App\Enums\UserRole`) und feingranularen Berechtigungen (`permissions.slug`) sind betroffen?

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf alle 16 Benutzer-Modulhandbücher (`docs/modules/user/*`) und alle 16 Admin-Modulhandbücher (`docs/modules/admin/*`), unabhängig vom Aktivierungsstatus der Module | – (`system.settings`) |
| **Revisor** | Lesezugriff auf alle 16 Benutzer-Modulhandbücher und alle 16 Admin-Modulhandbücher zur lückenlosen Revisionsprüfung | – |
| **Teamlead / Agent / Approver / Asset Manager** | Zugriff auf das Benutzer-Handbuch der Anwendungs-Basis (`00_base.md`) sowie auf die Benutzer-Handbücher aller aktuell aktivierten Systemmodule (`docs/modules/user/01..15`) | – |
| **Requester** | Zugriff auf das Benutzer-Handbuch der Anwendungs-Basis (`00_base.md`) sowie auf die aktivierten endanwenderrelevanten Modul-Handbücher (`01_ticketing`, `04_irm`, `05_knowledge_base`, `06_reporting_csat`, `07_status_page`, `13_app_procurement`, `15_self_service_orders`) | – |

---

## 3. Datenbank-Design & Migrationen

*Keine neuen Datenbank-Tabellen erforderlich. Die Modul-Handbücher folgen dem Documentation-as-Code-Prinzip im Dateisystem unter `docs/modules/user/` und `docs/modules/admin/` und nutzen zur Laufzeit die bestehende Modulverwaltung (`is_module_enabled()` / `SystemModule`).*

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\SystemModule`):**
  * 1:1-Zuordnung der 15 Systemmodule (`ticketing`, `change_management`, `cmdb`, `irm`, `knowledge_base`, `reporting_csat`, `status_page`, `ai_assistant`, `problem_management`, `major_incidents`, `canned_responses_macros`, `contract_and_license_management`, `app_procurement`, `scim`, `self_service_orders`) plus Einheit `00_base` (Anwendungs-Basis) auf die 32 Handbuch-Dateien:
    1. `00_base.md` – Anwendungs-Basis & Kernfunktionen
    2. `01_ticketing.md` – Incident- & Request-Management (`ticketing`)
    3. `02_change_management.md` – Enterprise Change Management (`change_management`)
    4. `03_cmdb.md` – CMDB, Inventarverwaltung & SACM (`cmdb`)
    5. `04_irm.md` – Identity & Rights Management (`irm`)
    6. `05_knowledge_base.md` – Wissensdatenbank (`knowledge_base`)
    7. `06_reporting_csat.md` – Berichte, Kennzahlen & CSAT (`reporting_csat`)
    8. `07_status_page.md` – Systemstatus & Dienstüberwachung (`status_page`)
    9. `08_ai_assistant.md` – Künstliche Intelligenz & LLM-Assistenz (`ai_assistant`)
    10. `09_problem_management.md` – Problem Management & Ursachenanalyse (`problem_management`)
    11. `10_major_incidents.md` – Major Incident Management & Live-War-Room (`major_incidents`)
    12. `11_canned_responses_macros.md` – Textbausteine & Aktions-Makros (`canned_responses_macros`)
    13. `12_contract_and_license_management.md` – IT-Vertragsmanagement & Lizenz-Compliance (`contract_and_license_management`)
    14. `13_app_procurement.md` – Anwendungsbeschaffung & Software-Onboarding (`app_procurement`)
    15. `14_scim.md` – SCIM 2.0 Identity Provisioning (`scim`)
    16. `15_self_service_orders.md` – Self-Service-Aufträge & Anträge (`self_service_orders`)

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Standardisiertes 5-Kapitel-Raster:**
  * **Benutzer-Handbücher (`docs/modules/user/00..15`):**
    1. Modul-Steckbrief & Routen (Zweck, ITIL-Einordnung, beteiligte Rollen, URL-Pfade & zuständige Controller)
    2. Konzepte, Datenmodell & Status-Lebenszyklus (Status-Enums, Übergangsregeln, Nummerierungsschemata, Fachbegriffe)
    3. Schritt-für-Schritt-Workflows je Rolle (Praxisnahe Anleitungen für Requester, Agent, Teamlead, Approver, Asset Manager, Revisor)
    4. Modul-Integrationen, SLAs & Benachrichtigungen (Zusammenspiel mit Nachbarmodulen, Netto-SLAs, E-Mail-Events)
    5. Best Practices & Häufige Fragen (Troubleshooting / FAQ)
  * **Admin-Handbücher (`docs/modules/admin/00..15`):**
    1. Architektur, Modul-Schalter & Abhängigkeiten (`SystemModule`-Toggle, `.env`-Override, Admin-Controller, Services, Datenbank-Tabellen)
    2. Admin-GUI & Modul-Konfiguration (Konfigurationsschritte unter `/admin/*`, Vorlagen, Blueprints, Schwellenwerte)
    3. RBAC-Berechtigungsmatrix (Alle modulspezifischen Permission-Slugs inkl. Vier-Augen-Prinzip und Rollen-Zuordnung)
    4. CLI-Worker, Cronjobs & Automatisierung (Hintergrundprozesse `cli/*.php`, Queues, empfohlene Intervalle)
    5. Betrieb, Audit-Logging & Troubleshooting (Protokollierte Audit-Ereignisse, Diagnose und Fehlerbehebung)

---

## 6. Controller, Views & API-Endpunkte

* **`App\Controllers\DocumentationController`:**
  * Erweiterung des Dokumentenkatalogs um die Kategorien `module_user_manuals` (*Modul-Handbücher (Anwender)*) und `module_admin_manuals` (*Modul-Handbücher (Administration)*).
  * Dynamische Modul-Filterung via `is_module_enabled()` für Nicht-Admin-/Nicht-Revisor-Rollen in `/documentation/user`.
  * Ermittlung des korrespondierenden Partner-Handbuchs (`counterpartDoc`: User ↔ Admin desselben Moduls) zur Anzeige eines 1-Klick-Umschalters für Admins und Revisoren.
* **Views (`views/admin/settings/documentation.php` & `views/admin/settings/index.php`):**
  * `views/admin/settings/documentation.php`: Darstellung der neuen Katalog-Kategorien in der linken Seitenleiste sowie 1-Klick-Umschalter („Admin-Handbuch“ ↔ „Benutzer-Handbuch“) im Kopf des Dokumentations-Viewers.
  * `views/admin/settings/index.php`: Direkte Handbuch-Buttons (*Benutzer-Handbuch* & *Admin-Handbuch*) auf jeder Modul-Kachel im Tab *Module & Funktionen* (`/admin/settings?tab=modules`).
* **Automatisierte Verifikation (`bin/verify_docs.php` & `tests/Unit/DocumentationIntegrityTest.php`):**
  * Prüfung auf Existenz und Mindestumfang aller 32 Modul-Handbücher (`docs/modules/user/00..15` und `docs/modules/admin/00..15`).
  * Prüfung auf 1:1-Abdeckung aller `SystemModule`-Enum-Werte.
  * Prüfung, dass sämtliche Fach-/IRM-Controller in `docs/modules/user/*.md` und sämtliche Admin-/IRM-Controller in `docs/modules/admin/*.md` dokumentiert sind.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Klassen.
- [x] Alle 16 Benutzer-Modulhandbücher (`docs/modules/user/00..15`) und 16 Admin-Modulhandbücher (`docs/modules/admin/00..15`) nach dem 5-Kapitel-Raster ausgearbeitet.
- [x] Übersichtstabellen und Querverweise in `docs/USER_MANUAL.md`, `docs/ADMIN_MANUAL.md` und `docs/TECHNICAL_DOCUMENTATION.md` synchronisiert.
- [x] GUI-Richtlinien (`docs/gui_guidelines.md`) in `views/admin/settings/documentation.php` und `views/admin/settings/index.php` strikt eingehalten.
- [x] `php bin/verify_docs.php` und `php bin/test.php` laufen fehlerfrei durch.
