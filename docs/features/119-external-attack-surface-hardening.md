# [F-119] Härtung der äußeren Angriffsfläche (Lazy Sessions, Poison-Pill-Mail-Schutz, SCIM/OIDC/IIS-CSP & Maschinen-API-Scopes)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Configuration Management (CMDB), Service Desk, Continual Improvement
* **Verwandte Features:** F-005, F-008, F-010, F-011, F-014, F-034, F-045, F-059, F-074, F-108, F-118

---

## 1. Fachliche Zielsetzung & Sicherheitsanforderungen

### Problemstellung / Motivation
Im Anschluss an die Behebung von Befund H-01 (F-118) schließt diese Härtungswelle sämtliche 9 verbleibenden Befunde der äußeren Sicherheitsanalyse (`H-02`, `H-03`, `M-01`, `M-02`, `M-03`, `L-01`, `L-02`, `L-03`, `L-04`):
1. **Unauthentifizierte Session-Erstellung (`H-02`):** Vermeidung von Disk-/Inode-Exhaustion durch anonyme `GET`-Abrufe auf statische Assets (`/i18n/*`, `/appearance/*`, `/api/broadcasts/active`) und öffentliche HTML-Formularseiten (`/login`, `/status`, `/password-reset`, `/feedback/*`) sowie Deep-Link-Redirects über Lazy Session Start und signierte zustandslose Double-Submit-Gast-CSRF-Cookies (`SERVICEANKER_GCSRF`).
2. **E-Mail-Polling-Resilienz & MIME-Speicherschutz (`H-03`):** Per-Message-`try/catch` mit Retry-Tracking und automatischer Poison-Pill-Quarantäne (`ingest_error` nach 3 Fehlversuchen inkl. Mark-as-Read) sowie Vorab-Größen- und Summenprüfung (`$part->bytes`, max. 20 Anhänge / 25 MiB gesamt, 2 MiB Text-Parts) in `ImapIngestService` und `MsGraphClientService`.
3. **Rate-Limiting, SCIM-Body-Cap & OIDC-Schutz (`M-01`):** Optionaler `failClosed`-Modus in `RateLimiter`, IP-/Fail-Rate-Limits + `$request->rawBody()` (`2 MiB`-Limit, HTTP 413) in `ScimApiController`, Rate-Limits auf `AuthController::{oidcRedirect,oidcCallback}` und `/locale` sowie vorgelagerte `(IP + Identifier)`-Drosselung gegen Login-Lockout-DoS.
4. **IIS-CSP-Härtung (`M-02`):** Bedingtes Setzen der globalen CSP über IIS `<outboundRules>` (`RESPONSE_Content_Security_Policy` `pattern="^$"`), damit PHP-seitig gesetzte `Content-Security-Policy: sandbox`-Header auf Downloads und Inline-Vorschauen erhalten bleiben (inkl. CI-Prüfung in `bin/verify_docs.php`).
5. **Webhook-Replay-Schutz & Maschinen-API-Scopes (`M-03`):** Verpflichtender `X-Webhook-Timestamp` (±300 s), ausschließliche Bindung an `HMAC-SHA256(timestamp + "." + rawBody)` und 360-Sekunden-Replay-Cache in `ExternalCmdbApiController`; granulare Scope-Eingrenzungen für `cmdb_api_keys` (`allowed_endpoints`, `allowed_locations`, `allowed_ci_number_prefixes`) und `monitoring_api_tokens` (`allow_cmdb_auto_link`, `allowed_ci_types`, `allowed_locations`, `allowed_ci_number_prefixes`).
6. **Niedrige Befunde (`L-01` bis `L-04`):** `TRUSTED_HOSTS`- & Fail-Closed-Validierung in `Request::host()`, `APP_URL=https://`-Fallback im Sprach-Cookie (`LocaleController`), atomares `WHERE id = :id AND submitted_at IS NULL` in `CsatRepository`/`CsatService` gegen TOCTOU-Races sowie generische Fehlermeldungen + internes Audit-Log in `LdapAuthService`.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Permission-Slugs eingeführt; die bestehenden Berechtigungen `cmdb.manage` (CMDB API-Keys) und `webhook.manage` (Monitoring API-Tokens) steuern die neuen Scope-Optionen.

---

## 3. Datenbank-Design & Migrationen

Synchronisierte Multi-DBMS-Migration [`database/migrations/100_harden_machine_api_scopes.sql`](../../database/migrations/100_harden_machine_api_scopes.sql) (MySQL/MariaDB, PostgreSQL 14+, MS SQL Server 2017+):
* **`cmdb_api_keys`:** Neue nullable Spalten `allowed_endpoints` (`JSON` / `JSONB` / `NVARCHAR(MAX)`), `allowed_locations` (`JSON` / `JSONB` / `NVARCHAR(MAX)`), `allowed_ci_number_prefixes` (`JSON` / `JSONB` / `NVARCHAR(MAX)`).
* **`monitoring_api_tokens`:** Neue Spalten `allow_cmdb_auto_link` (`TINYINT(1)` / `SMALLINT` / `BIT`, Default `1`), `allowed_ci_types` (`JSON` / `JSONB` / `NVARCHAR(MAX)`), `allowed_locations` (`JSON` / `JSONB` / `NVARCHAR(MAX)`), `allowed_ci_number_prefixes` (`JSON` / `JSONB` / `NVARCHAR(MAX)`).

---

## 4. Domänen-, Core- & Service-Änderungen

* **Core & Middleware:** `public/index.php`, `App\Core\Session` (Lazy Start + signiertes `SERVICEANKER_GCSRF`), `App\Middleware\CsrfMiddleware`, `App\Middleware\AuthMiddleware` (signiertes `SERVICEANKER_INTENDED`), `App\Core\RateLimiter` (`failClosed`), `App\Core\Request::host()` (`TRUSTED_HOSTS` + Fail-Closed).
* **E-Mail-Ingest:** `App\Services\ImapIngestService` (Per-Message-Isolation, Poison-Pill-Quarantäne, MIME-Vorab-Limits), `App\Services\MsGraphClientService` (Anhangs-Größen-/Summenlimits).
* **Auth, SCIM, CSAT, Locale:** `AuthController`, `ScimApiController`, `LocaleController`, `CsatService`, `CsatRepository`, `LdapAuthService`.
* **Maschinen-APIs & IIS:** `ExternalCmdbApiController` (strenges HMAC + Pflicht-Timestamp + Replay-Cache), `CmdbApiKey*`, `CmdbDiscoveryService::assertApiKeyScope()`, `VulnerabilityApiController`, `MonitoringApiToken*`, `MonitoringIngestService`, `public/web.config`, `BareMetalSetupService`.

---

## 5. Sicherheits- & Datenschutzbewertung

- [x] Kein Session-Datei-DoS über anonyme `GET`-Routen; signiertes Double-Submit-CSRF-Cookie mit `HttpOnly; SameSite=Strict`.
- [x] Kein OOM- oder Poison-Pill-DoS im E-Mail-Polling; vollständige MIME-Größenprüfung vor Abruf/Dekodierung.
- [x] Fail-Closed-Rate-Limiting auf Auth, OIDC, SCIM und Webhooks; kein Replay über veraltete/wiederholte Webhook-Signaturen.
- [x] `Content-Security-Policy: sandbox` bleibt auch auf IIS 10+ unberührt; automatische CI-Prüfung gegen Rückschritte.
- [x] Atomare Datenbank-Updates gegen CSAT-TOCTOU und keine Konto-Status-Enumeration im LDAP-Login.

---

## 6. Abnahmekriterien & Testfälle

- [x] Dedizierte Test-Suite `tests/Unit/ExternalAttackSurfaceHardeningTest.php` deckt alle 9 Befunde (`H-02` bis `L-04`, 216 Assertions) ab.
- [x] `php bin/verify_docs.php` und `php bin/test.php` laufen ohne Fehler durch.
