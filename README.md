# Docker
cp .env.example .env
docker compose up -d --build

# Database
docker compose exec app php cli/migrate.php

# Starten

docker compose up -d

# Tabellenstruktur über den Migrations-Runner anlegen
docker compose exec app php cli/migrate.php

# Rollen, Berechtigungen und Test-User einspielen
docker compose exec app php cli/seed.php

# Erreichbarkeit im Browser:

ServiceAnker Web-App: http://localhost:8080

Mailpit (E-Mail-Test-Oberfläche): http://localhost:8025

MySQL von außen (z. B. via DBeaver / TablePlus / DataGrip): Host 127.0.0.1, Port 3306, User serviceanker_user, Passwort secret_password.
