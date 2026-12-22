# Modul-Handbuch (Administration): 06. Berichte, Kennzahlen & CSAT

> **Version:** 1.3.0  
> **Zielgruppe:** Systemadministratoren (`admin`), Qualitäts- & Service-Desk-Manager (`teamlead`), Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::REPORTING_CSAT` (`reporting_csat`) – Schalter: `module.reporting_csat.enabled` · `.env`: `MODULE_REPORTING_CSAT_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: Berichte & CSAT](../user/06_reporting_csat.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Berichte, Kennzahlen & CSAT (`reporting_csat`)** umfasst die Administration der automatisierten **Kundenzufriedenheitsbefragung (CSAT)**, die zentralen KPI- und Management-Berichte sowie das Zusammenspiel mit der **DSGVO-Aufbewahrungs- und Pseudonymisierungs-Engine**.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **CSAT-Auswertung & Einstellungen** | `/admin/csat` (`?tab=overview\|settings`) | `CsatController`, `SystemSettingsController` | `CsatService` (`ticket_feedback`, `csat_options`) |
| **DSGVO-Aufbewahrung & Statistik-Erhalt** | `/admin/gdpr` | `GdprController` | `GdprService` (`gdpr_settings`, `gdpr_cleanup_logs`) |
| **Operatives & Strategisches Reporting** | `/reports`, `/reports/export`, `/api/kpi/summary` | `ReportController`, `KpiController` | `ReportingService` |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 CSAT-Kundenbefragung konfigurieren (`/admin/csat?tab=settings` & `/admin/csat`)
1. **Globale & Service-Center-spezifische Aktivierung:**
   * Öffne `/admin/csat?tab=settings` (Reiter **Einstellungen** direkt in der CSAT-Verwaltung).
   * Lege fest, ob CSAT-Einladungen nach dem Schließen eines Tickets global oder nur für ausgewählte **Service-Center** versendet werden sollen.
   * Konfiguriere die **Token-Gültigkeitsdauer** (z. B. 14 Tage) sowie einen optionalen **Cooldown-Zeitraum** pro Melder (damit Vielmelder nicht bei jedem einzelnen Ticket am selben Tag eine Umfrage-Mail erhalten).
2. **Strukturierte Rückmelde-Optionen pflegen (`/admin/csat`):**
   * Definiere auswählbare Antwort-Tags für **positive Bewertungen (4–5 Sterne)** (z. B. *Schnelle Hilfe*, *Kompetente Lösung*, *Freundliche Kommunikation*) und für **kritische Bewertungen (1–3 Sterne)** (z. B. *Lange Bearbeitungszeit*, *Problem nicht vollständig gelöst*, *Unverständliche Rückmeldung*).
   * Ordne Optionen optional spezifischen Service-Centern zu.
3. **Qualitäts-Monitoring unter `/admin/csat`:**
   * Analysiere den durchschnittlichen CSAT-Score, die Rücklaufquote (*Response Rate*) sowie einzelne kritische Bewertungen im Detail, um gezielte Verbesserungsmaßnahmen (*Continual Improvement*) abzuleiten.

### 2.2 DSGVO-konforme Langzeit-Statistiken (`/admin/gdpr`)
Damit historische KPI-Zeitreihen (MTTR, SLA-Erfüllungsgrad, Ticketvolumen, CSAT-Durchschnitt) über mehrere Jahre vergleichbar bleiben, ohne gegen den Grundsatz der Speicherbegrenzung (Art. 5 Abs. 1 lit. e DSGVO) zu verstoßen, trennt der `GdprService` Personenbezug und Statistik:
* Nach Ablauf der unter `/admin/gdpr` konfigurierten Aufbewahrungsfrist (z. B. 365 Tage nach Ticket-Schließung) werden Freitexte, Anhänge und Melder-Referenzen pseudonymisiert, während numerische Metriken, Zeitstempel, Kategorien und aggregierte CSAT-Sterne unverändert erhalten bleiben.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `reports.view` / `reports.export` | KPI-Cockpit unter `/reports` einsehen und Berichte als CSV/JSON exportieren | `teamlead`, `revisor`, `admin` |
| `csat.manage` | CSAT-Einzelbewertungen unter `/admin/csat` auswerten und Antwort-Tags pflegen | `admin`, `teamlead` |
| `system.settings` | Globale CSAT-Parameter unter `/admin/csat?tab=settings` anpassen | `admin` |
| `gdpr.manage` | DSGVO-Aufbewahrungsfristen und Pseudonymisierungslauf unter `/admin/gdpr` verwalten | `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_mail_queue.php` | Jede Minute | Versendet die beim Schließen eines Tickets erzeugten CSAT-Einladungsmails mit dem sicheren Einmal-Token-Link (`/feedback/{token}`). |
| `cli/cron_gdpr_cleanup.php` | Täglich (nachts) | Bereinigt personenbezogene Daten abgelaufener Vorgänge unter vollständigem Erhalt aller Reporting- und CSAT-Kennzahlen. |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Troubleshooting – Nach Ticket-Schließung wird keine CSAT-E-Mail versendet:**  
  Prüfe:
  1. Ist `SystemModule::REPORTING_CSAT` aktiv?
  2. Ist unter `/admin/csat?tab=settings` die CSAT-Befragung für das betreffende Service-Center eingeschaltet?
  3. Hat der Melder innerhalb des konfigurierten Cooldown-Zeitraums bereits eine CSAT-Einladung erhalten oder in `/profile/notifications` Feedback-Mails deaktiviert?
