# Modul-Handbuch (Administration): 09. Problem Management & Ursachenanalyse (RCA)

> **Systemmodul:** `SystemModule::PROBLEM_MANAGEMENT` (`problem_management`)  
> **Modul-Schalter:** `module.problem_management.enabled` · `.env`: `MODULE_PROBLEM_MANAGEMENT_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Problem Manager (`teamlead`), Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/09_problem_management.md`](../user/09_problem_management.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Problem Management & Ursachenanalyse (`problem_management`)** implementiert den ITIL-v4-Prozess zur Untersuchung wiederkehrender und schwerwiegender Störungen (`PRB#`, `F-031`). Es verbindet das Incident Management (`tickets`), die Konfigurationsdatenbank (`cmdb_cis`), die Known Error Database (`kb_articles`) und das Change Management (`changes`).

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Modul-Aktivierung & Governance** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` |
| **Problem-Steuerung, RCA, KEDB & Auto-Close** | `/problems`, `/problems/{id}/*` | `ProblemController`, `ProblemApiController` | `ProblemService` (`problems`, `problem_incidents`, `problem_cis`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Modul-Steuerung & Zusammenspiel mit Nachbarmodulen
* **Aktivierung (`/admin/settings?tab=modules`):** Das Modul `problem_management` kann im Vier-Augen-Prinzip oder über `.env` (`MODULE_PROBLEM_MANAGEMENT_ENABLED=true`) aktiviert werden.
* **Schnittstellen-Abhängigkeiten:**
  * Ist `knowledge_base` aktiv, schaltet die Problem-Detailansicht die **1-Klick-KEDB-Publikation** (`/problems/{id}/publish-kedb`) frei.
  * Ist `change_management` aktiv, steht aus jedem Known Error heraus die **1-Klick-RFC-Erstellung** (`/problems/{id}/create-change`) zur Verfügung.
  * Ist `cmdb` aktiv, können betroffene Infrastruktur-Assets direkt mit dem Problem verknüpft und in der SACM-Topologie ausgewertet werden.

### 2.2 Transaktionale Sicherheitsmechanismen bei Massenoperationen
Der `ProblemService` führt zwei reichweitenstarke Massenoperationen aus, die administrativ besonders abgesichert sind:
1. **Workaround-Broadcasting (`broadcastWorkaround`):** Schreibt den im Problem hinterlegten Workaround in einer einzigen Datenbanktransaktion als Kommentar (wahlweise *intern* oder *öffentlich*) in alle offenen verknüpften Incidents und reiht ggf. die E-Mail-Benachrichtigungen in `mail_queue` ein.
2. **Kaskadierendes Incident-Auto-Closing (`resolveProblem`):** Wird ein Problem auf `resolved` gesetzt und die Option *„Verknüpfte Incidents automatisch lösen“* gewählt, iteriert der Service über alle gekoppelten, noch nicht gelösten Incidents, übernimmt die dauerhafte Lösung als `resolution_summary`, stoppt deren Netto-SLA-Uhren und schreibt für jedes betroffene Ticket einen eigenen `audit_logs`-Eintrag.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `problems.view` | Problem-Übersicht, 5-Why-RCA, verknüpfte Incidents und Workarounds einsehen | `agent`, `teamlead`, `asset_manager`, `revisor`, `admin` |
| `problems.create` / `problems.manage` | Probleme (`PRB#`) anlegen, 5-Why-Ursachenanalyse pflegen, Incidents/CIs verknüpfen, Workarounds broadcasten, KEDB publizieren und Probleme lösen | `agent`, `teamlead`, `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

* **`cli/cron_mail_queue.php`:** Versendet die durch Workaround-Broadcasts oder das automatische Mitschließen verknüpfter Incidents erzeugten Melder-Benachrichtigungen asynchron.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Audit-Trail:** Folgende Ereignisse werden in `audit_logs` mit Entitätstyp `problem` protokolliert:
  * `problem.created`, `problem.updated`, `problem.status_changed`
  * `problem.incident_linked` / `problem.incident_unlinked`
  * `problem.workaround_broadcasted` (inkl. Anzahl der aktualisierten Incidents)
  * `problem.kedb_published` (inkl. erzeugter `kb_article_id`)
  * `problem.resolved` (inkl. Liste der automatisch mitgelösten Incidents).
* **Troubleshooting – Ein verknüpfter Incident wurde beim Lösen des Problems nicht automatisch auf „Gelöst“ gesetzt:**  
  Prüfe, ob das betreffende Incident-Ticket noch **offene Pflicht-Subtasks** oder einen offenen Genehmigungsschritt besitzt; diese Tickets werden zum Schutz der Prozessintegrität übersprungen und im Rückmelde-Toast explizit benannt.
