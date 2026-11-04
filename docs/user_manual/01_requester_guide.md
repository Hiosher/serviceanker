# ServiceAnker – Leitfaden für Endanwender & Ticketersteller (Self-Service)

> **Version:** 1.0 Enterprise Edition  
> **Zielgruppe:** Endanwender, Kunden, Melder (Requester), Mitarbeiter im Self-Service-Portal  
> **Gültigkeitsbereich:** Self-Service, Incident-Meldung, Katalogbestellungen, Statusverfolgung, Wissensdatenbank & Feedback

---

## Inhaltsverzeichnis

1. [Erste Schritte & Grundlagen](#1-erste-schritte--grundlagen)
   - 1.1 [Anmeldung & Abmeldung](#11-anmeldung--abmeldung)
   - 1.2 [Kennwort vergessen & Kennwort zurücksetzen](#12-kennwort-vergessen--kennwort-zurücksetzen)
   - 1.3 [Eigenes Profil & Kennwort ändern](#13-eigenes-profil--kennwort-ändern)
   - 1.4 [Zwei-Faktor-Authentifizierung (MFA / TOTP) einrichten](#14-zwei-faktor-authentifizierung-mfa--totp-einrichten)
   - 1.5 [Modulare Benachrichtigungs-Präferenzen (E-Mail-Steuerung)](#15-modulare-benachrichtigungs-präferenzen-e-mail-steuerung)
   - 1.6 [Persönliche Stellvertreter-Regelung (Freigaben & Abwesenheiten)](#16-persönliche-stellvertreter-regelung-freigaben--abwesenheiten)
   - 1.7 [Topbar-Ergonomie: Globale Schnellsuche (Strg + K) & Individuelle Favoriten (F-040)](#17-topbar-ergonomie-globale-schnellsuche-strg--k--individuelle-favoriten-f-040)
   - 1.8 [Barrierefreie Bestätigungsdialoge & Benachrichtigungen (F-041)](#18-barrierefreie-bestätigungsdialoge--benachrichtigungen-f-041)
2. [Universelle Auftrags- & Antragsverwaltung (/orders)](#2-universelle-auftrags---antragsverwaltung-orders)
3. [Störung melden (Incident) mit Smart-Search Ticket Deflection](#3-störung-melden-incident-mit-smart-search-ticket-deflection)
   - 3.1 [Schritt-für-Schritt-Anleitung](#31-schritt-für-schritt-anleitung)
   - 3.2 [Einheitliches Ticketnummern-Format](#32-einheitliches-ticketnummern-format)
4. [Serviceanfrage stellen (Service Request über Katalog)](#4-serviceanfrage-stellen-service-request-über-katalog)
5. [Eigene Tickets einsehen & verfolgen](#5-eigene-tickets-einsehen--verfolgen)
   - 5.1 [Bedeutung der Ticket-Status](#51-bedeutung-der-ticket-status)
   - 5.2 [Suchen & Filtern eigener Vorgänge](#52-suchen--filtern-eigener-vorgänge)
6. [Mit dem Support kommunizieren (Kommentare & E-Mail)](#6-mit-dem-support-kommunizieren-kommentare--e-mail)
7. [Dateianhänge hochladen & herunterladen](#7-dateianhänge-hochladen--herunterladen)
8. [Lösung bestätigen oder Ticket wiedereröffnen](#8-lösung-bestätigen-oder-ticket-wiedereröffnen)
9. [Zufriedenheitsbewertung abgeben (CSAT)](#9-zufriedenheitsbewertung-abgeben-csat)
10. [Wissensdatenbank & FAQ nutzen](#10-wissensdatenbank--faq-nutzen)
11. [Öffentliche Statusseite bei Systemstörungen prüfen](#11-öffentliche-statusseite-bei-systemstörungen-prüfen)
12. [Neue Berechtigungen beantragen (IRM)](#12-neue-berechtigungen-beantragen-irm)
13. [Häufige Fragen & Antworten (FAQ für Melder)](#13-häufige-fragen--antworten-faq-für-melder)

---

## 1. Erste Schritte & Grundlagen

### 1.0 Das Dashboard im Überblick (`DashboardController`, `/`)
Nach der Anmeldung empfängt Sie Ihr persönliches Dashboard:
* **Offene Tickets & Aufträge:** Direkter Schnellüberblick über Ihre laufenden Störungsmeldungen und Bestellungen.
* **Wissens-Suchleiste:** Schneller Einstieg in Wissensdatenbank und Self-Service.
* **Systemstatus:** Schnelle Übersicht über den aktuellen Betriebszustand der IT-Dienste.

### 1.1 Anmeldung & Abmeldung (`AuthController`, `/login`, `/logout`)
* Rufen Sie die Startseite der Web-Anwendung auf (`/login`, verarbeitet durch `AuthController`).
* Tragen Sie Ihren **Benutzernamen** (oder Ihre E-Mail-Adresse) und Ihr **Passwort** ein.
* Ist für Ihr Konto die Zwei-Faktor-Authentifizierung (MFA) aktiviert, werden Sie nach dem Klick auf *„Anmelden“* zur Eingabe des 6-stelligen TOTP-Einmalcodes aus Ihrer Authenticator-App (z. B. Google Authenticator, Microsoft Authenticator) aufgefordert.
* Zum Abmelden klicken Sie oben rechts auf Ihren Benutzernamen und wählen **„Abmelden“** (`/logout`).

### 1.2 Kennwort vergessen & Kennwort zurücksetzen (`PasswordResetController`, `/password-reset`)
* Klicken Sie auf der Login-Seite auf den Link **„Passwort vergessen?“** (`/password-reset`, gesteuert durch `PasswordResetController`).
* Geben Sie Ihre registrierte geschäftliche E-Mail-Adresse ein und bestätigen Sie das Formular.
* Sie erhalten eine E-Mail mit einem kryptografisch sicheren, zeitlich befristeten Rücksetz-Link (Standard: 60 Minuten gültig).
* Öffnen Sie den Link, vergeben Sie ein neues sicheres Kennwort und melden Sie sich erneut an.
* *Hinweis aus Sicherheitsgründen:* Die Bestätigungsmeldung wird auch dann angezeigt, wenn die E-Mail-Adresse nicht existiert (Schutz vor Benutzer-Enumeration).

### 1.3 Eigenes Profil & Kennwort ändern (`ProfileController`, `/profile`)
Über das Profil-Menü oben rechts (`/profile`, `ProfileController`):
* **Stammdaten einsehen:** Benutzername, Vor- und Nachname, E-Mail-Adresse und zugewiesene Organisationseinheit.
* **Passwort ändern:** Geben Sie Ihr aktuelles Kennwort sowie das gewünschte neue Kennwort ein (Mindestlänge und Komplexitätsvorgaben beachten).

### 1.4 Zwei-Faktor-Authentifizierung (MFA / TOTP) einrichten (`ProfileMfaController`, `/profile/mfa`)
* Wechseln Sie im Profil in den Reiter **Zwei-Faktor-Authentifizierung** (`/profile/mfa`, `ProfileMfaController`).
* Scannen Sie den angezeigten QR-Code mit Ihrer Authenticator-App auf Ihrem Smartphone ein.
* Tragen Sie den aktuellen 6-stelligen Code zur Verifikation ein und bestätigen Sie die Aktivierung.
* **Wichtig:** Notieren und sichern Sie die angezeigten Backup-Codes an einem sicheren Ort, falls Sie Ihr Mobilgerät verlieren.

### 1.5 Modulare Benachrichtigungs-Präferenzen (E-Mail-Steuerung) (`ProfileNotificationController`, `/profile/notifications`)
Unter **Profil → Benachrichtigungen** (`/profile/notifications`, `ProfileNotificationController`) legen Sie fest, zu welchen Ereignissen Sie E-Mails erhalten möchten:
* **Ticket-Statusänderungen:** Benachrichtigung, wenn Ihr Ticket in Bearbeitung genommen, pausiert oder gelöst wurde.
* **Neue Kommentare des Supports:** E-Mail-Kopie aller öffentlichen Rückfragen der IT.
* **Lösungsbestätigung & Feedback:** Einladung zur Bewertung des Service-Erlebnisses.
* Sie können jede Kategorie granular an- oder abwählen.

### 1.6 Persönliche Stellvertreter-Regelung (Freigaben & Abwesenheiten) (`ProfileDeputyController`, `/profile/deputies`)
Unter **Profil → Stellvertreter** (`/profile/deputies`, `ProfileDeputyController`):
* Hinterlegen Sie für Zeiten von Urlaub, Dienstreisen oder Krankheit eine vertretende Person.
* Während des definierten Zeitraums werden an Sie gerichtete Genehmigungen und Benachrichtigungen automatisch auch der Stellvertretung zur Entscheidung vorgelegt.

### 1.7 Topbar-Ergonomie: Globale Schnellsuche (Strg + K) & Individuelle Favoriten (F-040) (`GlobalSearchController`, `UserQuickLinkController`)
* **Globale Schnellsuche (`Strg + K` oder Klick auf die Lupe):**
  * Gesteuert über den `GlobalSearchController` (`/api/search/global`). Öffnet ein Spotlight-Suchfeld, in dem Sie in Echtzeit nach Ticketnummern (z. B. `INC#2026-10-27-0001`), Wissensartikeln, Bestellungen oder Menüpunkten suchen können.
* **Individuelle Schnellzugriffe (Pins):**
  * Verwaltet über `UserQuickLinkController` (`/api/quick-links/*`). Über das Pin-Symbol in Tabellen und Formularen können Sie häufig genutzte Ansichten an Ihre persönliche Kopfzeile anheften, um sie mit einem Klick zu erreichen.

### 1.8 Barrierefreie Bestätigungsdialoge & Benachrichtigungen (F-041)
* Das System nutzt standardkonforme, barrierefreie Modaldialoge mit Tastaturunterstützung (`Escape` zum Schließen, `Enter` zur Bestätigung).
* Bestätigungen und Hinweismeldungen erscheinen als dezente Toast-Nachrichten oben rechts und verschwinden nach wenigen Sekunden selbstständig.

---

## 2. Universelle Auftrags- & Antragsverwaltung (`OrderController`, `/orders`)

Wenn in Ihrer ServiceAnker-Instanz das klassische Helpdesk-Ticketing deaktiviert oder auf reinen IRM-Betrieb umgestellt ist, tritt an die Stelle des Menüpunkts **Tickets** der schlanke Bereich **Aufträge** (`OrderController`, `/orders`):
* **Meine Aufträge & Rechte:** Vollständige Übersicht aller von Ihnen beantragten Berechtigungen, Herkunft (Sollkonzept vs. Direktantrag) und Bearbeitungsstatus.
* **Neuer Antrag:** Über den Button *„Neuer Antrag / Berechtigung anfordern“* gelangen Sie direkt in den Berechtigungskatalog (`/irm/request`).
* **Verlauf & Audit-Transparenz:** Nachvollziehbarkeit, wer Ihren Antrag genehmigt oder freigegeben hat.

---

## 3. Störung melden (Incident) mit Smart-Search Ticket Deflection

Eine Störung (Incident) liegt vor, wenn ein bestehender IT-Dienst unterbrochen ist oder fehlerhaft arbeitet (z. B. Monitor bleibt schwarz, Druckauftrag schlägt fehl, VPN bricht ab).

### 3.1 Schritt-für-Schritt-Anleitung
1. Klicken Sie in der Hauptnavigation auf **Tickets → Störung melden** (`/tickets/create-incident`).
2. Wählen Sie das zuständige **Service-Center** (z. B. *IT Service Desk*).
3. Geben Sie einen aussagekräftigen **Titel** ein (z. B. *„Drucker im 2. OG druckt streifig“*).
4. **Smart-Search Ticket Deflection (Live-Lösungssuche):**
   * Bereits während des Tippens durchsucht das System im Hintergrund die Wissensdatenbank nach passenden Artikeln.
   * Erscheint ein treffender Vorschlag, klicken Sie darauf, um die Anleitung sofort einzusehen.
   * Hat die Anleitung geholfen? Klicken Sie auf **„Problem gelöst (kein Ticket nötig)“** – Sie sparen Wartezeit und entlasten den Support!
5. Falls keine Sofortlösung gefunden wurde:
   * Beschreiben Sie das Fehlerbild im Textfeld **Beschreibung** so präzise wie möglich.
   * Wählen Sie **Auswirkung** (*Betrifft nur mich* bis *Ganze Abteilung*) und **Dringlichkeit**.
   * Hängen Sie Screenshots oder Fehlermeldungen an (siehe [Kapitel 7](#7-dateianhänge-hochladen--herunterladen)).
6. Klicken Sie auf **„Störung absenden“**. Sie erhalten umgehend eine Bestätigung mit Ihrer Ticketnummer.

### 3.2 Einheitliches Ticketnummern-Format
In ServiceAnker werden Vorgangsnummern nach einem einheitlichen Schema geführt:
* **Incidents (Störungen):** `INC#YYYY-MM-DD-lfd.Nummer` (z. B. `INC#2026-10-27-0001`)
* **Service Requests (Anfragen & Bestellungen):** `SRQ#YYYY-MM-DD-lfd.Nummer` (z. B. `SRQ#2026-10-27-0002`)
* **Changes (Änderungen):** `CHG#YYYY-MM-DD-lfd.Nummer` (z. B. `CHG#2026-10-27-0003`)
* **IRM-Aufträge (Berechtigungen):** `IRM#YYYY-MM-DD-lfd.Nummer` (z. B. `IRM#2026-10-27-0004`)

---

## 4. Serviceanfrage stellen (Service Request über Katalog)

Eine Serviceanfrage liegt vor, wenn Sie etwas Neues bestellen, erweitern oder anfordern möchten (z. B. zusätzlicher Bildschirm, Headset, Softwarelizenz oder Gast-WLAN).

1. Klicken Sie auf **Tickets → Serviceanfrage stellen** (`/tickets/create-request`).
2. Wählen Sie die gewünschte Leistung aus den Kategorien des **Servicekatalogs**.
3. Füllen Sie die formularspezifischen Pflichtfelder aus (z. B. Begründung, Kostenstelle, Lieferort).
4. Klicken Sie auf **„Anfrage einreichen“**.
5. *Automatischer Genehmigungsprozess:* Ist für die Leistung eine Freigabe erforderlich (z. B. Budget über 50 €), wird der Antrag automatisch Ihrem disziplinarischen Vorgesetzten bzw. dem Kostenstellenleiter zur Genehmigung vorgelegt. Sie werden per E-Mail informiert, sobald die Freigabe erfolgt ist.

---

## 5. Eigene Tickets einsehen & verfolgen

Unter **Tickets** (`/tickets`) haben Sie jederzeit volle Einsicht in den Status Ihrer Vorgänge:

### 5.1 Bedeutung der Ticket-Status
| Status-Badge | Bezeichnung | Bedeutung für Sie |
| :--- | :--- | :--- |
| <span style="color:#0284c7;font-weight:bold;">Neu (New)</span> | Eingegangen | Ihr Ticket ist im System erfasst und wartet auf Erstzuweisung an ein Support-Team. |
| <span style="color:#ea580c;font-weight:bold;">In Bearbeitung</span> | In Arbeit | Ein IT-Mitarbeiter arbeitet aktiv an Ihrer Lösung. |
| <span style="color:#9333ea;font-weight:bold;">Warten auf Rückmeldung</span> | **Aktion erforderlich!** | Das IT-Team benötigt zusätzliche Auskünfte oder Testergebnisse von Ihnen. Bitte antworten Sie zeitnah! |
| <span style="color:#64748b;font-weight:bold;">Warten auf Drittanbieter</span> | Bei Partner in Prüfung | Es wird auf eine externe Zulieferung oder Entstörung durch einen Dienstleister gewartet. |
| <span style="color:#16a34a;font-weight:bold;">Gelöst (Resolved)</span> | Lösung bereitgestellt | Das IT-Team hat eine Lösung hinterlegt. Bitte prüfen Sie, ob alles funktioniert, und bestätigen Sie die Lösung. |
| <span style="color:#475569;font-weight:bold;">Geschlossen (Closed)</span> | Abgeschlossen | Der Vorgang ist endgültig erledigt. |

### 5.2 Suchen & Filtern eigener Vorgänge
* Nutzen Sie die Schnellfilter **„Nur offene Vorgänge“**, **„Warten auf meine Rückmeldung“** oder **„Gelöst / Geschlossen“**.
* Über die Suchleiste können Sie nach Stichwörtern in Betreff und Verlauf suchen.

---

## 6. Mit dem Support kommunizieren (Kommentare & E-Mail)

Sie müssen nicht zwingend im Web-Portal eingeloggt sein, um mit den Bearbeitern zu kommunizieren:
* **Über das Web-Portal:** Öffnen Sie das Ticket unter `/tickets/{id}`, scrollen Sie zum Bereich **Kommentare**, tippen Sie Ihre Antwort ein und klicken Sie auf **„Kommentar hinzufügen“**.
* **Bequem per E-Mail:** Antworten Sie einfach direkt auf die Benachrichtigungs-E-Mail Ihres Mail-Clients (z. B. Outlook). Das System parst Ihre Antwort über den E-Mail-Gateway automatisch und hängt den Text dem Ticketverlauf an.

---

## 7. Dateianhänge hochladen & herunterladen

* **Dateien anhängen:** Klicken Sie im Formular oder unter dem Kommentarfeld auf **„Datei auswählen“** oder ziehen Sie Screenshots per Drag & Drop hinein.
* **Erlaubte Formate:** Gängige Dokumenten- und Bildformate (PNG, JPG, PDF, TXT, LOG, ZIP).
* **Sicherheit:** Alle Uploads durchlaufen eine strenge serverseitige MIME-Type- und Sicherheitsprüfung.
* **Dateien herunterladen:** Klicken Sie im Ticketverlauf einfach auf den Dateinamen des gewünschten Anhangs.

---

## 8. Lösung bestätigen oder Ticket wiedereröffnen

Sobald das Support-Team Ihr Ticket auf **Gelöst (Resolved)** setzt, erhalten Sie eine Benachrichtigung mit der Lösungsbeschreibung:
* **Funktioniert alles wie gewünscht?**  
  Klicken Sie im Ticket auf die grüne Schaltfläche **„Lösung bestätigen & Ticket schließen“**. Der Vorgang wird sofort abgeschlossen.
* **Besteht das Problem weiterhin?**  
  Klicken Sie auf **„Wiedereröffnen“**, geben Sie eine kurze Begründung ein (z. B. *„Nach dem Neustart trat der Fehler erneut auf“*). Das Ticket springt sofort wieder in den Bearbeitungs-Status zurück und benachrichtigt das Support-Team.

---

## 9. Zufriedenheitsbewertung abgeben (CSAT) (`FeedbackController`, `/feedback/*`)

Nach dem Abschluss eines Tickets erhalten Sie eine kurze Zufriedenheitsumfrage (verwaltet durch `FeedbackController` unter `/feedback/*`):
* Vergeben Sie **1 bis 5 Sterne** für Freundlichkeit, Kompetenz und Lösungsgeschwindigkeit.
* Optional: Hinterlassen Sie ein Lob oder einen konkreten Verbesserungsvorschlag im Kommentarfeld.
* Ihre Rückmeldung fließt direkt in die Qualitätskennzahlen des Service Desks ein.

---

## 10. Wissensdatenbank & FAQ nutzen (`KnowledgeBaseController`, `DocumentationController`)

Unter **Wissensdatenbank** (`KnowledgeBaseController`, `/kb`):
* Durchsuchen Sie verifizierte Wissensartikel, Anleitungen und Problemhilfen.
* Artikel sind in übersichtliche Kategorien unterteilt (z. B. *Netzwerk & WLAN*, *Hardware*, *Fachanwendungen*, *Telefonie*).
* Über die Schaltflächen *„War dieser Artikel hilfreich?“* können Sie Artikel bewerten und der IT wertvolles Feedback geben.
* **Dokumentations-Center (`DocumentationController`, `/documentation/user`):** Über das Dokumentations-Center greifen Sie auf alle Systemhandbücher zu.

---

## 11. Öffentliche Statusseite bei Systemstörungen prüfen (`StatusPageController`, `/status`)

Haben Sie das Gefühl, dass ein globales Problem vorliegt (z. B. Firmen-WLAN komplett ausgefallen, Intranet nicht erreichbar)?
* Besuchen Sie vor dem Öffnen eines Tickets die **Statusseite** (`StatusPageController`, `/status`).
* Dort informiert das IT-Team in Echtzeit über Wartungsarbeiten, Beeinträchtigungen und laufende Großstörungen.
* So sparen Sie sich das Verfassen eines Tickets für bereits bekannte Ausfälle.

---

## 12. Neue Berechtigungen beantragen (IRM)

Unter **IRM → Zugriffsantrag** (`/irm/access-requests`):
* Beantragen Sie Zugriffsberechtigungen für geschäftliche Zielsysteme (z. B. Netzlaufwerke, SAP-Rollen, CRM-Mandanten).
* Wählen Sie das System und das gewünschte Recht aus.
* Tragen Sie eine nachvollziehbare geschäftliche Begründung ein.
* Das System leitet den Antrag automatisch zur Zweitprüfung an Ihren Vorgesetzten bzw. den Dateneigentümer weiter.

---

## 13. Häufige Fragen & Antworten (FAQ für Melder)

### Warum kann ich mein geschlossenes Ticket nicht mehr kommentieren?
**Antwort:** Endgültig geschlossene Tickets (`closed`) sind revisionssicher archiviert. Wenn ein altes Problem erneut auftritt, erstellen Sie bitte eine neue Störungsmeldung und verweisen Sie im Text auf die vorherige Ticketnummer (z. B. *„Siehe auch INC#2026-10-27-0001“*).

### Wie erfahre ich, ob jemand an meinem Ticket arbeitet?
**Antwort:** Sobald ein Mitarbeiter das Ticket übernimmt, wechselt der Status auf *In Bearbeitung* und Sie erhalten (sofern in Ihren Benachrichtigungseinstellungen aktiviert) eine kurze E-Mail-Meldung.

### Warum sehe ich den Hinweis „Wartungsmodus aktiv (HTTP 503)“?
**Antwort:** Die IT führt planmäßige Wartungen oder Datenbankaktualisierungen durch. Die Oberfläche steht nach Abschluss der Arbeiten automatisch wieder zur Verfügung.

