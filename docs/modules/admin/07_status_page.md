# Modul-Handbuch (Administration): 07. Systemstatus & Dienstüberwachung (Status-Page)

> **Systemmodul:** `SystemModule::STATUS_PAGE` (`status_page`)  
> **Modul-Schalter:** `module.status_page.enabled` · `.env`: `MODULE_STATUS_PAGE_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Service-Owner (`teamlead`), Incident Commander, Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/07_status_page.md`](../user/07_status_page.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Systemstatus & Dienstüberwachung (`status_page`)** ermöglicht die Administration überwachter IT- und Business-Services, die manuelle oder automatisierte Steuerung der 5 Verfügbarkeitszustände, die Planung von Wartungsfenstern (mit automatischer Ticket-SLA-Pausierung) sowie die Schaltung globaler **Incident-Broadcast-Banner** zur proaktiven Ticket-Deflection.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Services, Status, Wartungsfenster & Banner** | `/admin/services` | `StatusController` | `StatusPageService` (`monitored_services`, `maintenance_windows`, `incident_broadcasts`) |
| **Monitoring-Alert-Ingest (Zabbix / Checkmk)** | `/api/webhooks/monitoring-alert` | `MonitoringAlertApiController` | `MonitoringIngestService` |
| **Öffentliche / Interne Statusseite** | `/status`, `/api/status/current` | `StatusPageController`, `StatusApiController` | `StatusPageService` |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Überwachte IT-Dienste anlegen & Status steuern (`/admin/services`, `F-009`)
1. **Service im Katalog erfassen:**
   * Öffne `/admin/services` und klicke auf **Neuen Service anlegen**.
   * Vergib Bezeichnung (z. B. *E-Mail & Kalender (Exchange)*, *SAP S/4HANA Produktiv*, *VPN-Zugang / Remote Work*), Beschreibung, Anzeigereihenfolge und verknüpfe optional das führende **CMDB-Service-CI**.
2. **Betriebsstatus umschalten:**
   * Setze den Status bei Störungen per Klick auf `operational` (*Betriebsbereit*), `degraded` (*Leistungsminderung*), `partial_outage` (*Teilausfall*), `major_outage` (*Totalausfall*) oder `maintenance` (*Wartung*).
   * Jede Statusänderung wird sofort auf `/status` sichtbar und im Audit-Log protokolliert.

### 2.2 Wartungsfenster planen & SLA-Pausierung nutzen (`/admin/services`)
1. Lege unter `/admin/services` im Abschnitt **Wartungsfenster** ein neues Zeitfenster mit Startzeitpunkt, Endzeitpunkt, betroffenen Services/CMDB-Assets und Hinweistext an (*oder lasse es automatisch aus einem genehmigten Change unter `/changes` erzeugen*).
2. **Automatische Netto-SLA-Kopplung:** Während eines aktiven Wartungsfensters pausiert der `SlaCalculatorService` automatisch die SLA-Fristen aller offenen Tickets, die den betroffenen Services oder Assets zugeordnet sind.

### 2.3 Globale Incident-Broadcast-Banner schalten
* Bei weitreichenden Störungen kannst du unter `/admin/services` (oder direkt aus einem Major-Incident-War-Room) ein **Portal-Warnbanner** aktivieren.
* Wähle den Schweregrad (*Info*, *Warnung*, *Kritisch*), formuliere die Kurzinformation inkl. voraussichtlicher Entstörungszeit (ETA) und verknüpfe optional das führende Master-Ticket. Das Banner erscheint sofort im gesamten Portal und auf der Störungsmeldemaske `/tickets/create-incident`.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `status.view` | Statusseite (`/status`) und geplante Wartungsfenster einsehen | Alle Rollen |
| `status.manage` | Überwachte Services, Verfügbarkeitsstatus, Wartungsfenster und Broadcast-Banner unter `/admin/services` verwalten | `admin`, `teamlead` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

* **`cli/cron_sla_check.php`:** Prüft alle 5 Minuten aktive Wartungsfenster (`maintenance_windows`) und berücksichtigt diese bei der Netto-SLA-Berechnung und Pausensteuerung.
* **Automatisierter Monitoring-Ingest (`POST /api/webhooks/monitoring-alert`, `F-011`):** Externe Monitoring-Systeme (z. B. Checkmk, Zabbix, Prometheus Alertmanager) können per Bearer-Token Alarme einspeisen, die automatisch ein P1/P2-Ticket anlegen und den verknüpften Dienststatus aktualisieren.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Audit-Trail:** Alle Statuswechsel an überwachten Diensten (`service.status.changed`), das Anlegen/Beenden von Wartungsfenstern sowie das Schalten von Broadcast-Bannern werden im Audit-Log dokumentiert.
* **Troubleshooting – Ein abgelaufenes Broadcast-Banner wird noch angezeigt:**  
  Prüfe unter `/admin/services`, ob beim Broadcast-Banner entweder ein Ablaufzeitpunkt (`expires_at`) in der Zukunft hinterlegt ist oder das Flag *Aktiv* noch eingeschaltet ist, und beende das Banner mit einem Klick auf **Deaktivieren**.
