# [F-057] Anwendungsbeschaffung: Ausklappbare rechte Beschaffungsakte (Split-Screen-Seitenleiste, Reiter-Navigation & Kontext-Einstiege)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Architecture Management, Information Security Management, Continual Improvement
* **Verwandte Features:** F-046 (Anwendungsbeschaffung Core), F-047 (Test- & QS-Dokumentation), F-055 (Progressives Dossier-Layout & LIFO-Wiedereröffnung), F-056 (Flexibler Blueprint-Workflow & Triage-Engine)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bei der Bearbeitung von Prüf-Gates im Anwendungsbeschaffungsverfahren (`/app-procurement/{id}`) befanden sich die detaillierten Antragsangaben (Intake-Fragebogen), das Protokoll abgeschlossener Vorphasen sowie die Dateianlagen und Betriebsauflagen im oberen Teil der Seite. Wenn ein zuständiger Fachprüfer weiter unten ein aktives Gate bearbeitete, musste er fortlaufend nach oben und wieder nach unten scrollen, um Angaben des Antragstellers, Ergebnisse vorheriger Prüfinstanzen oder Herstellerunterlagen einzusehen.

Mit **F-057** wird die Ergonomie der Beschaffungsbearbeitung grundlegend optimiert:
1. **Vollständige Auslagerung der Referenz-Akte in eine rechte ausklappbare Seitenleiste („Beschaffungsakte“):**
   * Auf der Hauptseite verbleiben im oberen Dossier-Kopfbereich nur noch die kompakten Basis-Stammdaten (Antragsnummer, Status, Anwendungsname, Version, Hersteller, die 4 Governance-Rollen sowie ggf. verknüpfte Betriebsüberführungs-Einträge).
   * Direkt unter dem kompakten Kopfbereich starten auf der Hauptseite sofort die **aktiven und offenen Prüfphasen**, gefolgt von der Betriebsüberführung und der Verfahrenskommunikation.
   * Sämtliche Referenz- und Akteninformationen (**Antragsangaben & Intake**, **Abgeschlossene Phasen & Freigabeprotokoll**, **Dateianlagen & Herstellerunterlagen inkl. Upload** sowie **Konsolidierte Betriebsauflagen**) ziehen vollständig in die rechte ausklappbare Seitenleiste um.
2. **Echter Split-Screen auf Desktop (`> 1200px`) & Overlay-Drawer auf kleineren Bildschirmen:**
   * Beim Ausklappen der rechten Seitenleiste (`480px–520px` Breite) rückt der Haupt-Arbeitsbereich auf Desktop-Bildschirmen nach links zusammen (`grid-template-columns: minmax(0, 1fr) 500px`).
   * Die Seitenleiste bleibt beim Scrollen am rechten Rand fixiert (`position: sticky`) und besitzt einen eigenen unabhängigen Scrollbereich. Dadurch wird kein Teil des aktiven Gate-Formulars verdeckt, und der Prüfer kann links seine Checkliste ausfüllen, während er rechts parallel in der Akte liest.
   * Auf kleineren Viewports (`<= 1200px`) gleitet die Seitenleiste als überlagerndes Slide-Over-Panel vom rechten Bildschirmrand ein.
3. **Übersichtliche Reiter-Navigation (3 Tabs) innerhalb der Seitenleiste:**
   * **Tab 1 – „Antrag & Intake“:** Kompakte Stammdaten-/Rollenübersicht sowie alle Antragsangaben und Fachfragen des Antragstellers (`intake_data`).
   * **Tab 2 – „Vorphasen“:** Chronologisches Protokoll aller abgeschlossenen Prüfphasen inkl. Prüfvermerke, erfasster Prüffelder, dokumentierter Testfälle und der LIFO-Wiedereröffnung für die zuletzt geschlossene Phase (`F-055`).
   * **Tab 3 – „Unterlagen & Auflagen“:** Konsolidierte Betriebsauflagen aus den Fachprüfungen sowie der zentrale Dokumentenpool (Herstellerunterlagen herunterladen und neue Dokumente direkt in der Seitenleiste hochladen).
4. **Drei ergonomische Einstiegswege (Trigger) & LocalStorage-Persistenz:**
   * **1. Mitscrollender Button oben rechts („Beschaffungsakte einblenden“, `.proc-dossier-top-sticky`):** Sitzt ganz rechts außen in der oberen Werkzeugleiste (rechts neben *„PDF-Dossier erzeugen“*) und wandert beim Herunterscrollen dezent oben rechts mit. Sobald die Beschaffungsakte geöffnet ist, wird dieser Button automatisch ausgeblendet (da in der geöffneten Akte oben rechts der *„Schließen“*-Button bereitsteht), während *„Ad-hoc-Prüfschritt einfügen“* und *„PDF-Dossier erzeugen“* direkt über der Chevron-Pipeline stehen bleiben und gemeinsam mit ihr eingerückt werden.
   * **2. Schnellzugriffs-Buttons in der oberen Dossier-Kopfkarte:** Klickbare Buttons mit Zähler-Badges für die 3 Reiter (*„Antragsangaben“*, *„Abgeschlossene Phasen“*, *„Unterlagen & Auflagen“*).
   * **3. Kontext-Buttons direkt im Header jedes aktiven Gates:** Öffnen per 1-Klick die Beschaffungsakte (oder springen bei Pflichtdokumenten direkt in den Tab *„Unterlagen & Auflagen“*).
   * Standardmäßig startet die Seitenleiste beim ersten Aufruf eingeklappt (fokusierter Arbeitsbereich), merkt sich jedoch den letzten Zustand (offen/geschlossen sowie aktiver Tab) im `localStorage` des Browsers.

### User Stories
* **Als Fachprüfer (ISB, Datenschutz, Architektur, Einkauf)** möchte ich während der Bearbeitung meines Prüf-Gates die Antragsangaben, Vorphasen-Ergebnisse und Herstellerunterlagen in einer rechten Split-Screen-Seitenleiste neben meinem Formular geöffnet halten, damit ich ohne Hoch- und Runterscrollen fundiert prüfen und entscheiden kann.
* **Als Antragsteller & Bearbeiter** möchte ich über die Reiter in der Beschaffungsakte gezielt zwischen Fachfragen, Freigabeprotokoll und Dokumenten-Upload wechseln können, ohne durch eine endlose Gesamtseite scrollen zu müssen.
* **Als Prüfer (Revisor)** möchte ich direkt aus dem kompakten Dossier-Kopfbereich oder über die Seitenlasche alle abgeschlossenen Phasen und Auflagen strukturiert einsehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Berechtigungs-Slugs eingeführt; alle bestehenden Berechtigungen aus `F-046`, `F-047` und `F-055` gelten unverändert innerhalb der Seitenleiste:

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Berechtigungen |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf alle Tabs der Beschaffungsakte, Dokumenten-Upload und LIFO-Wiedereröffnung | `procurement.manage`, `procurement.gate.reopen` |
| **Teamlead** | Vollständige Einsicht der Akte, Gate-Bearbeitung, Wiedereröffnung der zuletzt geschlossenen Phase | `procurement.view`, `procurement.gate.reopen` |
| **Agent / Prüfer** | Parallele Nutzung von Gate-Formular (links) und Beschaffungsakte (rechts) | `procurement.view`, `procurement.gate.decide` |
| **Requester** | Einsicht in eigene Antragsdaten, Vorphasen und Upload weiterer Unterlagen im Akten-Tab | `procurement.view` |
| **Revisor** | Lesender Zugriff auf alle 3 Reiter der Beschaffungsakte | `procurement.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Für dieses ergonomische UI-/UX-Feature sind **keine Datenbank-Migrationen** erforderlich. Die Speicherung des Seitenleisten-Zustands (`serviceanker_proc_dossier_open` und `serviceanker_proc_dossier_tab`) erfolgt clientseitig im `localStorage` des Browsers.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Keine Änderungen an Enums, Models, DTOs oder Repositories notwendig; alle benötigten Domänenobjekte (`$procurement`, `$completedStages`, `$activeOrPendingStages`, `$attachments`, `$conditionsList`) werden bereits typisiert an den View übergeben.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* Die Geschäftslogik im `AppProcurementService` (insbesondere Gate-Entscheidungen, LIFO-Wiedereröffnung aus `F-055` und Datei-Uploads) sowie die atomare Audit-Trail-Protokollierung im `AuditLogRepository` bleiben unverändert in Kraft.

---

## 6. Controller, Views & GUI-Architektur

### View-Architektur (`views/procurement/show.php`)
* **Split-Screen-Wrapper (`.proc-workspace-split`):**
  * Umschliesst den linken Haupt-Arbeitsbereich (`.proc-workspace-main`) und die rechte ausklappbare Seitenleiste (`<aside class="proc-dossier-sidebar" id="proc-dossier-sidebar">`).
* **Linker Haupt-Arbeitsbereich (`.proc-workspace-main`):**
  1. Prozessfortschritt (Pipeline) & Status-/Kontext-Banner.
  2. Fachprüfer-Cockpit („Mein Prüf-Fokus“).
  3. Kompakte Dossier-Kopfkarte (Basis-Stammdaten, 4 Governance-Rollen, verknüpfte Betriebsüberführungs-Einträge) + Schnellzugriffs-Leiste zum direkten Öffnen der 3 Akten-Tabs.
  4. Aktive & noch offene Prüfphasen (`$activeOrPendingStages`) mit Kontext-Button `data-dossier-open-tab="..."` in jedem Gate-Header.
  5. Betriebsüberführung (`transition`) & Verfahrenskommunikation (`clarifications` + `comments`).
* **Rechte Seitenleiste (`.proc-dossier-sidebar`):**
  * Sticky/Fixierter Kopfbereich mit Titel *„Beschaffungsakte“*, Antragsnummer und Schließen-Button (`data-dossier-toggle`).
  * 3-Reiter-Navigation (`.proc-dossier-tabs`):
    * `data-dossier-tab-btn="intake"` $\rightarrow$ **Antrag & Intake** (`#dossier-pane-intake`)
    * `data-dossier-tab-btn="stages"` $\rightarrow$ **Abgeschlossene Phasen** (`#dossier-pane-stages`)
    * `data-dossier-tab-btn="docs"` $\rightarrow$ **Unterlagen & Auflagen** (`#dossier-pane-docs`)
* **Mitscrollender Seitenleisten-Schalter (`.proc-dossier-floating-toggle`):**
  * Am rechten Bildschirmrand positionierter Button (`data-dossier-toggle`), der beim Scrollen immer sichtbar bleibt und den aktuellen Öffnungszustand anzeigt.

### JavaScript-Modul (`public/assets/js/modules/procurement.js`)
* Neue Initialisierungsfunktion `initDossierSidebar()`:
  * Steuert das Ein- und Ausklappen von `#proc-dossier-root` / `#proc-dossier-sidebar` über deklarative Attribute (`data-dossier-toggle`, `data-dossier-open-tab`, `data-dossier-close`).
  * Steuert den Reiter-Wechsel (`data-dossier-tab-btn`).
  * Synchronisiert `aria-expanded` und `aria-selected` für volle Barrierefreiheit (WCAG 2.1 AA).
  * Speichert und restauriert den Öffnungszustand (`serviceanker_proc_dossier_open`) sowie den aktiven Tab (`serviceanker_proc_dossier_tab`) über `localStorage`.

### CSS-Design (`public/assets/css/components.css`)
* `.proc-workspace-split` & `.proc-workspace-split.is-dossier-open` für den responsiven Split-Screen (`grid-template-columns: minmax(0, 1fr) 500px` ab `1201px`, Slide-Over-Drawer bis `1200px`).
* `.proc-dossier-sidebar`, `.proc-dossier-header`, `.proc-dossier-tabs`, `.proc-dossier-body` und `.proc-dossier-floating-toggle` ausschließlich mit CSS Custom Properties (`var(--...)`) gemäß `docs/gui_guidelines.md`.

---

## 7. Abnahmekriterien & Testfälle

- [x] Oben im Hauptbereich stehen nur noch die kompakten Basis-Stammdaten (Titel, Status, Governance-Rollen); darunter starten sofort die aktiven Prüfphasen.
- [x] Intake-Antragsangaben, abgeschlossene Phasen sowie Dateianlagen (inkl. Upload) und Betriebsauflagen sind vollständig in die 3 Reiter der rechten Seitenleiste („Beschaffungsakte“) ausgelagert.
- [x] Auf Desktop (`> 1200px`) öffnet die Seitenleiste als echter Split-Screen neben den aktiven Gates, ohne Formularelemente zu verdecken, und scrollt eigenständig.
- [x] Die Seitenleiste lässt sich über alle 3 Einstiegswege (mitscrollender Laschen-Button am rechten Rand, Dossier-Kopfbereich/Toolbar, Kontext-Button im Gate-Header) bedienen.
- [x] Der Zustand (offen/geschlossen und aktiver Reiter) wird im `localStorage` gespeichert (Initialzustand: eingeklappt).
- [x] Strikte Einhaltung von `docs/gui_guidelines.md` (keine Inline-Scripts/-Styles, keine `#hex`-Farben, keine Emojis, informelles „Du“).
- [x] Alle Unit-Tests sowie `php bin/verify_docs.php` laufen fehlerfrei durch.
