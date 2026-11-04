# ServiceAnker – Richtlinien für KI-Agenten & Entwickler

Dieses Projekt folgt strikten Architektur-, Code- und Dokumentationsprinzipien. Jeder Agent (Antigravity, Gemini etc.) und Entwickler ist verpflichtet, folgende Regeln strikt einzuhalten.

---

## 1. Documentation-as-Code & Synchronisationspflicht (PFLICHT)

**Die Dokumentation ist integraler Bestandteil des Codes.**

> **Goldene Regel:**  
> Bei **JEDER** Änderung oder Ergänzung von:
> - Services (`app/Services/`)
> - Controllern & Routen (`app/Controllers/`, `app/Config/routes.php`)
> - Modellen & Repositories (`app/Models/`, `app/Repositories/`)
> - Datenbank-Migrationen (`database/migrations/`)
> - CLI-Workern & Cronjobs (`cli/`, `bin/`)
> - Konfigurationsparametern & Umgebungsvariablen (`.env.example`)
> 
> **MUSS** im selben Arbeitsgang die technische Gesamtdokumentation in [`docs/TECHNICAL_DOCUMENTATION.md`](docs/TECHNICAL_DOCUMENTATION.md), bei administrativen Funktionen das Administrator-Handbuch in [`docs/ADMIN_MANUAL.md`](docs/ADMIN_MANUAL.md), bei Fach-, Bearbeiter- und Endanwenderfunktionen das Benutzer-Handbuch in [`docs/USER_MANUAL.md`](docs/USER_MANUAL.md) und den modularen Rollen-Handbüchern (`docs/user_manual/`), bei neuen oder geänderten Berechtigungen die Berechtigungsreferenz in [`docs/PERMISSIONS.md`](docs/PERMISSIONS.md) sowie die relevanten Feature-Dokumente (`docs/features/`) und die Roadmap ([`docs/roadmap.md`](docs/roadmap.md)) aktualisiert werden!

### Konzeptions- & Roadmap-Pflicht für neue Features (PFLICHT):
Jedes neue funktionale Feature **MUSS**:
1. **Vor Beginn der Programmierung** anhand der Vorlage [`docs/features/_template.md`](docs/features/_template.md) unter `docs/features/XXX-feature-name.md` (mit nächster fortlaufender dreistelliger Nummerierung) konzipiert und spezifiziert werden.
2. **Sofort in [`docs/roadmap.md`](docs/roadmap.md)** eingetragen werden (zunächst unter *„2. Geplante funktionale Erweiterungen“* mit Status `📝 Konzeption / Geplant`, während der Entwicklung `🚧 In Umsetzung`).
3. **Nach Fertigstellung** in `docs/roadmap.md` in die Tabelle *„5. Abgeschlossene Erweiterungen“* mit Status `✅ Abgeschlossen` überführt und im Feature-Dokument als abgeschlossen markiert werden.

### Pflicht-Check vor Abschluss jedes Tasks:
1. Wurden neue Klassen in der Service-Tabelle in `docs/TECHNICAL_DOCUMENTATION.md` erfasst?
2. Wurden neue SQL-Migrationen in der Migrationstabelle erfasst?
3. Wurden neue CLI-Skripte oder Cronjobs erfasst?
4. Wurden neue `.env.example`-Variablen in der Konfigurationstabelle beschrieben?
5. Wurden neue oder geänderte Admin-Funktionen/Controller in `docs/ADMIN_MANUAL.md` beschrieben?
6. Wurden neue oder geänderte Endanwender-/Bearbeiterfunktionen in `docs/USER_MANUAL.md` beschrieben?
7. Wurden neue Features per `docs/features/_template.md` erfasst und in `docs/roadmap.md` eingetragen?
8. Wurden neue oder geänderte RBAC-Berechtigungen in `docs/PERMISSIONS.md` dokumentiert?
9. Wurde die Verzeichnisstruktur synchronisiert (`php bin/generate_folder_tree.php`)?
10. Führt `php bin/verify_docs.php` ohne Fehler aus (`[ERFOLG] Alle 10 Prüfungen bestanden!`)?

Führe vor Abschluss immer folgenden Befehl aus:
```bash
php bin/verify_docs.php
```
Schlägt die Verifikation fehl, darf die Aufgabe nicht als abgeschlossen gemeldet werden.

---

## 2. Architektur- & Code-Regeln
- **Strict Types:** Jede PHP-Datei beginnt mit `declare(strict_types=1);`.
- **DTOs statt Magic Arrays:** Daten werden zwischen Controllern und Services ausschließlich über typisierte `readonly class` DTOs übergeben.
- **Enums für feste Zustände:** Alle Zustände liegen als PHP 8.2+ Backed Enums unter `App\Enums\`.
- **Dreiteilung:**
  - Models: Reine Fachdaten, kein SQL, kein PDO.
  - Repositories: Reine PDO-Persistenz, keine Geschäftslogik.
  - Services: ITIL-Geschäftslogik, Transaktionshoheit (`beginTransaction`), Events.
- **Audit-Trail Zwang:** Zustandsänderungen müssen in derselben Transaktion im `AuditLogRepository` historisiert werden.
- **XSS & CSRF:** Jede HTML-Ausgabe wird über `e($value)` escaped; Formulardaten sind CSRF-geschützt.
- **Zero-Dependency Core:** Keine Einführung externer Frameworks im Core; bestehende Container- und Router-Strukturen nutzen.
- **Design & UI-Konsistenz:** Änderungen an Views, HTML und CSS müssen strikt [`docs/gui_guidelines.md`](docs/gui_guidelines.md) befolgen (Design-System, CSS-Variablen, semantische Komponenten).
- **KI- & LLM-Entwicklung:** Neue KI-Features müssen ausnahmslos die 6 Leitplanken aus [`docs/ai_guidelines.md`](docs/ai_guidelines.md) einhalten (Human-in-the-Loop, Assistenz-Doktrin/Drafts, Prompt-Delimiter-Isolation, On-Premise/Ollama-First, Resilienz & Timeouts, Revisionssicherheit).
- **Architektur-Entscheidungen (ADR):** Bei architektonischen Grundsatzfragen sind die bestehenden Architecture Decision Records in [`docs/architecture_decisions.md`](docs/architecture_decisions.md) verbindlich.
- **Produktions-Härtung:** Sicherheitsrelevante Konfigurationen und Betriebsaspekte orientieren sich an [`docs/hardening.md`](docs/hardening.md).
