# ServiceAnker – Leitfaden für Endanwender & Ticketersteller (Self-Service)

> **Version:** 1.7.0  
> **Zielgruppe:** Endanwender, Kunden, Melder (Requester), Mitarbeiter im Self-Service-Portal  
> **Gültigkeitsbereich:** Self-Service, Incident-Meldung, Katalogbestellungen, Statusverfolgung, Wissensdatenbank & Feedback  
> **Verwandte Dokumente:** [Benutzer-Handbuch (Gesamtreferenz)](../USER_MANUAL.md) · [Modul-Handbuch: Anwendungs-Basis](../modules/user/00_base.md) · [Modul-Handbuch: Ticketing](../modules/user/01_ticketing.md) · [Modul-Handbuch: Self-Service-Aufträge](../modules/user/15_self_service_orders.md)

---

## Inhaltsverzeichnis

1. [Erste Schritte & Grundlagen](#1-erste-schritte--grundlagen)
    - 1.1 [Anmeldung & Abmeldung](#11-anmeldung--abmeldung-authcontroller-login-logout)
    - 1.2 [Kennwort vergessen & Kennwort zurücksetzen](#12-kennwort-vergessen--kennwort-zurücksetzen-passwordresetcontroller-password-reset)
    - 1.3 [Eigenes Profil, Darstellungsmodus (Dark-Mode) & Kennwort ändern](#13-eigenes-profil-darstellungsmodus-dark-mode--kennwort-ändern-profilecontroller-profile)
    - 1.4 [Zwei-Faktor-Authentifizierung (MFA / TOTP) einrichten](#14-zwei-faktor-authentifizierung-mfa--totp-einrichten-profilemfacontroller-profilemfa)
    - 1.5 [Modulare Benachrichtigungs-Präferenzen (E-Mail-Steuerung)](#15-modulare-benachrichtigungs-präferenzen-e-mail-steuerung-profilenotificationcontroller-profilenotifications)
    - 1.6 [Persönliche Stellvertreter-Regelung (Freigaben & Abwesenheiten)](#16-persönliche-stellvertreter-regelung-freigaben--abwesenheiten-profiledeputycontroller-profiledeputies)
    - 1.7 [Topbar-Ergonomie: Globale Schnellsuche (Strg + K) & Individuelle Favoriten](#17-topbar-ergonomie-globale-schnellsuche-strg--k--individuelle-favoriten-globalsearchcontroller-userquicklinkcontroller)
    - 1.8 [Barrierefreie Bestätigungsdialoge & Benachrichtigungen](#18-barrierefreie-bestätigungsdialoge--benachrichtigungen)
2. [Universelle Auftrags- & Antragsverwaltung (/orders)](#2-universelle-auftrags---antragsverwaltung-ordercontroller-orders)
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
9. [Zufriedenheitsbewertung abgeben (CSAT)](#9-zufriedenheitsbewertung-abgeben-csat-feedbackcontroller-feedback)
10. [Wissensdatenbank & FAQ nutzen](#10-wissensdatenbank--faq-nutzen-knowledgebasecontroller-documentationcontroller)
11. [Öffentliche Statusseite bei Systemstörungen prüfen](#11-öffentliche-statusseite-bei-systemstörungen-prüfen-statuspagecontroller-status)
12. [Neue Berechtigungen beantragen & eigene Zugriffe einsehen (IRM)](#12-neue-berechtigungen-beantragen--eigene-zugriffe-einsehen-irm-accessrequestcontroller)
13. [Häufige Fragen & Antworten (FAQ für Melder)](#13-häufige-fragen--antworten-faq-für-melder)

---

## 1. Erste Schritte & Grundlagen

### 1.0 Das Dashboard im Überblick (`DashboardController`, `/`)
Nach der Anmeldung empfängt dich dein persönliches Dashboard:
* **Offene Tickets & Aufträge:** Direkter Schnellüberblick über deine laufenden Störungsmeldungen und Bestellungen.
* **Wissens-Suchleiste:** Schneller Einstieg in Wissensdatenbank und Self-Service.
* **Systemstatus:** Schnelle Übersicht über den aktuellen Betriebszustand der IT-Dienste.

### 1.1 Anmeldung & Abmeldung (`AuthController`, `/login`, `/logout`)
* Rufe die Startseite der Web-Anwendung auf (`/login`, verarbeitet durch `AuthController`).
* Trage deinen **Benutzernamen** (oder deine E-Mail-Adresse) und dein **Passwort** ein.
* Ist für dein Konto die Zwei-Faktor-Authentifizierung (MFA) aktiviert, wirst du nach dem Klick auf *„Anmelden“* zur Eingabe des 6-stelligen TOTP-Einmalcodes aus deiner Authenticator-App (z. B. Google Authenticator, Microsoft Authenticator) aufgefordert.
* Zum Abmelden klickst du oben rechts auf deinen Benutzernamen und wählst **„Abmelden“** (`/logout`).

### 1.2 Kennwort vergessen & Kennwort zurücksetzen (`PasswordResetController`, `/password-reset`)
* Klicke auf der Login-Seite auf den Link **„Passwort vergessen?“** (`/password-reset`, gesteuert durch `PasswordResetController`).
* Gib deine registrierte geschäftliche E-Mail-Adresse ein und bestätige das Formular.
* Du erhältst eine E-Mail mit einem kryptografisch sicheren, zeitlich befristeten Rücksetz-Link (Standard: 60 Minuten gültig).
* Öffne den Link, vergib ein neues sicheres Kennwort und melde dich erneut an.
* *Hinweis aus Sicherheitsgründen:* Die Bestätigungsmeldung wird auch dann angezeigt, wenn die E-Mail-Adresse nicht existiert (Schutz vor Benutzer-Enumeration).

### 1.3 Eigenes Profil, Darstellungsmodus (Dark-Mode) & Kennwort ändern (`ProfileController`, `/profile`)
Über das Profil-Menü oben rechts (`/profile`, `ProfileController`):
* **Stammdaten einsehen:** Benutzername, Vor- und Nachname, E-Mail-Adresse und zugewiesene Organisationseinheit.
* **Darstellungsmodus umschalten (System / Hell / Dunkel):** Direkt im aufgeklappten Benutzer-Dropdown oben rechts sowie unter *„Mein Profil“* kannst du über den 3-Wege-Schalter zwischen **System** (automatische Anpassung an dein Betriebssystem), **Hell** und **Dunkel** (augenschonender Slate-Dark-Modus) wählen. Die Umschaltung erfolgt sofort ohne Neuladen der Seite; das globale Corporate-Farbschema wird dabei automatisch über `AppearanceController` (`/appearance/custom-scheme.css`) bereitgestellt.
* **Sprache wechseln (`LocaleController`, `/locale`):** Sind mehrere Sprachen freigegeben, kannst du im Benutzer-Dropdown, unter *„Mein Profil → Sprache & Region“* sowie auf Gast- und Anmeldeseiten jederzeit deine bevorzugte Anzeigesprache auswählen.
* **Passwort ändern:** Gib dein aktuelles Kennwort sowie das gewünschte neue Kennwort ein (Mindestlänge und Komplexitätsvorgaben beachten).

### 1.4 Zwei-Faktor-Authentifizierung (MFA / TOTP) einrichten (`ProfileMfaController`, `/profile/mfa`)
* Wechsle im Profil in den Reiter **Zwei-Faktor-Authentifizierung** (`/profile/mfa`, `ProfileMfaController`).
* Scanne den angezeigten QR-Code mit deiner Authenticator-App auf deinem Smartphone ein.
* Trage den aktuellen 6-stelligen Code zur Verifikation ein und bestätige die Aktivierung.
* **Wichtig:** Notiere und sichere die angezeigten Backup-Codes an einem sicheren Ort, falls du dein Mobilgerät verlierst.

### 1.5 Modulare Benachrichtigungs-Präferenzen (E-Mail-Steuerung) (`ProfileNotificationController`, `/profile/notifications`)
Unter **Profil → Benachrichtigungen** (`/profile/notifications`, `ProfileNotificationController`) legst du fest, zu welchen Ereignissen du E-Mails erhalten möchtest:
* **Ticket-Statusänderungen:** Benachrichtigung, wenn dein Ticket in Bearbeitung genommen, pausiert oder gelöst wurde.
* **Neue Kommentare des Supports:** E-Mail-Kopie aller öffentlichen Rückfragen der IT.
* **Lösungsbestätigung & Feedback:** Einladung zur Bewertung des Service-Erlebnisses.
* Du kannst jede Kategorie granular an- oder abwählen.

### 1.6 Persönliche Stellvertreter-Regelung (Freigaben & Abwesenheiten) (`ProfileDeputyController`, `/profile/deputies`)
Unter **Profil → Stellvertreter** (`/profile/deputies`, `ProfileDeputyController`):
* Hinterlege für Zeiten von Urlaub, Dienstreisen oder Krankheit eine vertretende Person.
* Während des definierten Zeitraums werden an dich gerichtete Genehmigungen und Benachrichtigungen automatisch auch der Stellvertretung zur Entscheidung vorgelegt.

### 1.7 Topbar-Ergonomie: Globale Schnellsuche (Strg + K) & Individuelle Favoriten (`GlobalSearchController`, `UserQuickLinkController`)
* **Globale Schnellsuche (`Strg + K` oder Klick auf die Lupe):**
  * Gesteuert über den `GlobalSearchController` (`/api/search/global`). Öffnet ein Spotlight-Suchfeld, in dem du in Echtzeit modulübergreifend nach Tickets (z. B. `#123` oder `INC#2026-10-27-0001`), Service-Katalog-Artikeln, eigenen Beschaffungsanträgen, Wissensartikeln, überwachten IT-Services sowie – entsprechend deiner Berechtigungen und aktiven Module – auch nach Verträgen, Lizenzen, Assets, Major Incidents, Changes, Problems, IRM-Bereichen und Personen suchen kannst.
* **Individuelle Schnellzugriffe (Pins):**
  * Verwaltet über `UserQuickLinkController` (`/api/quick-links/*`). Über das Pin-Symbol in Tabellen und Formularen kannst du häufig genutzte Ansichten an deine persönliche Kopfzeile anheften, um sie mit einem Klick zu erreichen.

### 1.8 Barrierefreie Bestätigungsdialoge & Benachrichtigungen
* Das System nutzt standardkonforme, barrierefreie Modaldialoge mit Tastaturunterstützung (`Escape` zum Schließen, `Enter` zur Bestätigung).
* Bestätigungen und Hinweismeldungen erscheinen als dezente Toast-Nachrichten unten rechts und verschwinden nach wenigen Sekunden selbstständig.

---

## 2. Universelle Auftrags- & Antragsverwaltung (`OrderController`, `/orders`)

Wenn in deiner ServiceAnker-Instanz das klassische Helpdesk-Ticketing deaktiviert oder auf reinen IRM-Betrieb umgestellt ist, tritt an die Stelle des Menüpunkts **Tickets** der schlanke Bereich **Aufträge** (`OrderController`, `/orders`):
* **Meine Aufträge & Rechte:** Vollständige Übersicht aller von dir beantragten Berechtigungen, Herkunft (Sollkonzept vs. Direktantrag) und Bearbeitungsstatus.
* **Neuer Antrag:** Über den Button *„Neuer Antrag / Berechtigung anfordern“* gelangst du direkt in den Berechtigungskatalog (`/irm/request`).
* **Verlauf & Audit-Transparenz:** Nachvollziehbarkeit, wer deinen Antrag genehmigt oder freigegeben hat.

> [!NOTE]
> Das Modul „Self-Service-Aufträge“ kann durch Administratoren über die Systemeinstellungen deaktiviert werden (`self_service_orders`). Bei deaktiviertem Modul wird der Menüpunkt „Aufträge“ in der Sidebar ausgeblendet und direkte Zugriffe auf `/orders` werden gesperrt. Auf der Startseite dient in diesem Fall das Widget **„Navigation & Schnellzugriff“** zur Orientierung über alle noch aktiven Funktionsbereiche.

---

## 3. Störung melden (Incident) mit Smart-Search Ticket Deflection

Eine Störung (Incident) liegt vor, wenn ein bestehender IT-Dienst unterbrochen ist oder fehlerhaft arbeitet (z. B. Monitor bleibt schwarz, Druckauftrag schlägt fehl, VPN bricht ab).

### 3.1 Schritt-für-Schritt-Anleitung
1. Klicke in der Hauptnavigation auf **Tickets → Störung melden** (`/tickets/create-incident`). Das Erfassungsformular entspricht im Aufbau der späteren Ticket-Bearbeitungssicht: links führt dich ein 3-Stufen-Einstieg durch Bereich, Vorlage/Gerät und Beschreibung; rechts findest du in der mitlaufenden Seitenleiste die einklappbaren Karten **Melder & Mitmelder**, **Klassifizierung**, **Verknüpfte Geräte / Systeme (CMDB)** und **Dateianhänge**.
2. **Stufe 1 & 2 – Bereich, Vorlage, betroffenes Gerät / Anwendung & Zuständigkeit:** Wähle zunächst deinen **Einstiegsbereich** (z. B. *Hardware & Arbeitsplatz*, *Software & Anwendungen* oder *Sonstiges*). Anschließend kannst du optional eine passende **Störungsvorlage** sowie das **betroffene Gerät / die Anwendung** (aus deinen persönlich zugewiesenen Geräten, Geräten an deinem Standort oder freigegebenen Anwendungen & Diensten) auswählen. Das zuständige Support-Team wird dabei automatisch ermittelt (Gerät/Anwendung hat Vorrang vor Vorlage – zuerst 1st-Level, bei fehlendem 1st-Level direkt 2nd-Level; ansonsten greift ggf. ein am Einstiegsbereich hinterlegtes Standard-Center). Legt keines davon ein Team fest und gibt es mehrere aktive 1st-Level-Service-Center, triffst du eine bewusste Pflichtauswahl ohne Vorbelegung. Eine Kategorie-Auswahl ist bei Störungen nicht mehr nötig.
3. **Stufe 3 – Smart-Search Ticket Deflection (Live-Lösungssuche):**
   * Gib einen aussagekräftigen **Betreff** ein (z. B. *„Drucker im 2. OG druckt streifig“*). Bereits während des Tippens durchsucht das System die Wissensdatenbank nach passenden Artikeln.
   * Erscheint ein treffender Vorschlag, klicke darauf, um die Anleitung sofort einzusehen.
   * Hat die Anleitung geholfen? Klicke auf **„Problem gelöst (kein Ticket nötig)“** – Du sparst Wartezeit und entlastest den Support!
4. Falls keine Sofortlösung gefunden wurde:
   * Beschreibe das Fehlerbild links im Textfeld **Beschreibung** so präzise wie möglich (Screenshots kannst du direkt per `Strg+V` einfügen – die Karte **Dateianhänge** rechts klappt dann automatisch mit Vorschau auf).
   * Beantworte direkt darunter in Schritt 3 die zwei objektiven Fragen (**„Wer ist betroffen?“** und **„Kannst du weiterarbeiten?“**, bewusst auf den niedrigsten Stufen zum gezielten Hochstufen vorbelegt) – die Karte **Klassifizierung** rechts und das Live-Badge zeigen sofort die automatisch berechnete Priorität.
   * **Optional – Melder & Mitmelder:** Sofern im zuständigen Service-Center freigegeben, kannst du die Störung rechts in der Karte **Melder & Mitmelder** über **Im Namen von (Melder)** für eine andere Person melden (du bleibst dabei automatisch als Mitmelder beteiligt) sowie bis zu 20 aktive Benutzer als **Weitere Melder / Mitmelder** hinzufügen. Mitmelder erhalten alle öffentlichen Updates und können auf Rückfragen antworten oder sich später über **„Ticket verlassen“** selbst austragen; interne Bearbeiter-Notizen bleiben stets verborgen.
   * Hänge bei Bedarf weitere Dateien in der Karte **Dateianhänge** an (siehe [Kapitel 7](#7-dateianhänge-hochladen--herunterladen)).
5. Klicke in der fixen Fußzeile unten rechts auf **„Störung melden“**. Du erhältst umgehend eine Bestätigung mit deiner Ticketnummer.

### 3.2 Einheitliches Ticketnummern-Format
In ServiceAnker werden Vorgangsnummern nach einem einheitlichen Schema geführt:
* **Incidents (Störungen):** `INC#YYYY-MM-DD-lfd.Nummer` (z. B. `INC#2026-10-27-0001`)
* **Service Requests (Anfragen & Bestellungen):** `SRQ#YYYY-MM-DD-lfd.Nummer` (z. B. `SRQ#2026-10-27-0002`)
* **Changes (Änderungen):** `CHG#YYYY-MM-DD-lfd.Nummer` (z. B. `CHG#2026-10-27-0003`)
* **IRM-Aufträge (Berechtigungen):** `IRM#YYYY-MM-DD-lfd.Nummer` (z. B. `IRM#2026-10-27-0004`)

> [!NOTE]
> **Umklassifizierung & alte Ticketnummern:** Stuft der Support eine Service-Anfrage (`SRQ#`) später als Störung (`INC#`) um – oder umgekehrt –, erhält dein Vorgang eine neue typkonforme Nummer und du wirst auf Wunsch per E-Mail informiert. Deine **bisherige Nummer bleibt dauerhaft gültig**: Antworten auf ältere E-Mails, Suchen nach der alten Nummer sowie Direktlinks finden dein Ticket weiterhin automatisch.

---

## 4. Serviceanfrage stellen (Service Request über Katalog)

Eine Serviceanfrage liegt vor, wenn du etwas Neues bestellen, erweitern oder anfordern möchtest (z. B. zusätzlicher Bildschirm, Headset, Softwarelizenz oder Gast-WLAN).

1. Klicke auf **Tickets → Serviceanfrage stellen** (`/tickets/create-request`).
2. Wähle die gewünschte Leistung aus den Kategorien des **Servicekatalogs**.
3. Fülle im 2-Spalten-Formular links **Betreff**, **Begründung** (inkl. Screenshot-Einfügen per `Strg+V`) und – sofern vorhanden – die separate Karte **Zusatzangaben** direkt darunter aus (z. B. Kostenstelle, Lieferort). Rechts in der mitlaufenden Seitenleiste steuerst du an derselben Stelle wie bei Störungen und in der Bearbeitungssicht **Melder & Mitmelder** (optional *Im Namen von* und Mitmelder, sofern Service-Center und Vorlage es erlauben), **Klassifizierung** (Service-Center, Kategorie, ggf. Workflow-Hinweis und Dringlichkeit) sowie **Dateianhänge**.
4. Klicke in der fixen Fußzeile unten rechts auf **„Anfrage einreichen“**.
5. *Automatischer Genehmigungsprozess:* Ist für die Leistung eine Freigabe erforderlich (z. B. Budget über 50 €), wird der Antrag automatisch deinem disziplinarischen Vorgesetzten bzw. dem Kostenstellenleiter zur Genehmigung vorgelegt. Du wirst per E-Mail informiert, sobald die Freigabe erfolgt ist.

### 4.1 Neue Software oder Cloud-Lösung beantragen (`AppProcurementController`, `/app-procurement/create`)
Möchtest du eine komplett neue Anwendung oder SaaS-Lösung einführen, die noch nicht im Standard-Katalog existiert, steht dir unter **Beschaffung → Beschaffung starten** (`/app-procurement/create`) ein strukturierter Prozess zur Verfügung:
1. **Blueprint-Auswahl:** Existieren mehrere Beschaffungs-Blueprints, wählst du zunächst den passenden Prozess über visuelle Blueprint-Karten aus. Im Assistenten zeigt ein kompaktes Banner den gewählten Prozess direkt mit Icon und Badge an.
2. **Stammdaten & Service-Center-Auswahl:** Name, Hersteller, Version, Betriebsmodell und CMDB-Zieltyp (Gerätetyp für das spätere Configuration Item) eintragen. Das zuständige federführende Service-Center ist ein Pflichtfeld und auf die für diesen Blueprint freigegebenen Service-Center beschränkt: Ist im Blueprint genau 1 Service-Center hinterlegt, ist dieses fest fixiert; bei mehreren freigegebenen Service-Centern wählst du das passende Service-Center aus einem gefilterten Dropdown (vorbelegt mit dem Standard-SC). Optional kann die im Standard eingeklappte KI-Dokumentenanalyse ausgeklappt werden, um ein Produktdatenblatt oder Angebot hochzuladen und die Antragsfelder vorbefüllen zu lassen.
3. **Verantwortlichkeiten & Budget:** Fachverantwortung und technische Betreuung auswählen (sofern das IRM-Modul aktiv ist, haben organisatorische Stellen Vorrang vor System-Rollen; beides sind Pflichtfelder) sowie geplante Nutzerzahl und geschätztes Budget erfassen.
4. **Fachfragebogen (Intake):** Regulatorische Vorfragen (z. B. DSGVO-Personenbezug, Cloud-Region) gewissenhaft beantworten.
5. **Zusammenfassung & Unterlagen:** Prüfung aller Angaben.
   * **Als Entwurf speichern:** Du kannst den Antrag jederzeit ohne Blockade durch Pflichtfelder als Entwurf sichern (`status = draft`).
   * **Entwurfs-Wiederaufnahme:** Gespeicherte Entwürfe können über die Aktenansicht (**„Entwurf bearbeiten“**, `/app-procurement/{id}/edit`) jederzeit mit allen bisherigen Eingaben und dem vollständigen Fragebogen weiterbearbeitet und ergänzt werden.
   * **Neuantrag bei Ablehnung („Neuen Entwurf aus Vorlage starten“):** Wurde ein Beschaffungsantrag in einem Prüfschritt abgelehnt, musst du die Daten nicht von Grund auf neu erfassen. Über die Schaltfläche **„Neuen Entwurf aus Vorlage starten“** in der abgelehnten Akte erzeugst du sofort einen neuen Entwurf. Alle Stammdaten, Antworten des Fachfragebogens und allgemeinen Anhänge werden übernommen. Ein Hinweiskasten zeigt dir den ablehnenden Prüfschritt und die Begründung, sodass du deine Angaben gezielt korrigieren kannst.
   * **Verbindlich einreichen:** Nach vollständigem Ausfüllen reichst du den Antrag verbindlich ein.
* **Prozess-Tracking & Phase 0 Triage:** In der Beschaffungsakte (`/app-procurement/{id}`) zeigt die **Chevron-Prozessleiste** den aktuellen Status. Bevor die eigentlichen Fachprüfungen starten, durchläuft der Antrag die **Phase 0: Triage & Rollen-Zustimmung**: Das federführende Service-Center erteilt nach Vorprüfung die Prozessfreigabe, und die ausgewählten fachlich und technisch Verantwortlichen stimmen der Verantwortungsübernahme zu. Erst danach schalten die weiteren Fach-Gates frei.
* **Antragsteller-Prüf-Gates & Datumseingaben:** Enthält der Blueprint ein Gate, das dir als Antragsteller zugewiesen ist (z. B. Bestätigung von Nutzungsbedingungen oder Go-Live-Abnahme), kannst du dieses Gate direkt in deiner Akte bewerten und freigeben. In Fragebögen und Checklisten werden hierbei auch native Datumsfelder (z. B. für geplante Go-Live-Daten oder Unterzeichnungsdaten) unterstützt.
* **Testphase & Qualitätssicherung (Fachliche Tests):** Nach Abschluss der Fachprüfungen (Architektur, ISB, DSB) bist du als Antragsteller für die beiden Gates **Fachliche Integration** (`test_functional_integration`) und **Fachliche Funktion** (`test_functional_features`) zuständig:
  * In der Akte steht dir eine **strukturierte Testmatrix** zur Verfügung, in der du getestete Funktionen zeilenweise mit erwartetem und festgestelltem Verhalten sowie Status (*Bestanden*, *Bestanden mit Auflagen*, *Fehlgeschlagen*) dokumentierst.
  * **Screenshots per Zwischenablage:** Du kannst Screenshots direkt mit Tastenkombination `Ctrl+V` (oder per Drag & Drop) an jede Testzeile anhängen.
  * **Test delegieren:** Über die Schaltfläche *„Test delegieren“* kannst du das Test-Gate bei Bedarf an Fachkollegen oder Key-User übertragen.
  * **Freigabesperre:** Ein Test-Gate kann erst freigegeben werden, wenn mindestens ein Testfall dokumentiert wurde und keine offenen Fehler (`failed`) mehr vorliegen.

---

## 5. Eigene Tickets einsehen & verfolgen

Unter **Tickets** (`/tickets`) hast du jederzeit volle Einsicht in den Status deiner Vorgänge:

### 5.1 Bedeutung der Ticket-Status
| Status-Badge | Bezeichnung | Bedeutung für dich |
| :--- | :--- | :--- |
| <span style="color:#0284c7;font-weight:bold;">Neu (New)</span> | Eingegangen | Dein Ticket ist im System erfasst und wartet auf Erstzuweisung an ein Support-Team. |
| <span style="color:#ea580c;font-weight:bold;">In Bearbeitung</span> | In Arbeit | Ein IT-Mitarbeiter arbeitet aktiv an deiner Lösung. |
| <span style="color:#9333ea;font-weight:bold;">Warten auf Rückmeldung</span> | **Aktion erforderlich!** | Das IT-Team benötigt zusätzliche Auskünfte oder Testergebnisse von dir. Bitte antworte zeitnah! |
| <span style="color:#64748b;font-weight:bold;">Warten auf Drittanbieter</span> | Bei Partner in Prüfung | Es wird auf eine externe Zulieferung oder Entstörung durch einen Dienstleister gewartet. |
| <span style="color:#16a34a;font-weight:bold;">Gelöst (Resolved)</span> | Lösung bereitgestellt | Das IT-Team hat eine Lösung hinterlegt. Bitte prüfe, ob alles funktioniert, und bestätige die Lösung. |
| <span style="color:#475569;font-weight:bold;">Geschlossen (Closed)</span> | Abgeschlossen | Der Vorgang ist endgültig erledigt. |

### 5.2 Suchen & Filtern eigener Vorgänge
* Nutze die Schnellfilter **„Nur offene Vorgänge“**, **„Warten auf meine Rückmeldung“** oder **„Gelöst / Geschlossen“**.
* Über die Suchleiste kannst du nach Stichwörtern in Betreff und Verlauf suchen.

---

## 6. Mit dem Support kommunizieren (Kommentare & E-Mail)

Du musst nicht zwingend im Web-Portal eingeloggt sein, um mit den Bearbeitern zu kommunizieren:
* **Über das Web-Portal:** Öffne das Ticket unter `/tickets/{id}`, scrolle zum Bereich **Kommentare**, tippe deine Antwort ein und klicke auf **„Kommentar hinzufügen“**.
* **Bequem per E-Mail:** Antworte einfach direkt auf die Benachrichtigungs-E-Mail deines Mail-Clients (z. B. Outlook). Das System parst deine Antwort über den E-Mail-Gateway automatisch und hängt den Text dem Ticketverlauf an.

---

## 7. Dateianhänge hochladen & herunterladen

* **Dateien anhängen:** Klicke im Formular oder unter dem Kommentarfeld auf **„Datei auswählen“** oder ziehe Screenshots per Drag & Drop hinein.
* **Erlaubte Formate:** Gängige Dokumenten- und Bildformate (PNG, JPG, PDF, TXT, LOG, ZIP).
* **Sicherheit:** Alle Uploads durchlaufen eine strenge serverseitige MIME-Type- und Sicherheitsprüfung.
* **Dateien herunterladen:** Klicke im Ticketverlauf einfach auf den Dateinamen des gewünschten Anhangs.

---

## 8. Lösung bestätigen oder Ticket wiedereröffnen

Sobald das Support-Team dein Ticket auf **Gelöst (Resolved)** setzt, erhältst du eine Benachrichtigung mit der Lösungsbeschreibung:
* **Funktioniert alles wie gewünscht?**  
  Klicke im Ticket auf die grüne Schaltfläche **„Lösung bestätigen & Ticket schließen“**. Der Vorgang wird sofort abgeschlossen.
* **Besteht das Problem weiterhin?**  
  Klicke auf **„Wiedereröffnen“** oder schreibe einfach eine öffentliche Antwort im Portal bzw. antworte direkt auf die E-Mail – das Ticket springt (sofern die Übergangsregeln dies zulassen) sofort wieder in den Status **In Bearbeitung** zurück und benachrichtigt das Support-Team.
* **Automatisches Schließen nach Fristablauf:**  
  Am gelösten Ticket wird dir das voraussichtliche automatische Schließdatum angezeigt. Erfolgt bis dahin keine Rückmeldung, wird der Vorgang (optional nach einer einmaligen Erinnerungs-E-Mail vorab) automatisch geschlossen.

---

## 9. Zufriedenheitsbewertung abgeben (CSAT) (`FeedbackController`, `/feedback/*`)

Nach dem Abschluss eines Tickets erhältst du eine kurze Zufriedenheitsumfrage (verwaltet durch `FeedbackController` unter `/feedback/*`):
* Vergib **1 bis 5 Sterne** für Freundlichkeit, Kompetenz und Lösungsgeschwindigkeit.
* Optional: Hinterlasse ein Lob oder einen konkreten Verbesserungsvorschlag im Kommentarfeld.
* Deine Rückmeldung fließt direkt in die Qualitätskennzahlen des Service Desks ein.

---

## 10. Wissensdatenbank & FAQ nutzen (`KnowledgeBaseController`, `DocumentationController`)

Unter **Wissensdatenbank** (`KnowledgeBaseController`, `/kb`):
* Durchsuche verifizierte Wissensartikel, Anleitungen und Problemhilfen.
* Artikel sind in übersichtliche Kategorien unterteilt (z. B. *Netzwerk & WLAN*, *Hardware*, *Fachanwendungen*, *Telefonie*).
* Über die Schaltflächen *„War dieser Artikel hilfreich?“* kannst du Artikel bewerten und der IT wertvolles Feedback geben.
* **Dokumentations-Center (`DocumentationController`, `/documentation/user`):** Über das Dokumentations-Center greifst du auf alle Systemhandbücher zu.

---

## 11. Öffentliche Statusseite bei Systemstörungen prüfen (`StatusPageController`, `/status`)

Hast du das Gefühl, dass ein globales Problem vorliegt (z. B. Firmen-WLAN komplett ausgefallen, Intranet nicht erreichbar)?
* Besuche vor dem Öffnen eines Tickets die **Statusseite** (`StatusPageController`, `/status`).
* Dort informiert das IT-Team in Echtzeit über Wartungsarbeiten, Beeinträchtigungen und laufende Großstörungen.
* So sparst du dir das Verfassen eines Tickets für bereits bekannte Ausfälle.

---

## 12. Neue Berechtigungen beantragen & eigene Zugriffe einsehen (IRM) (`AccessRequestController`)

Unter **IRM → Berechtigung anfordern** (`/irm/request`, `AccessRequestController`):
* Wähle zuerst den **Berechtigungsempfänger** (eine **organisatorische Stelle** im Standardweg oder eine **Einzelperson** als dokumentiertes Sonderrecht).
* Wähle anschließend **Anwendung / System** und **Gewünschte Berechtigung / Rolle**: Bereits vergebene oder laufend beantragte Rechte des gewählten Empfängers werden automatisch erkannt, in einer eigenen ausgegrauten Gruppe mit Statushinweis (*Im Sollkonzept*, *Bereits aktiv*, *Bereits beantragt*) abgetrennt und vor Doppelanträgen geschützt; vollständig abgedeckte Anwendungen sind ebenfalls ausgegraut markiert.
* Lege die **Gültigkeitsdauer** fest und trage eine nachvollziehbare **fachliche Begründung** ein (bei Einzelpersonen ergänzt um die gesonderte Sonderrechts-Begründung direkt in Schritt 5).
* Das System leitet den Antrag automatisch zur Prüfung an deinen Vorgesetzten bzw. den Fachverantwortlichen weiter.
* **Meine Zugriffe (`/irm/my-access`):** Zeigt dir jederzeit transparent alle dir aktuell zugewiesenen Berechtigungen inkl. Herkunft (Stellen-Sollkonzept vs. Einzelantrag) und Gültigkeit.
* **Team-Zugriffe (`/irm/team-access`):** Führungskräfte sehen hier die aktiven Berechtigungen ihrer direkt unterstellten Teammitglieder.

---

## 13. Häufige Fragen & Antworten (FAQ für Melder)

### Warum kann ich mein geschlossenes Ticket nicht mehr kommentieren?
**Antwort:** Endgültig geschlossene Tickets (`closed`) sind revisionssicher archiviert. Wenn ein altes Problem erneut auftritt, erstelle bitte eine neue Störungsmeldung und verweise im Text auf die vorherige Ticketnummer (z. B. *„Siehe auch INC#2026-10-27-0001“*).

### Wie erfahre ich, ob jemand an meinem Ticket arbeitet?
**Antwort:** Sobald ein Mitarbeiter das Ticket übernimmt, wechselt der Status auf *In Bearbeitung* und du erhältst (sofern in deinen Benachrichtigungseinstellungen aktiviert) eine kurze E-Mail-Meldung.

### Warum sehe ich den Hinweis „Wartungsmodus aktiv (HTTP 503)“?
**Antwort:** Die IT führt planmäßige Wartungen oder Datenbankaktualisierungen durch. Die Oberfläche steht nach Abschluss der Arbeiten automatisch wieder zur Verfügung.

