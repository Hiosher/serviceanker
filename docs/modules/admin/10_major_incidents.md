# Modul-Handbuch (Administration): 10. Major Incident Management (MIM) & Live-War-Room

> **Systemmodul:** `SystemModule::MAJOR_INCIDENTS` (`major_incidents`)  
> **Modul-Schalter:** `module.major_incidents.enabled` · `.env`: `MODULE_MAJOR_INCIDENTS_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Incident Commander, Service-Desk-Leiter (`teamlead`), Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/10_major_incidents.md`](../user/10_major_incidents.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Major Incident Management & Live-War-Room (`major_incidents`, `F-033`)** stellt die technische Krisenmanagement-Plattform für P1-Großstörungen bereit. Es kombiniert den **Live-War-Room** (Append-Only Krisen-Timeline, Swarm-Roster, Kommunikations-Timer) mit automatisierten **Stakeholder-Broadcasts**, der **Status-Page-Kopplung** und dem strukturierten **Post-Incident Review (PIR)**.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Modul-Aktivierung** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` |
| **Krisen-Cockpit, War-Room & PIR** | `/major-incidents`, `/major-incidents/{id}/war-room`, `/major-incidents/{id}/pir` | `MajorIncidentController`, `MajorIncidentApiController` | `MajorIncidentService` (`major_incidents`, `major_incident_timeline`, `major_incident_swarm`, `major_incident_broadcasts`) |
| **Krisen-Webhooks & Status-Kopplung** | `/admin/webhooks`, `/admin/services` | `WebhookController`, `StatusController` | `WebhookQueueService`, `StatusPageService` |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Krisen-Kommunikationskanäle & Webhooks einrichten (`/admin/webhooks`)
Damit bei der Deklaration eines Major Incidents sofort alle Bereitschaftsdienste und Führungskräfte alarmiert werden:
1. Öffne `/admin/webhooks` und lege einen neuen Outbound-Webhook für deinen Krisen-Kanal (z. B. *Microsoft Teams Incident-Bridge*, *Slack #ops-war-room*, *PagerDuty / Opsgenie*) an.
2. Abonniere die Ereignisse `major_incident.declared`, `major_incident.broadcast` und `major_incident.resolved`.
3. Hinterlege im Benachrichtigungs-System (`/profile/notifications`) für Bereitschaftsrollen das Preset *„Nur Notfälle & Zuweisungen“*, bei dem Major-Incident-Broadcasts standardmäßig aktiv sind.

### 2.2 Kopplung mit der Statusseite (`/admin/services`)
Ist das Modul `status_page` aktiviert, können Incident Commander und Communications Leads direkt aus dem War-Room heraus:
* betroffene IT-Services auf `/status` auf **Totalausfall (`major_outage`)** oder **Teilausfall (`partial_outage`)** setzen und
* jeden Stakeholder-Broadcast gleichzeitig als globales **Portal-Warnbanner** veröffentlichen.

### 2.3 Governance für das Post-Incident Review (PIR)
Ein Major Incident gilt erst dann als vollständig abgeschlossen (`pir_completed`), wenn nach der technischen Entstörung (`resolved`) das **Post-Incident Review (`/major-incidents/{id}/pir`)** ausgefüllt wurde (Root-Cause-Zusammenfassung, TTD/TTE/TTM-Metriken, Lessons Learned und präventives Folge-Problem `PRB#`).

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `major_incidents.view` | Krisen-Cockpit, War-Room-Timeline und abgeschlossene PIR-Berichte einsehen | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| `major_incidents.declare` | Ein kritisches Ticket zum Major Incident erheben und den War-Room eröffnen | `teamlead`, `agent`, `admin` |
| `major_incidents.manage` | Als Incident Commander Swarm-Rollen zuweisen, Stakeholder-Broadcasts senden, Status steuern und das PIR abschließen | `teamlead`, `admin` (sowie der benannte Incident Commander) |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_mail_queue.php` | Jede Minute | Versendet hochpriorisierte Stakeholder-Broadcast-Mails und Einladungen in den War-Room. |
| `cli/cron_webhook_queue.php` | Jede Minute | Feuert Echtzeit-Alarme (`major_incident.declared`, `major_incident.broadcast`) an externe ChatOps- und Alarmierungssysteme. |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Revisionssicherheit der Krisen-Timeline:** Sowohl die Einträge in `major_incident_timeline` als auch die zugehörigen `audit_logs`-Einträge (`major_incident.declared`, `major_incident.swarm_updated`, `major_incident.broadcast_sent`, `major_incident.pir_completed`) sind unveränderbar (Append-Only) und dienen bei SLA- oder Regulatorik-Prüfungen (z. B. DORA / NIS-2 Meldepflichten) als sekundengenauer Nachweis.
