# Modul-Handbuch (Benutzer): 03. CMDB, Inventarverwaltung & SACM

> **Version:** 1.6.1  
> **Zielgruppe:** Agent, Teamlead, Asset Manager, Approver, Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::CMDB` (`cmdb`)  
> **Verwandte Dokumente:** [Admin-Handbuch: CMDB & SACM](../admin/03_cmdb.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **CMDB, Inventarverwaltung & Service Configuration Management (`cmdb`)** verwaltet sämtliche Configuration Items (CIs) wie Server, Notebooks, Netzwerkkomponenten, Datenbanken, Fachanwendungen und IT-Services über ihren gesamten Lebenszyklus. Durch das integrierte **Service Configuration Management (SACM)** bietet es zudem eingefrorene Soll-Baselines, automatisierte Drift-Erkennung bei unautorisierten Konfigurationsänderungen sowie eine interaktive Topologie- und Auswirkungsanalyse (*Blast Radius*).

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **CMDB-Inventar & Asset-Suche** | `/cmdb` | `CmdbController` | Agent, Teamlead, Asset Manager, Revisor |
| **Neues Configuration Item (CI) anlegen** | `/cmdb/create` | `CmdbController` | Agent, Asset Manager |
| **CI-Detailansicht, Attribute & Historie** | `/cmdb/{id}`, `/cmdb/{id}/edit` | `CmdbController` | Agent, Teamlead, Asset Manager, Revisor |
| **QR-Code-Etikett & Mobiler Inventur-Scan** | `/cmdb/{id}/qr`, `/cmdb/scan` | `CmdbController` | Agent, Asset Manager |
| **SACM: Interaktive Topologie & Blast-Radius** | `/cmdb/{id}/topology` | `SacmController` | Agent, Teamlead, Approver, Asset Manager, Revisor |
| **SACM: Configuration Baselines (Snapshots)** | `/cmdb/baselines` | `SacmController` | Asset Manager, Teamlead, Revisor |
| **SACM: Konfigurations-Drifts prüfen** | `/cmdb/drifts` | `SacmController` | Asset Manager, Teamlead, Revisor |
| **SACM: Configuration Health & Compliance** | `/cmdb/health` | `SacmController` | Agent, Teamlead, Asset Manager, Approver, Revisor, Admin |
| **Topologie-Graph JSON-Endpunkt** | `/api/cmdb/{id}/topology` | `CiTopologyApiController` | Agent, Teamlead, Asset Manager |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Configuration Items (CIs), Nummernkreise & Typ-Vorlagen
* **Klassifizierung & automatische Nummerierung:** Jedes CI besitzt eine eindeutige **CI-Nummer** (z. B. `CI-SRV-260001`), eine optionale **Inventarnummer** (`asset_tag`), einen Gerätetyp (einen der 6 Standard-Typen *Server*, *Workstation*, *Netzwerk*, *Software*, *Cloud-Service*, *Datenbank* oder einen administrativ angelegten eigenen Gerätetyp wie *Drucker*, *Smartphone* oder *Monitor*) sowie verantwortliche Rollen (technischer Verantwortlicher, Fachverantwortlicher / organisatorische Stelle aus dem IRM). Sofern in der CMDB-Typ-Vorlage ein Nummernschema hinterlegt ist, zählt ServiceAnker die Nummern bei Neuanlagen automatisch und kollisionsfrei hoch.
* **Dynamische Typ-Attribute:** Je nach gewähltem CI-Typ blendet das Formular spezifische technische Zusatzfelder ein (z. B. CPU/RAM/OS-Version bei Servern, Lizenzmodell/Hosting-Art bei Applikationen).
* **CI-Lebenszyklusstatus (`CiStatus`):**
  * `planned` (Geplant / Im Onboarding)
  * `in_stock` (Auf Lager / Reserve)
  * `active` (Produktiv im Betrieb)
  * `maintenance` (In Wartung / Reparatur)
  * `retired` / `decommissioned` (Ausgemustert – bei Datenträgern mit optionalem DIN-66399-Vernichtungsnachweis).

### 2.2 Beziehungsmodell & Blast-Radius-Analyse (SACM)
CIs werden über gerichtete Abhängigkeitstypen miteinander verknüpft:
* `runs_on` / `hosted_on` (z. B. Fachanwendung läuft auf Datenbank- und Applikationsserver)
* `depends_on` (z. B. Webshop hängt ab von Zahlungs-Gateway)
* `connected_to` (z. B. Server verbunden mit Core-Switch)
Anhand dieses Graphen berechnet der `SacmController` bei Störungen oder geplanten Changes sofort den **Upstream- und Downstream-Impact (Blast Radius)**: Fällt ein Core-Switch oder Datenbankserver aus, siehst du auf einen Blick, welche Geschäftsprozesse und Abteilungen indirekt betroffen sind.

### 2.3 Configuration Baselines & Drift-Detection
* **Baseline:** Ein kryptografisch gesicherter Snapshot des freigegebenen Soll-Zustands eines CIs (Attribute + Beziehungen) nach einem erfolgreichen Change oder Go-Live.
* **Configuration Drift:** Meldet ein automatisierter Discovery-Scanner (oder ein externer i-doit-Sync) veränderte Ist-Werte (z. B. geänderte OS-Version, offener Port oder verringerter Arbeitsspeicher), ohne dass hierfür ein genehmigter Change im Wartungsfenster vorlag, erzeugt ServiceAnker automatisch einen **Drift-Eintrag** zur Überprüfung.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Asset Manager & Agents: CIs pflegen, verknüpfen & per QR-Code scannen
1. **CI suchen & Detailakte prüfen (`/cmdb`):**
   * Filtere nach CI-Typ, Status, hierarchischem Standort (inkl. aller untergeordneten Knoten), Zuweisungsstatus, persönlich zugewiesenem Benutzer oder Kritikalität oder nutze `Strg + K` für die Direktsuche nach Hostname, Seriennummer oder IP-Adresse.
   * In der Detailansicht (`/cmdb/{id}`) siehst du oben die Stammdaten (inkl. hierarchischem Standortpfad und aktiver persönlicher Zuordnung) sowie dynamische Typ-Attribute. Alle verknüpften Detail-Karten (**Persönliche Zuordnung & Ausgabehistorie**, Beziehungen, Verträge & Lizenzen, Tickets, Changes, Sicherheit & SBOM, IRM-Zertifizierung, Konnektoren) starten eingeklappt mit Zähler-Badges, lassen sich einzeln oder per **„Alle aufklappen / Alle einklappen“** öffnen und laden wachsende Tabellen initial mit den **10 aktuellsten Einträgen** (mit Gesamtanzahl und **„Alle anzeigen“**-Link).
   * Über die Karte **Persönliche Zuordnung & Ausgabehistorie** weist du Endgeräte einem Benutzer zu, übergibst sie an eine neue Person oder buchst die Rücknahme inkl. optionaler Notiz und Rückgabegrund. Beim Ausmustern (inkl. DIN 66399) wird eine offene Zuordnung automatisch geschlossen.
2. **Neues CI erfassen, Nummern-Vorschau nutzen & Beziehungen anlegen (`/cmdb`):**
   * Klicke auf **Neues Gerät anlegen** und wähle zuerst den **Gerätetyp** – die Live-Vorschau zeigt dir sofort die nächste automatische CI-Nummer (und ggf. Inventarnummer) an. Lass das Feld für die automatische Vergabe leer oder überschreibe es manuell, sofern die Vorlage dies erlaubt.
   * Bestehende CIs behalten beim Bearbeiten (`/cmdb/{id}/edit`) ihre Nummern; fehlt noch eine Inventarnummer und die Vorlage definiert ein Schema, kannst du sie per Option *„Inventarnummer beim Speichern automatisch vergeben“* sauber nachgenerieren.
   * Füge im Reiter **Beziehungen** übergeordnete oder abhängige CIs hinzu (`depends_on`, `runs_on`).
3. **QR-Code-Etiketten drucken & Mobile Inventur durchführen (`/cmdb/{id}/qr`, `/cmdb/scan`):**
   * Klicke in der CI-Detailansicht auf **QR-Label drucken**, um ein druckfertiges Etikett für das Gehäuse zu erzeugen.
   * Öffne bei Vor-Ort-Einsätzen auf deinem Smartphone oder Tablet `/cmdb/scan`. Beim Scannen des Aufklebers öffnet sich sofort die Asset-Akte, um eine Inventurprüfung mit einem Klick zu bestätigen (`last_verified_at`) oder direkt ein Störungsticket für dieses Gerät zu eröffnen.

### 3.2 Für Spezialisten, Change-Prüfer & Revisoren: SACM-Topologie, Baselines & Drifts nutzen
1. **Interaktiven Topologie-Graphen analysieren (`/cmdb/{id}/topology`):**
   * Öffne in einem CI den Button **Topologie & Blast-Radius**.
   * Der native SVG-Graph visualisiert mehrstufig alle abhängigen Systeme. Aktive Störungen oder geplante Wartungen an Knoten werden farblich hervorgehoben.
2. **Baseline einfrieren (`/cmdb/baselines`):**
   * Klicke in der CI-Akte oder unter `/cmdb/baselines` auf **Neue Baseline erstellen**, vergib eine Versionsbezeichnung (z. B. *„Post-Patchday Q4/2026“*) und friere den aktuellen Soll-Zustand revisionssicher ein.
3. **Konfigurations-Drifts auflösen (`/cmdb/drifts`):**
   * Öffne die Drift-Übersicht, um Abweichungen zwischen der aktiven Baseline und dem gemeldeten Ist-Zustand (Soll vs. Ist-Diff) zu prüfen.
   * Entscheide je Drift: **Als neue Baseline akzeptieren** (nachträgliche Autorisierung) oder **Incident / Remediation-Ticket erzeugen**, um die unautorisierte Änderung rückgängig zu machen.
4. **Configuration Health prüfen & Regeln steuern (`/cmdb/health`):**
   * Überwache im Health-Cockpit, ob aktive CIs gegen CMDB-Qualitätsregeln verstoßen (z. B. fehlende oder inaktive Verantwortliche bzw. unbesetzte Stellen, fehlende Stamm- oder Zusatzfelder, verwaiste CIs ohne Beziehungen, fehlende Wartungsverträge, veraltete Datenbestände, fehlende Baselines, offene Drifts, ungeklärter Zugriffskontroll-Status oder exponierte/hochkritische Systeme ohne Mindest-Absicherung) und filtere gezielt nach Schweregrad, Regel oder Gerätetyp. Ausgemusterte CIs erzeugen keine Verstöße.
   * Mit der Berechtigung zur Policy-Verwaltung (standardmäßig Admin, Teamlead und Asset Manager) kannst du bestehende Standardregeln anpassen oder deaktivieren, über **Neue Prüfregel** eigene Prüfregeln (inkl. Mehrfach-Gerätetyp-Auswahl, Status-Filter und Custom-Attributen) anlegen, eigene Regeln löschen und jederzeit ein vollständiges Audit auslösen.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Ticketing (`01_ticketing`):** In Vorlagen können CMDB-Auswahlfelder (`cmdb_ci`) eingebunden werden. Bei Auswahl eines Assets im Ticket übernimmt ServiceAnker automatisch hinterlegte Attribute (z. B. Applikationsverantwortlicher als Genehmiger).
* **Change Management (`02_change_management`):** Verknüpfte Changes (`CHG#`) werden direkt in der CI-Detailansicht (`/cmdb/{id}`) angezeigt (unter Wahrung von Berechtigungen und vertraulichen Service-Centern). Zudem prüfen Changes Kollisionen anhand der CI-Abhängigkeiten und aktualisieren nach erfolgreichem Rollout automatisch die CI-Attribute und Baselines.
* **Schwachstellenmanagement (`16_vulnerability_management`):** Beim Anlegen, Bearbeiten oder Ändern des Status eines CIs (z. B. Außerbetriebnahme) prüft ServiceAnker das Asset automatisch gegen bekannte Schwachstellen-Advisories und bereinigt veraltete Zuordnungen. Änderungen an Schutzbedarf oder Netzexposition bewerten alle offenen Schwachstellen-Findings des Systems sofort neu (Risiko-Score und Behebungs-SLA). Direkt auf `/cmdb/{id}` kannst du zudem über **„Linux-SBOM erzeugen“** das abhängigkeitsfreie Skript `serviceanker-linux-sbom.sh` herunterladen, den passenden lokalen oder API-Push-Befehl (inkl. optionaler App-Lockfiles & Container-Images) erzeugen, erkannte OS-/Kernel-Daten optional am CI synchronisieren, importierte SBOM-Dokumente einzeln verwalten und große Paketlisten filtern sowie paginiert durchsuchen.
* **Vertrags- & Lizenzmanagement (`12_contract_and_license_management`):** CIs sind direkt mit Wartungs-/Leasingverträgen und Software-Lizenzinstallationen gekoppelt. Bei Ausmusterung (`retired`) eines Speichermediums wird der DIN-66399-Nachweis direkt am CI hinterlegt.
* **Anwendungsbeschaffung (`13_app_procurement`):** Bereits beim Beschaffungsantrag prüft das System auf ähnliche CIs in der CMDB (Duplikatschutz) und legt beim Go-Live per 1-Klick-Transition automatisch das produktive Applikations-CI an.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Warum sind manche Felder eines CIs als „Extern verwaltet (i-doit)“ gekennzeichnet?**  
  Wenn in deiner Umgebung der bidirektionale externe CMDB-Connector aktiv ist, stammen die Kernstammdaten führend aus dem externen System (z. B. i-doit) und werden regelmäßig synchronisiert. Über den Deep-Link-Button springst du direkt zum Datensatz im Quellsystem.
* **Wann sollte ich eine neue SACM-Baseline erstellen?**  
  Empfohlen wird eine neue Baseline nach jeder Erstinbetriebnahme (Go-Live) sowie nach jedem abgeschlossenen Normal- oder Emergency-Change an geschäftskritischen Servern und Applikationen.
* **Wie verknüpfe ich ein Ticket nachträglich mit einem betroffenen Gerät?**  
  Öffne das Ticket (`/tickets/{id}`), klicke in der rechten Seitenleiste im Abschnitt **Verknüpfte CMDB-Assets** auf **Asset hinzufügen** und wähle das Gerät über den Namen oder Asset-Tag aus.
