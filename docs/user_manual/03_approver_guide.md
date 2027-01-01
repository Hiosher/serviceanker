# ServiceAnker – Leitfaden für Freigabeberechtigte & Manager (Approver / CAB)

> **Version:** 1.6.2  
> **Zielgruppe:** Disziplinarische Vorgesetzte, Kostenstellen- und Budgetverantwortliche, Mitglieder des Change Advisory Boards (CAB) & IRM-Prüfer  
> **Gültigkeitsbereich:** Freigaben von Service Requests, RFC-Genehmigungen im CAB, Berechtigungs-Rezertifizierung & Stellvertreter  
> **Verwandte Dokumente:** [Benutzer-Handbuch (Gesamtreferenz)](../USER_MANUAL.md) · [Modul-Handbuch: Change Management](../modules/user/02_change_management.md) · [Modul-Handbuch: IRM](../modules/user/04_irm.md) · [Modul-Handbuch: Anwendungsbeschaffung](../modules/user/13_app_procurement.md)

---

## Inhaltsverzeichnis

1. [Rollen & Verantwortung im Freigabeprozess](#1-rollen--verantwortung-im-freigabeprozess)
2. [Genehmigung von Serviceanfragen & Bestellungen](#2-genehmigung-von-serviceanfragen--bestellungen)
    - 2.1 [E-Mail-Benachrichtigung mit Direktlink](#21-e-mail-benachrichtigung-mit-direktlink)
    - 2.2 [Entscheidung im Web-Portal (inkl. Zentralem Genehmigungs-Hub, Ad-hoc-Genehmigungen & Mehr-Augen-Quorum)](#22-entscheidung-im-web-portal-inkl-zentralem-genehmigungs-hub-ad-hoc-genehmigungen--mehr-augen-quorum)
    - 2.3 [Ablehnung mit Begründungspflicht](#23-ablehnung-mit-begründungspflicht)
3. [Change Advisory Board (CAB): Änderungen freigeben](#3-change-advisory-board-cab-änderungen-freigeben)
    - 3.1 [Prüfkriterien für CAB-Mitglieder](#31-prüfkriterien-für-cab-mitglieder)
    - 3.2 [Voting & Entscheidungsprozess](#32-voting--entscheidungsprozess)
    - 3.3 [Kollisionsprüfung im Change-Kalender](#33-kollisionsprüfung-im-change-kalender)
4. [Rezertifizierung von Berechtigungen (IRM Kampagnen)](#4-rezertifizierung-von-berechtigungen-irm-kampagnen)
    - 4.1 [Hintergrund: Periodische Audit-Prüfung & Soll-Ist-Abgleich](#41-hintergrund-periodische-audit-prüfung--soll-ist-abgleich)
    - 4.2 [Strukturierte Kampagnenansicht](#42-strukturierte-kampagnenansicht)
    - 4.3 [Entscheidungsfindung (Single-Action)](#43-entscheidungsfindung-single-action)
    - 4.4 [Korrekturmöglichkeit während laufender Kampagnen](#44-korrekturmöglichkeit-während-laufender-kampagnen)
    - 4.5 [Revisionssicherer Abschluss](#45-revisionssicherer-abschluss)
5. [Persönliche Stellvertreter-Regelung (Urlaub & Abwesenheiten)](#5-persönliche-stellvertreter-regelung-urlaub--abwesenheiten)
6. [Häufige Fragen & Antworten für Genehmigende](#6-häufige-fragen--antworten-für-genehmigende)

---

## 1. Rollen & Verantwortung im Freigabeprozess

ServiceAnker implementiert strenge ITIL- und Compliance-Vorgaben nach dem **Vier-Augen-Prinzip (Dual Control)**:
* **Strikte Zuweisungspflicht:** Genehmigungen bei Tickets/Serviceanfragen, Changes (CAB), Prüf-Gates der Anwendungsbeschaffung sowie IRM-Rezertifizierungen dürfen regulär ausschließlich von den explizit zugewiesenen Personen, Gruppen, Rollen, organisatorischen Stellen oder deren aktiven Stellvertretern entschieden werden. Auch Administratoren dürfen fremde Genehmigungen nicht pauschal entscheiden. Nur Rollen mit dem separat im Vier-Augen-Prinzip vergebenen Sonderrecht `approval.override` können in begründeten Ausnahmefällen eine übergeordnete Freigabe mit **Pflichtbegründung** abgeben (die im Vorgang und Audit-Log ausdrücklich als *„Übergeordnete Freigabe (Sonderrecht)“* markiert wird und bei Mehr-Augen-Quoren genau als eine Stimme zählt).
* **Keine Eigenfreigaben:** Ein Antragsteller kann niemals seine eigene Serviceanfrage, seinen eigenen Change, seinen eigenen Berechtigungsantrag oder seine eigene Berechtigungsprüfung genehmigen – auch nicht mit Sonderrecht.
* **Transparenter Audit-Trail:** Jede Genehmigung und jede Ablehnung wird manipulationssicher mit Zeitstempel, Benutzer-ID und Begründung im Audit-Log dokumentiert.
* **Fristgerechte Entscheidung:** Ausstehende Genehmigungen blockieren nachfolgende Bereitstellungsschritte (z. B. Beschaffung oder Rollout) – eine zeitnahe Prüfung stellt reibungslose Betriebsabläufe sicher.

---

## 2. Genehmigung von Serviceanfragen & Bestellungen

Als Vorgesetzter oder Kostenstellenverantwortlicher werden dir Anträge vorgelegt, sobald ein Mitarbeiter eine kostenpflichtige oder genehmigungspflichtige Leistung anfordert (z. B. neues Smartphone, Software-Lizenz, Hardware-Erweiterung).

### 2.1 E-Mail-Benachrichtigung mit Direktlink
* Bei Eingang eines Antrags erhältst du automatisch eine formatierte E-Mail-Benachrichtigung.
* Die E-Mail enthält:
  * Name und Abteilung des Antragstellers
  * Bezeichnung der Leistung und geschätzte Kosten
  * Begründung des Antragstellers
  * Einen sicheren Direktlink zum Vorgang im Portal.

### 2.2 Entscheidung im Web-Portal (inkl. Zentralem Genehmigungs-Hub, Ad-hoc-Genehmigungen & Mehr-Augen-Quorum)
1. Über den dauerhaften Menüpunkt **„Meine Genehmigungen“** (`/orders?tab=approvals`) im Bereich *Übersicht* sowie über dein Genehmiger-Dashboard (`/`) findest du sämtliche persönlichen Freigaben modulübergreifend gebündelt an einem Ort (Tickets & Serviceanfragen, Changes/CAB, Prüf-Gates der Anwendungsbeschaffung, Vier-Augen-Schwachstellenausnahmen sowie aktive IRM-Rezertifizierungskampagnen – jeweils inklusive deiner aktiven Stellvertretungen). Alternativ kannst du einzelne Tickets direkt über den E-Mail-Link oder den Filter **„Offene Genehmigungen“** unter `/tickets` öffnen.
2. Oben im Ticket weist dich das **persönliche Aktions-Banner** direkt auf deine offene Entscheidung hin; im Genehmigungsbereich siehst du neben Vorlagen-Schritten auch **Ad-hoc-Genehmigungen** (inkl. aktuellem Quorum-Fortschritt `X / Y Stimmen` und Einzelstimmenprotokoll).
3. Prüfe den Ticketverlauf inkl. interner Notizen und Anhänge. Aus Gründen des Vier-Augen-Prinzips kannst du nicht über eigene Tickets oder selbst angeforderte Genehmigungen abstimmen.
4. Klicke auf **„Freigeben (Approve)“**. Bei Einzelgenehmigungen oder sobald das geforderte Mehr-Augen-Quorum erreicht ist, wechselt der Status auf *Genehmigt*, und das Support-Team kann den Vorgang fortführen und abschließen.

### 2.3 Ablehnung mit Begründungspflicht
* Sollte der Antrag unberechtigt sein oder das Budget überschreiten, klicke auf **„Ablehnen (Reject)“**.
* **Begründungspflicht:** Das System verlangt zwingend die Eingabe eines Ablehnungsgrundes.
* Der Melder erhält automatisch eine Benachrichtigung mit deiner Begründung, und das Ticket wird geschlossen oder storniert.

---

## 3. Change Advisory Board (CAB): Änderungen freigeben

Das **Change Advisory Board (CAB)** ist das zentrale Gremium zur Bewertung risikobehafteter IT-Änderungen (`/changes`, `ChangeController`).

### 3.1 Prüfkriterien für CAB-Mitglieder
Vor der Freigabe eines Normal-Changes prüfen Mitglieder folgende Kernfragen:
* **Geschäftliche Notwendigkeit (Business Justification):** Welchen Nutzen bringt die Änderung, welches Risiko besteht beim Verzicht?
* **Risiko- & Auswirkungsanalyse:** Welche Systeme, Geschäftsbereiche oder Kundendienste sind potenziell betroffen?
* **Zeitfenster:** Liegt das geplante Rollout-Fenster außerhalb der Kernarbeitszeiten?
* **Rollback- & Notfallplan:** Gibt es einen praxiserprobten Plan zur Rückabwicklung, falls der Change fehlschlägt?
* **Testnachweis:** Wurde die Änderung in einer Test- oder Staging-Umgebung erfolgreich verifiziert?

### 3.2 Voting & Entscheidungsprozess
1. Öffne den Bereich **Changes** (`/changes`, `ChangeController`).
2. Wähle den Filter **„Wartet auf CAB-Freigabe“** und öffne den betreffenden Change Request (`/tickets/{id}`).
3. Im Genehmigungsbereich hinterlässt du dein Votum (*Freigabe* oder *Ablehnung*) sowie optionale Auflagen oder Bedingungen (`POST /tickets/{id}/approvals/decide` bzw. Phasenfortschritt via `POST /tickets/{id}/change-phase`).
4. Nach Erreichen des geforderten CAB-Quorums wechselt der Change automatisch in den Status *Eingeplant (`scheduled`)* bzw. *Bereit zur Implementierung*.

### 3.3 Kollisionsprüfung im Change-Kalender
* Wechsle in den **Change-Kalender** (`/changes/calendar`), um zeitliche Überschneidungen mit anderen Infrastrukturarbeiten zu erkennen.
* Parallele Änderungen an denselben Netz- oder Serversegmenten (Freeze-Phasen) werden im Kalender visuell hervorgehoben.

---

## 4. Rezertifizierung von Berechtigungen (IRM Kampagnen)

Führungskräfte und IT-Auditoren sind verpflichtet, in periodischen Abständen die Systemberechtigungen der ihnen unterstellten Mitarbeiter zu überprüfen (`/irm/certification`, `CertificationController`).

### 4.1 Hintergrund: Periodische Audit-Prüfung & Soll-Ist-Abgleich
* **Sicherheit & Compliance:** Verhindert schleichenden Rechte-Wildwuchs und unberechtigte Konten ausgeschiedener Mitarbeiter (Orphan Accounts).
* **Soll-Ist-Abgleich:** Das System vergleicht die im Berechtigungskonzept hinterlegten Soll-Rechte mit tatsächlichen Snapshots aus den Zielsystemen (`/irm/actual-entitlements`, `TargetSystemImportController`, z. B. Active Directory oder SAP).

### 4.2 Strukturierte Kampagnenansicht
1. Öffne **IRM → Rezertifizierung** (`/irm/certification`) und wähle deine aktive Kampagne (`/irm/certification/{id}`).
2. Die Berechtigungen sind übersichtlich gegliedert:
   * **Sonder- & Adminberechtigungen:** Privilegierte Zugriffe mit erhöhter Prüfpflicht.
   * **Standardrechte:** Rollenbasierte Grundberechtigungen.
   * **Unberechtigter Wildwuchs (Rogue Accounts):** Im Zielsystem gefundene Rechte ohne geschäftlichen Antrag.
   * **Verwaiste Konten (Orphans):** Konten ohne aktiven Mitarbeiterbezug.

### 4.3 Entscheidungsfindung (Single-Action)
Pro Eintrag triffst du eine eindeutige Entscheidung:
* **„Bestätigen“:** Das Recht ist fachlich legitimiert und wird für den nächsten Prüfzeitraum verlängert.
* **„Entziehen“ bzw. „Bereinigen / Löschen“:** Das Recht wird zur sofortigen Deprovisionierung vorgemerkt. Es wird automatisch eine Bereinigungsaufgabe für den IT-Betrieb erstellt.
* **„Legitimieren“:** Bei unberechtigtem Wildwuchs kann das Recht unter Angabe einer Begründung und Frist nachträglich als begründete Ausnahme bewilligt werden.

### 4.4 Korrekturmöglichkeit während laufender Kampagnen
* Solange eine Kampagne aktiv ist, können versehentliche Fehlklicks jederzeit korrigiert werden.
* Über die Schaltfläche **„In Bearbeitung nehmen“** lässt sich ein bereits entschiedener Eintrag wieder auf *Ausstehend* zurücksetzen.

### 4.5 Revisionssicherer Abschluss
* Sobald alle Positionen entschieden sind oder das Kampagnen-Enddatum erreicht ist, wird die Kampagne schreibgeschützt abgeschlossen.
* Ein detaillierter Revisionsbericht kann für interne und externe Auditoren als PDF/CSV heruntergeladen werden.

---

## 5. Persönliche Stellvertreter-Regelung (Urlaub & Abwesenheiten)

Damit Freigaben während deines Urlaubs oder bei Krankheit nicht liegenbleiben:
1. Öffne dein **Profil → Stellvertreter** (`/profile/deputies`, `ProfileDeputyController`).
2. Klicke auf **„Stellvertreter hinzufügen“**.
3. Wähle die vertretende Person und trage Start- und Enddatum ein.
4. Während dieser Zeitspanne kann deine Vertretung alle an dich persönlich oder über deine IRM-Stelle gerichteten Genehmigungen (Tickets/Service Requests, Changes/CAB, Prüf-Gates der Anwendungsbeschaffung und IRM-Rezertifizierungen) gleichberechtigt freigeben oder ablehnen. Gruppen-, Rollen- und Service-Center-Zuweisungen bleiben pool-basiert ohne automatische Stellvertreter-Vererbung. Im Audit-Trail wird jede Vertretung transparent dokumentiert (z. B. *„Freigegeben durch Max Mustermann i.V. für Erika Musterfrau“*).

---

## 6. Häufige Fragen & Antworten für Genehmigende

### Was passiert, wenn ich eine Freigabe versehentlich abgelehnt habe?
**Antwort:** Eine Ablehnung ist aus Compliance-Gründen sofort wirksam und schließt den Freigabevorgang ab. Der Melder muss die Anfrage neu einreichen, oder der Administrator kann bei Tickets im Bedarfsfall den Status manuell korrigieren.

### Kann ich Genehmigungen per Smartphone durchführen?
**Antwort:** Ja, die ServiceAnker-Oberfläche ist voll responsiv gestaltet. Du kannst über den Link in der E-Mail auf deinem Mobilgerät direkt entscheiden.

### Warum kann ich ein Prüf-Gate in der Anwendungsbeschaffung noch nicht freigeben?
**Antwort:** Prüfe auf der Gate-Karte in der Beschaffungsakte (`/app-procurement/{id}`), ob für dein Gate **verpflichtende Nachweisdokumente (`required_document_categories`)** (z. B. *AVV*, *TOMs* oder *Angebot*) oder **Pflicht-Testfälle** konfiguriert sind. Fehlende Pflichtdokumente werden direkt am Gate mit dem Badge `fehlt` hervorgehoben und müssen vor der Freigabe im Vorgang hochgeladen werden.


