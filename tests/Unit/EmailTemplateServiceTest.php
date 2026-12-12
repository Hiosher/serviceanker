<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveEmailNotificationTemplateDto;
use App\Enums\SystemEmailTemplate;
use App\Exceptions\ValidationException;
use App\Models\EmailNotificationTemplate;
use App\Repositories\AuditLogRepository;
use App\Repositories\EmailNotificationTemplateRepository;
use App\Services\AuditLoggerService;
use App\Services\EmailTemplateService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test für F-068: Bearbeitbare System-E-Mail-Vorlagen in der E-Mail-Administration.
 */
final class EmailTemplateServiceTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testEnumDefinitions();
        $this->testInterpolatePlaceholdersAndConditionalBlocks();
        $this->testMultiLevelResolutionAndReset();
        $this->testMandatoryTemplateCannotBeDisabled();
        $this->testInactiveTemplateSuppressesSend();
        $this->testValidationAndScopeRestriction();

        echo "[OK] EmailTemplateServiceTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    /**
     * @return array{service: EmailTemplateService, repo: EmailNotificationTemplateRepository, audits: \ArrayObject<int, RecordAuditLogDto>}
     */
    private function createHarness(): array
    {
        $clock = new class () implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-11-26 12:00:00', new DateTimeZone('UTC'));
            }
        };

        $pdo = new class () extends PDO {
            private bool $inTx = false;

            public function __construct() {}

            public function beginTransaction(): bool
            {
                $this->inTx = true;
                return true;
            }

            public function commit(): bool
            {
                $this->inTx = false;
                return true;
            }

            public function rollBack(): bool
            {
                $this->inTx = false;
                return true;
            }

            public function inTransaction(): bool
            {
                return $this->inTx;
            }
        };

        $repo = new class ($pdo) extends EmailNotificationTemplateRepository {
            /** @var array<string, EmailNotificationTemplate> */
            private array $store = [];
            private int $nextId = 1;

            public function findByKeyAndScope(SystemEmailTemplate $templateKey, ?int $serviceCenterId): ?EmailNotificationTemplate
            {
                $scopeKey = self::buildScopeKey($templateKey, $serviceCenterId);
                return $this->store[$scopeKey] ?? null;
            }

            /** @return list<EmailNotificationTemplate> */
            public function findAll(): array
            {
                return array_values($this->store);
            }

            public function save(
                SaveEmailNotificationTemplateDto $dto,
                ?int $updatedByUserId,
                DateTimeImmutable $nowUtc,
            ): EmailNotificationTemplate {
                $scopeKey = self::buildScopeKey($dto->templateKey, $dto->serviceCenterId);
                $existing = $this->store[$scopeKey] ?? null;

                $model = new EmailNotificationTemplate(
                    id:                $existing?->id ?? $this->nextId++,
                    templateKey:       $dto->templateKey,
                    serviceCenterId:   $dto->serviceCenterId,
                    scopeKey:          $scopeKey,
                    subjectTemplate:   $dto->subjectTemplate,
                    bodyTemplate:      $dto->bodyTemplate,
                    isActive:          $dto->isActive,
                    updatedByUserId:   $updatedByUserId,
                    createdAt:         $existing?->createdAt ?? $nowUtc,
                    updatedAt:         $nowUtc,
                    updatedByUserName: 'Admin Tester',
                );
                $this->store[$scopeKey] = $model;

                return $model;
            }

            public function deleteByKeyAndScope(SystemEmailTemplate $templateKey, ?int $serviceCenterId): bool
            {
                $scopeKey = self::buildScopeKey($templateKey, $serviceCenterId);
                if (!isset($this->store[$scopeKey])) {
                    return false;
                }
                unset($this->store[$scopeKey]);
                return true;
            }
        };

        /** @var \ArrayObject<int, RecordAuditLogDto> $audits */
        $audits = new \ArrayObject();
        $auditRepo = new class ($pdo, $audits) extends AuditLogRepository {
            /**
             * @param \ArrayObject<int, RecordAuditLogDto> $audits
             */
            public function __construct(PDO $pdo, private \ArrayObject $audits)
            {
                parent::__construct($pdo);
            }

            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int
            {
                $this->audits->append($dto);
                return $this->audits->count();
            }

            public function record(RecordAuditLogDto $dto): int
            {
                $this->audits->append($dto);
                return $this->audits->count();
            }
        };

        $service = new EmailTemplateService(
            repository: $repo,
            auditLogger: new AuditLoggerService($auditRepo, $clock),
            clock: $clock,
            pdo: $pdo,
        );

        return ['service' => $service, 'repo' => $repo, 'audits' => $audits];
    }

    private function testEnumDefinitions(): void
    {
        $cases = SystemEmailTemplate::cases();
        $this->assert(count($cases) === 21, 'Alle 21 System-E-Mail-Vorlagen sind im Enum definiert.');
        $this->assert(SystemEmailTemplate::AUTH_PASSWORD_RESET->isMandatory(), 'auth.password_reset ist eine Pflicht-Mail.');
        $this->assert(!SystemEmailTemplate::TICKET_ASSIGNED->isMandatory(), 'ticket.assigned ist keine Pflicht-Mail.');
        $this->assert(!SystemEmailTemplate::AUTH_PASSWORD_RESET->supportsServiceCenterOverride(), 'auth.password_reset unterstützt kein SC-Override.');
        $this->assert(SystemEmailTemplate::TICKET_ASSIGNED->supportsServiceCenterOverride(), 'ticket.assigned unterstützt SC-Override.');

        foreach ($cases as $case) {
            $this->assert(trim($case->defaultSubject()) !== '', "Default-Betreff für {$case->value} ist nicht leer.");
            $this->assert(trim($case->defaultBody()) !== '', "Default-Body für {$case->value} ist nicht leer.");
            $keys = array_column($case->placeholders(), 'key');
            $this->assert(in_array('signature', $keys, true), "Platzhalter {signature} existiert für {$case->value}.");
        }
    }

    private function testInterpolatePlaceholdersAndConditionalBlocks(): void
    {
        $tpl = "Hallo {recipient_name},\n{#sla_paused}\nSLA pausiert.\n{/sla_paused}\n{#comment}\n\nKommentar:\n{comment}\n{/comment}\nEnde.";

        $withBoth = EmailTemplateService::interpolate($tpl, [
            'recipient_name' => 'Max',
            'sla_paused'     => true,
            'comment'        => 'Bitte Screenshot senden.',
        ]);
        $this->assert(str_contains($withBoth, 'Hallo Max,'), 'Platzhalter recipient_name ersetzt.');
        $this->assert(str_contains($withBoth, 'SLA pausiert.'), 'Wahrer Bedingungsblock sla_paused enthalten.');
        $this->assert(str_contains($withBoth, 'Bitte Screenshot senden.'), 'Gefüllter Bedingungsblock comment enthalten.');

        $withoutBoth = EmailTemplateService::interpolate($tpl, [
            'recipient_name' => 'Max',
            'sla_paused'     => false,
            'comment'        => '',
        ]);
        $this->assert(!str_contains($withoutBoth, 'SLA pausiert.'), 'Falscher Bedingungsblock sla_paused entfernt.');
        $this->assert(!str_contains($withoutBoth, 'Kommentar:'), 'Leerer Bedingungsblock comment entfernt.');
        $this->assert(!str_contains($withoutBoth, '{#'), 'Keine rohen Block-Tags im Ergebnis.');
    }

    private function testMultiLevelResolutionAndReset(): void
    {
        $harness = $this->createHarness();
        $service = $harness['service'];
        $audits  = $harness['audits'];

        // 1. Systemstandard
        $defaultRender = $service->renderTemplate(SystemEmailTemplate::TICKET_ASSIGNED, [
            'recipient_name'  => 'Anna',
            'ticket_number'   => 'INC#2026-11-26-0001',
            'ticket_title'    => 'Drucker streikt',
            'ticket_type'     => 'Incident',
            'ticket_priority' => 'Hoch',
            'ticket_status'   => 'In Bearbeitung',
            'ticket_category' => 'Hardware',
        ], 10);
        $this->assert($defaultRender->shouldSend, 'Systemstandard wird versendet.');
        $this->assert(!$defaultRender->isCustomized, 'Systemstandard ist nicht angepasst.');
        $this->assert(str_contains($defaultRender->subject, 'INC#2026-11-26-0001'), 'Standard-Betreff enthält Ticketnummer.');

        // 2. Globale Anpassung
        $service->saveTemplate(new SaveEmailNotificationTemplateDto(
            templateKey:     SystemEmailTemplate::TICKET_ASSIGNED,
            serviceCenterId: null,
            subjectTemplate: 'GLOBAL [{ticket_number}] {ticket_title}',
            bodyTemplate:    "Global-Text für {recipient_name}\n{signature}",
            isActive:        true,
        ), 1);

        $globalRender = $service->renderTemplate(SystemEmailTemplate::TICKET_ASSIGNED, [
            'recipient_name' => 'Anna',
            'ticket_number'  => 'INC#2026-11-26-0001',
            'ticket_title'   => 'Drucker streikt',
        ], 10);
        $this->assert($globalRender->isCustomized, 'Globale Vorlage wird als angepasst erkannt.');
        $this->assert($globalRender->subject === 'GLOBAL [INC#2026-11-26-0001] Drucker streikt', 'Globale Vorlage greift als Fallback für SC 10.');

        // 3. Service-Center-Override
        $service->saveTemplate(new SaveEmailNotificationTemplateDto(
            templateKey:     SystemEmailTemplate::TICKET_ASSIGNED,
            serviceCenterId: 10,
            subjectTemplate: 'SC10 [{ticket_number}] {ticket_title}',
            bodyTemplate:    'SC10-Text für {recipient_name}',
            isActive:        true,
        ), 1);

        $scRender = $service->renderTemplate(SystemEmailTemplate::TICKET_ASSIGNED, [
            'recipient_name' => 'Anna',
            'ticket_number'  => 'INC#2026-11-26-0001',
            'ticket_title'   => 'Drucker streikt',
        ], 10);
        $this->assert($scRender->subject === 'SC10 [INC#2026-11-26-0001] Drucker streikt', 'Service-Center-Override hat Vorrang vor Global.');
        $this->assert($scRender->resolvedServiceCenterId === 10, 'resolvedServiceCenterId ist 10.');

        // Anderes Service-Center (20) nutzt weiterhin Global
        $otherScRender = $service->renderTemplate(SystemEmailTemplate::TICKET_ASSIGNED, [
            'recipient_name' => 'Anna',
            'ticket_number'  => 'INC#2026-11-26-0001',
            'ticket_title'   => 'Drucker streikt',
        ], 20);
        $this->assert($otherScRender->subject === 'GLOBAL [INC#2026-11-26-0001] Drucker streikt', 'SC 20 fällt auf Global zurück.');

        // 4. Reset des SC-Overrides fällt zurück auf Global
        $deleted = $service->resetTemplate(SystemEmailTemplate::TICKET_ASSIGNED, 10, 1);
        $this->assert($deleted, 'SC-Override erfolgreich zurückgesetzt.');

        $afterScReset = $service->renderTemplate(SystemEmailTemplate::TICKET_ASSIGNED, [
            'recipient_name' => 'Anna',
            'ticket_number'  => 'INC#2026-11-26-0001',
            'ticket_title'   => 'Drucker streikt',
        ], 10);
        $this->assert($afterScReset->subject === 'GLOBAL [INC#2026-11-26-0001] Drucker streikt', 'Nach SC-Reset greift wieder Global.');

        // Audit-Log Einträge prüfen (created global, created sc, reset sc = 3)
        $this->assert($audits->count() === 3, "Alle 3 Schreiboperationen im Audit-Log protokolliert (gefunden: {$audits->count()}).");
    }

    private function testMandatoryTemplateCannotBeDisabled(): void
    {
        $harness = $this->createHarness();
        $service = $harness['service'];

        $saved = $service->saveTemplate(new SaveEmailNotificationTemplateDto(
            templateKey:     SystemEmailTemplate::AUTH_PASSWORD_RESET,
            serviceCenterId: null,
            subjectTemplate: 'Reset für {username}',
            bodyTemplate:    'Link: {reset_url}',
            isActive:        false,
        ), 1);

        $this->assert($saved->isActive === true, 'Pflicht-Mail auth.password_reset bleibt serverseitig immer aktiv.');

        $rendered = $service->renderTemplate(SystemEmailTemplate::AUTH_PASSWORD_RESET, [
            'username'  => 'jdoe',
            'reset_url' => 'https://example.test/reset/abc',
        ]);
        $this->assert($rendered->shouldSend === true, 'Pflicht-Mail wird trotz Deaktivierungsversuch versendet.');
    }

    private function testInactiveTemplateSuppressesSend(): void
    {
        $harness = $this->createHarness();
        $service = $harness['service'];

        $service->saveTemplate(new SaveEmailNotificationTemplateDto(
            templateKey:     SystemEmailTemplate::SLA_WARNING,
            serviceCenterId: null,
            subjectTemplate: 'Warnung {ticket_number}',
            bodyTemplate:    'Text',
            isActive:        false,
        ), 1);

        $rendered = $service->renderTemplate(SystemEmailTemplate::SLA_WARNING, [
            'ticket_number' => 'INC#2026-11-26-0002',
        ]);
        $this->assert($rendered->shouldSend === false, 'Pausierte Vorlage unterdrückt den Versand (shouldSend=false).');
    }

    private function testValidationAndScopeRestriction(): void
    {
        $harness = $this->createHarness();
        $service = $harness['service'];

        $caughtEmpty = false;
        try {
            $service->saveTemplate(new SaveEmailNotificationTemplateDto(
                templateKey:     SystemEmailTemplate::TICKET_CREATED,
                serviceCenterId: null,
                subjectTemplate: '   ',
                bodyTemplate:    'Text',
                isActive:        true,
            ), 1);
        } catch (ValidationException) {
            $caughtEmpty = true;
        }
        $this->assert($caughtEmpty, 'Leerer Betreff wirft ValidationException.');

        $caughtScope = false;
        try {
            $service->saveTemplate(new SaveEmailNotificationTemplateDto(
                templateKey:     SystemEmailTemplate::AUTH_PASSWORD_RESET,
                serviceCenterId: 5,
                subjectTemplate: 'Reset',
                bodyTemplate:    'Link',
                isActive:        true,
            ), 1);
        } catch (ValidationException) {
            $caughtScope = true;
        }
        $this->assert($caughtScope, 'Service-Center-Override für auth.password_reset wird abgelehnt.');
    }
}

if (PHP_SAPI === 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    (new EmailTemplateServiceTest())->runAll();
}
