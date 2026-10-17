# ServiceAnker – Schnellstart & Deployment (Docker)

## 1. One-Command-Start (Zero-Touch Deployment)

```bash
./deploy.sh
```

Das Skript `deploy.sh` führt vorab automatische Pre-Flight-Checks durch:
* **Port-Konflikt-Prüfung:** Erkennt belegte Host-Ports (Web-App, MySQL, Mailpit) und schlägt automatisch freie Ausweich-Ports vor.
* **Sicherheits-Setup:** Ermöglicht die interaktive Vergabe eines individuellen Datenbank-Passworts oder das Beibehalten der Standard-Vorgaben.
* **Automatisierter Start:** Startet anschließend `docker compose up -d --build`.

*(Alternativ weiterhin manuell startbar via `cp -n .env.example .env && docker compose up -d --build`)*

Beim Start erledigt der Container-Entrypoint automatisch:
1. Warten auf den MySQL-Healthcheck (`service_healthy`).
2. Setzen der Schreibberechtigungen für `storage/attachments`, `storage/exports` und `storage/logs`.
3. Ausführen aller neuen SQL-Migrationen (`cli/migrate.php`, gesteuert über `AUTO_MIGRATE=true`).
4. Synchronisieren der 6 ITIL-Standardrollen, Berechtigungen und Test-Benutzer (`cli/seed.php`, gesteuert über `AUTO_SEED=true`).
5. Starten des Hintergrund-Workers (`serviceanker_worker`) für SLA-Überwachung, IMAP-Ingest, SMTP-Queue und DSGVO-Bereinigung.

---

## 2. Erreichbarkeit & Zugangsdaten

* **ServiceAnker Web-App:** [http://localhost:8080](http://localhost:8080)
* **Mailpit (Webmail-Testoberfläche):** [http://localhost:8025](http://localhost:8025)
* **MySQL (extern z. B. via DBeaver / TablePlus / DataGrip):**
  * **Host:** `127.0.0.1` | **Port:** `3306`
  * **Datenbank:** `serviceanker`
  * **User:** `serviceanker_user` | **Passwort:** `secret_password`

### Standard-Testkonten (Passwort für alle: `Password123!`)
| Rolle | Benutzername | E-Mail |
| :--- | :--- | :--- |
| **Admin** | `admin` | `admin@serviceanker.local` |
| **Revisor (Read-Only)** | `revisor` | `revisor@serviceanker.local` |
| **Teamlead** | `teamlead` | `teamlead@serviceanker.local` |
| **Agent** | `agent` | `agent@serviceanker.local` |
| **Approver / CAB** | `approver` | `approver@serviceanker.local` |
| **Requester** | `requester` | `requester@serviceanker.local` |

---

## 3. Nützliche CLI-Befehle (optional)

```bash
# Logs von Web-App und Hintergrund-Worker verfolgen
docker compose logs -f app worker

# Migrationen oder Seeder manuell ausführen
docker compose exec app php cli/migrate.php
docker compose exec app php cli/seed.php
```
