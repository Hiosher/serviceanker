# ServiceAnker – Projekt- und Architekturregeln (Gemini & Antigravity)

Dieses Projekt folgt strikten Architektur-, Sicherheits- und Dokumentationsregeln:

## 1. Documentation-as-Code (Pflicht)
- Bei **JEDER** Änderung an Controllern, Services, Models, Repositories, Migrationen, CLI-Skripten oder `.env.example` **MUSS** `docs/TECHNICAL_DOCUMENTATION.md` (bei Admin-Funktionen `docs/ADMIN_MANUAL.md`, bei Endanwender-/Bearbeiterfunktionen `docs/USER_MANUAL.md` und den modularen Rollen-Handbüchern in `docs/user_manual/` sowie bei Berechtigungen `docs/PERMISSIONS.md`) im selben Arbeitsschritt aktualisiert werden.
- **Konzeptions- & Roadmap-Pflicht:** Jedes neue Feature MUSS vor Implementierungsbeginn anhand der Vorlage `docs/features/_template.md` unter `docs/features/XXX-feature-name.md` spezifiziert und in `docs/roadmap.md` registriert werden (nach Fertigstellung als `✅ Abgeschlossen`).
- Führe vor Beendigung der Arbeit stets `php bin/verify_docs.php` aus. Der Task ist erst abgeschlossen, wenn alle Checks bestanden sind.

## 2. Kernarchitektur
- **`declare(strict_types=1);`** in jeder PHP-Datei.
- **DTOs (`readonly class`)** für alle Übergaben zwischen Controllern und Services (keine untypisierten Arrays).
- **PHP 8.2+ Backed Enums** für alle Domänenzustände unter `App\Enums\`.
- **Transaktionshoheit im Service-Layer:** Transaktionen und Audit-Log-Einträge (`AuditLogRepository`) werden atomar im Service verwaltet.
- **Append-Only Revisionssicherheit:** Keine Updates oder Deletes auf `audit_logs`.
- **Output-Escaping:** Immer `e($val)` in Views für XSS-Schutz.
