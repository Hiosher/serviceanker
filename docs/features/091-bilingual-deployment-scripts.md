# [F-091] Mehrsprachige Deployment- & Setup-Skripte (Deutsch & Englisch)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Release & Deployment Management, Service Design, Continual Improvement
* **Verwandte Features:** F-016, F-020, F-021, F-030, F-059, F-074, F-075

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Seit `F-074` und `F-075` sind die gesamte Webanwendung, E-Mail-Vorlagen, Exporte, das Seeding sowie die vollständige Benutzer- und Administrationsdokumentation von ServiceAnker vollständig zweisprachig (Deutsch & Englisch). Die Deployment- und Setup-Skripte (`deploy.sh`, `deploy.ps1`, `deploy.bat`, `cli/setup_baremetal.php` sowie die von `BareMetalSetupService` generierten Windows-Provisioning-Skripte) führten Administratoren jedoch bislang ausschließlich auf Deutsch durch die Installation und fragten die gewünschte Sprache erst in der Mitte des Ablaufs (Schritt `[1c]`) allein für `APP_LOCALE` / Seeding ab.

Internationale Administratoren und englischsprachige Betriebsteams sollen den gesamten Installations- und Einrichtungsdialog (Docker Compose, Ubuntu Snap-Docker Pre-Flight, externe Datenbanken, Port-Konfliktlösung, Least-Privilege-Härtung, Bare-Metal Linux & Windows Server IIS/FastCGI) wahlweise vollständig auf **Deutsch** oder **Englisch** durchführen können.

### User Stories
* **Als englischsprachiger Administrator** möchte ich beim Start von `deploy.sh`, `deploy.ps1`, `deploy.bat` oder `cli/setup_baremetal.php` direkt zu Beginn (oder per `--locale=en` / `--lang=en` bzw. `APP_LOCALE=en`) Englisch auswählen können, damit sämtliche Rückfragen, Sicherheitswarnungen, Statusmeldungen, Fehlermeldungen und Abschlusszusammenfassungen konsistent auf Englisch erscheinen.
* **Als deutschsprachiger Administrator** möchte ich weiterhin eine klare, konsistente Führung in informeller „Du“-Ansprache erhalten, ohne die Sprache zweimal auswählen zu müssen.
* **Als DevOps-/CI-Engineer** möchte ich die Deployment-Sprache deklarativ über `--locale=de|en`, `--lang=de|en` oder die Umgebungsvariable `APP_LOCALE` steuern können, wobei diese Auswahl automatisch in `.env` (`APP_LOCALE`) und an nachgelagerte Skripte (`cli/seed.php`, `cli/setup_baremetal.php`) durchgereicht wird.

---

## 2. Rollen & Berechtigungen (RBAC)

Keine neuen Web-RBAC-Berechtigungen betroffen; die Erweiterung betrifft ausschließlich CLI-/Host-Deployment-Skripte und die Erstbereitstellung.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Ausführen der Host-/CLI-Deployment-Skripte | – |
| **Teamlead** | – | – |
| **Agent** | – | – |
| **Approver** | – | – |
| **Requester** | – | – |
| **Revisor** | – | – |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbank-Migrationen erforderlich. Die gewählte Deployment-Sprache wird wie bisher als `APP_LOCALE` (`de` oder `en`) in `.env` persistiert und beim Seeding via `--locale=de|en` angewendet.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Keine neuen Enums, Models oder Repositories erforderlich.

* **Betroffene Services (`App\Services\*`):**
  * `App\Services\BareMetalSetupService` (nutzt bestehendes `$this->appLocale` nun durchgängig auch für Pre-Flight-Ausgaben, Datenbank-Initialisierungsmeldungen, Next-Steps im Installationsbericht sowie die generierten Windows-PowerShell-Skripte `serviceanker-iis-setup.ps1` und `serviceanker-windows-worker-tasks.ps1`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Sprachauflösung (einheitliche Prioritätskette über alle Skripte):**
  1. Explizite CLI-Option: `--locale=de|en` / `--lang=de|en` (sowie `--locale de|en` / `--lang de|en`; unter PowerShell zusätzlich `-Locale` / `-Lang`)
  2. Umgebungsvariable `APP_LOCALE` (sofern vor Skriptstart gesetzt)
  3. Interaktive zweisprachige Sprachauswahl **unmittelbar zu Beginn** des Skripts (`[1] Deutsch (de)` / `[2] English (en)`), mit sinnvoller Vorauswahl aus bestehender `.env` (`APP_LOCALE`) bzw. der Betriebssystem-/Shell-Locale (`LC_ALL`/`LC_MESSAGES`/`LANG` bzw. Windows `CurrentUICulture`, Fallback `de`)
  4. Nicht-interaktiver Modus: automatische Übernahme aus CLI-Option > `APP_LOCALE`-Env > `.env` > System-Locale (Fallback `de`)
* **Einmalige Auswahl mit Doppelwirkung:** Die gewählte Sprache steuert sowohl alle Texte des Deployment-Skripts als auch die Konfiguration von `APP_LOCALE` in `.env`, den Seeding-Aufruf (`cli/seed.php --locale=...`) und die Weiterleitung an `cli/setup_baremetal.php --locale=...`.
* **Portabilität & Encoding:**
  * `deploy.sh`: kompatibel ab Bash 3.2 (macOS, Linux, WSL2) ohne `declare -A`.
  * `deploy.ps1` & generierte `.ps1`-Skripte: UTF-8 mit BOM (`EF BB BF`), LF-Zeilenenden, keine typografischen Gedankenstriche/Anführungszeichen (`–`, `—`, `“`, `”`, `„`), kompatibel mit Windows PowerShell 5.1 & PowerShell 7+; `.env` wird strikt als UTF-8 ohne BOM mit LF geschrieben.
  * `deploy.bat`: reines ASCII mit zweisprachiger Fehlermeldung.

---

## 6. Betroffene Dateien & CLI-Schnittstellen

* `deploy.sh` (Linux / macOS / WSL2 – Docker Compose & `--bare-metal`-Weiterleitung)
* `deploy.ps1` (Windows PowerShell 5.1 / 7+ – Docker Compose & `--iis`/`--bare-metal`-Weiterleitung)
* `deploy.bat` (Windows Explorer Starter)
* `cli/setup_baremetal.php` (Nativer Bare-Metal- & Windows-Server-IIS-Setup-Assistent)
* `app/Services/BareMetalSetupService.php` (Pre-Flight, DB-Init, Next-Steps & generierte `.ps1`-Skripte lokalisiert nach `$this->appLocale`)

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Whitelisting der Locale-Eingaben:** Alle Skripte normalisieren Sprachparameter strikt auf `de` oder `en` (keine Pfad-, Shell- oder SQL-Interpolation aus Nutzereingaben).
- [x] **Erhalt aller bestehenden Härtungsinvarianten:** Fail-Closed Snap-Docker Pre-Flight, `docker-compose.prod.yml` im Produktivbetrieb, `MYSQL_PWD` statt `-p`, CSPRNG-Root-Passwort, 2-Pass Least-Privilege-Provisionierung, interaktive Ausgabe-Sperre für Einmalpasswörter in CI, atomares `.env`-Schreiben ohne `sed`-Passwort-Interpolation.
- [x] **Windows PowerShell 5.1 Parser-Sicherheit:** UTF-8-BOM und ASCII-Satzzeichen in allen `.ps1`-Dateien verhindern `0x93`/`0x84`-Parserfehler.

---

## 8. Abnahmekriterien & Testfälle

- [x] `deploy.sh` unterstützt `--lang=de|en`, `--locale=de|en`, `APP_LOCALE` sowie interaktive Sprachauswahl am Start und ist fehlerfrei unter `bash -n`.
- [x] `deploy.ps1` unterstützt `--lang=de|en`, `--locale=de|en`, `-Lang`, `-Locale`, `APP_LOCALE` sowie interaktive Sprachauswahl am Start und wird von Windows PowerShell 5.1 mit 0 Parser-Fehlern geparst.
- [x] `deploy.bat` enthält eine zweisprachige ASCII-Fehlermeldung.
- [x] `cli/setup_baremetal.php` und `BareMetalSetupService` unterstützen vollständige DE- und EN-Ausgaben (inkl. `--check`, `--generate-only`, interaktivem Wizard und generierten Windows-PowerShell-Skripten).
- [x] Neue Unit-Tests (`BilingualDeploymentScriptsTest.php` & Erweiterung `BareMetalSetupServiceTest.php`) sowie `php bin/verify_docs.php` bestehen fehlerfrei.
