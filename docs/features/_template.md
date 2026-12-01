# [F-XXX] Titel der funktionalen Erweiterung

* **Status:** 📝 Geplant | 🚧 In Umsetzung | ✅ Abgeschlossen
* **ITIL v4 Practice:** *(z. B. Incident Management, Service Request Management, Change Enablement, Service Desk)*
* **Verwandte Features:** *(z. B. F-001, F-002)*

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
*(Warum wird dieses Feature benötigt? Welchen Mehrwert bietet es für Requester, Agents, Teamleads oder Administratoren?)*

### User Stories
* **Als [Rolle]** möchte ich **[Funktion]**, damit **[Nutzen]**.
* **Als [Rolle]** möchte ich **[Funktion]**, damit **[Nutzen]**.

---

## 2. Rollen & Berechtigungen (RBAC)

Welche Systemrollen (`App\Enums\UserRole`) und feingranularen Berechtigungen (`permissions.slug`) sind betroffen?

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff (Konfiguration & Verwaltung) | `...` |
| **Teamlead** | ... | `...` |
| **Agent** | ... | `...` |
| **Approver** | ... | – |
| **Requester** | ... | – |
| **Revisor** | Nur Lesezugriff (inkl. Audit-Trail) | `...` |

---

## 3. Datenbank-Design & Migrationen

*(Geplante Änderungen als neue SQL-Migrationsdatei unter `database/migrations/00X_...sql` in 3NF, InnoDB, `utf8mb4_unicode_ci`, UTC).*

```sql
-- Beispiel-DDL für neue Tabellen oder ALTER TABLE Statements
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `...`
* **Models (`App\Models\*`):**
  * `...`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `...`
* **Repositories (`App\Repositories\*`):**
  * `...`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Betroffene / Neue Services (`App\Services\*`):**
  * `...`
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * Welche Aktionen (`entity_type`, `action`, `old_values`, `new_values`) müssen innerhalb derselben Datenbank-Transaktion protokolliert werden?
* **Domain-Events (`EventDispatcher`) & Mail-Queue:**
  * Welche Events werden ausgelöst und welche asynchronen Benachrichtigungen landen in `mail_queue`?

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (Trennung Web vs. API, einheitliches JSON-Envelope, konsequentes Escaping via `e()`):

* **Web-Controller (`App\Controllers\*`) & Views (`views/*`):**
  * `GET /...`
  * `POST /...`
* **API-Controller (`App\Controllers\Api\*`) & Vanilla JS (`public/assets/js/*`):**
  * `GET /api/...`
  * `POST /api/...`

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [ ] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`- oder `ADMIN`-Fallbacks; neue Endpunkte durch `AuthMiddleware::can:*` / `module:*` geschützt.
- [ ] **Vertrauliche Service-Center & 4AP:** Listen, Suchen, Exporte und APIs isolieren `allowedServiceCenterIds`; kritische Admin-Rechte/Freigaben prüfen 4-Augen-Prinzip inkl. Selbstfreigabesperre.
- [ ] **SSRF, Secrets & Anti-Credential-Rebinding:** Ausgehende Requests nutzen `UrlSafetyValidator` inkl. TLS-Verifikation; neue Secrets werden mit `Crypto::encrypt()` verschlüsselt und bei Zieländerung nicht übernommen.
- [ ] **Uploads, Downloads & XSS:** Uploads prüfen `finfo`-MIME, Endungs-Sperrliste & Größenlimit; Downloads nutzen `realpath()`-Containment + `Content-Security-Policy: sandbox`; dynamische Links nutzen `safe_href(...)`.

---

## 8. Abnahmekriterien & Testfälle

- [ ] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [ ] Keine Superglobals außerhalb der Controller-Schicht.
- [ ] Jede schreibende Änderung erzeugt atomar einen `audit_logs`-Eintrag.
- [ ] Unit-/Integrationstests unter `tests/` erfolgreich.
