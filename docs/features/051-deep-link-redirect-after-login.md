# [F-051] Deeplink-Erhalt nach Benutzeranmeldung (Post-Login-Redirect)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Service Request Management, Incident Management, Information Security Management
* **Verwandte Features:** F-001 (Audit-Trail & Revisionssicherheit), F-025 (ITIL Ticketnummern), F-038 (Präferenz-basiertes Benachrichtigungssystem), F-046 (Anwendungsbeschaffung & Onboarding), F-048 (Procurement-Workflow-Benachrichtigungen)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
ITSM-Systeme versenden automatisiert Benachrichtigungs-E-Mails und Systemlinks mit direkten Verweisen auf Vorgänge (z. B. Tickets unter `/tickets/123`, Beschaffungsakten unter `/app-procurement/45`, Changes unter `/changes/67` oder Freigabegates). Greift ein Anwender über einen solchen Deep-Link auf den ServiceAnker zu und verfügt im Browser zu diesem Zeitpunkt über keine aktive Sitzung (Session abgelaufen oder noch nicht angemeldet), leitete die `AuthMiddleware` bisher hart auf `/login` weiter.

Nach erfolgreicher Authentifizierung (Benutzername/Kennwort, LDAP, TOTP-Zwei-Faktor-Challenge oder OpenID Connect Single Sign-On) leitete der `AuthController` statisch auf das Dashboard (`/`) weiter. Die ursprünglich angeforderte Ziel-URL ging verloren, wodurch Anwender den Kontext verloren und den gewünschten Vorgang manuell erneut suchen oder den E-Mail-Link ein zweites Mal anklicken mussten.

Mit **F-051** wird ein serverseitiger, manipulations- und abhörsicherer Post-Login-Redirect-Mechanismus etabliert:
1. **Intended URL Capture:** Bei unauthentifizierten `GET`-Anfragen auf geschützte Routen wird die vollständige Ziel-URI (inkl. Query-Parametern) serverseitig in der Session unter `intended_url` zwischengespeichert.
2. **Open-Redirect-Prävention (CWE-601):** Vor jeder Weiterleitung wird die URL strikt verifiziert. Es sind ausschließlich interne relative Pfade zulässig. Externe Schemata (`http://`, `https://`, `javascript:`), protokoll-relative URLs (`//`, `/\`), Host-Angaben sowie Steuerzeichen (CR-LF-Injection) werden verworfen.
3. **Universeller Login-Support:** Der Deeplink bleibt über alle Anmeldepfade erhalten:
   * Reguläre Passwort-/LDAP-Anmeldung
   * TOTP-Zwei-Faktor-Authentifizierung (Challenge-Abschluss)
   * Enterprise SSO über OpenID Connect (OIDC-Callback)
   * Direkte Deeplink-Parameter (`?return_to=`) auf der Login-Maske
4. **Governance-Vorrang bei Kennwortänderung:** Ist für ein Benutzerkonto ein Kennwortwechsel erzwungen (`mustChangePassword`), wird der Benutzer zunächst auf `/profile` geleitet; nach erfolgreicher Kennwortaktualisierung wird der Benutzer nahtlos auf den ursprünglichen Deep-Link weitergeleitet.

### User Stories
* **Als Anwender (Requester / Agent / Approver)** möchte ich beim Klick auf einen Vorgangslink in einer E-Mail nach der Anmeldung direkt zum gewünschten Ticket bzw. Beschaffungsantrag weitergeleitet werden, damit ich ohne Umwege und Suchaufwand direkt arbeiten kann.
* **Als Sicherheitsbeauftragter (ISB / Revisor)** möchte ich sicherstellen, dass die Ziel-URL serverseitig validiert wird und keine Open-Redirect-Schwachstellen (Phishing-Weiterleitungen auf externe Domänen) entstehen.
* **Als Administrator** möchte ich, dass der Weiterleitungsmechanismus konsistent mit allen Authentifizierungsmethoden (Lokal, LDAP, OIDC, TOTP-MFA) zusammenarbeitet.

---

## 2. Rollen & Berechtigungen (RBAC)

Der Post-Login-Redirect steht allen Rollen zur Verfügung und erfordert keine gesonderte Berechtigung. Die bestehenden rollenbasierten Zugriffskontrollen (`RbacMiddleware`, `ModuleEnabledMiddleware`) greifen nach der Weiterleitung auf die Ziel-URL unverändert.

| Rolle | Verhalten bei Deeplinks |
| :--- | :--- |
| **Alle Benutzer (Requester, Agent, Teamlead, Admin, Approver, Revisor)** | Ziel-URL wird bei unauthentifiziertem Zugriff in der Session gespeichert und nach erfolgreicher Authentifizierung automatisch angesteuert. |

---

## 3. Datenbank-Design & Migrationen

Es sind keine Datenbank-Schema-Änderungen erforderlich. Die Zwischenspeicherung erfolgt flüchtig und sitzungsgebunden in der PHP-Session (`$_SESSION['intended_url']`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Middleware (`App\Middleware\AuthMiddleware`):**
  * `public const INTENDED_URL_SESSION_KEY = 'intended_url';`
  * `public static function rememberIntendedUrl(Request $request): void`
  * `public static function consumeIntendedUrl(string $default = '/'): string`
  * `public static function isSafeRedirectUrl(string $url): bool`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Session & Revisionssicherheit:**
  * Die Session-Regenerierung (`Session::regenerate()`) bei der Anmeldung behält die Sitzungsdaten bei und schützt vor Session Fixation.
  * Audit-Logs für erfolgreiche Logins (`login_succeeded`) und MFA-Verifikationen bleiben unverändert atomar und revisionssicher erhalten.

---

## 6. Controller, Views & Routing

* **`App\Middleware\AuthMiddleware`:**
  * Speichert unauthentifizierte `GET`-Aufrufe abhörsicher in der Session.
* **`App\Controllers\AuthController`:**
  * `showLogin()`: Übernahme optionaler sicherer `return_to`- / `redirect`-Parameter.
  * `login()`: Weiterleitung via `AuthMiddleware::consumeIntendedUrl('/')`.
  * `verifyMfaChallenge()`: Weiterleitung via `AuthMiddleware::consumeIntendedUrl('/')`.
  * `oidcCallback()`: Weiterleitung via `AuthMiddleware::consumeIntendedUrl('/')`.
* **`App\Controllers\ProfileController`:**
  * `updatePassword()`: Weiterleitung via `AuthMiddleware::consumeIntendedUrl('/profile')` nach erfolgreicher Kennwortaktualisierung.

---

## 7. Abnahmekriterien & Testfälle

- [x] Unauthentifizierter `GET`-Zugriff auf geschützte Route (z. B. `/tickets/42?tab=comments`) speichert Ziel-URL in Session.
- [x] POST-/PUT-/DELETE- sowie API-/JSON-Anfragen speichern keine Intended-URL.
- [x] Open-Redirect-Schutz blockiert externe URLs (`https://evil.com`), protokoll-relative URLs (`//evil.com`, `/\evil.com`), CR-LF-Injections sowie Auth-Routen (`/login`, `/logout`).
- [x] Regulärer Login, MFA-Abschluss und OIDC-Callback leiten auf die konsumierte Ziel-URL weiter.
- [x] Nach Konsumierung ist die Session-Variable gelöscht (Einmalverwendung).
- [x] Erzwungener Kennwortwechsel (`mustChangePassword`) priorisiert `/profile` und leitet nach Kennwortänderung zum Deep-Link weiter.
