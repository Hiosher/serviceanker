---
trigger: always_on
description: Stellt sicher, dass die technische Dokumentation bei Code-Änderungen stets synchron gehalten wird.
---

# Documentation-as-Code Synchronisations-Regel

Bei jeder Änderung an Code- oder Konfigurationsdateien in ServiceAnker gilt:

1. **Synchronisationspflicht:**
   Wenn Dateien unter `app/`, `database/migrations/`, `cli/`, `bin/` oder `.env.example` erstellt, verändert oder gelöscht werden, **muss** die entsprechende Dokumentation in `docs/TECHNICAL_DOCUMENTATION.md`, (bei administrativen Funktionen) in `docs/ADMIN_MANUAL.md` sowie (bei Endanwender- und Bearbeiterfunktionen) in `docs/USER_MANUAL.md` sofort angepasst werden.

2. **Automatisierte Verifikation:**
   Führe vor Beendigung der Arbeit den Verifikations-Befehl aus:
   ```bash
   php bin/verify_docs.php
   ```
   Dieser Befehl prüft, ob alle Migrationen, CLI-Skripte, Services, Umgebungsvariablen, Admin-Controller und Fach-Controller in der Dokumentation erfasst sind.

3. **Akzeptanzkriterium:**
   Der Task ist erst abgeschlossen, wenn `php bin/verify_docs.php` mit Exit-Code 0 und `[ERFOLG]` terminiert.
