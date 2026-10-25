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
> **MUSS** im selben Arbeitsgang die technische Gesamtdokumentation in [`docs/TECHNICAL_DOCUMENTATION.md`](docs/TECHNICAL_DOCUMENTATION.md), bei administrativen Funktionen das Administrator-Handbuch in [`docs/ADMIN_MANUAL.md`](docs/ADMIN_MANUAL.md), bei Fach-, Bearbeiter- und Endanwenderfunktionen das Benutzer-Handbuch in [`docs/USER_MANUAL.md`](docs/USER_MANUAL.md) sowie die relevanten Feature-Dokumente (`docs/features/`) aktualisiert werden!

### Pflicht-Check vor Abschluss jedes Tasks:
1. Wurden neue Klassen in der Service-Tabelle in `docs/TECHNICAL_DOCUMENTATION.md` erfasst?
2. Wurden neue SQL-Migrationen in der Migrationstabelle erfasst?
3. Wurden neue CLI-Skripte oder Cronjobs erfasst?
4. Wurden neue `.env.example`-Variablen in der Konfigurationstabelle beschrieben?
5. Wurden neue oder geänderte Admin-Funktionen/Controller in `docs/ADMIN_MANUAL.md` beschrieben?
6. Wurden neue oder geänderte Endanwender-/Bearbeiterfunktionen in `docs/USER_MANUAL.md` beschrieben?
7. Führt `php bin/verify_docs.php` ohne Fehler aus (`[ERFOLG] Alle 7 Prüfungen bestanden!`)?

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
