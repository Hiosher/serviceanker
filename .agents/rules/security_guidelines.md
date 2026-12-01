# Verbindliche Security- & Hardening-Richtlinien (PFLICHT)

Jede Änderung oder Neuerstellung von Code, Konfigurationen, Routen, Controllern, Services oder Views in ServiceAnker **muss** folgende Sicherheitsinvarianten strikt einhalten:

1. **Fail-Closed Auth, Session & RBAC:**
   - Niemals `Session::get('user_id', 1)` oder `UserRole::ADMIN` als Fallback verwenden. Fehlt `user_id` (`<= 0`), sofort mit `HTTP 403` / JSON `401` abbrechen; für Rollenprüfungen `base_role` + Permissions nutzen (`UserRole::REQUESTER` als Fallback).
   - Externe Verzeichnis-/IdP-Synchronisationen (`LDAP`, `SCIM`, `OIDC`) dürfen ohne explizites 4-Augen-Prinzip (`permission_grant_requests`) niemals privilegierte Rollen (`admin`, `revisor` oder Rollen mit 4AP-Rechten) zuweisen oder bestehende Admin-Konten unter `UserService::MIN_ACTIVE_ADMINS` degradieren.

2. **Mandanten-Isolation & 4-Augen-Selbstfreigabesperre:**
   - Jede Listenansicht, Suche, API, PDF-/CSV-Ausgabe sowie Status-Page-Synchronisation muss `allowedServiceCenterIds` bzw. vertrauliche Service-Center strikt isolieren.
   - Antragsteller bzw. Ersteller dürfen eigene 4AP-Anträge (`permission_grant_requests`), Beschaffungs-Gates (`decide`/`vote`) oder Change-Approvals niemals selbst genehmigen.

3. **SSRF-Schutz, TLS-Pflicht & Anti-Credential-Rebinding:**
   - Ausgehende HTTP-/Host-Verbindungen müssen über `App\Core\UrlSafetyValidator` (`assertSafeOutgoingUrl()`, `assertSafeHost()`, `applyCurlOptions()`) validiert werden; Cloud-Metadaten (`169.254.169.254`, `fd00:ec2::254`), Link-Local-, Loopback- und IPv6-Tunnel-Adressen bleiben geschützt (`allowPrivate: true` ausschließlich für lokales Ollama oder explizit freigegebene On-Premise-Netze).
   - `CURLOPT_SSL_VERIFYPEER => false` und `CURLOPT_SSL_VERIFYHOST => 0` sind im Produktivcode verboten.
   - **Anti-Credential-Rebinding:** Ändert sich bei einer Integration Host, URL, Port oder wird TLS herabgestuft, dürfen bereits gespeicherte verschlüsselte Passwörter, Tokens oder API-Keys **nicht** weiterverwendet werden (erneute Eingabe erzwingen).

4. **Secrets-at-Rest & Kryptografie (Fail-Closed):**
   - Persistente Integrations-Secrets (Webhooks, LLM-API-Keys, LDAP-, Mail-, SCIM-, OIDC- & CMDB-Secrets) werden vor dem Speichern mit `App\Core\Crypto::encrypt()` verschlüsselt.
   - Zweckgebundene Signaturen/Hashes (z. B. TOTP-Recovery-Hashes, Webhook-HMAC) nutzen `Crypto::derivePurposeKey(...)`.
   - Außerhalb expliziter Dev-/Test-Modi (`local`, `dev`, `development`, `testing`) arbeiten `Crypto`, `Database`, Entrypoint und Seeder strikt fail-closed gegen leeren `APP_KEY` oder Standard-Passwörter (`secret_password`, `root_secret`).

5. **Uploads, Downloads, Views & Content-Security-Policy:**
   - Uploads prüfen echte Magic-Bytes (`finfo`), blockieren ausführbare/aktive Endungen (`.php`, `.phtml`, `.svg`, `.html`, `.htm`, `.js` etc.), begrenzen die Dateigröße und speichern außerhalb `public/` mit Modus `0640`.
   - Downloads prüfen Pfad-Containment via `realpath()` und liefern unvertrauenswürdige Dateien bzw. SVG-Exporte mit `Content-Security-Policy: sandbox` und `X-Content-Type-Options: nosniff` aus.
   - Dynamische `href`-Attribute in Views nutzen `safe_href(...)` (einfach escaped); JavaScript-Escaping maskiert auch Apostrophe (`'`); jede CSP-Konfiguration setzt `script-src 'self'` ohne `'unsafe-inline'`.

6. **CLI-Guards, SQL- & CSV-Sicherheit:**
   - Alle Skripte in `cli/` und `bin/` nutzen zu Beginn `App\Core\CliGuard::assertCli()` (oder binden `cli/bootstrap_cli.php` ein), um Web-SAPIs und HTTP-getriggerte CGI-Aufrufe abzuweisen und gleichzeitig Shared-Webhosting-SSH-/Cron-Ausführungen (`cgi`/`cgi-fcgi` ohne HTTP-Kontext) zu unterstützen.
   - `LIKE`-Suchen escapen `%`/`_`/`\`; alle `fgetcsv()`/`fputcsv()`-Aufrufe setzen explizit `escape: ''`; Exportzellen durchlaufen `App\Core\CsvSafetyHelper::sanitizeCell()`.
