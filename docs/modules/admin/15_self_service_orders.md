# Modul-Handbuch (Administration): 15. Self-Service-Aufträge & Anträge (`/orders`)

> **Systemmodul:** `SystemModule::SELF_SERVICE_ORDERS` (`self_service_orders`)  
> **Modul-Schalter:** `module.self_service_orders.enabled` · `.env`: `MODULE_SELF_SERVICE_ORDERS_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Prozessverantwortliche (`teamlead`), Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/15_self_service_orders.md`](../user/15_self_service_orders.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Self-Service-Aufträge & Anträge (`self_service_orders`, `F-054`)** steuert die Verfügbarkeit der schlanken Auftrags- und Antragszentrale unter `/orders` (`OrderController`) sowie deren automatische Einbindung in die Hauptnavigation und das Startseiten-Widget **Navigation & Schnellzugriff (`navigation_tiles`)** über den zentralen `NavigationService`.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Modul-Aktivierung (Vier-Augen-Prinzip)** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` (`system_settings`, `module_state_change_requests`) |
| **Startseiten-Widget „Navigation & Schnellzugriff“** | `/admin/settings?tab=dashboard` | `SystemSettingsController` | `NavigationService` |
| **Auftrags- & Antragszentrale** | `/orders` | `OrderController` | `AccessRequestService`, `IrmProvisioningService` |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Betriebsmodi & Zusammenspiel mit `ticketing` und `irm` (`/admin/settings?tab=modules`)
Über die Kombination der Modul-Schalter `ticketing` und `self_service_orders` kannst du den Zuschnitt des Portals exakt an euer Einsatzszenario anpassen:

| Szenario | `ticketing` | `self_service_orders` | Auswirkung in Sidebar & Startseiten-Widgets (`NavigationService`) |
| :--- | :---: | :---: | :--- |
| **1. Vollständige ITSM-Suite** | Aktiv | Aktiv | Klassisches **Tickets**-Menü ist primär sichtbar; `/orders` steht als kompakte Zusatzansicht für IRM-Aufträge bereit. |
| **2. Fokussierter IGA / IRM-Betrieb** | **Inaktiv** | **Aktiv** | Das Helpdesk-Ticketmenü entfällt; an seine Stelle rückt prominent der Menüpunkt **Aufträge (`/orders`)**. |
| **3. Reiner Fachmodul-Betrieb (z. B. nur App-Procurement & CMDB)** | **Inaktiv** | **Inaktiv** | Weder *Tickets* noch *Aufträge* werden in der Navigation oder im Schnellzugriffs-Widget angezeigt; volle Fokussierung auf Beschaffung/CMDB. |

### 2.2 Startseiten-Widget `navigation_tiles` konfigurieren (`/admin/settings?tab=dashboard`, `F-054`)
1. Öffne `/admin/settings?tab=dashboard`.
2. Aktiviere und positioniere das Widget **„Navigation & Schnellzugriff (`navigation_tiles`)“**.
3. Da dieses Widget exakt dieselbe Quelle (`NavigationService`) wie die linke Seitenleiste nutzt, zeigt es jedem Benutzer auf dem Dashboard automatisch nur die Kacheln der Module an, die sowohl systemweit aktiviert als auch für seine Rolle berechtigt sind.

---

## 3. RBAC-Berechtigungsmatrix

Der `OrderController` (`/orders`) erfordert kein separates eigenes Permission-Slug, sondern aggregiert die Inhalte strikt anhand der bestehenden Rollen- und IRM-Berechtigungen des angemeldeten Benutzers:
* **Eigene Aufträge & aktive Rechte:** Sichtbar für jeden angemeldeten Benutzer (`irm.request`).
* **Offene Genehmigungen:** Sichtbar für Vorgesetzte, Fachverantwortliche und Rollen mit `irm.approve`.
* **Bereitstellungs-Queue:** Sichtbar für Bearbeiter mit `irm.provision` (`agent`, `teamlead`, `admin`).

---

## 4. CLI-Worker, Cronjobs & Automatisierung

Die Hintergrundverarbeitung der in `/orders` dargestellten Vorgänge (E-Mail-Versand bei Antragsfreigaben sowie automatische Zielsystem-Provisionierung) erfolgt über die Worker `cli/cron_mail_queue.php`, `cli/cron_irm_provision.php` und `cli/cron_irm_lifecycle.php`.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Audit-Trail:** Jede Aktivierung oder Deaktivierung des Moduls `self_service_orders` durchläuft das technische Vier-Augen-Prinzip und wird mit Antragsteller, Prüfer und Begründung in `module_state_change_requests` sowie `audit_logs` protokolliert.
* **Troubleshooting – Ein Aufruf von `/orders` zeigt die Meldung „Modul deaktiviert“:**  
  Wenn `SystemModule::SELF_SERVICE_ORDERS` in den Systemeinstellungen oder per `.env` (`MODULE_SELF_SERVICE_ORDERS_ENABLED=false`) deaktiviert wurde, fängt die zentrale Modul-Middleware direkte URL-Aufrufe auf `/orders` sauber ab und rendert die Hinweis-Ansicht `views/errors/module_disabled.php`.
