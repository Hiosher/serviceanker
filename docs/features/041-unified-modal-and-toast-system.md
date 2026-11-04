# [F-041] Einheitliches modales Dialog-, Bestätigungs- & Toast-System

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Information Security Management
* **Verwandte Features:** F-023 (Ticket-Ergonomie), F-040 (Topbar-Ergonomie)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang wurden im System an diversen Stellen für sicherheitskritische Nachfragen (z. B. Löschen von Rollen, Postfächern, Makros, CI-Verknüpfungen oder Eskalation zu P1-Großstörungen) sowie für asynchrone Statusrückmeldungen native Browser-Dialoge (`window.confirm()`, `window.alert()`, `window.prompt()`) verwendet.

Diese nativen Dialoge weisen erhebliche Nachteile auf:
1. **Inkonsistentes Erscheinungsbild:** Jeder Webbrowser und jedes Betriebssystem rendert Alert- und Confirm-Boxen nach eigenem Schema (oft grau, deplatziert und optisch fremd zur ServiceAnker-Designsprache).
2. **Verletzung der GUI-Richtlinien:** Gemäß `docs/gui_guidelines.md` Abschnitt 7.3 sind Inline-Script-Handler (`onsubmit="return confirm('...')"`, `onclick="return confirm('...')"` in Formularen) unerwünscht.
3. **Mangelnde Flexibilität & Klick-Ballast:** Kurze Erfolgsmeldungen (z. B. *„API-Schlüssel kopiert!“*) blockierten den Arbeitsfluss durch ein modales Klick-Erfordernis („OK“).
4. **Fehlende visuelle Semantik:** Destruktive Löschaktionen sahen exakt gleich aus wie harmlose Infomeldungen.

Mit F-041 wird ein zentrales, leichtgewichtiges, barrierefreies (WCAG 2.1 AA) und abhängigkeitsfreies Vanilla-JS- und CSS-Dialogsystem eingeführt. Es unterscheidet strikt zwischen:
- **Modalen Bestätigungs- & Eingabedialogen (`confirm`, `alert`, `prompt`):** Blockieren gezielt die Aktion, besitzen einheitliche Tokens (`--bg-surface`, `--radius`, SVG-Icons, Focus-Trap, ESC/Enter-Steuerung) und stellen bei destruktiven Aktionen den Standardfokus sicherheitshalber auf „Abbrechen“.
- **Dezenten Toast-Benachrichtigungen (`toast.success`, `toast.info`, `toast.warning`, `toast.error`):** Nicht-blockierende, animierte Benachrichtigungen in der rechten unteren Bildschirmecke, die sich automatisch nach wenigen Sekunden ausblenden und Klicks einsparen.
- **Deklarativem HTML-Attribut-System (`data-confirm`):** Formulare und Buttons benötigen keine JavaScript-Inline-Codeblöcke mehr, sondern werden automatisch per Event-Delegation abgefangen.

### User Stories
* **Als Bearbeiter oder Administrator** möchte ich beim Auslösen unumkehrbarer oder kritischer Aktionen (z. B. Datensätze löschen, War-Room eröffnen) einen klar verständlichen, optisch ansprechenden Bestätigungsdialog im ServiceAnker-Design sehen, dessen Standardfokus auf „Abbrechen“ liegt, um versehentliches Löschen zu verhindern.
* **Als Benutzer** möchte ich bei einfachen Aktionen wie dem Kopieren von Schlüsseln oder Tokens eine dezente Toast-Meldung erhalten, ohne einen modalen Dialog wegklicken zu müssen.
* **Als Entwickler** möchte ich Formulare deklarativ mit `data-confirm="..."` versehen können und in JavaScript über intuitive Promises (`await ServiceAnker.confirm(...)`, `ServiceAnker.toast.success(...)`) arbeiten.

---

## 2. Rollen & Berechtigungen (RBAC)

Das Modalsystem ist ein rein clientseitiges, ergonomisches UI-Framework und betrifft alle Benutzerrollen (Melder, Bearbeiter, Genehmiger, Teamlead, Admin, Revisor) gleichermaßen. Es werden keine neuen Backend-Berechtigungen benötigt.

---

## 3. Datenbank-Design & Migrationen

Keine Datenbankänderungen erforderlich.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Keine Änderungen an Backend-Domänenmodellen.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Die bestehenden Transaktionsgrenzen und Audit-Logs der Controller und Services bleiben vollständig unberührt, da die Formulare nach erfolgter Bestätigung im Modal regulär per POST abgesendet werden.

---

## 6. Controller, Views & Frontend-Architektur

### 6.1 JavaScript-Architektur (`public/assets/js/modules/modal.js`)
* **`ServiceAnker.confirm(message, options): Promise<boolean>`:**
  Erzeugt ein zentriertes Modal mit Titel, konfigurierbarem SVG-Icon (z. B. Gefahrensymbol bei `type: 'danger'`), Abbruch- und Bestätigungs-Button.
* **`ServiceAnker.alert(message, options): Promise<void>`:**
  Modaler Hinweis für wichtige Pflichtmeldungen mit einem Schließen-Button.
* **`ServiceAnker.prompt(message, defaultValue, options): Promise<string|null>`:**
  Modaler Dialog mit Texteingabefeld (z. B. Stornierungsbegründung im Mail-Monitor).
* **`ServiceAnker.toast(message, options)`:**
  Erzeugt Toast-Meldungen im Stack (unten rechts). Komfort-Methoden:
  `ServiceAnker.toast.success(msg)`, `ServiceAnker.toast.info(msg)`, `ServiceAnker.toast.warning(msg)`, `ServiceAnker.toast.error(msg)`.
* **Deklarativer Event-Delegator (`initModalInterception()`):**
  Fängt `submit`-Events auf Formularen mit `data-confirm` sowie Klicks auf Buttons mit `data-confirm` automatisch ab und führt das Absenden erst nach Nutzerbestätigung aus.

### 6.2 Styling (`public/assets/css/components.css`)
* `.sa-modal-backdrop`: Abdunkelung mit `backdrop-filter: blur(4px)`.
* `.sa-modal-card`: Abgerundeter Container (`var(--radius)`), Schatten, Animation (`scale(0.96)` $\to$ `scale(1)`).
* `.sa-toast-container`: Fester Schwebepositionierer unten rechts (`bottom: 1.5rem; right: 1.5rem; z-index: 2000;`).
* `.sa-toast`: Sanft einfliegende Karte mit Status-Icon, Text und Schließen-Button.

### 6.3 Bereinigung der Views & Skripte
* Vollständige Umstellung aller `onsubmit="return confirm(...)"` und `onclick="return confirm(...)"` auf `data-confirm="..."`, `data-confirm-title="..."`, `data-confirm-type="danger|warning|primary"`.
* Umstellung aller `alert(...)` auf `ServiceAnker.toast.success(...)` bzw. `ServiceAnker.toast.error(...)`.
* Umstellung von `prompt(...)` auf `await ServiceAnker.prompt(...)`.

---

## 7. Abnahmekriterien & Testfälle

- [x] Keine nativen Browser-Dialoge (`confirm(`, `alert(`, `prompt(`) mehr in Views und Frontend-Modulen.
- [x] Einheitliches Look-and-Feel gemäß `docs/gui_guidelines.md` (Farben, Typografie, SVGs).
- [x] Barrierefreiheit: Tastatursteuerung mit ESC zum Abbrechen, Enter zum Bestätigen, Focus-Trap.
- [x] Sicherheitsfokus: Bei Löschaktionen liegt der Fokus standardmäßig auf „Abbrechen“.
- [x] Toast-Meldungen schließen sich nach 3,5 Sekunden automatisch oder per Klick auf das Schließen-Kreuz.
- [x] Bestehende Formular-Submissions und AJAX-Aktionen funktionieren nach Bestätigung fehlerfrei.
- [x] Verifikation mittels `php bin/verify_docs.php` erfolgreich.
