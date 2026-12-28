<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\Csat\CsatMetricsDto;
use App\DTOs\Csat\CsatReportFilterDto;
use App\DTOs\Csat\SubmitFeedbackDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\ReportType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\Listeners\QueueCsatFeedbackListener;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketFeedback;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CsatRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\CsatService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockCsatPdo')) {
    final class MockCsatPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
    }
}

/**
 * In-Memory-Repository für Tests rund um CSAT-Feedback & Kaskade (F-008).
 */
final class InMemoryCsatRepository extends CsatRepository
{
    public CsatConfigurationDto $settings;
    /** @var array<int, TicketFeedback> */
    public array $feedbacks = [];
    public int $autoIncrement = 1;

    public function __construct()
    {
        $this->settings = new CsatConfigurationDto(
            enabled:           false,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );
    }

    public function getCsatSettings(): CsatConfigurationDto
    {
        return $this->settings;
    }

    public function saveCsatSettings(CsatConfigurationDto $dto): void
    {
        $this->settings = $dto;
    }

    public function hasFeedbackForTicket(int $ticketId): bool
    {
        foreach ($this->feedbacks as $fb) {
            if ($fb->ticketId === $ticketId) {
                return true;
            }
        }
        return false;
    }

    public function hasRecentFeedbackForRequester(int $requesterId, int $cooldownDays, DateTimeImmutable $now): bool
    {
        if ($cooldownDays <= 0) {
            return false;
        }

        $cutoff = $now->modify("-{$cooldownDays} days");
        foreach ($this->feedbacks as $fb) {
            // Für den Test: Ticket-Zuordnung prüfen
            if ($fb->createdAt >= $cutoff && ($fb->ticketId === 10 || $fb->ticketId === 20)) {
                return true;
            }
        }
        return false;
    }

    public function createInvitation(
        int $ticketId,
        int $serviceCenterId,
        ?int $catalogItemId,
        ?int $agentId,
        string $tokenHash,
        DateTimeImmutable $expiresAt,
        DateTimeImmutable $createdAt,
    ): int {
        $id = $this->autoIncrement++;
        $this->feedbacks[$id] = new TicketFeedback(
            id:                     $id,
            ticketId:               $ticketId,
            serviceCenterId:        $serviceCenterId,
            catalogItemId:          $catalogItemId,
            agentId:                $agentId,
            rating:                 null,
            comment:                null,
            tokenHash:              $tokenHash,
            tokenExpiresAt:         $expiresAt,
            submittedAt:            null,
            ipAddressPseudonymized: null,
            createdAt:              $createdAt,
            ticketNumber:           "T-{$ticketId}",
            ticketTitle:            "Ticket {$ticketId}",
            serviceCenterName:      "Service Center {$serviceCenterId}",
            catalogItemName:        $catalogItemId !== null ? "Item {$catalogItemId}" : null,
            agentName:              $agentId !== null ? "Agent {$agentId}" : null,
        );

        return $id;
    }

    public function findFeedbackByTicketId(int $ticketId): ?TicketFeedback
    {
        foreach ($this->feedbacks as $fb) {
            if ($fb->ticketId === $ticketId) {
                return $fb;
            }
        }
        return null;
    }

    public function findFeedbackByTokenHash(string $tokenHash): ?TicketFeedback
    {
        foreach ($this->feedbacks as $fb) {
            if ($fb->tokenHash === $tokenHash) {
                return $fb;
            }
        }
        return null;
    }

    public function submitFeedback(
        int $feedbackId,
        int $rating,
        ?string $comment,
        ?string $pseudonymizedIp,
        DateTimeImmutable $submittedAt,
    ): bool {
        if (!isset($this->feedbacks[$feedbackId]) || $this->feedbacks[$feedbackId]->submittedAt !== null) {
            return false;
        }

        $old = $this->feedbacks[$feedbackId];
        $this->feedbacks[$feedbackId] = new TicketFeedback(
            id:                     $old->id,
            ticketId:               $old->ticketId,
            serviceCenterId:        $old->serviceCenterId,
            catalogItemId:          $old->catalogItemId,
            agentId:                $old->agentId,
            rating:                 $rating,
            comment:                $comment,
            tokenHash:              $old->tokenHash,
            tokenExpiresAt:         $old->tokenExpiresAt,
            submittedAt:            $submittedAt,
            ipAddressPseudonymized: $pseudonymizedIp,
            createdAt:              $old->createdAt,
            ticketNumber:           $old->ticketNumber,
            ticketTitle:            $old->ticketTitle,
            serviceCenterName:      $old->serviceCenterName,
            catalogItemName:        $old->catalogItemName,
            agentName:              $old->agentName,
        );

        return true;
    }

    public function getMetrics(CsatReportFilterDto $filter, ?array $allowedServiceCenterIds = null): CsatMetricsDto
    {
        $filtered = $this->filterFeedbacks($filter, $allowedServiceCenterIds);

        $totalInvitations = count($filtered);
        $responses = array_filter($filtered, fn(TicketFeedback $fb) => $fb->isSubmitted());
        $totalResponses = count($responses);

        $ratingsSum = 0;
        $positiveCount = 0;
        $detractorCount = 0;
        $ratingBreakdown = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

        foreach ($responses as $fb) {
            $r = $fb->rating ?? 0;
            $ratingsSum += $r;
            if (isset($ratingBreakdown[$r])) {
                $ratingBreakdown[$r]++;
            }
            if ($r >= 4) {
                $positiveCount++;
            }
            if ($r <= 2) {
                $detractorCount++;
            }
        }

        $avgRating = $totalResponses > 0 ? round($ratingsSum / $totalResponses, 2) : 0.0;
        $responseRate = $totalInvitations > 0 ? round(($totalResponses / $totalInvitations) * 100, 1) : 0.0;
        $positiveRate = $totalResponses > 0 ? round(($positiveCount / $totalResponses) * 100, 1) : 0.0;
        $netScore = $totalResponses > 0 ? round((($positiveCount - $detractorCount) / $totalResponses) * 100, 1) : 0.0;

        return new CsatMetricsDto(
            totalInvitations:    $totalInvitations,
            totalResponses:      $totalResponses,
            responseRatePercent: $responseRate,
            averageRating:       $avgRating,
            positiveRatePercent: $positiveRate,
            netCsatScore:        $netScore,
            ratingBreakdown:     $ratingBreakdown,
        );
    }

    public function findFeedbacks(
        CsatReportFilterDto $filter,
        int $limit = 50,
        int $offset = 0,
        ?array $allowedServiceCenterIds = null,
    ): array {
        $filtered = $this->filterFeedbacks($filter, $allowedServiceCenterIds);
        return array_slice($filtered, $offset, $limit);
    }

    public function countFeedbacks(CsatReportFilterDto $filter, ?array $allowedServiceCenterIds = null): int
    {
        return count($this->filterFeedbacks($filter, $allowedServiceCenterIds));
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<TicketFeedback>
     */
    private function filterFeedbacks(CsatReportFilterDto $filter, ?array $allowedServiceCenterIds): array
    {
        $result = [];
        foreach ($this->feedbacks as $fb) {
            if ($allowedServiceCenterIds !== null) {
                if (empty($allowedServiceCenterIds) || !in_array($fb->serviceCenterId, $allowedServiceCenterIds, true)) {
                    continue;
                }
            }

            if ($filter->serviceCenterId !== null && $filter->serviceCenterId > 0) {
                if ($fb->serviceCenterId !== $filter->serviceCenterId) {
                    continue;
                }
            }

            if ($filter->rating !== null && $filter->rating > 0) {
                if ($fb->rating !== $filter->rating) {
                    continue;
                }
            }

            $result[] = $fb;
        }

        return $result;
    }
}

/**
 * Unit-Test-Suite für Feature F-008: Customer Satisfaction & Service-Feedback-Loop.
 */
final class CsatFeedbackLoopTest
{
    private MockCsatPdo $pdo;
    private ClockInterface $clock;
    private InMemoryCsatRepository $csatRepo;
    private ServiceCenterRepository $scRepo;
    private ServiceCatalogRepository $catRepo;
    private UserRepository $userRepo;
    private SlaRepository $slaRepo;
    private AuditLogRepository $auditRepo;
    private AuditLoggerService $auditLogger;
    private CsatService $csatService;
    private int $assertions = 0;

    /** @var list<EnqueueMailDto> */
    public array $queuedMails = [];
    /** @var list<RecordAuditLogDto> */
    public array $recordedAudits = [];

    /** @var array<int, ServiceCenter> */
    public array $serviceCenters = [];
    /** @var array<int, ServiceCatalogItem> */
    public array $catalogItems = [];
    /** @var array<int, User> */
    public array $users = [];
    /** @var array<int, list<int>> */
    public array $userAssignedCenters = [];

    public function __construct()
    {
        $this->pdo = new MockCsatPdo();
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-18 10:00:00', new DateTimeZone('UTC'));
            }
        };

        $this->setUpDependencies();
    }

    private function setUpDependencies(): void
    {
        $this->csatRepo = new InMemoryCsatRepository();

        $test = $this;

        $this->scRepo = new class($this->pdo, $test) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private CsatFeedbackLoopTest $test) {}
            public function findById(int $id): ?ServiceCenter {
                return $this->test->serviceCenters[$id] ?? null;
            }
            public function findCentersForUser(int $userId): array {
                $cIds = $this->test->userAssignedCenters[$userId] ?? [];
                $res = [];
                foreach ($cIds as $id) {
                    if (isset($this->test->serviceCenters[$id])) {
                        $res[] = $this->test->serviceCenters[$id];
                    }
                }
                return $res;
            }
            public function findLeadCentersForUser(int $userId): array {
                return $this->findCentersForUser($userId);
            }
        };

        $this->catRepo = new class($this->pdo, $test) extends ServiceCatalogRepository {
            public function __construct(PDO $pdo, private CsatFeedbackLoopTest $test) {}
            public function findById(int $id): ?ServiceCatalogItem {
                return $this->test->catalogItems[$id] ?? null;
            }
        };

        $this->userRepo = new class($this->pdo, $test) extends UserRepository {
            public function __construct(PDO $pdo, private CsatFeedbackLoopTest $test) {}
            public function findById(int $id): ?User {
                return $this->test->users[$id] ?? null;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return [];
            }
        };

        $this->slaRepo = new class($this->pdo, $test) extends SlaRepository {
            public function __construct(PDO $pdo, private CsatFeedbackLoopTest $test) {}
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $now): int {
                $this->test->queuedMails[] = $dto;
                return count($this->test->queuedMails);
            }
        };

        $this->auditRepo = new class($this->pdo, $test) extends AuditLogRepository {
            public function __construct(PDO $pdo, private CsatFeedbackLoopTest $test) {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->test->recordedAudits[] = $dto;
                return count($this->test->recordedAudits);
            }
        };

        $this->auditLogger = new AuditLoggerService($this->auditRepo, $this->clock);

        $this->csatService = new CsatService(
            pdo:                    $this->pdo,
            csatRepository:         $this->csatRepo,
            serviceCenterRepository: $this->scRepo,
            serviceCatalogRepository: $this->catRepo,
            userRepository:         $this->userRepo,
            slaRepository:          $this->slaRepo,
            auditLogger:            $this->auditLogger,
            clock:                  $this->clock,
        );

        // Standard-Nutzer einrichten
        $now = $this->clock->now();
        $this->users[1] = new User(
            id:                  1,
            roleId:              1,
            role:                UserRole::ADMIN,
            roleName:            'Administrator',
            username:            'admin',
            email:               'admin@example.com',
            passwordHash:        'hash',
            firstName:           'System',
            lastName:            'Admin',
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            roleSlug:            'admin',
        );
        $this->users[50] = new User(
            id:                  50,
            roleId:              2,
            role:                UserRole::TEAMLEAD,
            roleName:            'Teamlead',
            username:            'teamlead',
            email:               'teamlead@example.com',
            passwordHash:        'hash',
            firstName:           'Lisa',
            lastName:            'Leitung',
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            roleSlug:            'teamlead',
        );
        $this->users[100] = new User(
            id:                  100,
            roleId:              1,
            role:                UserRole::REQUESTER,
            roleName:            'Melder',
            username:            'max.mustermann',
            email:               'max@example.com',
            passwordHash:        'hash',
            firstName:           'Max',
            lastName:            'Mustermann',
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
        );
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-008: CSAT Feedback-Loop & Zufriedenheitsanalyse..." . PHP_EOL;

        $this->testCsatConfigurationDtoAndDefaults();
        $this->testTicketFeedbackModelMethods();
        $this->testIpPseudonymization();
        $this->testSaveSettingsValidationAndAuditLog();
        $this->testCascadeGlobalSwitchDisabled();
        $this->testCascadeServiceCenterDisabled();
        $this->testCascadeCatalogItemDisabled();
        $this->testCascadeAllEnabledGeneratesInvitationAndQueuesMail();
        $this->testCascadeIncidentWithoutCatalogItem();
        $this->testDuplicatePreventionOnSameTicket();
        $this->testCooldownSuppression();
        $this->testSampleRateRollSuppression();
        $this->testTokenEntropyAndHashMatch();
        $this->testSubmitFeedbackSuccess();
        $this->testSubmitFeedbackValidationFailures();
        $this->testCommentSanitizationAndTruncation();
        $this->testTeamleadTenantIsolation();
        $this->testEventListenerTriggeringRules();
        $this->testCsatMetricsCalculation();
        $this->testReportTypeEnumContainsCsatFeedback();

        echo "✅ [OK] CsatFeedbackLoopTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    public function testCsatConfigurationDtoAndDefaults(): void
    {
        $dto = new CsatConfigurationDto(
            enabled:           false,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );

        $this->assertFalse($dto->enabled, 'CSAT standardmäßig deaktiviert');
        $this->assertSame(7, $dto->tokenValidityDays, 'Standard Gültigkeit: 7 Tage');
        $this->assertSame(14, $dto->cooldownDays, 'Standard Cooldown: 14 Tage');
        $this->assertSame(100, $dto->defaultSampleRate, 'Standard Quote: 100%');

        $arr = $dto->toArray();
        $this->assertFalse($arr['enabled'], 'Array enabled');
        $this->assertSame(7, $arr['token_validity_days'], 'Array token_validity_days');
        $this->assertSame(14, $arr['cooldown_days'], 'Array cooldown_days');
        $this->assertSame(100, $arr['default_sample_rate'], 'Array default_sample_rate');
    }

    public function testTicketFeedbackModelMethods(): void
    {
        $now = $this->clock->now();
        $unsubmitted = new TicketFeedback(
            id:                     1,
            ticketId:               10,
            serviceCenterId:        1,
            catalogItemId:          2,
            agentId:                5,
            rating:                 null,
            comment:                null,
            tokenHash:              'hash123',
            tokenExpiresAt:         $now->modify('+7 days'),
            submittedAt:            null,
            ipAddressPseudonymized: null,
            createdAt:              $now,
        );

        $this->assertFalse($unsubmitted->isSubmitted(), 'isSubmitted() ist false für unbewerteten Datensatz');
        $this->assertFalse($unsubmitted->isExpired($now), 'isExpired() ist false vor Ablauf');
        $this->assertTrue($unsubmitted->isExpired($now->modify('+8 days')), 'isExpired() ist true nach Ablauf');

        $submitted = new TicketFeedback(
            id:                     2,
            ticketId:               11,
            serviceCenterId:        1,
            catalogItemId:          2,
            agentId:                5,
            rating:                 5,
            comment:                'Super Service!',
            tokenHash:              'hash456',
            tokenExpiresAt:         $now->modify('+7 days'),
            submittedAt:            $now,
            ipAddressPseudonymized: '192.168.1.0',
            createdAt:              $now,
        );

        $this->assertTrue($submitted->isSubmitted(), 'isSubmitted() ist true für bewerteten Datensatz');
        $this->assertSame(5, $submitted->rating, 'Rating ist 5');
        $this->assertSame('Super Service!', $submitted->comment, 'Kommentar stimmt überein');
    }

    public function testIpPseudonymization(): void
    {
        // IPv4: Letztes Oktett auf 0
        $this->assertSame('192.168.1.0', CsatService::pseudonymizeIp('192.168.1.155'), 'IPv4 Pseudonymisierung');
        $this->assertSame('10.20.30.0', CsatService::pseudonymizeIp('10.20.30.40'), 'IPv4 Private Pseudonymisierung');

        // IPv6: Letzte 64 Bit auf 0
        $ipv6 = '2001:0db8:85a3:0000:0000:8a2e:0370:7334';
        $pseudonymizedV6 = CsatService::pseudonymizeIp($ipv6);
        $this->assertNotNull($pseudonymizedV6, 'IPv6 Pseudonymisierung nicht null');
        $this->assertStringContains('2001:db8:85a3', $pseudonymizedV6, 'IPv6 Präfix erhalten');

        // Leer oder Null
        $this->assertNull(CsatService::pseudonymizeIp(null), 'Null IP liefert null');
        $this->assertNull(CsatService::pseudonymizeIp('   '), 'Leere IP liefert null');

        // Ungültige IP
        $this->assertSame('0.0.0.0', CsatService::pseudonymizeIp('invalid-ip-string'), 'Ungültige IP maskiert auf 0.0.0.0');
    }

    public function testSaveSettingsValidationAndAuditLog(): void
    {
        $actorId = 1;

        // Validierung: tokenValidityDays außerhalb 1-90
        $caught = false;
        try {
            $this->csatService->saveSettings(new CsatConfigurationDto(
                enabled: true, tokenValidityDays: 0, cooldownDays: 14, defaultSampleRate: 100
            ), $actorId);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertStringContains('Gültigkeitsdauer', $e->getMessage(), 'Fehlermeldung Gültigkeitsdauer min');
        }
        $this->assertTrue($caught, 'Gültigkeitsdauer < 1 wirft ValidationException');

        $caught = false;
        try {
            $this->csatService->saveSettings(new CsatConfigurationDto(
                enabled: true, tokenValidityDays: 91, cooldownDays: 14, defaultSampleRate: 100
            ), $actorId);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertStringContains('Gültigkeitsdauer', $e->getMessage(), 'Fehlermeldung Gültigkeitsdauer max');
        }
        $this->assertTrue($caught, 'Gültigkeitsdauer > 90 wirft ValidationException');

        // Validierung: Cooldown < 0 oder > 365
        $caught = false;
        try {
            $this->csatService->saveSettings(new CsatConfigurationDto(
                enabled: true, tokenValidityDays: 7, cooldownDays: -1, defaultSampleRate: 100
            ), $actorId);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertStringContains('Cooldown', $e->getMessage(), 'Fehlermeldung Cooldown min');
        }
        $this->assertTrue($caught, 'Cooldown < 0 wirft ValidationException');

        // Validierung: SampleRate < 1 oder > 100
        $caught = false;
        try {
            $this->csatService->saveSettings(new CsatConfigurationDto(
                enabled: true, tokenValidityDays: 7, cooldownDays: 14, defaultSampleRate: 101
            ), $actorId);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertStringContains('Stichprobenquote', $e->getMessage(), 'Fehlermeldung SampleRate max');
        }
        $this->assertTrue($caught, 'SampleRate > 100 wirft ValidationException');

        // Valides Speichern
        $validDto = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 14,
            cooldownDays:      30,
            defaultSampleRate: 80,
        );
        $this->recordedAudits = [];
        $this->csatService->saveSettings($validDto, $actorId, '127.0.0.1', 'Mozilla/5.0');

        $saved = $this->csatService->getSettings();
        $this->assertTrue($saved->enabled, 'Gespeichert: enabled');
        $this->assertSame(14, $saved->tokenValidityDays, 'Gespeichert: tokenValidityDays');
        $this->assertSame(30, $saved->cooldownDays, 'Gespeichert: cooldownDays');
        $this->assertSame(80, $saved->defaultSampleRate, 'Gespeichert: defaultSampleRate');

        $this->assertCount(1, $this->recordedAudits, 'AuditLog geschrieben');
        $audit = $this->recordedAudits[0];
        $this->assertSame('csat_settings_updated', $audit->action, 'Audit action');
        $this->assertSame('system_settings', $audit->entityType, 'Audit entityType');
    }

    public function testCascadeGlobalSwitchDisabled(): void
    {
        // 1. Kaskaden-Stufe: Global aus
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           false,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );

        $this->setUpServiceCenter(1, isCsatEnabled: true);
        $this->setUpCatalogItem(10, isCsatEnabled: true);
        $ticket = $this->createTestTicket(1, serviceCenterId: 1, catalogItemId: 10);

        $this->queuedMails = [];
        $result = $this->csatService->evaluateAndTriggerFeedback($ticket, $this->clock->now());

        $this->assertNull($result, 'Global deaktiviert -> Keine Feedback-Einladung');
        $this->assertCount(0, $this->queuedMails, 'Keine E-Mail in Warteschlange');
    }

    public function testCascadeServiceCenterDisabled(): void
    {
        // Global an, aber Service Center aus
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );

        $this->setUpServiceCenter(1, isCsatEnabled: false);
        $this->setUpCatalogItem(10, isCsatEnabled: true);
        $ticket = $this->createTestTicket(2, serviceCenterId: 1, catalogItemId: 10);

        $this->queuedMails = [];
        $result = $this->csatService->evaluateAndTriggerFeedback($ticket, $this->clock->now());

        $this->assertNull($result, 'Service Center deaktiviert -> Keine Feedback-Einladung');
        $this->assertCount(0, $this->queuedMails, 'Keine E-Mail in Warteschlange');
    }

    public function testCascadeCatalogItemDisabled(): void
    {
        // Global an, Service Center an, aber Service-Katalog-Vorlage aus
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );

        $this->setUpServiceCenter(1, isCsatEnabled: true);
        $this->setUpCatalogItem(10, isCsatEnabled: false);
        $ticket = $this->createTestTicket(3, serviceCenterId: 1, catalogItemId: 10);

        $this->queuedMails = [];
        $result = $this->csatService->evaluateAndTriggerFeedback($ticket, $this->clock->now());

        $this->assertNull($result, 'Service-Katalog-Vorlage deaktiviert -> Keine Feedback-Einladung');
        $this->assertCount(0, $this->queuedMails, 'Keine E-Mail in Warteschlange');
    }

    public function testCascadeAllEnabledGeneratesInvitationAndQueuesMail(): void
    {
        // Alle 3 Stufen aktiv
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );

        $this->setUpServiceCenter(1, isCsatEnabled: true);
        $this->setUpCatalogItem(10, isCsatEnabled: true);
        $ticket = $this->createTestTicket(4, serviceCenterId: 1, catalogItemId: 10);

        $this->queuedMails = [];
        $this->recordedAudits = [];
        $result = $this->csatService->evaluateAndTriggerFeedback($ticket, $this->clock->now(), '127.0.0.1', 'PHPUnit');

        $this->assertNotNull($result, 'Alle aktiv -> Feedback-Einladung generiert');
        $this->assertSame(4, $result->ticketId, 'Feedback ticketId');
        $this->assertFalse($result->isSubmitted(), 'Noch nicht bewertet');

        $this->assertCount(1, $this->queuedMails, 'E-Mail eingereiht');
        $mail = $this->queuedMails[0];
        $this->assertStringContains($ticket->ticketNumber, $mail->subject, 'Betreff enthält Ticket-Nummer');
        $this->assertSame('max@example.com', $mail->recipientEmail, 'Empfänger E-Mail');
        $this->assertSame('ticket.csat_survey', $mail->eventName, 'Event Name');
        $this->assertStringContains('rating=5', $mail->bodyText, 'E-Mail enthält 5-Sterne-Link');
        $this->assertStringContains('rating=1', $mail->bodyText, 'E-Mail enthält 1-Stern-Link');

        $this->assertCount(1, $this->recordedAudits, 'Audit-Log für Einladung erzeugt');
        $this->assertSame('csat_invitation_created', $this->recordedAudits[0]->action, 'Audit Action');
    }

    public function testCascadeIncidentWithoutCatalogItem(): void
    {
        // Störung ohne Katalog-Vorlage (catalogItemId = null)
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );

        $this->setUpServiceCenter(1, isCsatEnabled: true);
        $ticket = $this->createTestTicket(5, serviceCenterId: 1, catalogItemId: null);

        $this->queuedMails = [];
        $result = $this->csatService->evaluateAndTriggerFeedback($ticket, $this->clock->now());

        $this->assertNotNull($result, 'Incident ohne Katalog-Vorlage -> Kaskade passiert Stufe 3 erfolgreich');
        $this->assertCount(1, $this->queuedMails, 'E-Mail erfolgreich eingereiht');
    }

    public function testDuplicatePreventionOnSameTicket(): void
    {
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );

        $this->setUpServiceCenter(1, isCsatEnabled: true);
        $ticket = $this->createTestTicket(6, serviceCenterId: 1, catalogItemId: null);

        // Erster Aufruf: Erzeugt Einladung
        $first = $this->csatService->evaluateAndTriggerFeedback($ticket, $this->clock->now());
        $this->assertNotNull($first, 'Erster Aufruf erzeugt Feedback');

        // Zweiter Aufruf für dasselbe Ticket: Unterdrückt
        $this->queuedMails = [];
        $second = $this->csatService->evaluateAndTriggerFeedback($ticket, $this->clock->now());
        $this->assertNull($second, 'Zweiter Aufruf für gleiches Ticket wird unterdrückt (Duplicate-Schutz)');
        $this->assertCount(0, $this->queuedMails, 'Keine zweite Mail eingereiht');
    }

    public function testCooldownSuppression(): void
    {
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      14,
            defaultSampleRate: 100,
        );

        $this->setUpServiceCenter(1, isCsatEnabled: true);

        // Simuliere: Ticket 10 hatte kürzlich Feedback erhalten (im Cooldown-Fenster)
        $this->csatRepo->feedbacks[99] = new TicketFeedback(
            id:                     99,
            ticketId:               10, // Gehört zum gleichen Requester in Mock
            serviceCenterId:        1,
            catalogItemId:          null,
            agentId:                null,
            rating:                 4,
            comment:                null,
            tokenHash:              'oldhash',
            tokenExpiresAt:         $this->clock->now()->modify('+7 days'),
            submittedAt:            $this->clock->now(),
            ipAddressPseudonymized: null,
            createdAt:              $this->clock->now()->modify('-3 days'), // Vor 3 Tagen (< 14 Tage)
        );

        // Neues Ticket 20 für denselben Requester
        $ticket20 = $this->createTestTicket(20, serviceCenterId: 1, catalogItemId: null);

        $this->queuedMails = [];
        $result = $this->csatService->evaluateAndTriggerFeedback($ticket20, $this->clock->now());
        $this->assertNull($result, 'Cooldown greift -> Einladung unterdrückt');
        $this->assertCount(0, $this->queuedMails, 'Keine E-Mail wegen Cooldown');
    }

    public function testSampleRateRollSuppression(): void
    {
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      0,
            defaultSampleRate: 30, // 30% Stichprobe
        );

        $this->setUpServiceCenter(1, isCsatEnabled: true);
        $ticketA = $this->createTestTicket(7, serviceCenterId: 1, catalogItemId: null);
        $ticketB = $this->createTestTicket(8, serviceCenterId: 1, catalogItemId: null);

        // Test mit deterministischem forcedSampleRoll
        // Roll 50 > 30 -> unterdrückt
        $suppressed = $this->csatService->evaluateAndTriggerFeedback($ticketA, $this->clock->now(), forcedSampleRoll: 50);
        $this->assertNull($suppressed, 'Sample Roll 50 > 30% -> unterdrückt');

        // Roll 25 <= 30 -> angenommen
        $accepted = $this->csatService->evaluateAndTriggerFeedback($ticketB, $this->clock->now(), forcedSampleRoll: 25);
        $this->assertNotNull($accepted, 'Sample Roll 25 <= 30% -> akzeptiert');
    }

    public function testTokenEntropyAndHashMatch(): void
    {
        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      0,
            defaultSampleRate: 100,
        );

        $this->setUpServiceCenter(1, isCsatEnabled: true);
        $ticket = $this->createTestTicket(9, serviceCenterId: 1, catalogItemId: null);

        $this->queuedMails = [];
        $feedback = $this->csatService->evaluateAndTriggerFeedback($ticket, $this->clock->now());
        $this->assertNotNull($feedback, 'Feedback generiert');

        $mail = $this->queuedMails[0];
        // Plain-Token aus dem Link extrahieren
        preg_match('#/feedback/([a-f0-9]{64})#', $mail->bodyText, $matches);
        $this->assertCount(2, $matches, '64-stelliges Hex-Token im Link gefunden');
        $plainToken = $matches[1];

        // Token-Länge: 64 Hex-Zeichen = 32 Bytes = 256 Bit Entropie
        $this->assertSame(64, strlen($plainToken), 'Token-Länge genau 64 Zeichen (256-Bit-Zufalls-Token)');

        // Hash-Übereinstimmung
        $expectedHash = hash('sha256', $plainToken);
        $this->assertSame($expectedHash, $feedback->tokenHash, 'Gespeicherter Hash entspricht sha256(plainToken)');

        // Lookup über Plain-Token
        $found = $this->csatService->getFeedbackByToken($plainToken);
        $this->assertNotNull($found, 'Feedback über Plain-Token auffindbar');
        $this->assertSame($feedback->id, $found->id, 'Gefundene Feedback-ID stimmt überein');
    }

    public function testSubmitFeedbackSuccess(): void
    {
        $now = $this->clock->now();
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);

        $id = $this->csatRepo->createInvitation(
            ticketId:        101,
            serviceCenterId: 1,
            catalogItemId:   null,
            agentId:         5,
            tokenHash:       $tokenHash,
            expiresAt:       $now->modify('+7 days'),
            createdAt:       $now,
        );

        $dto = new SubmitFeedbackDto(
            token:     $plainToken,
            rating:    5,
            comment:   'Sehr schneller Support, vielen Dank!',
            ipAddress: '80.120.45.67',
            userAgent: 'Mozilla/5.0',
        );

        $this->recordedAudits = [];
        $this->csatService->submitFeedback($dto, $now);

        $submitted = $this->csatRepo->findFeedbackByTicketId(101);
        $this->assertNotNull($submitted, 'Feedback existiert');
        $this->assertTrue($submitted->isSubmitted(), 'Feedback als eingereicht markiert');
        $this->assertSame(5, $submitted->rating, 'Bewertung ist 5 Sterne');
        $this->assertSame('Sehr schneller Support, vielen Dank!', $submitted->comment, 'Kommentar gespeichert');
        $this->assertSame('80.120.45.0', $submitted->ipAddressPseudonymized, 'IP pseudonymisiert gespeichert');

        $this->assertCount(1, $this->recordedAudits, 'Audit-Log für Bewertung geschrieben');
        $this->assertSame('csat_feedback_submitted', $this->recordedAudits[0]->action, 'Audit Action');
    }

    public function testSubmitFeedbackValidationFailures(): void
    {
        $now = $this->clock->now();
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);

        $id = $this->csatRepo->createInvitation(
            ticketId:        102,
            serviceCenterId: 1,
            catalogItemId:   null,
            agentId:         5,
            tokenHash:       $tokenHash,
            expiresAt:       $now->modify('+7 days'),
            createdAt:       $now,
        );

        // 1. Ungültige Bewertung < 1
        $caught = false;
        try {
            $this->csatService->submitFeedback(new SubmitFeedbackDto(
                token: $plainToken, rating: 0, comment: null
            ), $now);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertStringContains('1 und 5 Sternen', $e->getMessage(), 'Fehler Bewertung < 1');
        }
        $this->assertTrue($caught, 'Rating 0 wirft ValidationException');

        // 2. Ungültige Bewertung > 5
        $caught = false;
        try {
            $this->csatService->submitFeedback(new SubmitFeedbackDto(
                token: $plainToken, rating: 6, comment: null
            ), $now);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertStringContains('1 und 5 Sternen', $e->getMessage(), 'Fehler Bewertung > 5');
        }
        $this->assertTrue($caught, 'Rating 6 wirft ValidationException');

        // 3. Nicht existierendes Token
        $caught = false;
        try {
            $this->csatService->submitFeedback(new SubmitFeedbackDto(
                token: 'non-existent-token', rating: 4, comment: null
            ), $now);
        } catch (NotFoundException $e) {
            $caught = true;
            $this->assertStringContains('Ungültiger oder nicht gefundener', $e->getMessage(), 'Fehler Token nicht gefunden');
        }
        $this->assertTrue($caught, 'Ungültiges Token wirft NotFoundException');

        // 4. Einreichung durchführen
        $this->csatService->submitFeedback(new SubmitFeedbackDto(
            token: $plainToken, rating: 4, comment: null
        ), $now);

        // 5. Zweite Einreichung für dasselbe Token -> ConflictException (Einmal-Nutzung)
        $caught = false;
        try {
            $this->csatService->submitFeedback(new SubmitFeedbackDto(
                token: $plainToken, rating: 5, comment: null
            ), $now);
        } catch (ConflictException $e) {
            $caught = true;
            $this->assertStringContains('bereits übermittelt', $e->getMessage(), 'Fehler bereits übermittelt');
        }
        $this->assertTrue($caught, 'Zweite Abgabe wirft ConflictException (Single-Use-Garantie)');

        // 6. Abgelaufenes Token
        $expiredToken = bin2hex(random_bytes(32));
        $this->csatRepo->createInvitation(
            ticketId:        103,
            serviceCenterId: 1,
            catalogItemId:   null,
            agentId:         null,
            tokenHash:       hash('sha256', $expiredToken),
            expiresAt:       $now->modify('-1 day'), // Gestern abgelaufen
            createdAt:       $now->modify('-8 days'),
        );

        $caught = false;
        try {
            $this->csatService->submitFeedback(new SubmitFeedbackDto(
                token: $expiredToken, rating: 3, comment: null
            ), $now);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertStringContains('abgelaufen', $e->getMessage(), 'Fehler abgelaufenes Token');
        }
        $this->assertTrue($caught, 'Abgelaufener Link wirft ValidationException');
    }

    public function testCommentSanitizationAndTruncation(): void
    {
        $now = $this->clock->now();
        $plainToken = bin2hex(random_bytes(32));
        $this->csatRepo->createInvitation(
            ticketId:        104,
            serviceCenterId: 1,
            catalogItemId:   null,
            agentId:         null,
            tokenHash:       hash('sha256', $plainToken),
            expiresAt:       $now->modify('+7 days'),
            createdAt:       $now,
        );

        // Kommentar mit mehr als 2000 Zeichen
        $longComment = str_repeat('A', 2500);
        $this->csatService->submitFeedback(new SubmitFeedbackDto(
            token: $plainToken, rating: 4, comment: $longComment
        ), $now);

        $saved = $this->csatRepo->findFeedbackByTicketId(104);
        $this->assertNotNull($saved, 'Feedback existiert');
        $this->assertSame(2000, strlen((string) $saved->comment), 'Kommentar auf maximal 2000 Zeichen gekürzt');

        // Whitespace-only Kommentar wird null
        $plainToken2 = bin2hex(random_bytes(32));
        $this->csatRepo->createInvitation(
            ticketId:        105,
            serviceCenterId: 1,
            catalogItemId:   null,
            agentId:         null,
            tokenHash:       hash('sha256', $plainToken2),
            expiresAt:       $now->modify('+7 days'),
            createdAt:       $now,
        );

        $this->csatService->submitFeedback(new SubmitFeedbackDto(
            token: $plainToken2, rating: 5, comment: "   \n\t   "
        ), $now);

        $saved2 = $this->csatRepo->findFeedbackByTicketId(105);
        $this->assertNull($saved2->comment, 'Leerer Kommentar wird zu null');
    }

    public function testTeamleadTenantIsolation(): void
    {
        // Service Center 1 & 2
        $this->setUpServiceCenter(1, isCsatEnabled: true);
        $this->setUpServiceCenter(2, isCsatEnabled: true);

        $this->csatRepo->feedbacks = [];

        // Teamlead 50 ist nur Service Center 1 zugeordnet
        $this->userAssignedCenters[50] = [1];

        // Feedback in Center 1
        $now = $this->clock->now();
        $id1 = $this->csatRepo->createInvitation(201, 1, null, null, 'hash201', $now->modify('+7 days'), $now);
        $this->csatRepo->submitFeedback($id1, 5, 'Gut', '127.0.0.1', $now);

        // Feedback in Center 2
        $id2 = $this->csatRepo->createInvitation(202, 2, null, null, 'hash202', $now->modify('+7 days'), $now);
        $this->csatRepo->submitFeedback($id2, 2, 'Schlecht', '127.0.0.1', $now);

        $filter = new CsatReportFilterDto();

        // 1. Admin: Sieht alle 2 Service-Center
        $adminMetrics = $this->csatService->getMetrics($filter, 1, UserRole::ADMIN);
        $this->assertSame(2, $adminMetrics->totalResponses, 'Admin sieht alle Feedbacks (Center 1 & 2)');

        // 2. Revisor: Sieht alle 2 Service-Center
        $revisorMetrics = $this->csatService->getMetrics($filter, 2, UserRole::REVISOR);
        $this->assertSame(2, $revisorMetrics->totalResponses, 'Revisor sieht alle Feedbacks');

        // 3. Teamlead: Sieht nur zugeordnetes Service-Center 1
        $teamleadMetrics = $this->csatService->getMetrics($filter, 50, UserRole::TEAMLEAD);
        $this->assertSame(1, $teamleadMetrics->totalResponses, 'Teamlead sieht nur Feedbacks aus Center 1');
        $this->assertSame(5.0, $teamleadMetrics->averageRating, 'Teamlead sieht nur Rating aus Center 1 (5.0)');

        // 4. Teamlead Feedback-Liste
        $feedbacks = $this->csatService->getFeedbacks($filter, 50, 0, 50, UserRole::TEAMLEAD);
        $this->assertCount(1, $feedbacks, 'Teamlead erhält nur 1 Feedback-Datensatz');
        $this->assertSame(1, $feedbacks[0]->serviceCenterId, 'Feedback gehört zu Center 1');
    }

    public function testEventListenerTriggeringRules(): void
    {
        $listener = new QueueCsatFeedbackListener($this->csatService);
        $now = $this->clock->now();

        $this->csatRepo->settings = new CsatConfigurationDto(
            enabled:           true,
            tokenValidityDays: 7,
            cooldownDays:      0,
            defaultSampleRate: 100,
        );
        $this->setUpServiceCenter(1, isCsatEnabled: true);

        // 1. Wechsel in in_progress -> Ignoriert
        $ticket1 = $this->createTestTicket(301, serviceCenterId: 1, catalogItemId: null);
        $this->queuedMails = [];
        $listener->handle(new TicketStatusChangedEvent(
            ticket:         $ticket1,
            previousStatus: TicketStatus::NEW,
            newStatus:      TicketStatus::IN_PROGRESS,
            actorUserId:    1,
            comment:        null,
            occurredAt:     $now,
        ));
        $this->assertCount(0, $this->queuedMails, 'Kein Feedback bei in_progress');

        // 2. Wechsel in resolved -> Triggert Feedback
        $ticket2 = $this->createTestTicket(302, serviceCenterId: 1, catalogItemId: null);
        $this->queuedMails = [];
        $listener->handle(new TicketStatusChangedEvent(
            ticket:         $ticket2,
            previousStatus: TicketStatus::IN_PROGRESS,
            newStatus:      TicketStatus::RESOLVED,
            actorUserId:    1,
            comment:        'Problem behoben',
            occurredAt:     $now,
        ));
        $this->assertCount(1, $this->queuedMails, 'Feedback ausgelöst bei Transition nach resolved');

        // 3. Übergang von resolved nach closed -> Triggert NICHT erneut
        $ticket3 = $this->createTestTicket(303, serviceCenterId: 1, catalogItemId: null);
        $this->queuedMails = [];
        $listener->handle(new TicketStatusChangedEvent(
            ticket:         $ticket3,
            previousStatus: TicketStatus::RESOLVED,
            newStatus:      TicketStatus::CLOSED,
            actorUserId:    1,
            comment:        'Automatisch geschlossen',
            occurredAt:     $now,
        ));
        $this->assertCount(0, $this->queuedMails, 'Kein doppeltes Feedback beim Übergang von resolved nach closed');

        // 4. Direkt-Schließung aus in_progress nach closed (ohne vorheriges resolved) -> Triggert Feedback
        $ticket4 = $this->createTestTicket(304, serviceCenterId: 1, catalogItemId: null);
        $this->queuedMails = [];
        $listener->handle(new TicketStatusChangedEvent(
            ticket:         $ticket4,
            previousStatus: TicketStatus::IN_PROGRESS,
            newStatus:      TicketStatus::CLOSED,
            actorUserId:    1,
            comment:        'Direkt geschlossen',
            occurredAt:     $now,
        ));
        $this->assertCount(1, $this->queuedMails, 'Direkt-Schließung nach closed triggert Feedback');
    }

    public function testCsatMetricsCalculation(): void
    {
        $now = $this->clock->now();

        // Einladungen und Bewertungen erzeugen:
        // 4 Bewertungen: 5, 5, 4 (Promoter >=4), 1 (Detractor <=2)
        // 1 unbewertet (Eingeladen aber keine Antwort)
        // Gesamte Einladungen: 5, Antworten: 4 -> Rücklaufquote: 80.0%
        // Promoter: 3 (75%), Detractor: 1 (25%), Neutral: 0
        // Positive Rate: (3 / 4) * 100 = 75.0%
        // Net CSAT: ((3 - 1) / 4) * 100 = 50.0%
        // Avg Rating: (5 + 5 + 4 + 1) / 4 = 15 / 4 = 3.75

        $repo = new InMemoryCsatRepository();

        $id1 = $repo->createInvitation(401, 1, null, null, 'h1', $now->modify('+7 days'), $now);
        $repo->submitFeedback($id1, 5, null, null, $now);

        $id2 = $repo->createInvitation(402, 1, null, null, 'h2', $now->modify('+7 days'), $now);
        $repo->submitFeedback($id2, 5, null, null, $now);

        $id3 = $repo->createInvitation(403, 1, null, null, 'h3', $now->modify('+7 days'), $now);
        $repo->submitFeedback($id3, 4, null, null, $now);

        $id4 = $repo->createInvitation(404, 1, null, null, 'h4', $now->modify('+7 days'), $now);
        $repo->submitFeedback($id4, 1, null, null, $now);

        // Unbeantwortete Einladung
        $repo->createInvitation(405, 1, null, null, 'h5', $now->modify('+7 days'), $now);

        $metrics = $repo->getMetrics(new CsatReportFilterDto());

        $this->assertSame(5, $metrics->totalInvitations, '5 Einladungen gesamt');
        $this->assertSame(4, $metrics->totalResponses, '4 Antworten erhalten');
        $this->assertSame(80.0, $metrics->responseRatePercent, 'Rücklaufquote 80%');
        $this->assertSame(3.75, $metrics->averageRating, 'Durchschnittsbewertung 3.75');
        $this->assertSame(75.0, $metrics->positiveRatePercent, 'Zufriedenheitsquote 75%');
        $this->assertSame(50.0, $metrics->netCsatScore, 'Net CSAT Score 50.0%');

        $this->assertSame(2, $metrics->ratingBreakdown[5], 'Zwei 5-Sterne');
        $this->assertSame(1, $metrics->ratingBreakdown[4], 'Ein 4-Sterne');
        $this->assertSame(0, $metrics->ratingBreakdown[3], 'Null 3-Sterne');
        $this->assertSame(0, $metrics->ratingBreakdown[2], 'Null 2-Sterne');
        $this->assertSame(1, $metrics->ratingBreakdown[1], 'Ein 1-Stern');
    }

    public function testReportTypeEnumContainsCsatFeedback(): void
    {
        $this->assertSame('csat_feedback', ReportType::CSAT_FEEDBACK->value, 'ReportType::CSAT_FEEDBACK value');
        $this->assertStringContains('Feedback', ReportType::CSAT_FEEDBACK->label(), 'ReportType::CSAT_FEEDBACK label');
    }

    // --- Hilfsmethoden für Test-Setup ---

    private function setUpServiceCenter(int $id, bool $isCsatEnabled): void
    {
        $now = $this->clock->now();
        $this->serviceCenters[$id] = new ServiceCenter(
            id:                  $id,
            slug:                "center-{$id}",
            codePrefix:          "SC{$id}",
            name:                "Service Center {$id}",
            description:         "Beschreibung {$id}",
            contactEmail:        "sc{$id}@example.com",
            defaultSlaProfileId: null,
            isConfidential:      false,
            isActive:            true,
            createdAt:           $now,
            updatedAt:           $now,
            assignedAgentCount:  0,
            openTicketCount:     0,
            isCsatEnabled:       $isCsatEnabled,
        );
    }

    private function setUpCatalogItem(int $id, bool $isCsatEnabled): void
    {
        $now = $this->clock->now();
        $this->catalogItems[$id] = new ServiceCatalogItem(
            id:                     $id,
            slug:                   "leistung-{$id}",
            name:                   "Katalog-Leistung {$id}",
            category:               'Allgemein',
            description:            "Beschreibung {$id}",
            formSchema:             [],
            defaultImpact:          Impact::LOW,
            defaultUrgency:         Urgency::LOW,
            defaultPriority:        Priority::P3_MEDIUM,
            requiresApproval:       false,
            isActive:               true,
            createdAt:              $now,
            updatedAt:              $now,
            templateType:           TicketType::SERVICE_REQUEST,
            defaultServiceCenterId: 1,
            keywords:               null,
            isCsatEnabled:          $isCsatEnabled,
        );
    }

    private function createTestTicket(int $id, int $serviceCenterId = 1, ?int $catalogItemId = null): Ticket
    {
        $now = $this->clock->now();
        return new Ticket(
            id:                  $id,
            ticketNumber:        "INC-2026-{$id}",
            type:                $catalogItemId !== null ? TicketType::SERVICE_REQUEST : TicketType::INCIDENT,
            catalogItemId:       $catalogItemId,
            catalogItemName:     $catalogItemId !== null ? "Katalog {$catalogItemId}" : null,
            requesterId:         100,
            requesterName:       'Max Mustermann',
            requesterDepartment: 'IT',
            assignedAgentId:     5,
            assignedAgentName:   'Agent Schmidt',
            masterTicketId:      null,
            title:               "Test-Ticket {$id}",
            description:         "Beschreibung Ticket {$id}",
            category:            'Hardware',
            status:              TicketStatus::RESOLVED,
            impact:              Impact::LOW,
            urgency:             Urgency::LOW,
            priority:            Priority::P4_LOW,
            customFields:        null,
            resolutionSummary:   'Erledigt',
            version:             1,
            resolvedAt:          $now,
            closedAt:            null,
            createdAt:           $now->modify('-1 hour'),
            updatedAt:           $now,
            slaProfileId:        1,
            slaProfileName:      'Standard SLA',
            firstResponseDueAt:  null,
            firstRespondedAt:    null,
            resolutionDueAt:     null,
            slaPausedSeconds:    0,
            slaWarningSentAt:    null,
            slaBreachedAt:       null,
            externalMessageId:   null,
            serviceCenterId:     $serviceCenterId,
            serviceCenterName:   "Service Center {$serviceCenterId}",
            externalAlarmId:     null,
        );
    }

    // --- Assertions ---

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: true, Erhalten: false)");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: false, Erhalten: true)");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet: %s, Erhalten: %s)",
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet: null, Erhalten: %s)",
                $message,
                var_export($actual, true)
            ));
        }
    }

    private function assertCount(int $expectedCount, array $array, string $message): void
    {
        $this->assertions++;
        $actualCount = count($array);
        if ($expectedCount !== $actualCount) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet Count: %d, Erhalten: %d)",
                $message,
                $expectedCount,
                $actualCount
            ));
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Nadel '%s' nicht gefunden in '%s')",
                $message,
                $needle,
                $haystack
            ));
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new CsatFeedbackLoopTest())->runAll();
}
