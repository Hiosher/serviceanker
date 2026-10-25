serviceanker/                       # Repository-Root
│
├── app/                            # Gesamter PHP-Anwendungscode (Namespace: App\)
│   ├── Config/                     # Konfigurationsdateien
│   │   ├── app.php                 # App-Name, Zeitzone, Debug-Flags
│   │   ├── database.php            # PDO-Konfiguration aus .env
│   │   └── routes.php              # Zentrale Definition aller HTTP-/API-Routen
│   │
│   ├── Controllers/                # Nehmen Requests an, rufen Services, geben Views/JSON zurück
│   │   ├── Api/                    # Endpunkte für Fetch-API (JSON-Responses)
│   │   │   ├── CollisionController.php
│   │   │   └── DeflectionController.php
│   │   ├── Admin/                  # Admin-spezifische Controller
│   │   │   ├── UserController.php
│   │   │   └── SlaProfileController.php
│   │   ├── AuthController.php
│   │   ├── DashboardController.php
│   │   ├── TicketController.php
│   │   └── AuditLogController.php
│   │
│   ├── Core/                       # Das eigene Mini-Framework (Infrastruktur-Code)
│   │   ├── Autoloader.php          # PSR-4 Klassenlader (falls kein Composer genutzt wird)
│   │   ├── Container.php           # Einfacher Dependency-Injection-Container
│   │   ├── Database.php            # PDO-Singleton / Connection-Wrapper
│   │   ├── Env.php                 # .env-Datei-Parser
│   │   ├── EventDispatcher.php     # Observer-Pattern Kern
│   │   ├── Request.php             # Kapselt $_GET, $_POST, JSON-Body, Header
│   │   ├── Response.php            # HTML- & JSON-Antworten, Redirects, Status-Codes
│   │   ├── Router.php              # URL-Matching & Middleware-Ausführung
│   │   ├── Session.php             # Sicheres Session-Handling & Flash-Messages
│   │   └── View.php                # Template-Renderer inkl. XSS-Escaping-Helper
│   │
│   ├── Enums/                      # PHP 8.1+ Native Enums (Strikte Typisierung!)
│   │   ├── TicketType.php          # INCIDENT, SERVICE_REQUEST, CHANGE, PROBLEM
│   │   ├── TicketStatus.php        # NEW, ASSIGNED, IN_PROGRESS, PENDING_CUSTOMER, RESOLVED, CLOSED
│   │   ├── Priority.php            # P1_CRITICAL bis P4_LOW
│   │   └── UserRole.php            # REQUESTER, AGENT, TEAMLEAD, APPROVER, REVISOR, ADMIN
│   │
│   ├── Events/                     # Event-Objekte & zugehörige Listener (Meilenstein 3)
│   │   ├── Contracts/
│   │   │   └── EventListenerInterface.php
│   │   ├── TicketCreatedEvent.php
│   │   ├── TicketStatusChangedEvent.php
│   │   └── Listeners/
│   │       ├── StartSlaTimerListener.php
│   │       ├── PauseSlaOnPendingListener.php
│   │       ├── CloseChildTicketsListener.php
│   │       └── QueueNotificationMailListener.php
│   │
│   ├── Exceptions/                 # Eigene Fehlerklassen für sauberes Error-Handling
│   │   ├── AuthorizationException.php
│   │   ├── InvalidStateTransitionException.php
│   │   └── ValidationException.php
│   │
│   ├── Middleware/                 # Türsteher vor den Controllern
│   │   ├── AuthMiddleware.php              # Prüft ob eingeloggt
│   │   ├── CsrfMiddleware.php              # Prüft POST & Fetch-Header auf CSRF-Token
│   │   ├── RbacMiddleware.php              # Prüft Rollenberechtigung für Route
│   │   └── RevisorReadOnlyMiddleware.php   # Blockiert Schreibzugriffe für Revisoren
│   │
│   ├── Models/                     # Reine Datenobjekte / Entitäten (typsicher)
│   │   ├── User.php
│   │   ├── Ticket.php
│   │   ├── ConfigurationItem.php
│   │   └── AuditLog.php
│   │
│   ├── Repositories/               # EINZIGER Ort mit SQL-Queries (PDO Prepared Statements)
│   │   ├── UserRepository.php
│   │   ├── TicketRepository.php
│   │   ├── SlaRepository.php
│   │   ├── CmdbRepository.php
│   │   └── AuditLogRepository.php  # Hat nur insert() und find(), kein update()/delete()!
│   │
│   └── Services/                   # Die eigentliche ITIL-Geschäftslogik
│       ├── AuthService.php
│       ├── AuditLoggerService.php
│       ├── PriorityMatrixService.php
│       ├── SlaCalculatorService.php
│       ├── TicketStateMachine.php
│       ├── ApprovalWorkflowService.php
│       └── GdprAnonymizerService.php
│
├── cli/                            # Konsolenskripte & Cronjob-Worker (nur per CLI ausführbar)
│   ├── migrate.php                 # Führt neue SQL-Migrationen aus
│   ├── seed.php                    # Spielt Basis-Rollen und Test-User ein
│   ├── cron_sla_check.php          # Prüft zyklisch auf SLA-Breaches (Meilenstein 3)
│   ├── cron_mail_ingest.php        # IMAP-Abruf inkl. Loop-Schutz (Meilenstein 3)
│   ├── cron_mail_queue.php         # Versendet ausgehende Mails via SMTP (Meilenstein 3)
│   └── cron_gdpr_cleanup.php       # Pseudonymisiert Altdaten (Meilenstein 5)
│
├── database/                       # Datenbank-Versionierung (wird komplett ins Git gepusht)
│   ├── migrations/                 # Streng chronologisch nummerierte SQL-Dateien
│   │   ├── 001_init_core_rbac_audit.sql
│   │   ├── 002_create_tickets_and_comments.sql
│   │   ├── 003_create_sla_and_holidays.sql
│   │   └── 004_create_cmdb_and_approvals.sql
│   └── seeds/                      # Initiale Stammdaten & Entwicklungs-Testdaten
│       ├── 01_roles_and_permissions.sql
│       └── 02_dev_users_and_sample_tickets.sql
│
├── docs/                           # Projektdokumentation im Repo
│   ├── TECHNICAL_DOCUMENTATION.md  # Vollständige technische Gesamtdokumentation (Master-Referenz)
│   ├── ADMIN_MANUAL.md             # Umfassendes Administrator-Handbuch für Betrieb & Konfiguration
│   ├── USER_MANUAL.md              # Benutzer-Handbuch für Endanwender, Bearbeiter & Genehmigende
│   ├── specifications_v3.md        # Detailliertes ITIL-v4-Pflichtenheft
│   ├── architecture_decisions.md   # Verbindliche Architektur-, Coding- & Sicherheitsregeln
│   ├── gui_guidelines.md           # GUI Design- & Gestaltungsrichtlinien
│   ├── roadmap.md                  # Produkt-Roadmap & Übersicht geplanter Features
│   └── features/                   # Modulare Feature-Spezifikationen
│       ├── _template.md            # Standard-Vorlage für neue Feature-Konzepte
│       ├── 001-ticket-templates-webgui.md # F-001: Vorlagen-Verwaltung über WebGUI
│       ├── 002-service-centers-esm.md     # F-002: Multi-Service-Center (ESM)
│       ├── 003-ldap-integration-webgui.md # F-003: LDAP(S)-Integration & WebGUI-Administration
│       └── 004-user-role-permission-management.md # F-004: Erweiterte Benutzer- & Rollenverwaltung (RBAC)
│
├── public/                         # DOCUMENT ROOT des Webservers (einziger öffentlicher Ordner!)
│   ├── assets/
│   │   ├── css/
│   │   │   ├── main.css            # Variablen, Reset, Layout-Grid
│   │   │   └── components.css      # Badges, Tabellen, Formulare, Modals
│   │   └── js/
│   │       ├── app.js              # Initialisierung
│   │       ├── modules/
│   │       │   ├── api.js          # Fetch-Wrapper inkl. CSRF-Header
│   │       │   ├── collision.js    # Heartbeat für Agent Collision Detection
│   │       │   └── deflection.js   # Live-Suche in Knowledge Base beim Tippen
│   ├── .htaccess                   # Leitet alles auf index.php um
│   └── index.php                   # Front-Controller (Einstiegspunkt für Web-Requests)
│
├── storage/                        # Laufzeitdaten (Inhalte werden von Git ignoriert!)
│   ├── attachments/                # Hochgeladene Ticket-Dateien (sicher außerhalb von public/)
│   │   └── .gitkeep
│   ├── exports/                    # Temporäre CSV/PDF-Exporte
│   │   └── .gitkeep
│   └── logs/                       # Applikations- & Cronjob-Logs
│       └── .gitkeep
│
├── tests/                          # Automatisierte Unit-Tests für kritische ITIL-Logik
│   ├── Unit/
│   │   ├── SlaCalculatorTest.php   # Testet Feiertage, Wochenenden & Pending-Pausen
│   │   ├── PriorityMatrixTest.php  # Testet Impact x Urgency Berechnung
│   │   └── StateMachineTest.php    # Testet erlaubte/verbotene Status-Übergänge
│
├── views/                          # Serverseitige HTML-Templates
│   ├── layouts/
│   │   ├── app.php                 # Hauptlayout für eingeloggte User (Sidebar + Topbar)
│   │   └── guest.php               # Schlankes Layout für Login-Seite
│   ├── partials/                   # Wiederverwendbare UI-Bausteine
│   │   ├── sidebar.php
│   │   ├── flash_messages.php
│   │   └── status_badge.php
│   ├── auth/
│   │   └── login.php
│   ├── tickets/
│   │   ├── index.php
│   │   ├── create_incident.php
│   │   ├── create_request.php
│   │   └── show.php
│   └── audit/
│       └── index.php
│
├── .env.example                    # Vorlage für Umgebungsvariablen (im Git!)
├── .gitignore                      # Schließt .env, storage/* etc. aus (im Git!)
├── Dockerfile                      # Bauplan für den PHP/Apache-Container
├── docker-compose.yml              # Startet App, MySQL 8 & Mailpit
└── README.md                       # Schnellstart-Anleitung für deine Rechnerserviceanker/                       # Repository-Root
│
├── app/                            # Gesamter PHP-Anwendungscode (Namespace: App\)
│   ├── Config/                     # Konfigurationsdateien
│   │   ├── app.php                 # App-Name, Zeitzone, Debug-Flags
│   │   ├── database.php            # PDO-Konfiguration aus .env
│   │   └── routes.php              # Zentrale Definition aller HTTP-/API-Routen
│   │
│   ├── Controllers/                # Nehmen Requests an, rufen Services, geben Views/JSON zurück
│   │   ├── Api/                    # Endpunkte für Fetch-API (JSON-Responses)
│   │   │   ├── CollisionController.php
│   │   │   └── DeflectionController.php
│   │   ├── Admin/                  # Admin-spezifische Controller
│   │   │   ├── UserController.php
│   │   │   └── SlaProfileController.php
│   │   ├── AuthController.php
│   │   ├── DashboardController.php
│   │   ├── TicketController.php
│   │   └── AuditLogController.php
│   │
│   ├── Core/                       # Das eigene Mini-Framework (Infrastruktur-Code)
│   │   ├── Autoloader.php          # PSR-4 Klassenlader (falls kein Composer genutzt wird)
│   │   ├── Container.php           # Einfacher Dependency-Injection-Container
│   │   ├── Database.php            # PDO-Singleton / Connection-Wrapper
│   │   ├── Env.php                 # .env-Datei-Parser
│   │   ├── EventDispatcher.php     # Observer-Pattern Kern
│   │   ├── Request.php             # Kapselt $_GET, $_POST, JSON-Body, Header
│   │   ├── Response.php            # HTML- & JSON-Antworten, Redirects, Status-Codes
│   │   ├── Router.php              # URL-Matching & Middleware-Ausführung
│   │   ├── Session.php             # Sicheres Session-Handling & Flash-Messages
│   │   └── View.php                # Template-Renderer inkl. XSS-Escaping-Helper
│   │
│   ├── Enums/                      # PHP 8.1+ Native Enums (Strikte Typisierung!)
│   │   ├── TicketType.php          # INCIDENT, SERVICE_REQUEST, CHANGE, PROBLEM
│   │   ├── TicketStatus.php        # NEW, ASSIGNED, IN_PROGRESS, PENDING_CUSTOMER, RESOLVED, CLOSED
│   │   ├── Priority.php            # P1_CRITICAL bis P4_LOW
│   │   └── UserRole.php            # REQUESTER, AGENT, TEAMLEAD, APPROVER, REVISOR, ADMIN
│   │
│   ├── Events/                     # Event-Objekte & zugehörige Listener (Meilenstein 3)
│   │   ├── Contracts/
│   │   │   └── EventListenerInterface.php
│   │   ├── TicketCreatedEvent.php
│   │   ├── TicketStatusChangedEvent.php
│   │   └── Listeners/
│   │       ├── StartSlaTimerListener.php
│   │       ├── PauseSlaOnPendingListener.php
│   │       ├── CloseChildTicketsListener.php
│   │       └── QueueNotificationMailListener.php
│   │
│   ├── Exceptions/                 # Eigene Fehlerklassen für sauberes Error-Handling
│   │   ├── AuthorizationException.php
│   │   ├── InvalidStateTransitionException.php
│   │   └── ValidationException.php
│   │
│   ├── Middleware/                 # Türsteher vor den Controllern
│   │   ├── AuthMiddleware.php              # Prüft ob eingeloggt
│   │   ├── CsrfMiddleware.php              # Prüft POST & Fetch-Header auf CSRF-Token
│   │   ├── RbacMiddleware.php              # Prüft Rollenberechtigung für Route
│   │   └── RevisorReadOnlyMiddleware.php   # Blockiert Schreibzugriffe für Revisoren
│   │
│   ├── Models/                     # Reine Datenobjekte / Entitäten (typsicher)
│   │   ├── User.php
│   │   ├── Ticket.php
│   │   ├── ConfigurationItem.php
│   │   └── AuditLog.php
│   │
│   ├── Repositories/               # EINZIGER Ort mit SQL-Queries (PDO Prepared Statements)
│   │   ├── UserRepository.php
│   │   ├── TicketRepository.php
│   │   ├── SlaRepository.php
│   │   ├── CmdbRepository.php
│   │   └── AuditLogRepository.php  # Hat nur insert() und find(), kein update()/delete()!
│   │
│   └── Services/                   # Die eigentliche ITIL-Geschäftslogik
│       ├── AuthService.php
│       ├── AuditLoggerService.php
│       ├── PriorityMatrixService.php
│       ├── SlaCalculatorService.php
│       ├── TicketStateMachine.php
│       ├── ApprovalWorkflowService.php
│       └── GdprAnonymizerService.php
│
├── cli/                            # Konsolenskripte & Cronjob-Worker (nur per CLI ausführbar)
│   ├── migrate.php                 # Führt neue SQL-Migrationen aus
│   ├── seed.php                    # Spielt Basis-Rollen und Test-User ein
│   ├── cron_sla_check.php          # Prüft zyklisch auf SLA-Breaches (Meilenstein 3)
│   ├── cron_mail_ingest.php        # IMAP-Abruf inkl. Loop-Schutz (Meilenstein 3)
│   ├── cron_mail_queue.php         # Versendet ausgehende Mails via SMTP (Meilenstein 3)
│   └── cron_gdpr_cleanup.php       # Pseudonymisiert Altdaten (Meilenstein 5)
│
├── database/                       # Datenbank-Versionierung (wird komplett ins Git gepusht)
│   ├── migrations/                 # Streng chronologisch nummerierte SQL-Dateien
│   │   ├── 001_init_core_rbac_audit.sql
│   │   ├── 002_create_tickets_and_comments.sql
│   │   ├── 003_create_sla_and_holidays.sql
│   │   └── 004_create_cmdb_and_approvals.sql
│   └── seeds/                      # Initiale Stammdaten & Entwicklungs-Testdaten
│       ├── 01_roles_and_permissions.sql
│       └── 02_dev_users_and_sample_tickets.sql
│
├── docs/                           # Projektdokumentation im Repo
│   ├── pflichtenheft_v3.md         # Dein erweitertes Konzept
│   └── architecture_decisions.md   # Kurze Notizen zu Design-Entscheidungen
│
├── public/                         # DOCUMENT ROOT des Webservers (einziger öffentlicher Ordner!)
│   ├── assets/
│   │   ├── css/
│   │   │   ├── main.css            # Variablen, Reset, Layout-Grid
│   │   │   └── components.css      # Badges, Tabellen, Formulare, Modals
│   │   └── js/
│   │       ├── app.js              # Initialisierung
│   │       ├── modules/
│   │       │   ├── api.js          # Fetch-Wrapper inkl. CSRF-Header
│   │       │   ├── collision.js    # Heartbeat für Agent Collision Detection
│   │       │   └── deflection.js   # Live-Suche in Knowledge Base beim Tippen
│   ├── .htaccess                   # Leitet alles auf index.php um
│   └── index.php                   # Front-Controller (Einstiegspunkt für Web-Requests)
│
├── storage/                        # Laufzeitdaten (Inhalte werden von Git ignoriert!)
│   ├── attachments/                # Hochgeladene Ticket-Dateien (sicher außerhalb von public/)
│   │   └── .gitkeep
│   ├── exports/                    # Temporäre CSV/PDF-Exporte
│   │   └── .gitkeep
│   └── logs/                       # Applikations- & Cronjob-Logs
│       └── .gitkeep
│
├── tests/                          # Automatisierte Unit-Tests für kritische ITIL-Logik
│   ├── Unit/
│   │   ├── SlaCalculatorTest.php   # Testet Feiertage, Wochenenden & Pending-Pausen
│   │   ├── PriorityMatrixTest.php  # Testet Impact x Urgency Berechnung
│   │   └── StateMachineTest.php    # Testet erlaubte/verbotene Status-Übergänge
│
├── views/                          # Serverseitige HTML-Templates
│   ├── layouts/
│   │   ├── app.php                 # Hauptlayout für eingeloggte User (Sidebar + Topbar)
│   │   └── guest.php               # Schlankes Layout für Login-Seite
│   ├── partials/                   # Wiederverwendbare UI-Bausteine
│   │   ├── sidebar.php
│   │   ├── flash_messages.php
│   │   └── status_badge.php
│   ├── auth/
│   │   └── login.php
│   ├── tickets/
│   │   ├── index.php
│   │   ├── create_incident.php
│   │   ├── create_request.php
│   │   └── show.php
│   └── audit/
│       └── index.php
│
├── .env.example                    # Vorlage für Umgebungsvariablen (im Git!)
├── .gitignore                      # Schließt .env, storage/* etc. aus (im Git!)
├── Dockerfile                      # Bauplan für den PHP/Apache-Container
├── docker-compose.yml              # Startet App, MySQL 8 & Mailpit
└── README.md                       # Schnellstart-Anleitung für deine Rechner
