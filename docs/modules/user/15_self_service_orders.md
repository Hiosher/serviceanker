# Modul-Handbuch (Benutzer): 15. Self-Service-Aufträge & Anträge (`/orders`)

> **Systemmodul:** `SystemModule::SELF_SERVICE_ORDERS` (`self_service_orders`)  
> **Zielgruppe:** Requester, Approver, Agent, Teamlead, Revisor  
> **Korrespondierendes Admin-Handbuch:** [`docs/modules/admin/15_self_service_orders.md`](../admin/15_self_service_orders.md)  
> **Gesamtreferenz:** [`docs/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Self-Service-Aufträge & Anträge (`self_service_orders`)** stellt unter `/orders` eine aufgeräumte, fokussierte Auftrags- und Antragszentrale bereit. Es kommt insbesondere dann zum Einsatz, wenn ServiceAnker schwerpunktmäßig für **Identity & Rights Management (IRM)** oder **Anwendungsbeschaffung** genutzt wird und das klassische Helpdesk-Ticketing (`SystemModule::TICKETING`) deaktiviert ist – oder als zentrale Schnellübersicht für laufende Berechtigungs- und Serviceaufträge.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Zentrale Auftrags- & Antragsansicht** | `/orders` | `OrderController` | Requester, Approver, Agent, Teamlead, Revisor |
| **Direkteinstieg Neuer Berechtigungsantrag** | `/irm/request` (aus `/orders` verlinkt) | `AccessRequestController` | Requester, Agent |
| **Direkteinstieg Genehmigung & Provisionierung** | `/irm/team-access`, `/irm/queue` | `AccessRequestController`, `ProvisioningQueueController` | Approver, Agent, Teamlead |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Zusammenspiel zwischen Ticketing (`ticketing`) und Aufträgen (`self_service_orders`)
ServiceAnker passt seine Hauptnavigation über den zentralen `NavigationService` intelligent an die aktiven Module an (`F-019`, `F-054`):
* **Szenario A – Klassisches Ticketing ist deaktiviert, Self-Service-Aufträge sind aktiv:**  
  Anstelle des umfangreichen Helpdesk-Menüs (*Tickets*, *Störung melden*, *Serviceanfrage*) erscheint in der linken Navigation und auf den Startseiten-Kacheln (`navigation_tiles`) der schlanke Menüpunkt **Aufträge (`/orders`)**.
* **Szenario B – Beide Module sind deaktiviert (z. B. reiner Application-Procurement- oder CMDB-Betrieb):**  
  Sowohl der Ticket- als auch der Auftragsmenüpunkt werden komplett ausgeblendet, sodass Benutzer ausschließlich die tatsächlich genutzten Module sehen.

### 2.2 Die 3 Funktionsbereiche unter `/orders`
Die Ansicht `/orders` gliedert sich rollenabhängig in bis zu drei übersichtliche Arbeitsbereiche:
1. **Meine Aufträge & Aktive Berechtigungen:** Zeigt jedem Benutzer seine eigenen laufenden Anträge (`IRM#`) mit aktuellem Prüfstatus (*Warten auf Vorgesetzten*, *Warten auf Fachverantwortlichen*, *In Bereitstellung*, *Aktiv*, *Abgelehnt*) sowie alle ihm aktuell zugewiesenen Rechte.
2. **Offene Genehmigungen (für Führungskräfte & Fachverantwortliche):** Bündelt alle Anträge, die aktuell auf deine Erst- oder Zweitfreigabe warten.
3. **Ausstehende Bereitstellungsaufträge (für IT-Bearbeiter / Agents):** Zeigt offene Provisionierungs- und Entzugsaufgaben aus der IRM-Queue, die im Zielsystem umgesetzt werden müssen.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Endanwender (Requester): Aufträge verfolgen & neue Anträge stellen
1. **Auftragsübersicht öffnen (`/orders`):**
   * Klicke in der linken Seitenleiste oder im Startseiten-Widget *Navigation & Schnellzugriff* auf **Aufträge**.
   * In der oberen Tabelle siehst du den Echtzeit-Status deiner eingereichten Anträge inklusive Antragsdatum und bisheriger Genehmigungsschritte.
2. **Neuen Antrag stellen:**
   * Klicke rechts oben auf **„Neuer Antrag / Berechtigung anfordern“**.
   * Du gelangst direkt in das Antragsformular (`/irm/request`), wählst die gewünschte Berechtigung aus und reichst den Auftrag ein.

### 3.2 Für Genehmiger (Approver) & IT-Bearbeiter (Agents): Direkte Abarbeitung aus `/orders`
1. **Anträge prüfen & freigeben (Approver):**
   * Im Abschnitt **Offene Genehmigungen** siehst du alle Anträge deines Teams bzw. deiner verantworteten Applikationen.
   * Prüfe Antragsteller, gewünschtes Recht und Begründung und entscheide direkt per Klick auf **Genehmigen** oder **Ablehnen**.
2. **Provisionierung durchführen (Agent):**
   * Im Abschnitt **Bereitstellungs-Queue** siehst du alle bereits vollständig genehmigten Aufträge (`Grant` / `Revoke`).
   * Nach Umsetzung im Zielsystem bestätigst du den Abschluss direkt über die Queue-Aktion.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Identity & Rights Management (`04_irm`):** `/orders` greift direkt auf die Datenbestände des IRM-Moduls (Anträge, aktive Zuweisungen, Freigaben und Provisionierungs-Queue) zu, ohne Daten redundant zu duplizieren.
* **Dashboard & Schnellzugriffs-Widget (`00_base` / `F-054`):** Das Dashboard-Widget `navigation_tiles` blendet die Kachel *Aufträge (`/orders`)* automatisch nur dann ein, wenn `self_service_orders` aktiviert ist.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Warum sehe ich in der Seitenleiste „Aufträge“ statt „Tickets“?**  
  Deine Organisation nutzt ServiceAnker in einer fokussierten Konfiguration (z. B. für Berechtigungsmanagement und Software-Onboarding), bei der das klassische Störungs-Ticketing deaktiviert wurde. Über **Aufträge (`/orders`)** erreichst du alle deine Anträge und Freigaben an einer zentralen Stelle.
* **Was passiert, wenn wir `/orders` ebenfalls nicht benötigen?**  
  Ein Administrator kann das Modul `self_service_orders` unter `/admin/settings?tab=modules` (im Vier-Augen-Prinzip oder per `.env` `MODULE_SELF_SERVICE_ORDERS_ENABLED=false`) deaktivieren; dann wird `/orders` vollständig aus Navigation und Dashboard ausgeblendet.
