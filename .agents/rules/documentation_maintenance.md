---
trigger: always_on
description: Stellt sicher, dass die technische Dokumentation bei Code-Änderungen stets synchron gehalten wird.
---

# Documentation-as-Code Synchronisations-Regel

Bei jeder Änderung an Code- oder Konfigurationsdateien in ServiceAnker gilt:

1. **Synchronisationspflicht:**
   Wenn Dateien unter `app/`, `database/migrations/`, `database/seeds/`, `cli/`, `bin/` oder `.env.example` erstellt, verändert oder gelöscht werden, **muss** die entsprechende Dokumentation in `docs/TECHNICAL_DOCUMENTATION.md`, (bei administrativen Funktionen) in `docs/ADMIN_MANUAL.md`, (bei Endanwender- und Bearbeiterfunktionen) in `docs/USER_MANUAL.md` und den modularen Rollen-Handbüchern (`docs/user_manual/`) sowie (bei neuen oder geänderten RBAC-Berechtigungen) in `docs/PERMISSIONS.md` sofort angepasst werden.
   Benutzer- und Admin-Handbücher (`docs/USER_MANUAL.md`, `docs/user_manual/*.md`, `docs/modules/user/*.md`, `docs/ADMIN_MANUAL.md`, `docs/modules/admin/*.md`) müssen dabei frei von internen Entwicklungs-IDs (`F-0XX`, `ADR-0XX`, `features/XXX-...`) bleiben; diese gehören ausschließlich in die Entwickler-Dokumentation.

2. **Changelog-Pflicht (`CHANGELOG.md`):**
   Jede wesentliche Änderung an Code, Datenbank-Migrationen, Seedern, CLI-Skripten, Views/Frontend, Sicherheitsmechanismen oder Konfiguration (`.env.example`) **muss** im selben Arbeitsschritt in `CHANGELOG.md` unter `## [Unreleased]` in der passenden *Keep-a-Changelog*-Kategorie (`### Hinzugefügt`, `### Geändert`, `### Behoben`, `### Gehärtet`, `### Entfernt`) dokumentiert werden. Die Überschrift `## [Unreleased]` bleibt auch nach Releases dauerhaft am Anfang von `CHANGELOG.md` bestehen.

3. **Feature-Erfassung & Roadmap-Pflicht:**
   Jedes neue funktionale Feature **muss** vorab anhand der Vorlage `docs/features/_template.md` unter `docs/features/XXX-feature-name.md` konzipiert und sofort in `docs/roadmap.md` registriert werden (nach Fertigstellung als `✅ Abgeschlossen`).

4. **Verzeichnisstruktur- & Versions-Synchronisation:**
   - Bei neuen oder gelöschten Dateien/Verzeichnissen muss `docs/FolderTree.md` über `php bin/generate_folder_tree.php` aktualisiert werden.
   - Alle verwalteten DE-/EN-Handbücher, technischen Referenzen und Richtlinien (ausgenommen `FolderTree.md`, `specifications_v3.md` und `docs/features/*.md`) müssen den einheitlichen 4-Zeilen-Kopfbereich (`Version`, `Zielgruppe`/`Target Audience`, `Gültigkeitsbereich`/`Scope`, `Verwandte Dokumente`/`Related Documents`) mit sprechenden, durch ` · ` getrennten Markdown-Links und der exakten SemVer-Version aus `VERSION` tragen. Bei Release-Erhöhungen werden alle Kopfbereiche über `php bin/sync_doc_version.php` (bzw. `--set=X.Y.Z`) synchronisiert.

5. **Automatisierte Verifikation (Dokumentation, GUI- & Security-Richtlinien):**
   Führe vor Beendigung der Arbeit den Verifikations-Befehl aus:
   ```bash
   php bin/verify_docs.php
   ```
   Dieser Befehl prüft, ob alle Migrationen, CLI-Skripte, Services, Umgebungsvariablen, Admin-Controller, Fach-Controller, Feature-Dokumente, die Verzeichnisstruktur, alle RBAC-Berechtigungen, die **GUI- und View-Richtlinien (`docs/gui_guidelines.md`)**, zentrale **Security- & Hardening-Invarianten (`.agents/rules/security_guidelines.md`)**, die **i18n-Sprachpakete (`lang/{locale}/`)**, die **zentrale Projektversion (`VERSION` ↔ `CHANGELOG.md` inkl. `## [Unreleased]`) und einheitlichen 4-Zeilen-Kopfbereiche inkl. Querverweisen** sowie sämtliche **DE-/EN-MkDocs-Links, TOC-Anker und `mkdocs*.yml`-Navigationsziele (`website/prepare_docs.py --check`)** synchronisiert und eingehalten sind.

6. **Akzeptanzkriterium:**
   Der Task ist erst abgeschlossen, wenn `CHANGELOG.md` aktualisiert ist und `php bin/verify_docs.php` mit Exit-Code 0 und `[ERFOLG] Alle 15 Prüfungen bestanden!` sowie `php bin/test.php` mit `Fehlgeschlagen: 0` terminiert.
