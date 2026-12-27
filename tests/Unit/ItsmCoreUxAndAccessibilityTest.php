<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

use App\Core\ClockInterface;
use App\Core\Session;
use App\DTOs\LinkTicketAssetDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveNotificationPreferencesDto;
use App\DTOs\TicketFilterDto;
use App\DTOs\UpdateKbArticleDto;
use App\Enums\NotificationEvent;
use App\Enums\NotificationPreset;
use App\Enums\UserRole;
use App\Models\KnowledgeBaseArticle;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\ChangeManagementService;
use App\Services\CmdbService;
use App\Services\KnowledgeBaseService;
use App\Services\ModuleManagementService;
use App\Services\NotificationPreferenceService;
use App\Services\PriorityMatrixService;
use App\Services\UserUiPreferenceService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use ReflectionMethod;
use RuntimeException;

/**
 * Umfassende Regressionstest-Suite für Feature F-093 (Phase 2):
 * - Melder-Semantik in /tickets & versteckte Melder-Spalte per Default
 * - Bidirektionale Ticket<->CMDB-Links & CmdbService::linkTicketToAsset() Bugfix
 * - „Im Namen von“-Ticketerfassung & Ticket-Detail-Ergonomie
 * - Wissensdatenbank-Suche (2-Zeichen, Kategorie, interne Runbooks, ESCAPE '!') & CRUD
 * - Change-Entwurfsbearbeitung, CAB-Fokus, Live-Konfliktanzeige, E-Mail-Body, Kalender-Filter & Heute
 * - Problem-Stammdaten-Editing, KEDB-Details, Opt-in-Schutz & problem.close-Guard
 * - Beschaffungs-Rückfrage-Sprunglink
 * - WCAG 2.1 AA Kontraste, :focus-visible, Modal-Focus-Traps/i18n, Flash-ARIA, CSAT-Radios & rollengefilterte Benachrichtigungen
 */
final class ItsmCoreUxAndAccessibilityTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testRequesterTicketSemanticsAndColumnDefaults();
        $this->testBidirectionalTicketCmdbLinksAndLinkTicketToAssetFix();
        $this->testTicketDetailErgonomicsAndOnBehalfOf();
        $this->testKnowledgeBaseSearchAndCrud();
        $this->testChangeDraftEditCabFocusConflictsAndCalendar();
        $this->testProblemMasterEditSafeBroadcastsAndCloseGuard();
        $this->testProcurementClarificationJumpLink();
        $this->testWcagContrastFocusModalsCsatFlashAndRoleNotifications();

        echo "[OK] ItsmCoreUxAndAccessibilityTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                sprintf(
                    'Assertion fehlgeschlagen: %s (erwartet=%s, erhalten=%s)',
                    $message,
                    var_export($expected, true),
                    var_export($actual, true)
                )
            );
        }
    }

    private function createFixedClock(DateTimeImmutable $now): ClockInterface
    {
        return new class($now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    private function createFakePdo(array &$queries = [], array &$paramsLog = []): PDO
    {
        $ref = new \ReflectionClass(PDO::class);
        /** @var PDO $pdo */
        $pdo = $ref->newInstanceWithoutConstructor();

        return new class($queries, $paramsLog) extends PDO {
            private bool $tx = false;
            /** @var list<string> */
            public array $queries;
            /** @var list<array<string|int, mixed>> */
            public array $paramsLog;
            /** @var array<int, list<array<string, mixed>>> */
            public array $fetchQueue = [];

            public function __construct(array &$queries, array &$paramsLog)
            {
                $this->queries = &$queries;
                $this->paramsLog = &$paramsLog;
            }

            public function beginTransaction(): bool
            {
                $this->tx = true;
                return true;
            }

            public function commit(): bool
            {
                $this->tx = false;
                return true;
            }

            public function rollBack(): bool
            {
                $this->tx = false;
                return true;
            }

            public function inTransaction(): bool
            {
                return $this->tx;
            }

            public function getAttribute(int $attribute): mixed
            {
                if ($attribute === PDO::ATTR_DRIVER_NAME) {
                    return 'mysql';
                }
                return null;
            }

            public function lastInsertId(?string $name = null): string
            {
                return '123';
            }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->queries[] = $query;
                $rows = array_shift($this->fetchQueue) ?? [];
                $paramsRef = &$this->paramsLog;

                return new class($rows, $paramsRef) extends PDOStatement {
                    private int $idx = 0;
                    /** @var list<array<string, mixed>> */
                    private array $rows;
                    /** @var list<array<string|int, mixed>> */
                    private array $paramsRef;
                    /** @var array<string|int, mixed> */
                    private array $bound = [];

                    public function __construct(array $rows, array &$paramsRef)
                    {
                        $this->rows = $rows;
                        $this->paramsRef = &$paramsRef;
                    }

                    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
                    {
                        $this->bound[$param] = $value;
                        return true;
                    }

                    public function execute(?array $params = null): bool
                    {
                        $this->paramsRef[] = $params ?? $this->bound;
                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return $this->rows[$this->idx++] ?? false;
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return $this->rows;
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        $row = $this->rows[$this->idx++] ?? null;
                        if (!is_array($row)) {
                            return false;
                        }
                        $vals = array_values($row);
                        return $vals[$column] ?? false;
                    }

                    public function rowCount(): int
                    {
                        return count($this->rows);
                    }
                };
            }
        };
    }

    private function testRequesterTicketSemanticsAndColumnDefaults(): void
    {
        $dtoDefault = new TicketFilterDto();
        $this->assertSame(false, $dtoDefault->isRequesterPerspective, 'TicketFilterDto::isRequesterPerspective ist standardmäßig false');

        $dtoReqNeeds = new TicketFilterDto(
            activityFilter: 'needs_attention',
            isRequesterPerspective: true,
        );
        $this->assertSame(true, $dtoReqNeeds->isRequesterPerspective, 'TicketFilterDto akzeptiert isRequesterPerspective = true');

        $queries = [];
        $paramsLog = [];
        $pdo = $this->createFakePdo($queries, $paramsLog);
        $ticketRepo = new TicketRepository($pdo);

        $ticketRepo->findByFilter($dtoReqNeeds);
        $sqlReqNeeds = end($queries) ?: '';
        $this->assertTrue(str_contains($sqlReqNeeds, "t.`status` = 'pending_customer'"), 'Melder-Filter needs_attention prüft auf pending_customer');
        $this->assertTrue(!str_contains($sqlReqNeeds, 'last_activity_is_requester` = 1'), 'Melder-Filter needs_attention darf nicht die invertierte Staff-Bedingung nutzen');

        $dtoReqWaiting = new TicketFilterDto(
            activityFilter: 'waiting_on_others',
            isRequesterPerspective: true,
        );
        $ticketRepo->findByFilter($dtoReqWaiting);
        $sqlReqWait = end($queries) ?: '';
        $this->assertTrue(str_contains($sqlReqWait, "t.`status` IN ('new', 'assigned', 'in_progress', 'pending_vendor')"), 'Melder-Filter waiting_on_others filtert auf beim Support/Dienstleister laufende Tickets');

        $dtoStaffNeeds = new TicketFilterDto(
            activityFilter: 'needs_attention',
            isRequesterPerspective: false,
        );
        $ticketRepo->findByFilter($dtoStaffNeeds);
        $sqlStaff = end($queries) ?: '';
        $this->assertTrue(str_contains($sqlStaff, 'last_activity_is_requester'), 'Staff-Filter needs_attention behält Support-Semantik');

        // UserUiPreferenceService: Melder-Spalte für Requester standardmäßig ausblenden
        $prefSvc = new UserUiPreferenceService(new UserRepository($pdo));
        $reqCols = $prefSvc->getColumnDefinitions(UserUiPreferenceService::TABLE_TICKETS, ['is_requester_view' => true]);
        $staffCols = $prefSvc->getColumnDefinitions(UserUiPreferenceService::TABLE_TICKETS, ['is_requester_view' => false]);
        $this->assertSame(false, $reqCols['requester']['default_visible'], 'Spalte requester ist für Melder standardmäßig ausgeblendet');
        $this->assertSame(true, $staffCols['requester']['default_visible'], 'Spalte requester ist für Staff standardmäßig sichtbar');

        $ticketsIndexView = (string) file_get_contents($this->rootDir . '/views/tickets/index.php');
        $this->assertTrue(str_contains($ticketsIndexView, 'tickets.index.view_requester_waiting'), 'views/tickets/index.php nutzt meldergerechte Tab-Beschriftung');
        $this->assertTrue(str_contains($ticketsIndexView, 'tickets.index.badge_requester_action'), 'views/tickets/index.php zeigt meldergerechtes Rückfrage-Badge');
    }

    private function testBidirectionalTicketCmdbLinksAndLinkTicketToAssetFix(): void
    {
        $queries = [];
        $paramsLog = [];
        $pdo = $this->createFakePdo($queries, $paramsLog);

        $clock = $this->createFixedClock(new DateTimeImmutable('2026-12-21 12:00:00', new DateTimeZone('UTC')));
        $now = $clock->now();
        $dummyCi = new \App\Models\ConfigurationItem(
            id: 25,
            ciNumber: 'CI-0025',
            name: 'App-Server-01',
            type: \App\Enums\CiType::SERVER,
            status: \App\Enums\CiStatus::OPERATIONAL,
            ownerId: 1,
            ownerName: 'Admin',
            location: 'RZ1',
            ipAddress: '10.0.0.25',
            attributes: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $cmdbRepo = new class($pdo, $dummyCi) extends CmdbRepository {
            public bool $linked = false;
            public function __construct(PDO $pdo, private \App\Models\ConfigurationItem $ci) { parent::__construct($pdo); }
            public function findById(int $id): ?\App\Models\ConfigurationItem { return $id === 25 ? $this->ci : null; }
            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int { $this->linked = true; return 1; }
        };
        $auditRepo = new class($pdo) extends AuditLogRepository {
            public int $inserts = 0;
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int { $this->inserts++; return 1; }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $cmdbService = new CmdbService(
            $pdo,
            $cmdbRepo,
            $auditLogger,
            $clock
        );

        // Regressionstest: früherer Bug griff fälschlich auf undefiniertes $dto->status zu
        $cmdbService->linkTicketToAsset(new LinkTicketAssetDto(
            ticketId: 10,
            ciId: 25,
            impactType: 'affected',
            userId: 2,
        ));
        $this->assertTrue($cmdbRepo->linked, 'CmdbService::linkTicketToAsset() verknüpft Ticket & Asset ohne Fehler auf fehlendem $dto->status');
        $this->assertSame(1, $auditRepo->inserts, 'CmdbService::linkTicketToAsset() protokolliert im Audit-Log');

        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assertTrue(str_contains($routes, "'/tickets/{id}/assets/link'"), 'Route POST /tickets/{id}/assets/link existiert');
        $this->assertTrue(str_contains($routes, "'/tickets/{id}/assets/{ciId}/unlink'"), 'Route POST /tickets/{id}/assets/{ciId}/unlink existiert');

        $ticketShowView = (string) file_get_contents($this->rootDir . '/views/tickets/show.php');
        $this->assertTrue(str_contains($ticketShowView, 'id="ticket-linked-assets-card"'), 'views/tickets/show.php rendert Karte für verknüpfte CMDB-Assets');
        $this->assertTrue(str_contains($ticketShowView, '/assets/link'), 'views/tickets/show.php bietet Inline-Verknüpfung für CMDB-Assets');

        $cmdbShowView = (string) file_get_contents($this->rootDir . '/views/cmdb/show.php');
        $this->assertTrue(str_contains($cmdbShowView, 'id="ci-recent-tickets"'), 'views/cmdb/show.php rendert verknüpfte Tickets am CI');
        $this->assertTrue(str_contains($cmdbShowView, 'cmdb.show.btn_report_incident_ci'), 'views/cmdb/show.php verlinkt Direktmeldung einer Störung am CI');
    }

    private function testTicketDetailErgonomicsAndOnBehalfOf(): void
    {
        $ticketShowView = (string) file_get_contents($this->rootDir . '/views/tickets/show.php');
        $this->assertTrue(str_contains($ticketShowView, 'data-composer-visibility-form="true"'), 'Ticket-Kommentarformular aktiviert Sichtbarkeits-Umschalter');
        $this->assertTrue(str_contains($ticketShowView, 'data-label-internal='), 'Ticket-Kommentarformular wechselt Submit-Text bei interner Notiz');
        $this->assertTrue(str_contains($ticketShowView, 'tickets.show.requester_btn_confirm_close'), 'Melder erhalten direkten Abschluss-Button auf gelösten Tickets');
        $this->assertTrue(str_contains($ticketShowView, 'tickets.show.requester_btn_reopen'), 'Melder erhalten direkten Wiedereröffnen-Button auf gelösten Tickets');

        $ticketsJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/tickets.js');
        $this->assertTrue(str_contains($ticketsJs, 'composer-mode-internal'), 'tickets.js schaltet visuelle Markierung für interne Notizen um');

        $createIncidentView = (string) file_get_contents($this->rootDir . '/views/tickets/create_incident.php');
        $createRequestView = (string) file_get_contents($this->rootDir . '/views/tickets/create_request.php');
        $this->assertTrue(str_contains($createIncidentView, 'name="on_behalf_of_user_id"'), 'Störungserfassung unterstützt „Im Namen von“ für Staff');
        $this->assertTrue(str_contains($createIncidentView, 'name="ci_id"'), 'Störungserfassung erlaubt optionale CMDB-Asset-Auswahl');
        $this->assertTrue(str_contains($createRequestView, 'name="on_behalf_of_user_id"'), 'Serviceanfrage unterstützt „Im Namen von“ für Staff');

        $ticketCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/TicketController.php');
        $this->assertTrue(str_contains($ticketCtrl, 'resolveOnBehalfOfRequesterId'), 'TicketController erzwingt serverseitige Prüfung für on_behalf_of_user_id');
    }

    private function testKnowledgeBaseSearchAndCrud(): void
    {
        $dto = new UpdateKbArticleDto(
            articleId: 7,
            title: 'VPN Einrichtung',
            category: 'Netzwerk & VPN',
            content: 'Beschreibung',
            solution: 'Lösungsschritte',
            isPublic: false,
            actorUserId: 1,
            keywords: 'vpn, ad, 2fa',
        );
        $this->assertSame(7, $dto->articleId, 'UpdateKbArticleDto speichert ID');
        $this->assertSame(false, $dto->isPublic, 'UpdateKbArticleDto speichert Sichtbarkeit');

        $queries = [];
        $paramsLog = [];
        $pdo = $this->createFakePdo($queries, $paramsLog);
        $auditRepo = new class($pdo) extends AuditLogRepository {
            public int $inserts = 0;
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int { $this->inserts++; return 1; }
        };
        $clock = $this->createFixedClock(new DateTimeImmutable('2026-12-21 12:00:00', new DateTimeZone('UTC')));
        $kbSvc = new KnowledgeBaseService(
            $pdo,
            new AuditLoggerService($auditRepo, $clock),
            $clock
        );

        // 2-Zeichen-Suche ('AD') für Staff (inkl. interner Runbooks) + Kategorie-Filter + ESCAPE '!'
        $kbSvc->searchArticles(query: 'AD_100%', category: 'Sicherheit & Identität', onlyPublic: false);
        $lastQuery = end($queries) ?: '';
        $lastParams = end($paramsLog) ?: [];
        $this->assertTrue(str_contains($lastQuery, "ESCAPE '!'"), 'KB-Suche nutzt Multi-DBMS-portables ESCAPE \'!\'');
        $this->assertTrue(str_contains($lastQuery, 'kb.keywords LIKE'), 'KB-Suche durchsucht keywords');
        $this->assertTrue(str_contains($lastQuery, 'kb.solution LIKE'), 'KB-Suche durchsucht solution');
        $this->assertTrue(str_contains($lastQuery, 'kb.category = :category'), 'KB-Suche wendet Kategorie-Filter an');
        $this->assertTrue(!str_contains($lastQuery, 'kb.is_public = 1'), 'Staff-KB-Suche schließt interne Runbooks mit ein');
        $this->assertTrue(in_array('%AD!_100!%%', $lastParams, true), 'KB-Suche maskiert Sonderzeichen _, % und ! portabel');

        // Eindeutige benannte PDO-Parameter prüfen (ATTR_EMULATE_PREPARES=false)
        preg_match_all('/:[a-zA-Z0-9_]+/', $lastQuery, $paramMatches);
        $this->assertSame(count($paramMatches[0]), count(array_unique($paramMatches[0])), 'KB-Suche verwendet keine doppelten benannten PDO-Parameter');

        // Requester-Suche erzwingt is_public = 1
        $kbSvc->searchArticles(query: 'IP', category: null, onlyPublic: true);
        $reqQuery = end($queries) ?: '';
        $this->assertTrue(str_contains($reqQuery, 'kb.is_public = 1'), 'Requester-KB-Suche erzwingt öffentliche Artikel');

        // Routen-Reihenfolge & Views
        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $editPos = strpos($routes, "'/kb/{id}/edit'");
        $showPos = strpos($routes, "'/kb/{id}'");
        $this->assertTrue($editPos !== false && $showPos !== false && $editPos < $showPos, 'Route /kb/{id}/edit steht vor /kb/{id}');
        $this->assertTrue(str_contains($routes, "'/kb/{id}/delete'"), 'Route /kb/{id}/delete ist registriert');
        $this->assertTrue(is_file($this->rootDir . '/views/kb/edit.php'), 'views/kb/edit.php existiert');

        $kbIndex = (string) file_get_contents($this->rootDir . '/views/kb/index.php');
        $this->assertTrue(!str_contains($kbIndex, 'd-flex'), 'views/kb/index.php enthält keine Bootstrap-d-flex-Klassen mehr');
        $this->assertTrue(str_contains($kbIndex, 'kb.show.badge_internal'), 'views/kb/index.php kennzeichnet interne Runbooks');

        $kbShow = (string) file_get_contents($this->rootDir . '/views/kb/show.php');
        $this->assertTrue(str_contains($kbShow, '/edit') && str_contains($kbShow, '/delete') && str_contains($kbShow, 'data-confirm='), 'views/kb/show.php enthält Bearbeiten & Löschen mit data-confirm');
    }

    private function testChangeDraftEditCabFocusConflictsAndCalendar(): void
    {
        // Regressionstest: ChangeManagementService::assignChange() darf kein undefiniertes $inTx mehr nutzen
        $queries = [];
        $paramsLog = [];
        $pdo = $this->createFakePdo($queries, $paramsLog);
        $now = new DateTimeImmutable('2026-12-21 12:00:00', new DateTimeZone('UTC'));
        $dummyChange = new \App\Models\ChangeRequest(
            id: 5,
            changeNumber: 'CHG#2026-12-21-0001',
            templateId: null,
            serviceCenterId: 1,
            requesterId: 1,
            assignedUserId: null,
            title: 'Test Change',
            description: 'Desc',
            changeCategory: \App\Enums\ChangeCategory::UPDATE,
            targetType: \App\Enums\ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId: null,
            riskLevel: \App\Enums\ChangeRiskLevel::LOW,
            impact: \App\Enums\Impact::LOW,
            urgency: \App\Enums\Urgency::LOW,
            priority: \App\Enums\Priority::P4_LOW,
            changePhase: \App\Enums\ChangePhase::DRAFT,
            isEmergencyFastTrack: false,
            emergencyJustification: null,
            plannedStartAt: $now,
            plannedEndAt: $now->modify('+2 hours'),
            actualStartAt: null,
            actualEndAt: null,
            requiresDowntime: false,
            estimatedDowntimeMinutes: 0,
            implementationPlan: 'Plan',
            rollbackPlan: 'Rollback',
            testPlan: null,
            communicationPlan: null,
            customFields: null,
            publishMaintenanceWindow: false,
            monitoredServiceId: null,
            broadcastId: null,
            relatedProblemId: null,
            relatedKnownErrorId: null,
            pirSummary: null,
            outcome: null,
            pirCompletedByUserId: null,
            pirCompletedAt: null,
            createdAt: $now,
            updatedAt: $now,
        );

        $chgRepo = new class($pdo, $dummyChange) extends ChangeManagementRepository {
            public bool $updated = false;
            public function __construct(PDO $pdo, private \App\Models\ChangeRequest $c) { parent::__construct($pdo); }
            public function findById(int $id): ?\App\Models\ChangeRequest { return $this->c; }
            public function updateAssignee(int $changeId, ?int $assignedUserId, DateTimeImmutable $now): void { $this->updated = true; }
        };
        $auditRepo = new class($pdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int { return 1; }
        };

        /** @var PriorityMatrixService $prioMatrix */
        $prioMatrix = (new \ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor();
        $chgSvc = new ChangeManagementService(
            $pdo,
            $chgRepo,
            new CmdbRepository($pdo),
            $auditRepo,
            $prioMatrix,
            $this->createFixedClock($now),
        );
        $chgSvc->assignChange(5, 3, 1);
        $this->assertTrue($chgRepo->updated, 'ChangeManagementService::assignChange() committet sauber ohne undefiniertes $inTx');

        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $chgEditPos = strpos($routes, "'/changes/{id}/edit'");
        $chgShowPos = strpos($routes, "'/changes/{id}'");
        $this->assertTrue($chgEditPos !== false && $chgShowPos !== false && $chgEditPos < $chgShowPos, 'Route /changes/{id}/edit steht vor /changes/{id}');
        $this->assertTrue(is_file($this->rootDir . '/views/changes/edit.php'), 'views/changes/edit.php existiert');

        $chgEditView = (string) file_get_contents($this->rootDir . '/views/changes/edit.php');
        $this->assertTrue(str_contains($chgEditView, 'data-exclude-change-id='), 'views/changes/edit.php schließt eigenen Change bei Live-Konfliktprüfung aus');

        $chgShowView = (string) file_get_contents($this->rootDir . '/views/changes/show.php');
        $this->assertTrue(str_contains($chgShowView, 'id="change-cab-focus-banner"'), 'views/changes/show.php zeigt CAB-Fokus-Banner');
        $this->assertTrue(str_contains($chgShowView, 'id="change-conflicts-banner"'), 'views/changes/show.php zeigt Termin-/Asset-Konfliktbanner');
        $this->assertTrue(str_contains($chgShowView, 'id="change-approvals-section"'), 'views/changes/show.php bietet Sprungziel für CAB-Genehmigungen');
        $this->assertTrue(str_contains($chgShowView, 'data-require-comment='), 'Ablehnen-Button im Change prüft Pflichtkommentar clientseitig');
        $this->assertTrue(str_contains($chgShowView, 'changes.show.cancel_change_confirm'), 'Change-Abbruch ist per data-confirm abgesichert');
        $this->assertTrue(str_contains($chgShowView, '$em->bodyText'), 'Change-E-Mail-Verlauf zeigt E-Mail-Inhalte aufklappbar an');

        $chgCalView = (string) file_get_contents($this->rootDir . '/views/changes/calendar.php');
        $this->assertTrue(str_contains($chgCalView, 'http_build_query'), 'Change-Kalender bewahrt Kategorie-/Phasenfilter beim Monatswechsel');
        $this->assertTrue(str_contains($chgCalView, 'calendar-day-today'), 'Change-Kalender hebt den heutigen Tag hervor');
    }

    private function testProblemMasterEditSafeBroadcastsAndCloseGuard(): void
    {
        $probCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/ProblemController.php');
        $this->assertTrue(str_contains($probCtrl, "Session::hasPermission('problem.close')"), 'ProblemController::updateStatus() erzwingt problem.close für RESOLVED/CLOSED');
        $this->assertTrue(str_contains($probCtrl, 'findKnownErrorById'), 'ProblemController::show() lädt verknüpfte KEDB-Details');

        $probShow = (string) file_get_contents($this->rootDir . '/views/problems/show.php');
        $this->assertTrue(str_contains($probShow, 'class="problem-rca-grid"'), 'views/problems/show.php nutzt responsive CSS-Klasse .problem-rca-grid');
        $this->assertTrue(str_contains($probShow, 'id="problem-edit-title"') && str_contains($probShow, 'name="assigned_user_id"'), 'views/problems/show.php erlaubt Stammdaten-Editing');
        $this->assertTrue(!str_contains($probShow, 'name="notify_incidents" value="1" checked'), 'Workaround-Broadcast-Checkbox ist nicht mehr standardmäßig vorab angehakt');
        $this->assertTrue(!str_contains($probShow, 'name="close_linked_incidents" value="1" checked'), 'Resolve-Kaskaden-Checkbox ist nicht mehr standardmäßig vorab angehakt');
        $this->assertTrue(str_contains($probShow, 'problems.show.workaround_broadcast_confirm'), 'Workaround-Broadcast ist per data-confirm abgesichert');
        $this->assertTrue(str_contains($probShow, 'problems.show.resolution_confirm'), 'Problem-Auflösung ist per data-confirm abgesichert');
        $this->assertTrue(str_contains($probShow, 'id="problem-kedb-card"') && str_contains($probShow, 'href="#problem-kedb-card"'), 'KEDB-Badge verlinkt direkt auf die KEDB-Detailkarte');
    }

    private function testProcurementClarificationJumpLink(): void
    {
        $procShow = (string) file_get_contents($this->rootDir . '/views/procurement/show.php');
        $this->assertTrue(str_contains($procShow, 'id="proc-clarifications-section"'), 'views/procurement/show.php definiert Sprungziel für Rückfragen');
        $this->assertTrue(str_contains($procShow, 'href="#proc-clarifications-section"'), 'SLA-Pause-Banner springt direkt zur offenen Rückfrage');
    }

    private function testWcagContrastFocusModalsCsatFlashAndRoleNotifications(): void
    {
        $mainCss = (string) file_get_contents($this->rootDir . '/public/assets/css/main.css');
        $this->assertTrue(str_contains($mainCss, '.sr-only'), 'main.css definiert barrierefreie .sr-only-Klasse');
        $this->assertTrue(str_contains($mainCss, 'summary:focus-visible'), 'main.css definiert globales :focus-visible');
        $this->assertTrue(!str_contains($mainCss, '--primary: #3b82f6;'), 'Dark-Mode --primary wurde auf WCAG-2.1-AA-konformes #2563eb gehärtet');

        foreach (['.flex-end', '.is-inline', '.is-hidden', '.inline-cluster', '.gap-xs', '.form-hint'] as $utilCls) {
            $this->assertTrue(str_contains($mainCss, $utilCls), "main.css definiert ServiceAnker-Utility {$utilCls}");
        }

        $compCss = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $this->assertTrue(str_contains($compCss, 'color: var(--warning-text-strong);'), 'Badges/Alerts nutzen kontraststarke --*-text-strong-Tokens');
        foreach (['.grid-cards', '.switch-toggle', '.flex-1', '.justify-center', '.composer-mode-internal', '.comment-email', '.focus-action-card', '.problem-rca-grid', '.calendar-day-today', '.deflection-card', '.csat-star-fieldset'] as $cls) {
            $this->assertTrue(str_contains($compCss, $cls), "components.css definiert Klasse {$cls}");
        }

        $modalJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/modal.js');
        $this->assertTrue(str_contains($modalJs, "t('modal.notifications_region'"), 'modal.js nutzt i18n für Toast-Region');
        $this->assertTrue(str_contains($modalJs, "t('modal.confirm_action_title'"), 'modal.js nutzt i18n für Confirm-Dialog-Titel');

        $formsJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/forms.js');
        $this->assertTrue(str_contains($formsJs, 'data-require-comment'), 'forms.js validiert deklarative Kommentar-Pflicht');
        $this->assertTrue(str_contains($formsJs, 'modalReturnFocus'), 'forms.js stellt Fokus nach Schließen deklarativer Modals wieder her');

        $topbarJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/topbar.js');
        $this->assertTrue(!str_contains($topbarJs, '&uarr;') && !str_contains($topbarJs, '&darr;'), 'topbar.js nutzt SVG-Chevrons statt Unicode-Pfeilen');
        $this->assertTrue(str_contains($topbarJs, 'closeManageModal'), 'topbar.js schließt Quick-Links-Modal per Escape mit Fokus-Rückgabe');

        $deflectionJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/deflection.js');
        $this->assertTrue(!str_contains($deflectionJs, 'bg-light-info') && !str_contains($deflectionJs, 'list-group-item'), 'deflection.js ist frei von Bootstrap-5-Klassen');

        // Flash-Messages ARIA & Close-Button rendern und prüfen
        $_SESSION = [];
        Session::flash('error', 'Kritischer Testfehler');
        Session::flash('success', 'Erfolgsmeldung');
        ob_start();
        require $this->rootDir . '/views/partials/flash_messages.php';
        $flashHtml = (string) ob_get_clean();
        $this->assertTrue(str_contains($flashHtml, 'role="alert"'), 'Fehlermeldungen erhalten role="alert"');
        $this->assertTrue(str_contains($flashHtml, 'aria-live="assertive"'), 'Fehlermeldungen erhalten aria-live="assertive"');
        $this->assertTrue(str_contains($flashHtml, 'role="status"'), 'Erfolgsmeldungen erhalten role="status"');
        $this->assertTrue(str_contains($flashHtml, 'data-dismiss-alert="true"'), 'Flash-Meldungen enthalten Schließen-Button');

        // Native Radio-CSAT-Sterne
        $feedbackView = (string) file_get_contents($this->rootDir . '/views/feedback/show.php');
        $this->assertTrue(str_contains($feedbackView, '<fieldset') && str_contains($feedbackView, 'type="radio"') && str_contains($feedbackView, 'name="rating"'), 'views/feedback/show.php nutzt native barrierefreie Radio-Buttons im Fieldset');

        // Rollengefilterte Benachrichtigungen
        $queries = [];
        $paramsLog = [];
        $pdo = $this->createFakePdo($queries, $paramsLog);
        $now = new DateTimeImmutable('2026-12-21 12:00:00', new DateTimeZone('UTC'));
        $requesterUser = new User(
            id: 50,
            roleId: 5,
            role: UserRole::REQUESTER,
            roleName: 'Melder',
            username: 'melder',
            email: 'melder@example.test',
            passwordHash: 'hash',
            firstName: 'Max',
            lastName: 'Melder',
            department: null,
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $userRepo = new class($pdo, $requesterUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->u; }
        };
        $stored = [
            NotificationEvent::CHANGE_CAB_REVIEW->value => true,
            NotificationEvent::TICKET_CREATED->value    => true,
        ];
        $prefRepo = new class($pdo, $stored) extends NotificationPreferenceRepository {
            /** @var array<string, bool> */
            public array $saved = [];
            public function __construct(PDO $pdo, private array $initial) { parent::__construct($pdo); }
            public function findByUserId(int $userId): array { return $this->initial; }
            public function savePreferences(int $userId, array $preferences): void { $this->saved = $preferences; }
        };
        $auditRepo = new class($pdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function record(RecordAuditLogDto $dto, ?DateTimeImmutable $createdAt = null): int { return 1; }
        };
        $modSvc = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function isEnabled(\App\Enums\SystemModule|string $module): bool { return true; }
        };

        $notifSvc = new NotificationPreferenceService($prefRepo, $userRepo, $auditRepo, $pdo, $modSvc);
        $reqPrefs = $notifSvc->getPreferencesForUser(50, ['ticket.create', 'ticket.view.own']);
        $this->assertTrue(isset($reqPrefs->items[NotificationEvent::TICKET_CREATED->value]), 'Melder sieht ticket.created');
        $this->assertTrue(isset($reqPrefs->items[NotificationEvent::AUTH_PASSWORD_RESET->value]), 'Melder sieht Pflicht-Event auth.password_reset');
        $this->assertTrue(!isset($reqPrefs->items[NotificationEvent::CHANGE_CAB_REVIEW->value]), 'Melder sieht kein internes CAB-Review-Event');
        $this->assertTrue(!isset($reqPrefs->items[NotificationEvent::CONTRACT_CANCELLATION_WARNING->value]), 'Melder sieht kein Vertrags-Kündigungs-Event');
        $this->assertTrue(!isset($reqPrefs->items[NotificationEvent::VULNERABILITY_CRITICAL_DETECTED->value]), 'Melder sieht keine Schwachstellen-Events');
        $this->assertTrue(!isset($reqPrefs->items[NotificationEvent::TICKET_ASSIGNED->value]), 'Melder sieht kein Staff-Zuweisungs-Event');

        $this->assertTrue($notifSvc->isEventRelevantForUser(NotificationEvent::CONTRACT_CANCELLATION_WARNING, 'asset_manager', []), 'Asset Manager sieht Vertrags-Kündigungs-Event');
        $this->assertTrue($notifSvc->isEventRelevantForUser(NotificationEvent::CHANGE_CAB_REVIEW, 'admin', []), 'Admin sieht alle aktiven Events');

        // Beim Speichern bleiben ausgeblendete DB-Präferenzen erhalten
        $notifSvc->savePreferences(new SaveNotificationPreferencesDto(
            userId: 50,
            preferences: [NotificationEvent::TICKET_CREATED->value => false],
            preset: NotificationPreset::CUSTOM,
            actorUserId: 50,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            userPermissions: ['ticket.create'],
        ));
        $this->assertSame(true, $prefRepo->saved[NotificationEvent::CHANGE_CAB_REVIEW->value] ?? null, 'Verborgene DB-Präferenz bleibt beim Speichern für Melder unangetastet');
        $this->assertSame(false, $prefRepo->saved[NotificationEvent::TICKET_CREATED->value] ?? null, 'Sichtbare Melder-Präferenz wird sauber aktualisiert');

        $notifView = (string) file_get_contents($this->rootDir . '/views/profile/notifications.php');
        $this->assertTrue(!str_contains($notifView, '(<?= e($item->eventKey) ?>)'), 'Benachrichtigungs-UI blendet technische Roh-Slugs aus');
        $this->assertTrue(!str_contains($notifView, '&larr;'), 'Benachrichtigungs-UI nutzt svg_icon statt &larr;');
        $this->assertTrue(!str_contains($notifView, 'd-flex'), 'Benachrichtigungs-UI enthält keine Bootstrap-d-flex-Klassen');
        $this->assertTrue(str_contains($notifView, 'aria-label='), 'Benachrichtigungs-Switches tragen barrierefreies aria-label');
    }
}
