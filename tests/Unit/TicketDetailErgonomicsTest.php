<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\SlaMetricsDto;
use App\Enums\Impact;
use App\Enums\MacroActionType;
use App\Enums\Priority;
use App\Enums\ProblemStatus;
use App\Enums\SlaStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Models\Problem;
use App\Models\ServiceCenter;
use App\Models\SlaProfile;
use App\Models\Ticket;
use App\Models\TicketMacro;
use App\Models\TicketMacroAction;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Verifiziert die Ergonomie- und Layout-Verbesserungen der Ticket-Detailansicht (F-078):
 * - Reduzierter Ticket-Kopf ohne redundante Typ-/Prioritäts-/Versions-Badges & ohne SLA-Pausen-Infobox
 * - Mitlaufende (sticky) rechte Seitenleiste & Fristen-Kopf mit Ticket-Status + kompaktem SLA-Badge
 * - Konsolidierte Karte „Eskalation & Verknüpfungen“ (ohne „Keine“-Rauschen, Incident-fokussiert)
 * - Sticky Live-Warnleiste für Collision-Detection & Veraltet-Warnung
 * - Aufgeräumte 1-Zeilen-Aktionsleiste mit Drawer-Panels (Status, Zuweisen, Center, Makro)
 */
final class TicketDetailErgonomicsTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testMinimalHeaderAndPausedSlaWithoutAlertBox();
        $this->testDeadlinesSummaryAndClassificationVersion();
        $this->testSlaExemptDeadlinesHeaderCollapsed();
        $this->testConsolidatedEscalationCardIncidentVsRequest();
        $this->testStickyLiveAlertsAndSingleRowFooterWithDrawers();
        $this->testCssAndJsErgonomicsContracts();

        echo "✅ [OK] TicketDetailErgonomicsTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testMinimalHeaderAndPausedSlaWithoutAlertBox(): void
    {
        $ticket = $this->createTicket(
            type: TicketType::INCIDENT,
            status: TicketStatus::PENDING_CUSTOMER,
            priority: Priority::P2_HIGH,
            version: 7,
        );
        $slaMetrics = $this->createSlaMetrics(SlaStatus::PAUSED, 42.0, true);

        $html = $this->renderShowView([
            'ticket'     => $ticket,
            'slaMetrics' => $slaMetrics,
        ]);

        // Ticket-Kopf extrahieren (erster <div class="card-header flex-between">)
        $headerEnd = strpos($html, '<div class="ticket-description-box">');
        $this->assert($headerEnd !== false, 'Beschreibung-Box muss vorhanden sein');
        $headerHtml = substr($html, 0, (int) $headerEnd);

        $this->assert(str_contains($headerHtml, 'INC#2026-12-12-0001'), 'Ticketnummer bleibt im Kopf sichtbar');
        $this->assert(str_contains($headerHtml, TicketStatus::PENDING_CUSTOMER->label()), 'Status-Badge bleibt im Kopf sichtbar');
        $this->assert(!str_contains($headerHtml, 'badge-type-incident'), 'Typ-Badge darf nicht mehr redundant im Ticket-Kopf erscheinen');
        $this->assert(!str_contains($headerHtml, $ticket->type->label()), 'Typ-Label darf nicht mehr redundant im Ticket-Kopf erscheinen');
        $this->assert(!str_contains($headerHtml, $ticket->priority->label()), 'Prioritäts-Label darf nicht mehr redundant im Ticket-Kopf erscheinen');
        $this->assert(!str_contains($headerHtml, '>v7<'), 'Versionsnummer darf nicht mehr im Ticket-Kopf erscheinen');
        $this->assert(!str_contains($headerHtml, 'alert alert-info mb-lg'), 'Große blaue SLA-Pausen-Infobox im Ticket-Kopf muss entfernt sein');
    }

    private function testDeadlinesSummaryAndClassificationVersion(): void
    {
        $ticket = $this->createTicket(
            type: TicketType::INCIDENT,
            status: TicketStatus::IN_PROGRESS,
            priority: Priority::P2_HIGH,
            version: 4,
        );
        $slaMetrics = $this->createSlaMetrics(SlaStatus::ON_TRACK, 28.0, false, 'P2 – Hoch (Standard)');

        $html = $this->renderShowView([
            'ticket'     => $ticket,
            'slaMetrics' => $slaMetrics,
        ]);

        $this->assert(str_contains($html, '<aside class="form-stack ticket-detail-sidebar">'), 'Rechte Seitenleiste nutzt sticky Klasse .ticket-detail-sidebar');

        // Fristen-Summary prüfen: Kein Profil-/Prioritätszusatz im Summary, aber Ticket-Status + kompaktes % Badge
        $slaPos = strpos($html, '<aside class="form-stack ticket-detail-sidebar">');
        $this->assert($slaPos !== false, 'Seitenleiste vorhanden');
        $sidebarHtml = substr($html, (int) $slaPos);

        $summaryEnd = strpos($sidebarHtml, '</summary>');
        $this->assert($summaryEnd !== false, 'Fristen-Summary vorhanden');
        $slaSummaryHtml = substr($sidebarHtml, 0, (int) $summaryEnd);

        $this->assert(str_contains($slaSummaryHtml, '<strong>Fristen</strong>'), 'Fristen-Überschrift steht links im Summary');
        $this->assert(!str_contains($slaSummaryHtml, 'P2 – Hoch (Standard)'), 'SLA-Profilname / Priorität darf nicht im Fristen-Kopf stehen');
        $this->assert(str_contains($slaSummaryHtml, TicketStatus::IN_PROGRESS->label()), 'Ticket-Status-Badge steht im Fristen-Kopf');
        $this->assert(str_contains($slaSummaryHtml, '28 %'), 'Kompaktes SLA-Prozent-Badge steht im Fristen-Kopf');

        // Profilname steht innen in der aufgeklappten Fristen-Liste
        $this->assert(str_contains($sidebarHtml, '<dt>Fristenprofil</dt>'), 'SLA-Profilname steht innen in den Fristen-Details');
        $this->assert(str_contains($sidebarHtml, '<dd>P2 – Hoch (Standard)</dd>'), 'Konkreter Profilname wird innen gerendert');

        // Version steht innen in Klassifizierung
        $this->assert(str_contains($sidebarHtml, '<dt>Version</dt>'), 'Version-Label steht in Klassifizierung');
        $this->assert(str_contains($sidebarHtml, '>v4</dd>'), 'Versionswert v4 steht in Klassifizierung');
    }

    private function testSlaExemptDeadlinesHeaderCollapsed(): void
    {
        $ticket = $this->createTicket(
            type: TicketType::SERVICE_REQUEST,
            status: TicketStatus::PENDING_VENDOR,
            priority: Priority::P3_MEDIUM,
            version: 2,
            isSlaExempt: true,
        );

        $html = $this->renderShowView([
            'ticket' => $ticket,
        ]);

        $sidebarPos = strpos($html, '<aside class="form-stack ticket-detail-sidebar">');
        $this->assert($sidebarPos !== false, 'Seitenleiste bei fristfreiem Ticket vorhanden');
        $sidebarHtml = substr($html, (int) $sidebarPos);

        $this->assert(
            preg_match('/<aside class="form-stack ticket-detail-sidebar">\s*<details class="card card-collapsible">/', $sidebarHtml) === 1,
            'Fristfreie Karte startet konsistent eingeklappt'
        );
        $this->assert(str_contains($sidebarHtml, TicketStatus::PENDING_VENDOR->label()), 'Status-Badge (Warten auf Dritte) im Fristen-Kopf bei fristfreiem Ticket');
        $this->assert(str_contains($sidebarHtml, '>Fristfrei<'), 'Kompaktes Fristfrei-Badge im Fristen-Kopf');
    }

    private function testConsolidatedEscalationCardIncidentVsRequest(): void
    {
        // 1. Incident ohne aktive Verknüpfungen -> 1 gemeinsame Karte, eingeklappt, ohne „Keine“-Badges
        $incident = $this->createTicket(type: TicketType::INCIDENT, status: TicketStatus::IN_PROGRESS);
        $htmlIncident = $this->renderShowView(['ticket' => $incident]);

        $this->assert(str_contains($htmlIncident, 'id="ticket-escalations-card"'), 'Konsolidierte Karte #ticket-escalations-card wird gerendert');
        $this->assert(str_contains($htmlIncident, '<strong>Eskalation &amp; Verknüpfungen</strong>'), 'Überschrift „Eskalation & Verknüpfungen“ vorhanden');
        $this->assert(!preg_match('/<details[^>]*id="ticket-escalations-card"[^>]*\bopen\b/', $htmlIncident), 'Ohne aktive Verknüpfungen ist die Karte standardmäßig eingeklappt');
        $this->assert(!str_contains($htmlIncident, 'Kein Problem'), 'Kein redundantes „Kein Problem“-Badge mehr');
        $this->assert(!str_contains($htmlIncident, 'Keine Großstörung'), 'Kein redundantes „Keine Großstörung“-Badge mehr');

        // 2. Incident mit verknüpftem Problem -> Karte automatisch aufgeklappt + Problemnummer-Badge im Kopf
        $now = new DateTimeImmutable('2026-12-12 08:00:00', new DateTimeZone('UTC'));
        $problem = new Problem(
            id: 55,
            problemNumber: 'PRB#2026-12-12-0001',
            serviceCenterId: 1,
            title: 'Switch-Ausfall Gebäude B',
            description: 'Ursachenanalyse läuft.',
            status: ProblemStatus::UNDER_INVESTIGATION,
            priority: Priority::P2_HIGH,
            assignedUserId: 1,
            rootCause: null,
            fiveWhys: null,
            workaround: null,
            workaroundPublishedAt: null,
            resolution: null,
            resolvedAt: null,
            closedAt: null,
            kedbArticleId: null,
            changeTicketId: null,
            createdByUserId: 1,
            createdAt: $now,
            updatedAt: $now,
        );
        $htmlWithProblem = $this->renderShowView([
            'ticket'        => $incident,
            'linkedProblem' => $problem,
        ]);

        $this->assert(preg_match('/<details[^>]*id="ticket-escalations-card"[^>]*\bopen\b/', $htmlWithProblem) === 1, 'Mit verknüpftem Problem klappt Eskalation & Verknüpfungen automatisch auf');
        $this->assert(str_contains($htmlWithProblem, 'PRB#2026-12-12-0001'), 'Problemnummer wird im konsolidierten Bereich angezeigt');

        // 3. Service Request ohne Problem/Major Incident -> keine Problem-/Major-Sektionen
        $request = $this->createTicket(type: TicketType::SERVICE_REQUEST, status: TicketStatus::IN_PROGRESS);
        $htmlRequest = $this->renderShowView(['ticket' => $request]);

        $this->assert(!str_contains($htmlRequest, 'Problem Management (RCA)'), 'Problem-Management-Sektion wird bei regulären Serviceanfragen ausgeblendet');
        $this->assert(!str_contains($htmlRequest, 'Großstörung (Major Incident)'), 'Major-Incident-Sektion wird bei regulären Serviceanfragen ausgeblendet');
    }

    private function testStickyLiveAlertsAndSingleRowFooterWithDrawers(): void
    {
        $now = new DateTimeImmutable('2026-12-12 08:00:00', new DateTimeZone('UTC'));
        $ticket = $this->createTicket(
            type: TicketType::INCIDENT,
            status: TicketStatus::IN_PROGRESS,
            assignedAgentId: 99,
            assignedAgentName: 'Max Kollege',
        );

        $staff = [
            new User(
                id: 1,
                roleId: 1,
                role: UserRole::ADMIN,
                roleName: 'Admin',
                username: 'admin',
                email: 'admin@example.local',
                passwordHash: '',
                firstName: 'Admin',
                lastName: 'Tester',
                department: 'IT',
                phone: null,
                isActive: true,
                isAnonymized: false,
                anonymizedAt: null,
                failedLoginAttempts: 0,
                lockedUntil: null,
                lastLoginAt: null,
                createdAt: $now,
                updatedAt: $now,
            ),
            new User(
                id: 99,
                roleId: 2,
                role: UserRole::AGENT,
                roleName: 'Agent',
                username: 'mkollege',
                email: 'mk@example.local',
                passwordHash: '',
                firstName: 'Max',
                lastName: 'Kollege',
                department: 'IT',
                phone: null,
                isActive: true,
                isAnonymized: false,
                anonymizedAt: null,
                failedLoginAttempts: 0,
                lockedUntil: null,
                lastLoginAt: null,
                createdAt: $now,
                updatedAt: $now,
            ),
        ];
        $centers = [
            new ServiceCenter(1, 'it', 'IT', 'IT-Service', null, null, null, false, true, $now, $now),
            new ServiceCenter(2, 'hr', 'HR', 'Personal', null, null, null, true, true, $now, $now),
        ];
        $macros = [
            new TicketMacro(1, 1, 'Standard-Rückfrage', 'Fragt Details ab', true, 1, $now, $now, [
                new TicketMacroAction(1, 1, MacroActionType::SET_STATUS, ['status' => 'pending_customer'], 1),
            ]),
        ];

        $html = $this->renderShowView([
            'ticket'              => $ticket,
            'allowedNextStatuses' => [TicketStatus::PENDING_CUSTOMER, TicketStatus::RESOLVED],
            'assignableStaff'     => $staff,
            'serviceCenters'      => $centers,
            'availableMacros'     => $macros,
        ]);

        // Sticky Collision-Detection & Outdated-Wrapper
        $this->assert(str_contains($html, 'id="ticket-live-alerts" class="ticket-live-alerts-sticky"'), 'Sticky Container für Live-Warnungen vorhanden');
        $this->assert(str_contains($html, 'id="collision-banner"'), 'Collision-Banner liegt im sticky Container');
        $this->assert(str_contains($html, 'id="outdated-banner"'), 'Veraltet-Banner liegt im sticky Container');

        // 1-Zeilen-Footer + 4 Drawer-Panels
        $this->assert(str_contains($html, 'class="ticket-sticky-bar"'), '1-Zeilen-Footer-Leiste .ticket-sticky-bar vorhanden');
        $this->assert(str_contains($html, 'class="ticket-sticky-bar-primary"'), 'Primärgruppe links für Statuswechsel vorhanden');
        $this->assert(str_contains($html, 'class="ticket-sticky-bar-secondary"'), 'Sekundärgruppe rechts für Schnellaktionen vorhanden');
        $this->assert(!str_contains($html, 'class="ticket-sticky-row"'), 'Alte 2-Zeilen-Struktur .ticket-sticky-row wurde entfernt');

        $this->assert(str_contains($html, 'id="drawer-panel-status" class="ticket-drawer-panel ticket-drawer-panel-left"'), 'Status-Drawer-Panel ist linksbündig ausgerichtet');
        $this->assert(str_contains($html, 'id="drawer-panel-assign" class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-compact"'), 'Assign-Drawer-Panel ist rechtsbündig und kompakt ausgerichtet');
        $this->assert(str_contains($html, 'id="drawer-panel-transfer" class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-wide"'), 'Transfer-Drawer-Panel ist rechtsbündig ausgerichtet');
        $this->assert(str_contains($html, 'id="drawer-panel-macro" class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-compact"'), 'Macro-Drawer-Panel ist rechtsbündig und kompakt ausgerichtet');

        $this->assert(str_contains($html, 'id="btn-assign-to-me"'), '1-Klick „Mir zuweisen“-Button bleibt direkt erreichbar');
        $this->assert(str_contains($html, 'id="btn-toggle-assign-drawer"'), 'Zuweisen-Drawer-Toggle vorhanden');
        $this->assert(str_contains($html, 'id="btn-toggle-transfer-sc"'), 'Center-Wechseln-Drawer-Toggle vorhanden');
        $this->assert(str_contains($html, 'id="btn-toggle-macro-drawer"'), 'Makro-Drawer-Toggle vorhanden');
        $this->assert(str_contains($html, 'Standard-Rückfrage (1 Schritt)'), 'Makro-Option im Makro-Drawer vorhanden');
    }

    private function testCssAndJsErgonomicsContracts(): void
    {
        $css = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $this->assert(str_contains($css, '.ticket-live-alerts-sticky'), 'CSS definiert .ticket-live-alerts-sticky');
        $this->assert(str_contains($css, '.ticket-detail-sidebar'), 'CSS definiert sticky .ticket-detail-sidebar');
        $this->assert(str_contains($css, '.ticket-detail-sidebar > *') && str_contains($css, 'flex-shrink: 0;'), 'CSS verhindert Flex-Stauchung zugeklappter Karten in .ticket-detail-sidebar');
        $this->assert(str_contains($css, '.ticket-escalation-section'), 'CSS definiert .ticket-escalation-section');
        $this->assert(str_contains($css, '.ticket-sticky-bar'), 'CSS definiert 1-Zeilen-Footer .ticket-sticky-bar');
        $this->assert(str_contains($css, '.ticket-drawer-panel-right'), 'CSS definiert rechtsbündige Drawer-Panels .ticket-drawer-panel-right');
        $this->assert(str_contains($css, '.ticket-drawer-toggle.is-active'), 'CSS definiert aktiven Drawer-Toggle-Zustand');

        $actionsJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/ticket_actions.js');
        $this->assert(str_contains($actionsJs, 'drawer-panel-assign'), 'ticket_actions.js steuert Assign-Drawer');
        $this->assert(str_contains($actionsJs, 'drawer-panel-macro'), 'ticket_actions.js steuert Macro-Drawer');
        $this->assert(str_contains($actionsJs, "e.key === 'Escape'"), 'ticket_actions.js schließt aktive Drawer per Escape');

        $collisionJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/collision.js');
        $this->assert(str_contains($collisionJs, 'ticket-live-alerts'), 'collision.js aktualisiert sticky Live-Alert-Container');
        $this->assert(str_contains($collisionJs, 'has-active-alert'), 'collision.js toggelt .has-active-alert');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function renderShowView(array $overrides): string
    {
        $previousSession = $_SESSION ?? [];
        $envKeys = [
            'MODULE_STATUS_PAGE_ENABLED',
            'MODULE_PROBLEM_MANAGEMENT_ENABLED',
            'MODULE_MAJOR_INCIDENTS_ENABLED',
            'MODULE_CANNED_RESPONSES_MACROS_ENABLED',
        ];
        $previousEnv = [];
        foreach ($envKeys as $key) {
            $previousEnv[$key] = $_ENV[$key] ?? null;
            $_ENV[$key] = 'true';
        }
        $_SESSION = [
            'user_id'     => 1,
            'role_slug'   => 'admin',
            'base_role'   => 'admin',
            'csrf_token'  => 'test-csrf-token',
            'permissions' => [
                'ticket.work',
                'ticket.assign',
                'ticket.transfer_center',
                'sla.override',
                'macro.use',
                'problem.create',
                'problem.link_incident',
                'major_incident.declare',
            ],
        ];

        $defaults = [
            'pageTitle'           => 'Ticket-Detail',
            'ticket'              => $this->createTicket(),
            'catalogItem'         => null,
            'changeDetail'        => null,
            'linkedProblem'       => null,
            'majorIncident'       => null,
            'comments'            => [],
            'attachments'         => [],
            'allowedNextStatuses' => [TicketStatus::RESOLVED],
            'subtasks'            => [],
            'assignableStaff'     => [],
            'approvals'           => [],
            'decidableApprovalIds'=> [],
            'workflowSteps'       => [],
            'isWorkflowBlocked'   => false,
            'childTickets'        => [],
            'linkedAssets'        => [],
            'currentRole'         => UserRole::ADMIN,
            'impacts'             => Impact::cases(),
            'urgencies'           => Urgency::cases(),
            'serviceCenters'      => [],
            'linkedBroadcasts'    => [],
            'activeBroadcasts'    => [],
            'senderContext'       => null,
            'emailsByCommentId'   => [],
            'threadEmails'        => [],
            'initialInboundEmail' => null,
            'cannedResponses'     => [],
            'availableMacros'     => [],
            'aiAvailability'      => ['allowed' => false, 'summary' => false, 'reply' => false, 'triage' => false, 'kb_draft' => false],
        ];

        $vars = array_merge($defaults, $overrides);
        $level = ob_get_level();
        ob_start();
        try {
            extract($vars, EXTR_SKIP);
            require $this->rootDir . '/views/tickets/show.php';
            $html = (string) ob_get_clean();
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            $_SESSION = $previousSession;
            foreach ($previousEnv as $key => $val) {
                if ($val === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $val;
                }
            }
            throw $e;
        }
        $_SESSION = $previousSession;
        foreach ($previousEnv as $key => $val) {
            if ($val === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $val;
            }
        }

        return $html;
    }

    private function createTicket(
        TicketType $type = TicketType::INCIDENT,
        TicketStatus $status = TicketStatus::IN_PROGRESS,
        Priority $priority = Priority::P3_MEDIUM,
        int $version = 1,
        bool $isSlaExempt = false,
        ?int $assignedAgentId = null,
        ?string $assignedAgentName = null,
    ): Ticket {
        $now = new DateTimeImmutable('2026-12-12 08:00:00', new DateTimeZone('UTC'));

        return new Ticket(
            id: 100,
            ticketNumber: $type === TicketType::INCIDENT ? 'INC#2026-12-12-0001' : 'SRQ#2026-12-12-0001',
            type: $type,
            catalogItemId: $type === TicketType::SERVICE_REQUEST ? 1 : null,
            catalogItemName: $type === TicketType::SERVICE_REQUEST ? 'Standard-Anfrage' : null,
            requesterId: 10,
            requesterName: 'Max Melder',
            requesterDepartment: 'Vertrieb',
            assignedAgentId: $assignedAgentId,
            assignedAgentName: $assignedAgentName,
            masterTicketId: null,
            title: 'Test-Vorgang für Layout-Ergonomie',
            description: 'Beschreibung des Vorgangs.',
            category: 'Netzwerk & VPN',
            status: $status,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: $priority,
            customFields: null,
            resolutionSummary: null,
            version: $version,
            resolvedAt: null,
            closedAt: null,
            createdAt: $now,
            updatedAt: $now,
            slaProfileId: $isSlaExempt ? null : 1,
            slaProfileName: $isSlaExempt ? null : 'P3 – Normal',
            isSlaExempt: $isSlaExempt,
            serviceCenterId: 1,
            serviceCenterName: 'IT-Service',
        );
    }

    private function createSlaMetrics(
        SlaStatus $status,
        float $consumedPercent,
        bool $isPaused,
        string $profileName = 'P3 – Normal',
    ): SlaMetricsDto {
        $now = new DateTimeImmutable('2026-12-12 08:00:00', new DateTimeZone('UTC'));
        $profile = new SlaProfile(
            id: 1,
            slug: 'p3-normal',
            name: $profileName,
            priority: Priority::P3_MEDIUM,
            responseTimeMinutes: 120,
            resolutionTimeMinutes: 480,
            warningThresholdPercent: 75,
            timezone: 'Europe/Berlin',
            calendarCode: 'DE-NW',
            is24x7: false,
            businessDays: [1, 2, 3, 4, 5],
            workStartTime: '08:00:00',
            workEndTime: '17:00:00',
            isActive: true,
            createdAt: $now,
            updatedAt: $now,
        );

        return new SlaMetricsDto(
            status: $status,
            profile: $profile,
            elapsedBusinessSeconds: 7200,
            remainingBusinessSeconds: 21600,
            targetResolutionSeconds: 28800,
            consumedPercentage: $consumedPercent,
            isPaused: $isPaused,
            isBreached: $status === SlaStatus::BREACHED,
            isWarning: $status === SlaStatus::WARNING,
            firstResponseDueAt: $now->modify('+2 hours'),
            firstRespondedAt: $now->modify('+10 minutes'),
            resolutionDueAt: $now->modify('+8 hours'),
            totalPausedBusinessSeconds: $isPaused ? 1800 : 0,
        );
    }

    private function assert(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
        $this->assertions++;
    }
}

(new TicketDetailErgonomicsTest())->runAll();
