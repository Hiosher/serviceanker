# [F-104] IRM-Berechtigungsantrag: Empfänger-geführte Schrittfolge, dynamische Bestandsfilterung & Fail-Closed-Duplikatsschutz

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Request Management, Continual Improvement
* **Verwandte Features:** [`F-014`](014-identity-and-rights-management-irm.md), [`F-074`](074-internationalization-and-multilingual-support.md), [`F-100`](100-irm-usability-provisioning-connectors-and-manual-fallback.md), [`F-103`](103-irm-positions-mover-and-leaver-workflows.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Berechtigungsantrags-Formular unter `/irm/request` wurden bisher zuerst Anwendung/System (1.) und Berechtigung/Rolle (2.) gewählt und erst danach der Berechtigungsempfänger (3., organisatorische Stelle oder Einzelperson). Dadurch konnten bereits vergebene oder laufend beantragte Berechtigungen des jeweiligen Empfängers während der Auswahl nicht erkannt und herausgefiltert werden:
1. Antragsteller konnten Rollen auswählen, die bereits im Sollkonzept der Stelle lagen oder schon als laufender Antrag vorlagen, und erhielten erst nach dem Absenden einen Fehler (oder bei Einzelpersonen gar doppelte Anträge).
2. Anwendungen, bei denen der Empfänger bereits über sämtliche aktiven Berechtigungen verfügt, wirkten weiterhin wie vollständig frei auswählbare Systeme.
3. Das Textfeld *„Gesonderte Begründung für das Sonderrecht (Ausnahme)“* war fest im Empfänger-Block eingebettet und hätte bei Vorziehen des Empfängers vor der Auswahl von System und Berechtigung ausgefüllt werden müssen.
4. Serverseitig prüfte `IrmService::requestEntitlement()` bislang lediglich doppelte Sollkonzept-Einträge für Stellen, jedoch weder bereits laufende Stellenanträge noch bereits aktive oder anstehende Berechtigungen (`active` / `pending_provisioning`) bei Einzelpersonen.

### User Stories
* **Als Mitarbeiter / Antragsteller** möchte ich unter `/irm/request` zuerst den Berechtigungsempfänger (Stelle oder Einzelperson) wählen, damit mir in Schritt 2 und 3 sofort transparent angezeigt wird, welche Anwendungen und Berechtigungen für diesen Empfänger tatsächlich noch frei bzw. bereits vergeben oder beantragt sind.
* **Als Mitarbeiter / Antragsteller** möchte ich bereits vergebene oder beantragte Berechtigungen in Schritt 3 sauber abgetrennt und ausgegraut (mit Statushinweis) sehen, damit ich keine Doppelanträge stelle und gleichzeitig erkenne, dass die Rolle im Katalog existiert.
* **Als IRM-Administrator / Genehmiger** möchte ich, dass das Backend doppelte Anträge (bereits im Sollkonzept, bereits aktiv oder bereits laufend beantragt) auch bei parallelen oder direkten `POST`-Anfragen konsistent und fail-closed abweist.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs benötigt; der neue lesende JSON-Endpunkt nutzt identisch zu `GET/POST /irm/request` die bestehende Berechtigung `irm.catalog.request` sowie das Modul-Gate `module:irm`:

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Volle Nutzung von `/irm/request` inkl. Empfänger-Statusabfrage | `irm.catalog.request` |
| **Teamlead** | Volle Nutzung von `/irm/request` inkl. Empfänger-Statusabfrage | `irm.catalog.request` |
| **Agent** | Volle Nutzung von `/irm/request` inkl. Empfänger-Statusabfrage | `irm.catalog.request` |
| **Approver** | Volle Nutzung von `/irm/request` inkl. Empfänger-Statusabfrage | `irm.catalog.request` |
| **Requester** | Volle Nutzung von `/irm/request` inkl. Empfänger-Statusabfrage | `irm.catalog.request` |
| **Revisor** | Nutzung von `/irm/request` im Rahmen der zulässigen Self-Service-Ausnahme (`RevisorReadOnlyMiddleware`) inkl. lesendem JSON-Endpunkt | `irm.catalog.request` |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbank-Migration erforderlich. Alle benötigten Statusinformationen werden portabel (ohne Dialekt-Lock-ins wie `JSON_EXTRACT`) aus den bestehenden Tabellen ermittelt:
* **Stelle (`position`):** `irm_position_entitlements` (Sollkonzept) sowie offene IRM-Stellenanträge aus `tickets` + `ticket_approvals` (`status NOT IN ('resolved', 'closed')`, mindestens eine `pending`-Genehmigung und keine `rejected`-Genehmigung; Auswertung von `custom_fields` in PHP).
* **Einzelperson (`user`):** `irm_user_entitlements` mit `status IN ('active', 'pending_provisioning')` (abgelaufene `expired` und entzogene `revoked` Zuweisungen bleiben wieder beantragbar).

---

## 4. Domänen-Schicht (Enums, Models, DTOs & Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte Signaturen, Multi-DBMS-Portabilität):

* **Repositories (`App\Repositories\IrmRepository`):**
  * `findPendingPositionEntitlementIds(int $positionId): array` – liefert alle `entitlement_id`s mit einem laufenden, noch nicht abgelehnten oder geschlossenen Stellenantrag für die angegebene Stelle (portables SQL ohne `JSON_EXTRACT`, Auswertung von `tickets.custom_fields` in PHP).
  * `findActiveOrPendingEntitlementStatusesForUser(int $userId): array` – liefert eine Map `array<int, string>` (`entitlement_id => 'active' | 'pending'`), wobei `active` Vorrang vor `pending_provisioning` hat.
* **DTOs (`App\DTOs\RequestEntitlementDto`):**
  * Bestehendes `readonly class` DTO bleibt voll abwärtskompatibel unverändert nutzbar.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Erweiterter Service (`App\Services\IrmService`):**
  * `getRecipientEntitlementStatuses(string $recipientType, int $recipientId): array` – zentralisierte, einheitliche Quelle für UI-Filterung und Validierung; liefert `array<int, string>` mit den normalisierten Statuswerten:
    * Stelle (`position`): `'soll'` (im Sollkonzept) oder `'pending'` (offener Stellenantrag), wobei `'soll'` Vorrang hat.
    * Einzelperson (`user`): `'active'` (aktive Berechtigung) oder `'pending'` (`pending_provisioning`), wobei `'active'` Vorrang hat.
  * `requestPositionEntitlement()`: Prüft fail-closed sowohl gegen das Sollkonzept (`irm_position_entitlements`) als auch gegen bereits laufende Stellenanträge (`findPendingPositionEntitlementIds()`).
  * `requestUserEntitlement()`: Prüft nach Validierung der Sonderrechts-Begründung fail-closed gegen bereits aktive oder anstehende Berechtigungen des Zielbenutzers (`active` / `pending_provisioning`) und weist Duplikate mit sprechender, lokalisierter `ValidationException` ab.
* **Audit-Trail:** Bestehende atomare Audit-Log-Einträge (`irm_position_access_requested`, `irm_access_requested`) bleiben unverändert; abgewiesene Duplikat-Anträge lösen keine Ticket- oder Zuweisungsanlage aus.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** sowie [`docs/gui_guidelines.md`](../gui_guidelines.md):

* **Web-Controller (`App\Controllers\Irm\AccessRequestController`) & Routen (`app/Config/routes.php`):**
  * `GET /irm/request` (`index`) – unveränderter Einstieg inkl. `?ci_id=`-Vorauswahl (gefiltert auf CIs mit aktiven Berechtigungen).
  * `GET /irm/request/recipient-entitlements` (`recipientEntitlements`, `can:irm.catalog.request`, `module:irm`) – neuer Read-Only-JSON-Endpunkt (`Response::jsonSuccess` / `Response::jsonError`), liefert für `recipient_type` (`position` | `user`) und `recipient_id` (`> 0`) den tagesaktuellen Status bestehender/beantragter Berechtigungen ohne Voll-Dump im HTML-DOM.
  * `POST /irm/request` (`store`) – unverändert, profitiert automatisch von den geschärften Fail-Closed-Duplikatprüfungen in `IrmService`.
* **View (`views/irm/request_index.php`) & ES6-Modul (`public/assets/js/modules/irm.js`):**
  * Neue Schrittreihenfolge:
    1. **Berechtigungsempfänger:** Standard *Organisatorische Stelle* (Dropdown startet leer); bei Wechsel auf *Einzelperson (Sonderrecht / Ausnahme)* bleibt *„Für mich selbst beantragen“* vorausgewählt, lädt sofort die eigenen Rechte und entsperrt Schritt 2; der kompakte Warnhinweis bleibt in Schritt 1.
    2. **Anwendung / System (CI):** Zunächst `disabled`, bis Schritt 1 gewählt ist; Anwendungen ohne verbleibende freie Rechte bleiben sichtbar, werden jedoch ausgegraut (`disabled`) mit Zusatz *(alle Rechte vorhanden)* markiert. Eine übergebene `?ci_id=`-Vorauswahl wird nach Wahl in Schritt 1 übernommen, sofern noch freie Rechte existieren.
    3. **Gewünschte Berechtigung / Rolle:** Erst aktiv nach Wahl in Schritt 1 und 2; gliedert sich per `<optgroup>` (nativ unterstützt durch `SearchableSelect`) in verfügbare Berechtigungen oben und eine abgetrennte, ausgegraute (`disabled`) Gruppe bereits vorhandener/beantragter Rechte darunter mit Statuszusatz (`[Im Sollkonzept]`, `[Bereits aktiv]`, `[Bereits beantragt]`).
    4. **Gültigkeitsdauer:** Unverändert (*Dauerhaft* vs. *Befristet bis Stichtag*).
    5. **Fachliche Begründung:** Enthält die *Fachliche Begründung* und blendet bei Auswahl *Einzelperson* direkt hier das Pflichtfeld *Gesonderte Begründung für das Sonderrecht (Ausnahme)* ein.
  * Strikte Einhaltung aller GUI-Richtlinien (keine Inline-Skripte/-Styles, keine `#hex`-Farben, 100 % DE-/EN-i18n über `lang/{de,en}/{irm,js}.php`, `AbortController` gegen Race-Conditions bei schnellem Empfängerwechsel).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** `GET /irm/request/recipient-entitlements` prüft `AuthMiddleware`, `can:irm.catalog.request`, `module:irm` sowie `Session::get('user_id') > 0`; keine `user_id = 1`- oder `ADMIN`-Fallbacks.
- [x] **Eingabevalidierung & Fehlerbehandlung:** Strikte Allowlist für `recipient_type` (`position` | `user`), ganzzahlige Validierung `recipient_id > 0` und Existenzprüfung (`400` / `404` als einheitliches JSON-Envelope).
- [x] **Multi-DBMS & SQL-Sicherheit:** Ausschließlich Prepared Statements mit eindeutigen PDO-Parametern, kein `JSON_EXTRACT`, kein dynamischer SQL-Aufbau.
- [x] **XSS & CSP:** Alle Optionen im Frontend werden über `document.createElement` + `.textContent` aufgebaut (kein `innerHTML` mit Nutzdaten); `data-*`-JSON-Attribute werden mit `JSON_HEX_*` und `e()` escaped; keine Inline-Skripte oder Inline-Event-Handler.
- [x] **Keine Voll-Offenlegung im HTML-Quelltext:** Bestehende Zuweisungen werden bedarfsgesteuert für den jeweils gewählten Empfänger über den JSON-Endpunkt geladen statt als Gesamttabelle im HTML-Markup.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Dateien.
- [x] Neue Schrittreihenfolge (1. Empfänger → 2. Anwendung → 3. Berechtigung → 4. Gültigkeit → 5. Begründung inkl. bedingter Sonderrechts-Begründung) in `views/irm/request_index.php` und `public/assets/js/modules/irm.js`.
- [x] Dynamische Filterung & Optgroup-Darstellung in Schritt 2 und 3 via `GET /irm/request/recipient-entitlements` für Stellen (Sollkonzept + offene Anträge) und Einzelpersonen (`active` + `pending_provisioning`).
- [x] Fail-Closed-Duplikatsprüfung in `IrmService::requestEntitlement()` für Stellen und Einzelpersonen (abgelaufene/entzogene Rechte und abgelehnte Stellenanträge bleiben wieder beantragbar).
- [x] 100 % DE-/EN-i18n-Parität, aktualisierte DE-/EN-Handbücher, `TECHNICAL_DOCUMENTATION.md`, `roadmap.md`, `CHANGELOG.md` und `FolderTree.md`.
- [x] Unit-Tests sowie `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) erfolgreich.
