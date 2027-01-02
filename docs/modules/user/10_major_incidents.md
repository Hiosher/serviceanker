# Modul-Handbuch (Benutzer): 10. Major Incident Management (MIM) & Live-War-Room

> **Version:** 1.7.0  
> **Zielgruppe:** Agent, Teamlead, Incident Commander, Approver, Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::MAJOR_INCIDENTS` (`major_incidents`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Major Incidents](../admin/10_major_incidents.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Major Incident Management & Live-War-Room (`major_incidents`)** stellt einen hochstrukturierten Krisen-Workflow für unternehmenskritische Großstörungen (**Priorität P1 / Major Incidents**) bereit. Es unterstützt die formale Ernennung eines **Incident Commanders**, koordiniert interdisziplinäre Entstör-Teams (*Incident Swarming*) in einem sekundengenauen **Live-War-Room**, steuert getaktete **Stakeholder-Broadcasts** (30/60-Minuten-Zyklus) und sichert die strukturierte Nachbereitung im **Post-Incident Review (PIR)**.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Krisen-Cockpit (Übersicht Großstörungen)** | `/major-incidents` | `MajorIncidentController` | Agent, Teamlead, Incident Commander, Revisor |
| **Ticket zum Major Incident deklarieren** | `/tickets/{id}/declare-major` | `MajorIncidentController` | Teamlead, Incident Commander, Agent |
| **Live-War-Room (Timeline, Swarm & Comms)** | `/major-incidents/{id}/war-room` | `MajorIncidentController` | Incident Commander, Swarm-Team, Teamlead |
| **Post-Incident Review (PIR & Lessons Learned)** | `/major-incidents/{id}/pir` | `MajorIncidentController` | Incident Commander, Teamlead, Revisor |
| **Echtzeit-War-Room-Updates (API)** | `/api/major-incidents/{id}/*` | `MajorIncidentApiController` | Incident Commander, Swarm-Team |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Rollenverteilung im Krisenfall (Incident Swarming)
Damit während einer kritischen Großstörung die technischen Spezialisten ungestört an der Diagnose und Entstörung arbeiten können, trennt das MIM-Modul die Verantwortlichkeiten strikt:
* **Incident Commander (IC):** Trägt die Gesamtverantwortung für die Koordination im War-Room, trifft Eskalationsentscheidungen und steuert die Statusübergänge.
* **Communications Lead (Comms):** Verfasst die regelmäßigen Management- und Kunden-Updates (Stakeholder-Broadcasts) und pflegt die Statusseite.
* **Technical Lead / Scribe & Subject Matter Experts (SMEs):** Fokussieren sich auf die technische Eingrenzung (Netzwerk, Datenbank, Applikation, Security) und dokumentieren Hypothesen sowie Befunde in der Live-Timeline.

### 2.2 Der 4-Phasen-Krisenzyklus (`MajorIncidentStatus`)

```mermaid
stateDiagram-v2
    [*] --> declared : Deklaration aus P1-Incident (War-Room eröffnet)
    declared --> investigating : Swarm-Team analysiert & grenzt Ursache ein
    investigating --> mitigating : Notfallmaßnahme / Workaround / Emergency Change wird ausgerollt
    mitigating --> resolved : Betrieb wiederhergestellt (Übergang ins PIR)
    resolved --> pir_completed : Post-Incident Review & Lessons Learned abgeschlossen
```

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Großstörung deklarieren (`/tickets/{id}`)
1. Öffne das betroffene Störungsticket (`/tickets/{id}`). Wurde die Meldung versehentlich als **Service-Anfrage (`SRQ#`)** erfasst, bietet die Karte **„Eskalation & Verknüpfungen“** zusätzlich die kombinierte 1-Schritt-Aktion **„Als Störung umklassifizieren & Großstörung ausrufen“** (`/tickets/{id}/reclassify-and-declare-major`), sofern neben `major_incident.declare` (inkl. Teamleitungs-Mandat) auch `ticket.reclassify` vorliegt.
2. Klicke in der Seitenleiste im Bereich **Großstörung (Major Incident)** auf **„Als Major Incident deklarieren“** bzw. starte das kombinierte Eskalationsformular.
3. Bestätige im modalen Dialog den verantwortlichen **Incident Commander**, hinterlege optional den Direktlink zur Audio-/Video-Krisenbrücke (z. B. Microsoft Teams / Webex Konferenz-URL) sowie den geschätzten geschäftlichen Impact und eröffne den War-Room.

### 3.2 Koordination im Live-War-Room (`/major-incidents/{id}/war-room`)
1. **Swarm-Team zusammenstellen:**
   * Weise im Panel **Swarm-Roster** die benötigten Spezialisten ihren Krisenrollen (*Incident Commander*, *Communications Lead*, *Technical Lead*, *Network/DB/App SME*) zu.
2. **Sekundengenaue Krisen-Timeline (Logbuch) führen:**
   * Jeder Teilnehmer protokolliert wichtige Beobachtungen, ausgeschlossene Hypothesen, durchgeführte Konfigurationsschritte und Entscheidungen als typisierte Timeline-Einträge (*Befund*, *Maßnahme*, *Entscheidung*, *Meilenstein*).
   * Alle Einträge sind mit exaktem UTC-Zeitstempel für das spätere PIR und die Revision gesichert.
3. **Getaktete Stakeholder-Broadcasts versenden (30-/60-Minuten-Timer):**
   * Ein visueller Countdown im War-Room erinnert den *Communications Lead* an das nächste fällige Management-Update.
   * Verfasse das Status-Update (*Aktuelle Auswirkung*, *Laufende Maßnahme*, *Nächster Bericht um HH:MM Uhr*) und versende es per Klick an den Krisenverteiler sowie optional als Banner auf die **Statusseite (`/status`)**.

### 3.3 Entstörung abschließen & Post-Incident Review durchführen (`/major-incidents/{id}/pir`)
1. Sobald der Normalbetrieb wiederhergestellt ist, setzt der Incident Commander den Status im War-Room auf **Entstört (`resolved`)**.
2. Öffne das **Post-Incident Review (`/major-incidents/{id}/pir`)**:
   * **Automatische Kennzahlen:** Das System berechnet automatisch **Time-to-Detect (TTD)**, **Time-to-Engage (TTE)** und **Time-to-Mitigate (TTM)** anhand der War-Room-Timeline.
   * **Lessons Learned dokumentieren:** Halte fest, *was gut lief*, *wo Verzögerungen auftraten* und welche *Präventivmaßnahmen* beschlossen wurden.
   * **1-Klick-Folgeprozesse:** Erzeuge direkt aus dem PIR ein **Problem-Ticket (`PRB#`)** für die tiefgehende Ursachenbeseitigung, bevor du das PIR als **Abgeschlossen (`pir_completed`)** markierst.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Ticketing (`01_ticketing`):** Das ursächliche Ticket wird als führender Master-Incident markiert; betroffene Einzelmeldungen von Anwendern werden als Child-Tickets gebündelt.
* **Statusseite (`07_status_page`):** Direkte Kopplung zur Schaltung von `major_outage`-Statusmeldungen und globalen Portal-Warnbannern.
* **Enterprise Change Management (`02_change_management`):** Benötigt die Entstörung einen sofortigen Eingriff, kann direkt aus dem War-Room ein **Emergency Change** im Fast-Track-Verfahren gestartet werden.
* **Outbound Webhooks (`00_base`):** Das Ereignis `major_incident.declared` kann automatisch Echtzeit-Alarme in Microsoft Teams-, Slack- oder PagerDuty-Kanäle senden.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Warum sind Einträge in der War-Room-Timeline nachträglich nicht löschbar?**  
  Die War-Room-Timeline dient als revisionssicheres Echtzeit-Einsatzprotokoll (Blackbox-Prinzip). Sollte sich eine frühere Annahme als falsch herausstellen, wird einfach ein neuer Timeline-Eintrag vom Typ *Befund / Korrektur* ergänzt.
* **Kann ich ein abgeschlossenes Post-Incident Review als Bericht exportieren?**  
  Ja, über den Button **„Drucken / PDF“** in der PIR-Ansicht erhältst du einen sauber formatierten Management-Abschlussbericht inklusive vollständiger Timeline und Kennzahlen.
