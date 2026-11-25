# [F-030] Datenbank-Privilegien-Trennung & RDBMS-seitige Härtung des Audit-Trails (Principle of Least Privilege)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Continual Improvement, Service Design
* **Verwandte Features:** F-016 (Externe Unternehmens-Datenbanken & Live-Migrationsassistent), F-020 (Nativer Bare-Metal- & Setup-Assistent), M1 (Core, RBAC & Audit-Trail)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell nutzt **ServiceAnker** standardmäßig ein Single-User-Modell für Datenbankzugriffe: Über die in der `.env` definierten Zugangsdaten (`DB_USERNAME`, `DB_PASSWORD`) verbindet sich die Web-Applikation, alle Hintergrund-Worker sowie die CLI-Migrationsskripte (`bin/migrate.php`). Dieser Benutzer besitzt in der Regel administrative DDL- und DML-Vollberechtigungen (`ALL PRIVILEGES` bzw. `CREATE, ALTER, DROP, SELECT, INSERT, UPDATE, DELETE`).

Hierbei entstehen im sicherheitskritischen Enterprise-Betrieb (BSI IT-Grundschutz, CIS Database Benchmarks, ISO/IEC 27001) zwei wesentliche Risiken:
1. **Audit-Trail-Integrität nur im PHP-Code geschützt:** Das *Append-Only*-Prinzip des Audit-Logs (Architekturregel 5) wird gegenwärtig ausschließlich in der Anwendungsebene (`App\Repositories\AuditLogRepository`) erzwungen, indem keine `UPDATE`- oder `DELETE`-Methoden bereitgestellt werden. Gelingt es einem Angreifer jedoch, über eine hypothetische SQL-Injection oder nach Übernahme des Web-Containers direkte SQL-Befehle abzusetzen, könnte er mit den Rechten des aktuellen DB-Users `audit_logs` löschen (`DELETE`, `TRUNCATE`) oder manipulieren (`UPDATE`), um seine Spuren zu verwischen.
2. **Überprivilegierter Applikationsbetrieb:** Zur regulären Laufzeit (Anlegen von Tickets, Beantworten von E-Mails, Statuswechsel) benötigt der Web- und Worker-Prozess keinerlei DDL-Rechte (`CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`). Werden diese Rechte zur Laufzeit entzogen, wird das Schadenspotenzial im Falle von Schwachstellen drastisch reduziert.

### Zielsetzung
Einführung eines flexiblen, abwärtskompatiblen **3-User-Rollenmodells** auf RDBMS-Ebene:
* **Migration- / Deployment-User (`serviceanker_migrator`):** Volle DDL- & DML-Rechte zur Ausführung von Schema-Migrationen (`bin/migrate.php`) und Installationen.
* **Runtime- / Applikations-User (`serviceanker_app`):** Auf das Notwendigste reduzierte DML-Rechte für den Web- und Worker-Betrieb (`SELECT, INSERT, UPDATE, DELETE`). Auf der Tabelle `audit_logs` wird dem User jegliches `UPDATE`, `DELETE`, `DROP`, `TRUNCATE` und `ALTER` entzogen; er erhält ausschließlich `SELECT` und `INSERT`.
* **Optionaler Audit-/Compliance-User (`serviceanker_auditor`):** Rein lesender Zugriff (`SELECT`) auf `audit_logs` für externe Prüfer, SIEM-Anbindungen oder Sicherheits-Auditoren.

### User Stories
* **Als Chief Information Security Officer (CISO) / Auditor** möchte ich, dass die Unveränderbarkeit (Append-Only) des Audit-Trails durch RDBMS-Rechte auf Datenbankebene erzwungen wird, damit Revisionsdaten selbst bei einer Kompromittierung der Web-Schicht beweissicher bleiben.
* **Als Datenbankadministrator (DBA)** möchte ich dem Applikations-User jegliche DDL-Rechte entziehen können, damit unkontrollierte Schema-Änderungen im Produktivbetrieb systemisch ausgeschlossen sind.
* **Als Systemadministrator / DevOps-Ingenieur** möchte ich separate Migrations-Credentials in `.env` hinterlegen können (`DB_MIGRATION_USER`, `DB_MIGRATION_PASSWORD`), wobei bei Nichtvorhandensein transparent auf die Standard-Zugangsdaten zurückgegriffen wird (Rückwärtskompatibilität).
* **Als Administrator** möchte ich über ein CLI-Tooling vorgefertigte SQL-Grant-Skripte für mein eingesetztes RDBMS (MySQL/MariaDB, PostgreSQL, MS SQL) generieren lassen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Privilegientrennung betrifft vorrangig die Infrastruktur- und Datenbankebene. Auf Anwendungsebene bleibt das bestehende RBAC-Modell unberührt:

| Rolle | Relevanz / Sichtbarkeit | Relevante Berechtigungen |
| :--- | :--- | :--- |
| **Admin** | Kann Berechtigungs-Skripte via CLI erzeugen, Migrations-User konfigurieren und Diagnosestatus einsehen. | `admin.system`, `admin.database.manage` |
| **Revisor** | Profitiert von der RDBMS-seitig garantierten Manipulationssicherheit des Audit-Trails. | `audit.view` |
| **Teamlead / Agent / Requester** | Transparent – keine Änderung in der Benutzerführung oder den Workflows. | – |

---

## 3. Datenbank-Berechtigungskonzept (RDBMS Grants)

### 3.1 Das 3-User-Rollenmodell

```mermaid
flowchart TD
    subgraph Users ["Datenbank-Benutzerrollen"]
        MIG["1. Migration User\n(serviceanker_migrator)\nDDL + DML"]
        APP["2. Runtime / App User\n(serviceanker_app)\nDML / Audit Append-Only"]
        AUD["3. Audit / Compliance User\n(serviceanker_auditor)\nStrict Read-Only"]
    end

    subgraph Operations ["Anwendungs- & Systemprozesse"]
        CLI_MIG["bin/migrate.php\ndeploy.sh / deploy.ps1"]
        WEB_APP["Apache / PHP-FPM\nWorker / Cron / REST API"]
        EXT_AUDIT["SIEM / Externe Revisoren\nMonitoring-Tools"]
    end

    subgraph DB ["RDBMS (MySQL / Postgres / MS SQL)"]
        T_SCHEMA["Tabellen-Schema (DDL)"]
        T_DATA["Fachdaten (tickets, users...)"]
        T_AUDIT["audit_logs (Append-Only)"]
    end

    CLI_MIG -->|DB_MIGRATION_*| MIG
    WEB_APP -->|DB_*| APP
    EXT_AUDIT -.->|DB_AUDIT_*| AUD

    MIG -->|CREATE / ALTER / DROP| T_SCHEMA
    MIG -->|SELECT / INSERT / UPDATE / DELETE| T_DATA
    MIG -->|INSERT| T_AUDIT

    APP -->|SELECT / INSERT / UPDATE / DELETE| T_DATA
    APP -->|SELECT & INSERT only\n(NO UPDATE / DELETE)| T_AUDIT

    AUD -->|SELECT only| T_AUDIT
```

### 3.2 Erhalt der Transaktions-Atomarität (ACID)
Ein essenzieller architektonischer Aspekt ist der Erhalt lokaler ACID-Transaktionen:
* Würde das Schreiben des Audit-Logs über eine *vollständig getrennte* Verbindung eines exklusiven Audit-Users abgewickelt, könnten Ticket-Änderungen und Audit-Logs nicht mehr in einer gemeinsamen Datenbank-Transaktion (`$pdo->beginTransaction()`) festgeschrieben werden.
* **Lösung:** Der Runtime-User (`serviceanker_app`) führt sowohl die Fachänderung als auch den Audit-Log-Insert in derselben Transaktion aus. Durch gezielten Entzug von `UPDATE`, `DELETE`, `DROP` und `TRUNCATE` auf `audit_logs` auf Datenbankebene ist die Integrität dennoch unumstößlich gesichert.

### 3.3 Konkrete Berechtigungs-Skripte je RDBMS

#### A. MySQL 8.x / MariaDB
```sql
USE `serviceanker`;

-- 1. Migration-User (volles Schema- und Datenrecht)
CREATE USER IF NOT EXISTS 'serviceanker_migrator'@'%' IDENTIFIED BY 'StarkesPasswort1!';
GRANT ALL PRIVILEGES ON `serviceanker`.* TO 'serviceanker_migrator'@'%';

-- 2. Runtime / App-User (Least Privilege: SELECT/INSERT/EXECUTE auf DB-Ebene, UPDATE/DELETE nur auf Nicht-Audit-Tabellen)
CREATE USER IF NOT EXISTS 'serviceanker_app'@'%' IDENTIFIED BY 'StarkesPasswort2!';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'serviceanker_app'@'%';
GRANT SELECT, INSERT, EXECUTE ON `serviceanker`.* TO 'serviceanker_app'@'%';

-- 3. Optionaler Revisor / Audit-User (Read-Only auf audit_logs)
CREATE USER IF NOT EXISTS 'serviceanker_auditor'@'%' IDENTIFIED BY 'StarkesPasswort3!';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'serviceanker_auditor'@'%';

-- Da MySQL/MariaDB kein REVOKE ON `db`.`table` für DB-Grants (`db.*`) unterstützt (Fehler 1147),
-- vergibt der Generator per temporärer Stored Procedure UPDATE und DELETE auf alle Basistabellen außer `audit_logs`
-- sowie SELECT auf `audit_logs` für `serviceanker_auditor`.
DELIMITER //
CREATE PROCEDURE `serviceanker`.`_sa_grant_least_privilege`()
BEGIN
    DECLARE v_done INT DEFAULT 0;
    DECLARE v_tbl VARCHAR(128);
    DECLARE cur CURSOR FOR
        SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = 'serviceanker' AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> 'audit_logs';
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
    OPEN cur;
    grant_loop: LOOP
        FETCH cur INTO v_tbl;
        IF v_done = 1 THEN LEAVE grant_loop; END IF;
        SET @sql = CONCAT('GRANT UPDATE, DELETE ON `serviceanker`.`', REPLACE(v_tbl, '`', '``'), '` TO \'serviceanker_app\'@\'%\'');
        PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
    END LOOP;
    CLOSE cur;
END //
DELIMITER ;
CALL `serviceanker`.`_sa_grant_least_privilege`();
DROP PROCEDURE IF EXISTS `serviceanker`.`_sa_grant_least_privilege`;
GRANT SELECT ON `serviceanker`.`audit_logs` TO 'serviceanker_auditor'@'%';

FLUSH PRIVILEGES;
```

#### B. PostgreSQL (14+)
```sql
-- 1. Migration-User (Schema-Owner)
CREATE USER serviceanker_migrator WITH PASSWORD 'StarkesPasswort1!';
GRANT ALL PRIVILEGES ON DATABASE serviceanker TO serviceanker_migrator;

-- 2. Runtime / App-User
CREATE USER serviceanker_app WITH PASSWORD 'StarkesPasswort2!';
GRANT CONNECT ON DATABASE serviceanker TO serviceanker_app;
GRANT USAGE ON SCHEMA public TO serviceanker_app;
-- Standard-Rechte für Tabellen und Sequences
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO serviceanker_app;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO serviceanker_app;

-- Audit-Trail Härtung:
REVOKE UPDATE, DELETE, TRUNCATE ON TABLE audit_logs FROM serviceanker_app;

-- 3. Optionaler Revisor-User
CREATE USER serviceanker_auditor WITH PASSWORD 'StarkesPasswort3!';
GRANT CONNECT ON DATABASE serviceanker TO serviceanker_auditor;
GRANT USAGE ON SCHEMA public TO serviceanker_auditor;
GRANT SELECT ON TABLE audit_logs TO serviceanker_auditor;
```

#### C. Microsoft SQL Server (2017+)
```sql
USE [serviceanker];

-- 1. Migration-User (db_owner)
CREATE LOGIN [serviceanker_migrator] WITH PASSWORD = 'StarkesPasswort1!';
CREATE USER [serviceanker_migrator] FOR LOGIN [serviceanker_migrator];
ALTER ROLE [db_owner] ADD MEMBER [serviceanker_migrator];

-- 2. Runtime-User (DML, aber DENY auf audit_logs)
CREATE LOGIN [serviceanker_app] WITH PASSWORD = 'StarkesPasswort2!';
CREATE USER [serviceanker_app] FOR LOGIN [serviceanker_app];
ALTER ROLE [db_datareader] ADD MEMBER [serviceanker_app];
ALTER ROLE [db_datawriter] ADD MEMBER [serviceanker_app];

-- Explizites Verbot von UPDATE / DELETE auf audit_logs (DENY überschreibt alles)
DENY UPDATE, DELETE ON dbo.audit_logs TO [serviceanker_app];

-- 3. Optionaler Revisor-User
CREATE LOGIN [serviceanker_auditor] WITH PASSWORD = 'StarkesPasswort3!';
CREATE USER [serviceanker_auditor] FOR LOGIN [serviceanker_auditor];
GRANT SELECT ON dbo.audit_logs TO [serviceanker_auditor];
```

---

## 4. Konfiguration (.env) & Implementierung

### 4.1 Erweiterte Umgebungsvariablen (`.env.example`)
Um vollständige Rückwärtskompatibilität zu gewährleisten, sind die Migrations-Credentials optional:

```dotenv
# ==============================================================================
# DATENBANK-KONFIGURATION (Runtime / App-User)
# ==============================================================================
DB_DRIVER=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=serviceanker
DB_USERNAME=serviceanker_app
DB_PASSWORD=secret_app_password

# ==============================================================================
# OPTIONALE MIGRATIONS- & DDL-ZUGANGSDATEN (Least-Privilege-Trennung)
# Wird hier nichts angegeben, greift das System transparent auf DB_USERNAME zurück.
# ==============================================================================
DB_MIGRATION_USERNAME=
DB_MIGRATION_PASSWORD=

# ==============================================================================
# OPTIONALER READ-ONLY AUDIT-USER (Revisoren / Externe Tools)
# ==============================================================================
DB_AUDIT_READONLY_USERNAME=
DB_AUDIT_READONLY_PASSWORD=
```

### 4.2 Anpassungen in der Datenbank-Schicht (`App\Core\Database`)
Ergänzung einer dedizierten Hilfsmethode in `App\Core\Database`:

```php
/**
 * Gibt eine PDO-Verbindung mit Migrations-Berechtigungen (DDL) zurück.
 * Greift auf DB_MIGRATION_USERNAME/PASSWORD zurück, falls konfiguriert;
 * andernfalls auf die Standard-Verbindung.
 */
public static function getMigrationConnection(): PDO
{
    $migrationUser = Env::get('DB_MIGRATION_USERNAME');
    $migrationPass = Env::get('DB_MIGRATION_PASSWORD');

    if (!empty($migrationUser) && $migrationPass !== null) {
        $config = self::getDefaultConfig();
        $config['username'] = (string) $migrationUser;
        $config['password'] = (string) $migrationPass;
        return self::createConnection($config);
    }

    return self::getConnection();
}
```

* `bin/migrate.php` nutzt künftig `Database::getMigrationConnection()`.
* Die Webapplikation und CLI-Worker nutzen weiterhin `Database::getConnection()`.

### 4.3 Warum keine Speicherung in `system_settings`?
Die Datenbank-Zugangsdaten dürfen **nicht** in den Systemeinstellungen (Datenbanktabelle `system_settings`) abgelegt werden:
1. **Henne-Ei-Dilemma:** Zur Abfrage der Datenbanktabelle muss bereits eine funktionierende DB-Verbindung bestehen.
2. **Privilege Escalation:** Würde das Migrations- oder Audit-Passwort in der Datenbank liegen, könnte ein kompromittierter Runtime-User das DDL-Passwort auslesen und seine Rechte eskalieren. Credentials gehören isoliert in `.env` bzw. Kubernetes-Secrets/Vault.

---

## 5. Tooling & CLI-Generatoren

* **Neues CLI-Hilfsskript `bin/generate_db_grants.php` (`cli/generate_db_grants.php`):**
  Erlaubt es Administratoren, passende Grant-Statements auf der Konsole auszugeben:
  ```bash
  php bin/generate_db_grants.php --driver=mysql --db=serviceanker --app-user=sa_app --migrator-user=sa_migrator
  ```
* **Geführter WebGUI-Assistent (`/admin/settings?tab=database`):**
  * Umschaltung & Vorschau der drei Rollenmodell-Stufen:
    * a) Nur DDL-User (Single-User Legacy)
    * b) mit Runtime-User (2-User Least Privilege mit Append-Only Schutz für `audit_logs`)
    * c) mit Runtime-User + Audit-User (3-User Compliance mit separatem SIEM-User)
  * Integrierter SQL- & `.env`-Generator (Download als `.sql`, Clipboard-Kopierer)
  * Live-Rechte-Diagnosetest (`POST /api/admin/database/verify-hardening`) zur Verifikation der RDBMS-Härtung.
* **Dokumentations-Härtung:**
  Aufnahme des Leitfadens in [`docs/hardening.md`](../hardening.md) und Verweis im Bare-Metal-Installer (`setup_baremetal.php`).

---

## 6. Abnahmekriterien & Testfälle

- [x] **Rückwärtskompatibilität:** Bleiben `DB_MIGRATION_USERNAME` und `DB_MIGRATION_PASSWORD` leer, laufen `bin/migrate.php` und die Applikation unverändert über `DB_USERNAME`.
- [x] **DDL-Isolation:** Wenn `DB_MIGRATION_*` gesetzt ist, führt `bin/migrate.php` Migrationen über den Migrations-User aus.
- [x] **Runtime Least-Privilege:** Ein versuchtes `CREATE TABLE` oder `ALTER TABLE` über die normale Applikationsverbindung schlägt mit einem DB-Berechtigungsfehler fehl.
- [x] **Audit-Trail Unveränderbarkeit:**
  - `INSERT` auf `audit_logs` funktioniert im regulären Betrieb atomar und fehlerfrei.
  - Ein versuchtes `UPDATE audit_logs SET ...` oder `DELETE FROM audit_logs WHERE ...` über den Runtime-User bricht mit `Access denied / Permission denied` ab.
- [x] **Multi-RDBMS-Kompatibilität:** Berechtigungsvorlagen und Dokumentation liegen für MySQL/MariaDB, PostgreSQL und MS SQL Server vor.
- [x] **Dokumentations-Synchronisation:** Handbücher (`docs/hardening.md`, `docs/TECHNICAL_DOCUMENTATION.md`) und Roadmap sind aktualisiert; `php bin/verify_docs.php` schließt mit Exit-Code 0 ab.
