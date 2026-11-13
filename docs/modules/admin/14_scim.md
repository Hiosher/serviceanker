# Modul-Handbuch (Administration): 14. SCIM 2.0 Identity Provisioning

> **Systemmodul:** `SystemModule::SCIM` (`scim`)  
> **Modul-Schalter:** `module.scim.enabled` · `.env`: `MODULE_SCIM_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Identity- & Security-Architekten, Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/14_scim.md`](../user/14_scim.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **SCIM 2.0 Identity Provisioning (`scim`, `F-034`)** implementiert das standardisierte Cross-Domain Identity Management Protokoll nach **RFC 7643 (Core Schema)** und **RFC 7644 (Protocol)**. Es ermöglicht Cloud-Identity-Providern (Microsoft Entra ID, Okta, OneLogin, Keycloak) die vollautomatische Push-Provisionierung, Aktualisierung und Echtzeit-Deprovisionierung von Benutzern und Gruppen über gesicherte REST-Endpunkte.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/API-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **SCIM-Administration, Bearer-Tokens & Logs** | `/admin/scim` | `ScimAdminController` | `ScimProvisioningService` (`scim_tokens`, `scim_sync_logs`) |
| **SCIM 2.0 Discovery-Endpunkte** | `/api/scim/v2/ServiceProviderConfig`, `/api/scim/v2/Schemas`, `/api/scim/v2/ResourceTypes` | `ScimApiController` | `ScimProvisioningService` |
| **SCIM 2.0 Users & Groups REST-API** | `/api/scim/v2/Users`, `/api/scim/v2/Groups` | `ScimApiController` | `ScimProvisioningService` (`users`, `roles`, `service_centers`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 SCIM-Bearer-Tokens generieren & rotieren (`/admin/scim`)
1. Öffne `/admin/scim` und klicke auf **Neues SCIM-Token erstellen**.
2. Vergib eine sprechende Bezeichnung (z. B. *Microsoft Entra ID Provisioning Service*) und optional ein Ablaufdatum (`expires_at`).
3. **Einmal-Anzeige & SHA-256-Speicherung:** Kopiere das generierte Bearer-Token sofort in deinen Cloud-IdP. In der ServiceAnker-Datenbank wird aus Sicherheitsgründen ausschließlich der **SHA-256-Hash** gespeichert.
4. Bei Token-Rotation kannst du ein neues Token anlegen, im IdP hinterlegen und anschließend das alte Token per Klick **Widerrufen (Revoke)**.

### 2.2 Anbindung in Microsoft Entra ID / Okta einrichten
* **Tenant-URL (SCIM Base URL):** `https://<deine-serviceanker-domain>/api/scim/v2`
* **Geheimer Token:** Das in Schritt 2.1 erzeugte Bearer-Token (`Authorization: Bearer <TOKEN>`).
* **Unterstützte SCIM-Operationen (`ScimApiController`):**
  * `GET /api/scim/v2/Users` (Filterung nach `userName eq "..."` oder `externalId eq "..."`, Paginierung via `startIndex` & `count`)
  * `POST /api/scim/v2/Users` (Neuanlage eines Benutzers mit Standardrolle `requester`)
  * `PUT / PATCH /api/scim/v2/Users/{id}` (Aktualisierung von Attributen sowie Sofort-Sperrung über `{"Operations":[{"op":"replace","path":"active","value":false}]}`)
  * `DELETE /api/scim/v2/Users/{id}` (Soft-Deaktivierung unter Erhalt der historischen Ticket- und Audit-Referenzen)
  * `GET / POST / PATCH / DELETE /api/scim/v2/Groups` (Synchronisation von IdP-Gruppen auf ServiceAnker-Rollen und Service-Center-Zuordnungen).

### 2.3 Schutz vor Admin-Lockout bei SCIM-Deprovisionierung
Versucht ein fehlerhaft konfigurierter IdP-Sync das letzte aktive Systemadministrator-Konto zu deaktivieren oder herabzustufen, greift im `ScimProvisioningService` der **Admin-Lockout-Schutz** und weist die Operation mit einem RFC-konformen SCIM-Fehler (`400 Bad Request` / `mutability`) ab.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `scim.manage` | SCIM-Bearer-Tokens erstellen/widerrufen, Gruppen-Mappings pflegen und SCIM-Sync-Protokolle unter `/admin/scim` einsehen | `admin` |
| `audit.view` | SCIM-Provisionierungsereignisse im Revisions-Log (`/audit`) prüfen | `admin`, `revisor` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

Da SCIM 2.0 nach dem **ereignisgesteuerten Push-Prinzip** durch den Identity Provider arbeitet, erfolgen Kontoanlagen, Änderungen und Sperrungen unmittelbar über die REST-API (`/api/scim/v2/*`) ohne Verzögerung durch lokale Polling-Cronjobs.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **SCIM-Diagnose-Protokoll (`/admin/scim`):** Zeigt die letzten eingehenden SCIM-Requests inklusive HTTP-Methode, Ziel-Ressource, Status-Code (`200`, `201`, `204`, `400`, `401`, `409`) und Antwortzeit an.
* **Troubleshooting – Cloud-IdP meldet `401 Unauthorized` beim Verbindungstest:**  
  Prüfe, ob das Modul `SystemModule::SCIM` aktiviert ist, das Bearer-Token nicht abgelaufen/widerrufen wurde und der Webserver (Apache/Nginx/IIS) den `Authorization`-Header an PHP durchreicht (in den mitgelieferten ServiceAnker-Konfigurationen standardmäßig aktiviert).
