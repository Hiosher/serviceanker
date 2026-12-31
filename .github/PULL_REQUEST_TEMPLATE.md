## Zusammenfassung

<!-- Beschreibe kurz, was dieser Pull Request ändert und warum. -->

Verknüpftes Issue (falls vorhanden): Closes #

## Art der Änderung

- [ ] Fehlerbehebung (Bugfix)
- [ ] Neue Funktion (Feature – bitte vorab per Issue abgestimmt)
- [ ] Sicherheit / Härtung
- [ ] Dokumentation / Handbücher
- [ ] Refactoring / Tests / CI

## Pflicht-Checkliste vor dem Review

- [ ] **DCO-Sign-off:** Alle Commits in diesem PR tragen eine gültige `Signed-off-by:`-Zeile (`git commit -s`) und werden unter `AGPL-3.0-or-later` beigesteuert.
- [ ] **Dokumentation & GUI/Security-Check:** `php bin/verify_docs.php` läuft lokal fehlerfrei durch (`Alle 15 Prüfungen bestanden!`).
- [ ] **Unit- & Security-Tests:** `php bin/test.php` läuft lokal mit `Fehlgeschlagen: 0` durch.
- [ ] **Changelog (`CHANGELOG.md`):** Die Änderung wurde im selben PR unter `## [Unreleased]` in kanonischen Keep-a-Changelog-Kategorien (`Hinzugefügt`, `Geändert`, `Veraltet`, `Entfernt`, `Behoben`, `Gehärtet`) dokumentiert.
- [ ] **SemVer 2.0.0 & Public API:** Keine unangekündigten Breaking Changes an externen Maschinen-APIs (`/api/v1/*`, `/api/scim/*`, `/api/cmdb/external/webhook`), CLI-Kommandos, `.env.example`-Variablen oder Docker-Compose-Defaults (reguläre Breaking Changes nur nach Deprecation + Major-Release; akute Sicherheits-Fixes explizit als `**BREAKING CHANGE (Security):**` inkl. Migrationshinweis markiert).
- [ ] **Synchronisation:** Betroffene Dokumente (`docs/TECHNICAL_DOCUMENTATION.md`, Handbücher, `docs/PERMISSIONS.md`, `docs/roadmap.md`, `docs/FolderTree.md`) wurden im selben PR aktualisiert.
- [ ] **Multi-DBMS & Standards:** Änderungen beachten `AGENTS.md`, `docs/architecture_decisions.md`, `docs/gui_guidelines.md`, `.agents/rules/security_guidelines.md` sowie Multi-DBMS-Portabilität (MySQL, PostgreSQL, MS-SQL).
- [ ] **Datenschutz & Hygiene:** Der Diff enthält keine Secrets, Zugangsdaten, personenbezogenen Daten oder lokalen Dateipfade.

## Nachweis / Tests

<!-- Kurz beschreiben, wie die Änderung getestet wurde (z. B. neue Unit-Tests, geprüfte Rollen/Browser-Ansichten). -->
