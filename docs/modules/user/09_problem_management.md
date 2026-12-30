# Modul-Handbuch (Benutzer): 09. Problem Management & Ursachenanalyse (RCA)

> **Version:** 1.5.0  
> **Zielgruppe:** Agent, Teamlead, Problem Manager, Asset Manager, Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::PROBLEM_MANAGEMENT` (`problem_management`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Problem Management](../admin/09_problem_management.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Während das Incident Management auf die schnellstmögliche Entstörung einzelner Vorfälle abzielt, widmet sich das Modul **Problem Management & Ursachenanalyse (`problem_management`)** der nachhaltigen Identifikation und Beseitigung der **tieferliegenden Grundursache (Root Cause)** wiederkehrender oder schwerwiegender Störungen. Es bietet eine strukturierte **5-Why-Ursachenanalyse**, das **Workaround-Broadcasting** an alle gekoppelten Incidents sowie die direkte Überführung in die **Known Error Database (KEDB)** und das **Change Management (RFC)**.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Problem-Übersicht & Filterung** | `/problems` | `ProblemController` | Agent, Teamlead, Revisor |
| **Neues Problem (`PRB#`) erfassen** | `/problems/create` | `ProblemController` | Agent, Teamlead |
| **Problem-Detailansicht & 5-Why-RCA** | `/problems/{id}` | `ProblemController` | Agent, Teamlead, Revisor |
| **Incidents & CMDB-Assets verknüpfen** | `/problems/{id}/link-incident`, `/problems/{id}/link-ci` | `ProblemController` | Agent, Teamlead |
| **Workaround an Incidents broadcasten** | `/problems/{id}/broadcast-workaround` | `ProblemController` | Agent, Teamlead |
| **KEDB-Eintrag / Change (RFC) erzeugen** | `/problems/{id}/publish-kedb`, `/problems/{id}/create-change` | `ProblemController` | Agent, Teamlead |
| **Problem lösen (inkl. Incident-Auto-Close)** | `/problems/{id}/resolve` | `ProblemController` | Agent, Teamlead |
| **Problem-API (Suche & Schnellverknüpfung)** | `/api/problems/*` | `ProblemApiController` | Agent, Teamlead |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Abgrenzung: Incident vs. Problem vs. Known Error
* **Incident (`INC#`):** Einzelnes Symptom bzw. akute Störung beim Anwender (z. B. *„PDF-Druck aus ERP bricht mit Timeout ab“*).
* **Problem (`PRB#YYYY-MM-DD-lfd.Nummer`):** Die noch unbekannte oder zu untersuchende technische Ursache hinter einem oder mehreren gleichartigen Incidents.
* **Known Error (KEDB):** Ein Problem, dessen Grundursache (*Root Cause*) identifiziert und für das ein funktionierender **Workaround** dokumentiert wurde, während die endgültige Behebung (z. B. durch einen Software-Patch via Change Request) noch aussteht.

### 2.2 Der 5-stufige Problem-Lebenszyklus (`ProblemStatus`)

```mermaid
stateDiagram-v2
    [*] --> new : Problem erfasst (PRB#)
    new --> rca_in_progress : Ursachenanalyse gestartet (5-Why)
    rca_in_progress --> known_error : Root Cause & Workaround dokumentiert (KEDB)
    known_error --> pending_change : RFC zur Behebung eingereicht (CHG#)
    pending_change --> resolved : Change erfolgreich ausgerollt
    rca_in_progress --> resolved : Direkt behoben
    resolved --> closed : Nachkontrolle abgeschlossen
```

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Problem Manager, Teamleads & 2nd/3rd-Level Agents
1. **Problem erfassen & Incidents bündeln (`/problems/create`):**
   * Lege ein neues Problem an (oder klicke direkt in einem Incident auf **„Problem aus Störung erstellen“** bzw. verknüpfe dort ein bestehendes **offenes Problem** direkt per durchsuchbarem Dropdown). Wurde der zugrunde liegende Vorgang zunächst als **Service-Anfrage (`SRQ#`)** gemeldet, kannst du in dessen Karte **„Eskalation & Verknüpfungen“** über die kombinierte 1-Schritt-Aktion (*Als Störung umklassifizieren & Problem anlegen/verknüpfen*) beide Schritte atomar ausführen – auch hier steht dasselbe durchsuchbare Dropdown offener Probleme bereit.
   * Verknüpfe im Bereich **Verknüpfte Störungen (Incidents)** alle Einzelmeldungen (`INC#`), die auf dasselbe Fehlerbild zurückgehen, sowie die betroffenen **CMDB-Assets** (`/problems/{id}/link-ci`).
2. **Strukturierte Ursachenanalyse (5-Why-Methodik) durchführen (`/problems/{id}`):**
   * Wechsle in den Status **Ursachenanalyse läuft (`rca_in_progress`)**.
   * Dokumentiere schrittweise die **5-Why-Kausalkette** (*Warum ist der Dienst ausgefallen? → Warum lief der Transaktionslog-Speicher voll? → Warum griff die Log-Rotation nicht? …*), bis die tatsächliche technische oder organisatorische **Root Cause** feststeht.
3. **Workaround dokumentieren & per 1-Klick broadcasten (`/problems/{id}/broadcast-workaround`):**
   * Sobald eine Zwischenlösung gefunden ist, trage sie im Feld **Workaround** ein.
   * Klicke auf **„Workaround an alle verknüpften Incidents senden“**. Du kannst wählen, ob der Text als *interne Bearbeiternotiz* oder als *öffentlicher Kundenkommentar* in sämtliche gekoppelten Incidents eingetragen wird.
4. **In KEDB veröffentlichen & Change Request (RFC) anstoßen:**
   * Klicke auf **„In KEDB veröffentlichen“** (`/problems/{id}/publish-kedb`), damit der Workaround ab sofort im gesamten Service Desk und in der Wissensdatenbank auffindbar ist.
   * Erfordert die endgültige Behebung einen Eingriff an Produktionssystemen, klicke auf **„Change Request (RFC) erstellen“** (`/problems/{id}/create-change`). Das Problem wechselt automatisch auf `pending_change`.
5. **Problem lösen & verknüpfte Incidents automatisch mitschließen (`/problems/{id}/resolve`):**
   * Ist die Ursache endgültig beseitigt, trage die **Dauerhafte Lösung (Permanent Fix)** ein.
   * Aktiviere optional die Checkbox **„Alle offenen verknüpften Incidents automatisch mit dieser Lösung auf Gelöst setzen“** – das erspart dem Service Desk das manuelle Einzelabschließen dutzender Tickets.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Ticketing (`01_ticketing`):** Bidirektionale 1:n-Verknüpfung zwischen Problem und Incidents inkl. Workaround-Broadcasting und kaskadierender Lösung.
* **Wissensdatenbank (`05_knowledge_base`):** Synchronisiert Known Errors (`is_known_error = 1`) direkt mit der Wissensdatenbank zur schnellen Wiederverwendung im 1st-Level-Support.
* **Enterprise Change Management (`02_change_management`):** Verknüpft den behebenden Change (`CHG#`) direkt mit der Problem-Akte.
* **Major Incident Management (`10_major_incidents`):** Beim Abschluss eines Post-Incident Reviews (PIR) nach einer Großstörung kann automatisch ein Folge-Problem (`PRB#`) zur tiefgehenden Ursachenbeseitigung angelegt werden.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Wann sollte ich ein Problem statt eines normalen Incidents anlegen?**  
  Immer dann, wenn entweder **mehrere gleichartige Incidents** innerhalb kurzer Zeit auftreten (Trend), ein **Major Incident (`P1`)** nach der akuten Entstörung nachhaltig aufgearbeitet werden muss oder eine Störung zwar durch einen Neustart umgangen wurde, die eigentliche Ursache aber noch unbekannt ist.
* **Was passiert mit bereits geschlossenen Incidents, wenn ich einen Workaround broadcaste?**  
  Das Workaround-Broadcasting und das automatische Mitschließen berücksichtigen gezielt die aktuell noch **offenen** verknüpften Incidents; bereits abgeschlossene historische Tickets bleiben unverändert.
