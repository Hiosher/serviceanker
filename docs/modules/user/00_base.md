# Modul-Handbuch (Benutzer): 00. Anwendungs-Basis & Kernfunktionen

> **Version:** 1.6.2  
> **Zielgruppe:** Alle Rollen (Requester, Agent, Teamlead, Approver, Asset Manager, Revisor, Admin)  
> **Gültigkeitsbereich:** Fachliche Nutzung der Anwendungs-Basis & Kernfunktionen (Systemkern, immer aktiv)  
> **Verwandte Dokumente:** [Admin-Handbuch: Anwendungs-Basis](../admin/00_base.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Die **Anwendungs-Basis** bildet das Fundament von ServiceAnker. Sie stellt die Authentifizierung (inkl. Single Sign-On und Zwei-Faktor-Authentifizierung), das persönliche Benutzerprofil, die Stellvertreter- und Benachrichtigungssteuerung, das rollenadaptive Dashboard, die globale Spotlight-Suche (`Strg + K`), individuelle Topbar-Schnellzugriffe, das zentrale Dokumentations-Center, den Daten-Import/Export sowie das revisionssichere Audit-Log bereit.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Anmeldung, SSO & Abmeldung** | `/login`, `/logout`, `/auth/oidc/*` | `AuthController` | Alle Benutzer |
| **Kennwort vergessen & Reset** | `/password-reset`, `/password-reset/confirm` | `PasswordResetController` | Alle Benutzer (lokale Konten) |
| **Persönliches Profil, Standort & Geräte** | `/profile`, `/profile/location` | `ProfileController` | Alle Benutzer |
| **Standorte & Räume (Hierarchie)** | `/locations`, `/api/locations/active` | `LocationController`, `LocationApiController` | Agent, Teamlead, Asset Manager, Revisor, Admin (bzw. Facility-Rollen) |
| **Sprachauswahl & Lokalisierung** | `/locale`, `/i18n/{locale}.js` | `LocaleController` | Alle Benutzer & Gäste |
| **Corporate-Design-Stylesheet** | `/appearance/custom-scheme.css` | `AppearanceController` | Alle Benutzer & Gäste |
| **Zwei-Faktor-Authentifizierung (TOTP)** | `/profile/mfa` | `ProfileMfaController` | Alle Benutzer |
| **Benachrichtigungs-Präferenzen** | `/profile/notifications` | `ProfileNotificationController` | Alle Benutzer |
| **Persönliche Stellvertreter-Regelung** | `/profile/deputies` | `ProfileDeputyController` | Alle Benutzer (insb. Approver) |
| **Haupt-Dashboard (Startseite)** | `/` | `DashboardController` | Alle Benutzer |
| **Globale Spotlight-Suche (`Strg+K`)** | `/api/search/global` | `GlobalSearchController` | Alle Benutzer |
| **Topbar-Schnellzugriffe (Pins)** | `/api/quick-links/*` | `UserQuickLinkController` | Alle Benutzer |
| **Dokumentations-Center** | `/documentation`, `/documentation/user`, `/documentation/admin` | `DocumentationController` | Alle Benutzer |
| **Datenverwaltung (Import & Export)** | `/data`, `/data/export`, `/data/import` | `DataManagementController` | Agent, Teamlead, Asset Manager, Admin |
| **Revisionssicheres Audit-Log** | `/audit`, `/audit/export` | `AuditLogController` | Revisor, Admin |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Das ITIL-Rollenmodell (RBAC)
ServiceAnker steuert sämtliche Navigationspunkte, Schaltflächen und Datenansichten über ein feingranulares, rollenbasiertes Berechtigungskonzept (`App\Enums\UserRole`):
* **Requester (Melder / Endanwender):** Erstellt Störungen, Serviceanfragen, Berechtigungs- oder Beschaffungsanträge, verfolgt eigene Vorgänge und gibt Feedback.
* **Agent (Support-Bearbeiter):** Bearbeitet Tickets und Fachvorgänge in den ihm zugewiesenen Service-Centern, pflegt CIs und verfasst Wissensartikel.
* **Teamlead (Teamleiter):** Überwacht Warteschlangen, SLA-Eskalationen und Kennzahlen, koordiniert Zuweisungen und erteilt Führungsfreigaben.
* **Approver (Freigabeberechtigter / CAB):** Entscheidet über Genehmigungsanträge in Service Requests, Changes (CAB), IRM-Rezertifizierungen und Beschaffungs-Gates.
* **Asset Manager:** Verantwortet die CMDB, Inventur-Scans, Lizenz- und Vertragsdaten sowie Go-Live-Transitionen.
* **Revisor (Auditor):** Besitzt systemweiten, strikt schreibgeschützten Lesezugriff (Read-Only) auf sämtliche Fachmodule und das unveränderliche Audit-Log.
* **Admin (Systemadministrator):** Konfiguriert Systemeinstellungen, Rollen, Schnittstellen, Workflows und Module (siehe [Admin-Handbuch Basis](../admin/00_base.md)).

### 2.2 Authentifizierung & Deeplink-Erhalt (Post-Login-Redirect)
* **Lokale Anmeldung & LDAP/Active Directory:** Prüfung gegen die interne Datenbank oder zentrales Unternehmensverzeichnis.
* **Enterprise Single Sign-On (OIDC / OAuth 2.0):** Direkte Anmeldung über Identity Provider wie Microsoft Entra ID, Keycloak oder Okta mit PKCE-Schutz.
* **Zwei-Faktor-Authentifizierung (TOTP nach RFC 6238):** Schutz des Kontos durch 6-stellige Einmalcodes sowie 8 persönliche Notfall-Recovery-Codes (`xxxx-xxxx`).
* **Nahtloser Deeplink-Erhalt:** Rufst du einen Direktlink aus einer E-Mail auf (z. B. `/tickets/1042` oder `/app-procurement/18`), speichert ServiceAnker die Zieladresse sicher in der Sitzung und leitet dich nach erfolgreichem Login (inkl. MFA-Schritt) automatisch direkt zum Vorgang weiter.

### 2.3 Barrierefreie Dialoge & Toast-System
ServiceAnker verzichtet vollständig auf native Browser-Dialoge:
* **Modale Bestätigungsfenster (`modal.js`):** Kritische Aktionen öffnen einen barrierefreien Dialog im ServiceAnker-Design. Bei Lösch- oder destruktiven Aktionen liegt der initiale Fokus zum Schutz vor Fehlbedienungen auf *„Abbrechen“* (`Esc` schließt den Dialog).
* **Einheitliche Toast-Meldungen & Scroll-Erhalt:** Sämtliche Rückmeldungen zu deinen Aktionen (Erfolg, Hinweis, Warnung, Fehler) erscheinen durchgängig rechts unten am Bildschirmrand (mobil vollflächig unten). Erfolg, Info und Warnung blenden mit Fortschrittsbalken automatisch wieder aus (Hover/Fokus pausiert), Fehlermeldungen bleiben bis zum manuellen Schließen sichtbar; ab drei Meldungen erscheint zusätzlich *„Alle schließen“*. Bei Aktionen in gescrollten Ansichten oder breiten Tabellen bleibt deine aktuelle Scroll-Position beim Neuladen derselben Seite automatisch erhalten.
* **Tabellen-Paginierung & Tabellen-Vollbildmodus:** In paginierten Datentabellen kannst du neben der automatischen Seitengröße (**„Auto“**) und festen Zeilenanzahlen (`25 / 50 / 100`) direkt über **„Vollbild“** in der Paginierungsleiste in einen leicht eingerückten Fokusmodus wechseln – mit fixiertem Tabellenkopf, internem Scrollen, kompakter Kopfzeile, einklappbarer Filterleiste (inkl. Aktiv-Zähler) und flackerfreiem Blättern. Der Modus bleibt im Tab auch beim Filtern und bei Browser-Zurück von Detailseiten aktiv und lässt sich jederzeit per **„Vollbild beenden“** oder `Esc` schließen.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für alle Benutzer: Konto, Darstellungsmodus, MFA, Benachrichtigungen & Stellvertreter
1. **Passwort & Darstellungsmodus (Dark-Mode) anpassen (`/profile`):**
   * Klicke oben rechts auf das Benutzer-Symbol: Direkt im Dropdown-Menü kannst du über den 3-Wege-Schalter (**System**, **Hell**, **Dunkel**) den Helligkeitsmodus sofort ohne Seiten-Reload wechseln (Standard ist *System*, wodurch ServiceAnker automatisch der Einstellung deines Betriebssystems folgt). Das übergeordnete Corporate-Farbschema der Plattform wird zentral durch deinen Systemadministrator in den Systemeinstellungen vorgegeben, über `AppearanceController` (`/appearance/custom-scheme.css`) ausgeliefert und passt sich automatisch an deinen gewählten Helligkeitsmodus an.
   * Wähle **Mein Profil & Kennwort** (`/profile`), um den Darstellungsmodus oder deine Anzeigesprache (`LocaleController`) einzusehen bzw. anzupassen, deinen freiwilligen **Arbeitsplatz-Standort** zu pflegen (für schnellere Vor-Ort-Hilfe bei Störungen), deine aktuell persönlich zugewiesenen Geräte inkl. 1-Klick-Störungsmeldung einzusehen oder dein Kennwort zu aktualisieren.
2. **Zwei-Faktor-Authentifizierung aktivieren (`/profile/mfa`):**
   * Öffne im Profil den Bereich **Zwei-Faktor-Authentifizierung (MFA)**.
   * Scanne den angezeigten QR-Code mit deiner Authenticator-App (z. B. Microsoft/Google Authenticator, Bitwarden).
   * Trage den 6-stelligen Bestätigungscode ein und sichere die 8 angezeigten **Recovery-Codes** an einem geschützten Ort.
3. **E-Mail-Benachrichtigungen steuern (`/profile/notifications`):**
   * Wähle oben eines der **1-Klick-Presets** (*Nur Notfälle & Zuweisungen*, *Standard / Meine Vorgänge*, *Vollständiger Feed* oder *Keine E-Mails*) oder aktiviere/deaktiviere einzelne Ereignisse pro Modul per Schalter.
   * *Hinweis:* Sicherheitsrelevante System-E-Mails (z. B. Passwort-Reset) sind als Pflichtbenachrichtigungen fest verankert.
4. **Stellvertreter für Abwesenheiten hinterlegen (`/profile/deputies`):**
   * Öffne **Mein Profil → Stellvertreter**.
   * Wähle einen aktiven Kollegen aus, definiere optional den Zeitraum (*Gültig von / Gültig bis*) und klicke auf **Stellvertreter hinzufügen**.
   * Während des aktiven Zeitraums sieht dein Stellvertreter alle dir zugewiesenen Freigaben und kann diese revisionssicher mit dem Vermerk *(in Vertretung)* entscheiden.

### 3.2 Produktivitätswerkzeuge in der Topbar nutzen
1. **Globale Spotlight-Suche (`Strg + K`):**
   * Drücke an beliebiger Stelle **`Strg + K`** (bzw. `Cmd + K`).
   * Tippe mindestens 2 Zeichen ein (z. B. Ticketnummer `INC#2026`, Hostname `srv-db01` oder ein Stichwort).
   * Navigiere mit den Pfeiltasten `↑`/`↓` durch die nach Modulen gruppierten Treffer und öffne den Eintrag mit `Enter`.
2. **Persönliche Schnellzugriffe anheften (`UserQuickLinkController`):**
   * Klicke in der Topbar neben dem aktuellen Seitentitel auf das Stecknadel-Symbol (**Anheften**), um die aktuelle Ansicht (inkl. aktiver Filterparameter!) als Schnellzugriffs-Chip in deiner Topbar zu speichern (max. 8 Einträge).
   * Über das **`+`**-Symbol am Ende der Schnellzugriffsleiste kannst du Titel, Icon und Reihenfolge deiner Pins jederzeit anpassen.

### 3.3 Für Bearbeiter & Spezialisten: Geführter Daten-Import & Export (`/data`)
1. **Daten exportieren (`/data/export`):**
   * Wähle den Zielbereich (z. B. *CMDB Assets*, *IRM Soll-Berechtigungen*, *Tickets*) sowie das Format (**CSV** oder **JSON**) und eine optionale Mapping-Vorlage.
   * Klicke auf **Export starten**, um die Datei herunterzuladen.
2. **Daten importieren mit Dry-Run (`/data/import`):**
   * Lade deine CSV- oder JSON-Datei hoch und wähle die passende Import-Vorlage sowie den Transaktionsmodus (*All-or-Nothing* vs. *Best-Effort*).
   * **Stufe 2 (In-Memory Dry-Run):** Prüfe die Validierungsvorschau. Fehlerhafte Zeilen werden mit exakter Ursachenbeschreibung markiert, bevor Daten in die Datenbank geschrieben werden.
   * **Stufe 3 (Ausführung):** Bestätige den Import. Die Quelldatei wird revisionssicher archiviert.

### 3.4 Für Revisoren & Auditoren: Revisionsprüfung im Audit-Log (`/audit`)
1. Öffne über die linke Seitenleiste den Menüpunkt **Audit-Log** (`/audit`).
2. Filtere den chronologischen Append-Only-Stream nach **Entitätstyp** (z. B. `ticket`, `cmdb_ci`, `role`, `module_setting`), **Aktion**, **Akteur** oder **Zeitraum**.
3. Öffne die Detailansicht eines Eintrags, um die strukturierten JSON-Differenzen (`old_values` vs. `new_values`) mit Millisekunden-Zeitstempel (`TIMESTAMP(3)`) zu vergleichen.
4. Nutze **CSV-/JSON-Export** (`/audit/export`), um Prüfungsnachweise für ISO 27001, BSI IT-Grundschutz oder Jahresabschlussprüfungen zu sichern.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Dynamische Modul-Integration (`NavigationService`):** Die Anwendungs-Basis prüft bei jedem Seitenaufruf, welche Fachmodule aktiv sind, und blendet Menüpunkte, Dashboard-Widgets (`navigation_tiles`), Suchkategorien in `Strg + K` sowie Handbücher deaktivierter Module automatisch aus.
* **Zentrales Benachrichtigungs-Routing (`NotificationPreferenceService`):** Alle Fachmodule übergeben ihre E-Mail-Ereignisse an die zentrale Benachrichtigungsweiche der Anwendungs-Basis, die anhand deiner Einstellungen unter `/profile/notifications` entscheidet, ob eine Mail in die Versand-Queue eingereiht wird.
* **Universelles Stellvertreter-Prinzip (`UserDeputyService`):** In `/profile/deputies` gepflegte Vertretungen wirken modulübergreifend für Service-Request-Genehmigungen, Change-Freigaben und Beschaffungs-Gates.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Tipp – Gefilterte Arbeitslisten anpinnen:** Wenn du als Bearbeiter häufig eine bestimmte Ticket-Filterung benötigst (z. B. *Status = Neu* und *Service-Center = IT Service Desk*), stelle die Filter ein und klicke oben in der Topbar auf das Pin-Icon. So erreichst du exakt diese Queue künftig mit einem einzigen Klick.
* **Warum kann ich mein Passwort unter `/profile` nicht ändern?**  
  Wenn dein Benutzerkonto über **LDAP / Active Directory** oder **OIDC Single Sign-On** verwaltet wird, erfolgt die Kennwortpflege zentral im Identity Provider deines Unternehmens.
* **Was passiert, wenn ich meinen zweiten Faktor (Smartphone) verloren habe?**  
  Nutze beim Login einen deiner 8 persönlichen **Recovery-Codes**. Falls auch diese nicht mehr vorliegen, kann ein Systemadministrator deinen MFA-Status nach Identitätsprüfung zurücksetzen.
* **Warum sehe ich als Revisor keine Speichern- oder Löschen-Buttons?**  
  Die Rolle *Revisor* wird auf Controller- und Service-Ebene strikt im Read-Only-Modus betrieben, damit bei Audits keinerlei versehentliche Datenänderungen stattfinden können.
