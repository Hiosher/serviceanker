# Module Manual (Administration): 14. SCIM 2.0 Identity Provisioning

> **System Module:** `SystemModule::SCIM` (`scim`)  
> **Module Switch:** `module.scim.enabled` · `.env`: `MODULE_SCIM_ENABLED`  
> **Target Audience:** System Administrators (`admin`), Identity & Security Architects, Auditors (`revisor`)  
> **Corresponding User Manual:** [`docs/en/modules/user/14_scim.md`](../user/14_scim.md)  
> **Master References:** [`docs/en/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **SCIM 2.0 Identity Provisioning (`scim`)** module implements the standardized System for Cross-domain Identity Management protocol in accordance with **RFC 7643 (Core Schema)** and **RFC 7644 (Protocol)**. It enables cloud identity providers (Microsoft Entra ID, Okta, OneLogin, Keycloak) to perform fully automated push provisioning, updates, and real-time deprovisioning of users and groups via secured REST endpoints.

| Administration Area | URL Path | Responsible Admin / API Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **SCIM Administration, Bearer Tokens & Logs** | `/admin/scim` | `ScimAdminController` | `ScimProvisioningService` (`scim_tokens`, `scim_sync_logs`) |
| **SCIM 2.0 Discovery Endpoints** | `/api/scim/v2/ServiceProviderConfig`, `/api/scim/v2/Schemas`, `/api/scim/v2/ResourceTypes` | `ScimApiController` | `ScimProvisioningService` |
| **SCIM 2.0 Users & Groups REST API** | `/api/scim/v2/Users`, `/api/scim/v2/Groups` | `ScimApiController` | `ScimProvisioningService` (`users`, `roles`, `service_centers`) |

---

## 2. Admin GUI & Module Configuration

### 2.1 Generating & Rotating SCIM Bearer Tokens (`/admin/scim`)
1. Open `/admin/scim` and click **New Token**.
2. Assign a descriptive name (e.g., *Microsoft Entra ID Provisioning Service*) and optionally an expiration date (`expires_at`).
3. **One-Time Display & SHA-256 Storage:** Copy the generated bearer token immediately into your cloud IdP. For security reasons, ServiceAnker stores only the **SHA-256 hash** in the database.
4. For zero-downtime token rotation, create a new token, configure it in your IdP, and then click **Revoke** on the old token.

### 2.2 Configuring Integration in Microsoft Entra ID / Okta
* **Tenant URL (SCIM Base URL):** `https://<your-serviceanker-domain>/api/scim/v2`
* **Secret Token:** The bearer token generated in Step 2.1 (`Authorization: Bearer <TOKEN>`).
* **Supported SCIM Operations (`ScimApiController`):**
  * `GET /api/scim/v2/Users` (filtering by `userName eq "..."` or `externalId eq "..."`, pagination via `startIndex` & `count`)
  * `POST /api/scim/v2/Users` (creates a new user with the default role `requester`)
  * `PUT / PATCH /api/scim/v2/Users/{id}` (updates attributes and performs instant account deactivation via `{"Operations":[{"op":"replace","path":"active","value":false}]}`)
  * `DELETE /api/scim/v2/Users/{id}` (soft deactivation while preserving historical ticket and audit references)
  * `GET / POST / PATCH / DELETE /api/scim/v2/Groups` (synchronizes IdP groups to ServiceAnker roles and Service Center assignments).

### 2.3 Admin Lockout Protection During SCIM Deprovisioning
If a misconfigured IdP sync attempts to deactivate or demote the last active System Administrator account, **Admin Lockout Protection** in `ScimProvisioningService` intercepts and rejects the operation with an RFC-compliant SCIM error (`400 Bad Request` / `mutability`).

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `scim.manage` | Create/revoke SCIM bearer tokens, maintain group mappings, and inspect SCIM sync logs under `/admin/scim` | `admin` |
| `audit.view` | Review SCIM provisioning events in the Audit Log (`/audit`) | `admin`, `revisor` |

---

## 4. CLI Workers, Cron Jobs & Automation

Because SCIM 2.0 operates on an **event-driven push model** initiated by the Identity Provider, account creation, attribute updates, and deactivations take effect immediately over the REST API (`/api/scim/v2/*`) without delays from local polling cron jobs.

---

## 5. Operations, Audit Logging & Troubleshooting

* **SCIM Diagnostic Log (`/admin/scim`):** Displays the most recent inbound SCIM requests including HTTP method, target resource, status code (`200`, `201`, `204`, `400`, `401`, `409`), and response time.
* **Troubleshooting – Cloud IdP reports `401 Unauthorized` during connection test:**  
  Verify that the `SystemModule::SCIM` module is enabled, that the bearer token has not expired or been revoked, and that your web server (Apache/Nginx/IIS) forwards the `Authorization` header to PHP (enabled by default in the bundled ServiceAnker configurations).
