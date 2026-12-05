# Drittanbieter-Hinweise & Lizenzen (Third-Party Notices)

ServiceAnker selbst ist eine Zero-Dependency-PHP-Anwendung ohne externe PHP- oder JavaScript-Paketabhängigkeiten (kein Composer-`vendor/`, kein `node_modules/`, keine externen CDNs) und steht unter der **GNU Affero General Public License v3.0 or later (`AGPL-3.0-or-later`)** – siehe [`LICENSE`](LICENSE).

Die Anwendung enthält jedoch eingebettete Inline-SVG-Icon-Pfade, die auf Open-Source-Icon-Sets basieren, sowie optionale Verweise auf externe Komponenten im Container-Umfeld. Nachfolgend sind sämtliche Hinweise und Lizenztexte dokumentiert.

---

## 1. Eingebettete SVG-Icons

Die nativen Inline-SVG-Pfade in [`app/Core/IconHelper.php`](app/Core/IconHelper.php), [`public/assets/js/modules/topbar.js`](public/assets/js/modules/topbar.js) und [`public/assets/js/modules/admin_service_routing.js`](public/assets/js/modules/admin_service_routing.js) basieren auf **Lucide Icons** (ISC-Lizenz) und **Feather Icons** (MIT-Lizenz). Beide Lizenzen sind vollständig kompatibel mit `AGPL-3.0-or-later`.

### Lucide Icons (ISC License)

```text
ISC License

Copyright (c) for portions of Lucide are held by Cole Bemis 2013-2022 as part of Feather (MIT). All other copyright (c) for Lucide are held by Lucide Contributors 2022.

Permission to use, copy, modify, and/or distribute this software for any
purpose with or without fee is hereby granted, provided that the above
copyright notice and this permission notice appear in all copies.

THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES
WITH REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF
MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR
ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES
WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS, WHETHER IN AN
ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF
OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.
```

### Feather Icons (MIT License)

```text
The MIT License (MIT)

Copyright (c) 2013-2023 Cole Bemis

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, and/or distribute this software, and to permit persons to
whom the Software is furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

---

## 2. Optionale externe Treiber & Container-Basis-Images

Folgende Komponenten sind **nicht** Bestandteil des ServiceAnker-Quellcodes, werden aber optional beim eigenen Container-Build oder Betrieb über Docker Compose bezogen und unterliegen ihren jeweiligen Upstream-Lizenzen:

| Komponente | Verwendung | Lizenz / Hinweis |
| :--- | :--- | :--- |
| **`php:8.4-apache-bookworm`** | Basis-Image im [`Dockerfile`](Dockerfile) | PHP License, Apache-2.0, Debian-Paket-Lizenzen |
| **`mysql:8.4`** | Optionaler Datenbank-Container (Profil `local-db`) in [`docker-compose.yml`](docker-compose.yml) | GNU GPLv2 (Oracle MySQL) |
| **`axllent/mailpit`** | Optionales lokales Dev-Mail-Tool (Profil `dev`) in [`docker-compose.yml`](docker-compose.yml) | MIT License |
| **Microsoft ODBC Driver 18 (`msodbcsql18`) & PECL `sqlsrv`/`pdo_sqlsrv`** | **Standardmäßig deaktiviert (Opt-in).** Wird im [`Dockerfile`](Dockerfile) ausschließlich dann installiert, wenn beim eigenen Build explizit `INSTALL_MSSQL=true` und `ACCEPT_MSSQL_EULA=Y` gesetzt werden. | `msodbcsql18`: Proprietäre Microsoft-EULA (`https://learn.microsoft.com/sql/connect/odbc/linux-mac/installing-the-microsoft-odbc-driver-for-sql-server`); `sqlsrv`/`pdo_sqlsrv`: MIT License. Bitte verteile **keine** vorgebauten AGPL-3.0-Container-Images, die `msodbcsql18` enthalten. |
