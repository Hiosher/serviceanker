# Modul-Handbuch (Benutzer): 14. SCIM 2.0 Identity Provisioning

> **Version:** 1.2.0  
> **Zielgruppe:** Alle Benutzer (Automatisch verwaltete Cloud-Identitäten), Teamlead, Revisor, Admin  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::SCIM` (`scim`)  
> **Verwandte Dokumente:** [Admin-Handbuch: SCIM 2.0](../admin/14_scim.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **SCIM 2.0 Identity Provisioning (`scim`)** stellt eine standardisierte Enterprise-Schnittstelle nach **RFC 7643 und RFC 7644** bereit, über die Cloud-Identity-Provider (wie **Microsoft Entra ID / Azure AD**, **Okta**, **OneLogin** oder **Keycloak**) Benutzerkonten, Profildaten, Abteilungszuordnungen und Gruppenmitgliedschaften vollautomatisch in Echtzeit an ServiceAnker übertragen.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Persönliches Profil (SCIM-synchronisierte Attribute)** | `/profile` | `ProfileController` | Alle Benutzer |
| **SCIM 2.0 ServiceProviderConfig & Schemas** | `/api/scim/v2/ServiceProviderConfig`, `/api/scim/v2/Schemas` | `ScimApiController` | Cloud-IdP (Automatisierter Dienst) |
| **SCIM 2.0 Users & Groups Endpunkte** | `/api/scim/v2/Users`, `/api/scim/v2/Groups` | `ScimApiController` | Cloud-IdP (Automatisierter Dienst) |
| **Revisionsprüfung von SCIM-Vorgängen** | `/audit` | `AuditLogController` | Revisor, Admin |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Was bedeutet SCIM-Provisionierung für Anwender und Führungskräfte?
Wenn in deinem Unternehmen `SystemModule::SCIM` aktiv ist, ist dein zentraler Cloud-Identity-Provider (z. B. Microsoft Entra ID) das **führende Quellsystem (Single Source of Truth)** für deinen Benutzerlebenszyklus in ServiceAnker:
* **Joiner (Neueintritt):** Sobald dein Konto in der Personalabteilung / im Cloud-IdP angelegt und der ServiceAnker-Enterprise-App zugewiesen wird, existiert dein ServiceAnker-Profil automatisch – noch bevor du dich zum ersten Mal anmeldest. So können Vorgesetzte oder Kollegen bereits vor deinem ersten Arbeitstag Ausstattung oder Berechtigungen für dich beantragen.
* **Mover (Abteilungs- oder Namensänderung):** Ändert sich dein Nachname, deine E-Mail-Adresse, deine Abteilung oder deine Gruppenzugehörigkeit im IdP, aktualisiert SCIM diese Daten im Hintergrund automatisch in ServiceAnker.
* **Leaver (Austritt / Sperrung):** Wird ein Konto im Cloud-IdP deaktiviert (`active: false`), sperrt ServiceAnker den Zugang binnen Sekunden, invalidiert aktive Sitzungen und schützt das System vor unbefugtem Zugriff.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Endanwender (Requester & Bearbeiter): Umgang mit SCIM-verwalteten Profilen (`/profile`)
1. **Profildaten einsehen (`/profile`):**
   * Öffne über die Topbar **Mein Profil**.
   * Du siehst dort deinen synchronisierten Anzeigenamen, deine E-Mail-Adresse, deine zugewiesene Systemrolle sowie deine externe Identitätskennung (`external_id`).
2. **Änderungswünsche bei Stammdaten:**
   * Da Name, E-Mail-Adresse und Aktivierungsstatus führend aus dem zentralen Verzeichnisdienst stammen, werden Korrekturen (z. B. nach Namensänderung) zentral über HR bzw. das Identity-Team im Identity Provider vorgenommen und automatisch nach ServiceAnker übertragen.
3. **Individuelle Einstellungen in ServiceAnker pflegen:**
   * Unabhängig von SCIM kannst du deine persönlichen **Benachrichtigungs-Präferenzen** (`/profile/notifications`), deine **Stellvertreter** (`/profile/deputies`) und deine **Topbar-Schnellzugriffe** jederzeit frei in ServiceAnker verwalten.

### 3.2 Für Revisoren & Auditoren: Überprüfung automatisierter Identitätsprozesse (`/audit`)
1. Öffne das **Audit-Log (`/audit`)** und filtere nach den Entitätstypen `user`, `scim_user` oder `scim_group`.
2. Jede durch den Cloud-IdP ausgelöste Kontoerstellung (`scim.user.created`), Attributänderung (`scim.user.updated`), Gruppenzuweisung (`scim.group.patched`) oder Sofort-Deaktivierung (`scim.user.deactivated`) ist mit Millisekunden-Zeitstempel und Vorher-/Nachher-Werten revisionssicher dokumentiert.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **OIDC Single Sign-On (`00_base`):** SCIM 2.0 ergänzt OIDC-SSO ideal: Während OIDC die Anmeldung beim Klick auf *„Mit SSO anmelden“* durchführt, sorgt SCIM dafür, dass alle Benutzer und Gruppen auch ohne vorherigen Login stets aktuell in Datenbank, Genehmigungslisten und Stellvertreter-Auswahlfeldern vorhanden sind.
* **Identity & Rights Management (`04_irm`):** Über SCIM synchronisierte Gruppen und Benutzerattribute stehen unmittelbar für Berechtigungsanträge und Rezertifizierungskampagnen zur Verfügung.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Warum erscheint ein neuer Mitarbeiter bereits in der Benutzerauswahl für Tickets und Anträge, obwohl er sich noch nie angemeldet hat?**  
  Genau das ist der große Vorteil von SCIM 2.0 gegenüber reinem Just-in-Time-SSO: Das Konto wird durch den Cloud-IdP vorab bereitgestellt (*Pre-Provisioning*), sodass Onboarding-Tickets und Berechtigungsanträge sofort auf den neuen Mitarbeiter gebucht werden können.
* **Wo wird die technische SCIM-Anbindung (Bearer-Tokens, Attribut-Mapping) konfiguriert?**  
  Die Token-Verwaltung und Überwachung erfolgt durch Systemadministratoren unter `/admin/scim` (siehe [Admin-Handbuch SCIM 2.0](../admin/14_scim.md)).
