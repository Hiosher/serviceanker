<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\Procurement\DelegateProcurementTestGateDto;
use App\DTOs\Procurement\ProcurementTestSummaryDto;
use App\DTOs\Procurement\SaveProcurementTestCaseDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementTestStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementTestCase;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AppProcurementTestCaseRepository;
use App\Repositories\AuditLogRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use App\Core\ClockInterface;
use App\Core\SystemClock;
use Throwable;

/**
 * Service für strukturierte Qualitätssicherungs- und Abnahmetests in der Anwendungsbeschaffung (F-050).
 *
 * Kapselt:
 * - Verwaltung von Testfällen (Soll-Verhalten, Ist-Befund, Teststatus) je Prüf-Gate
 * - Harte Freigabesperre (`validateGateForApproval`): Ein Test-Gate kann erst freigegeben werden,
 *   wenn mindestens ein Testfall dokumentiert ist und kein einziger Testfall im Status `FAILED` steht
 * - Revisionssichere Ablage von Test-Screenshots mit SHA-256-Integritätshash außerhalb des Webroots
 * - Delegation von Test-Gates an Fachbereiche, Stellen oder den Antragsteller
 */
class AppProcurementTestService
{
    private DateTimeZone $utc;
    private string $storageBaseDir;

    public function __construct(
        private readonly PDO $pdo,
        private readonly AppProcurementTestCaseRepository $testCaseRepository,
        private readonly AppProcurementGateRepository $gateRepository,
        private readonly AppProcurementRepository $procurementRepository,
        private readonly AuditLogRepository $auditLogRepository,
        private readonly ?ClockInterface $clock = null,
        ?string $storageBaseDir = null
    ) {
        $this->utc = new DateTimeZone('UTC');
        $this->storageBaseDir = $storageBaseDir ?? (dirname(__DIR__, 2) . '/storage/procurement_attachments');
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? $this->clock->now() : new DateTimeImmutable('now', $this->utc);
    }

    // =========================================================================
    // 1. TESTFALL-ABFRAGEN, ZUSAMMENFASSUNG & FREIGABESPERRE
    // =========================================================================

    public function getTestCaseById(int $testCaseId): ?AppProcurementTestCase
    {
        return $this->testCaseRepository->findById($testCaseId);
    }

    /**
     * @return list<AppProcurementTestCase>
     */
    public function getTestCasesForGate(int $gateInstanceId): array
    {
        return $this->testCaseRepository->findByGateInstanceId($gateInstanceId);
    }

    /**
     * @return list<AppProcurementTestCase>
     */
    public function getTestCasesForProcurement(int $procurementId): array
    {
        return $this->testCaseRepository->findByProcurementId($procurementId);
    }

    public function getTestSummary(int $gateInstanceId): ProcurementTestSummaryDto
    {
        $counts = $this->testCaseRepository->countByGate($gateInstanceId);

        $total   = $counts['total'];
        $passed  = $counts['passed'];
        $withCond= $counts['passed_with_conditions'];
        $failed  = $counts['failed'];
        $pending = $counts['pending'];

        $blockingReasons = [];
        if ($total === 0) {
            $blockingReasons[] = 'Mindestens ein Testfall muss dokumentiert sein.';
        }
        if ($failed > 0) {
            $blockingReasons[] = sprintf('%d Testfall/Testfälle sind fehlgeschlagen und müssen behoben werden.', $failed);
        }

        $isReady = ($total > 0 && $failed === 0);

        return new ProcurementTestSummaryDto(
            totalCount:                $total,
            passedCount:               $passed,
            passedWithConditionsCount: $withCond,
            failedCount:               $failed,
            pendingCount:              $pending,
            isReadyForApproval:        $isReady,
            blockingReasons:           $blockingReasons,
        );
    }

    public function isTestGate(string $gateKey, int $gateInstanceId): bool
    {
        if (str_starts_with($gateKey, 'test_')) {
            return true;
        }

        $summary = $this->testCaseRepository->countByGate($gateInstanceId);
        return $summary['total'] > 0;
    }

    public function validateGateForApproval(int $gateInstanceId, string $gateTitle): void
    {
        $summary = $this->getTestSummary($gateInstanceId);

        if (!$summary->isReadyForApproval) {
            $message = sprintf(
                "Freigabesperre für Test-Gate „%s“: %s",
                $gateTitle,
                implode(' ', $summary->blockingReasons)
            );
            throw new ValidationException($message, ['test_status' => $message]);
        }
    }

    // =========================================================================
    // 2. TESTFALL-PFLEGE, SCREENSHOT-NACHWEISE & TEST-DELEGATION
    // =========================================================================

    public function saveTestCase(
        SaveProcurementTestCaseDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementTestCase {
        $title = trim($dto->testCaseTitle);
        if ($title === '') {
            throw new ValidationException('Die Funktionsbezeichnung / der Testfall darf nicht leer sein.', ['test_case_title' => 'Pflichtfeld']);
        }

        $gate = $this->gateRepository->findById($dto->gateInstanceId);
        if ($gate === null || $gate->procurementId !== $dto->procurementId) {
            throw new NotFoundException("Prüf-Gate #{$dto->gateInstanceId} wurde in dieser Beschaffungsakte nicht gefunden.");
        }

        $nowStr = $this->now()->format('Y-m-d H:i:s.v');
        $executedAt = $dto->testStatus !== ProcurementTestStatus::PENDING ? $nowStr : null;
        $executedBy = $dto->testStatus !== ProcurementTestStatus::PENDING ? $dto->actorUserId : null;

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            if ($dto->id === null) {
                $sort = $dto->sortOrder > 0 ? $dto->sortOrder : $this->testCaseRepository->getNextSortOrder($dto->gateInstanceId);
                $tcId = $this->testCaseRepository->insert(
                    procurementId:    $dto->procurementId,
                    gateInstanceId:   $dto->gateInstanceId,
                    sortOrder:        $sort,
                    testCaseTitle:    $title,
                    expectedBehavior: $dto->expectedBehavior !== null && trim($dto->expectedBehavior) !== '' ? trim($dto->expectedBehavior) : null,
                    testStatus:       $dto->testStatus,
                    actualResult:     $dto->actualResult !== null && trim($dto->actualResult) !== '' ? trim($dto->actualResult) : null,
                    executedByUserId: $executedBy,
                    executedAt:       $executedAt,
                    createdByUserId:  $dto->actorUserId,
                    createdAt:        $nowStr
                );

                $this->auditLogRepository->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'app_procurement_test_case',
                    entityId:    $tcId,
                    action:      'procurement.test_case.created',
                    oldValues:   null,
                    newValues:   [
                        'gate_id'           => $dto->gateInstanceId,
                        'test_case_title'   => $title,
                        'test_status'       => $dto->testStatus->value,
                    ],
                    ipAddress:   $ip,
                    userAgent:   $ua,
                ));
            } else {
                $existing = $this->testCaseRepository->findById($dto->id);
                if ($existing === null || $existing->procurementId !== $dto->procurementId || $existing->gateInstanceId !== $dto->gateInstanceId) {
                    throw new NotFoundException("Testfall #{$dto->id} wurde nicht gefunden.");
                }

                $tcId = $existing->id;
                $this->testCaseRepository->update(
                    id:               $tcId,
                    testCaseTitle:    $title,
                    expectedBehavior: $dto->expectedBehavior !== null && trim($dto->expectedBehavior) !== '' ? trim($dto->expectedBehavior) : null,
                    testStatus:       $dto->testStatus,
                    actualResult:     $dto->actualResult !== null && trim($dto->actualResult) !== '' ? trim($dto->actualResult) : null,
                    executedByUserId: $executedBy ?? $existing->executedByUserId,
                    executedAt:       $executedAt ?? ($existing->executedAt?->format('Y-m-d H:i:s.v')),
                    updatedAt:        $nowStr
                );

                $this->auditLogRepository->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'app_procurement_test_case',
                    entityId:    $tcId,
                    action:      'procurement.test_case.updated',
                    oldValues:   [
                        'test_case_title' => $existing->testCaseTitle,
                        'test_status'     => $existing->testStatus->value,
                        'actual_result'   => $existing->actualResult,
                    ],
                    newValues:   [
                        'test_case_title' => $title,
                        'test_status'     => $dto->testStatus->value,
                        'actual_result'   => $dto->actualResult,
                    ],
                    ipAddress:   $ip,
                    userAgent:   $ua,
                ));
            }

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            $saved = $this->testCaseRepository->findById($tcId);
            if ($saved === null) {
                throw new \RuntimeException('Fehler beim Laden des gespeicherten Testfalls.');
            }
            return $saved;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {}
            }
            throw $e;
        }
    }

    public function deleteTestCase(
        int $testCaseId,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null,
        int $expectedProcurementId = 0
    ): bool {
        $existing = $this->testCaseRepository->findById($testCaseId);
        if ($existing === null || ($expectedProcurementId > 0 && $existing->procurementId !== $expectedProcurementId)) {
            throw new NotFoundException("Testfall #{$testCaseId} wurde nicht gefunden.");
        }

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->testCaseRepository->delete($testCaseId);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'app_procurement_test_case',
                entityId:    $testCaseId,
                action:      'procurement.test_case.deleted',
                oldValues:   [
                    'test_case_title' => $existing->testCaseTitle,
                    'gate_id'         => $existing->gateInstanceId,
                ],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return true;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {}
            }
            throw $e;
        }
    }

    public function attachScreenshot(
        int $testCaseId,
        int $actorUserId,
        string $originalFilename,
        string $tmpFilePath,
        string $mimeType,
        ?string $ip = null,
        ?string $ua = null,
        int $expectedProcurementId = 0
    ): AppProcurementAttachment {
        $tc = $this->testCaseRepository->findById($testCaseId);
        if ($tc === null || ($expectedProcurementId > 0 && $tc->procurementId !== $expectedProcurementId)) {
            throw new NotFoundException("Testfall #{$testCaseId} wurde nicht gefunden.");
        }

        if (!is_file($tmpFilePath)) {
            throw new ValidationException('Die Screenshot-Datei konnte nicht gelesen werden.');
        }

        // Größenlimit & Magic-Byte-MIME-Prüfung VOR Ablage im Storage (MED-09)
        $maxBytes = 10 * 1024 * 1024; // 10 MB
        $fileSizeBytes = (int) (@filesize($tmpFilePath) ?: 0);
        if ($fileSizeBytes <= 0 || $fileSizeBytes > $maxBytes) {
            throw new ValidationException('Die Screenshot-Datei darf nicht leer sein und maximal 10 MB groß sein.', ['file' => 'Ungültige Dateigröße']);
        }

        // SA-AUD-L07: Fail-Closed Magic-Byte-Prüfung via ext-fileinfo (kein Fallback auf Client-MIME)
        if (!class_exists(\finfo::class)) {
            throw new \RuntimeException('PHP-Erweiterung ext-fileinfo ist für die sichere Datei-Prüfung erforderlich.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $probe = $finfo->file($tmpFilePath);
        if (!is_string($probe) || trim($probe) === '') {
            throw new ValidationException('Der Dateityp konnte nicht sicher ermittelt werden.', ['mime_type' => 'Ungültiges Dateiformat']);
        }
        $verifiedMime = strtolower(trim($probe));

        $allowedMimeToExt = [
            'image/png'       => 'png',
            'image/jpeg'      => 'jpg',
            'image/webp'      => 'webp',
            'image/gif'       => 'gif',
            'application/pdf' => 'pdf',
        ];
        if (!isset($allowedMimeToExt[$verifiedMime])) {
            throw new ValidationException('Erlaubt sind nur Bilddateien (PNG, JPEG, WEBP, GIF) oder PDF.', ['mime_type' => 'Ungültiges Dateiformat']);
        }

        if (!is_dir($this->storageBaseDir)) {
            @mkdir($this->storageBaseDir, 0750, true);
        }

        // Gespeicherte Endung strikt aus dem finfo-verifizierten MIME-Typ ableiten (niemals vom Dateinamen)
        $safeExt = $allowedMimeToExt[$verifiedMime];
        $storedFilename = sprintf('test_%d_%d_%s.%s', $tc->procurementId, $tc->id, bin2hex(random_bytes(8)), $safeExt);
        $targetPath = $this->storageBaseDir . '/' . $storedFilename;

        if (!@copy($tmpFilePath, $targetPath)) {
            throw new \RuntimeException('Screenshot konnte nicht im Storage abgelegt werden.');
        }
        @chmod($targetPath, 0640);

        $fileSizeBytes = (int) filesize($targetPath);
        $sha256 = (string) hash_file('sha256', $targetPath);
        $mimeType = $verifiedMime;
        $nowStr = $this->now()->format('Y-m-d H:i:s.v');

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $attId = $this->procurementRepository->insertAttachment(
                procurementId:    $tc->procurementId,
                gateInstanceId:   $tc->gateInstanceId,
                uploadedByUserId: $actorUserId,
                category:         ProcurementDocumentCategory::GENERAL,
                originalFilename: $originalFilename,
                storagePath:      $targetPath,
                mimeType:         $mimeType,
                fileSizeBytes:    $fileSizeBytes,
                sha256Hash:       $sha256,
                extractedText:    null,
                extractionStatus: 'none',
                createdAt:        $nowStr,
                testCaseId:       $tc->id
            );

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'app_procurement_test_case',
                entityId:    $tc->id,
                action:      'procurement.test_case.screenshot_attached',
                oldValues:   null,
                newValues:   [
                    'attachment_id'     => $attId,
                    'original_filename' => $originalFilename,
                    'sha256_hash'       => $sha256,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            $att = $this->procurementRepository->findAttachmentById($attId);
            if ($att === null) {
                throw new \RuntimeException('Fehler beim Laden des gespeicherten Screenshot-Attachments.');
            }
            return $att;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {}
            }
            throw $e;
        }
    }

    /**
     * @param list<array{title: string, expected?: string}> $defaultTestCases
     */
    public function initializeDefaultTestCasesFromBlueprint(
        int $procurementId,
        int $gateInstanceId,
        array $defaultTestCases,
        int $actorUserId
    ): void {
        $existing = $this->testCaseRepository->findByGateInstanceId($gateInstanceId);
        if (!empty($existing) || empty($defaultTestCases)) {
            return;
        }

        $nowStr = $this->now()->format('Y-m-d H:i:s.v');
        $order = 1;

        foreach ($defaultTestCases as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $expected = isset($item['expected']) ? trim((string) $item['expected']) : null;

            $this->testCaseRepository->insert(
                procurementId:    $procurementId,
                gateInstanceId:   $gateInstanceId,
                sortOrder:        $order++,
                testCaseTitle:    $title,
                expectedBehavior: $expected !== '' ? $expected : null,
                testStatus:       ProcurementTestStatus::PENDING,
                actualResult:     null,
                executedByUserId: null,
                executedAt:       null,
                createdByUserId:  $actorUserId,
                createdAt:        $nowStr
            );
        }
    }

    public function delegateTestGate(
        DelegateProcurementTestGateDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): void {
        $req = $this->procurementRepository->findById($dto->procurementId);
        if ($req === null) {
            throw new NotFoundException("Beschaffungsakte #{$dto->procurementId} wurde nicht gefunden.");
        }

        $gate = $this->gateRepository->findById($dto->gateInstanceId);
        if ($gate === null || $gate->procurementId !== $dto->procurementId) {
            throw new NotFoundException("Prüf-Gate #{$dto->gateInstanceId} wurde in dieser Beschaffungsakte nicht gefunden.");
        }
        if (!$this->isTestGate($gate->gateKey, $gate->id)) {
            throw new ValidationException('Nur konfigurierte Test-Gates dürfen delegiert werden.');
        }
        if (!$gate->isActionable()) {
            throw new ValidationException('Ein bereits abgeschlossenes oder gesperrtes Test-Gate kann nicht delegiert werden.');
        }

        $type = trim($dto->assigneeType);
        $val  = trim($dto->assigneeValue);

        if (!in_array($type, ['role', 'position', 'user', 'service_center', 'requester'], true)) {
            throw new ValidationException('Ungültiger Zuständigkeitstyp für Delegation.', ['assignee_type' => 'Ungültiger Typ']);
        }
        if ($val === '') {
            throw new ValidationException('Bitte wähle einen gültigen Empfänger für die Delegation aus.', ['assignee_value' => 'Pflichtfeld']);
        }

        // Vier-Augen-Prinzip: Unabhängige Test-Gates dürfen weder vom Antragsteller umdelegiert
        // noch nachträglich auf den Antragsteller umgebogen werden.
        if ($gate->assigneeType !== 'requester') {
            if ($dto->actorUserId === $req->requesterUserId) {
                throw new ValidationException(
                    'Vier-Augen-Prinzip verletzt: Als Antragsteller kannst du unabhängige Test-Gates deines eigenen Verfahrens nicht delegieren.',
                    ['actor_user_id' => 'Selbst-Delegation unzulässig']
                );
            }
            if ($type === 'requester' || ($type === 'user' && (int) $val === $req->requesterUserId)) {
                throw new ValidationException(
                    'Vier-Augen-Prinzip verletzt: Ein unabhängiges Test-Gate darf nicht an den Antragsteller delegiert werden.',
                    ['assignee_type' => 'Delegation an Antragsteller unzulässig']
                );
            }
        }

        $nowStr = $this->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $oldType  = $gate->assigneeType;
            $oldValue = $gate->assigneeValue;

            $this->gateRepository->updateAssignee($gate->id, $type, $val, $nowStr);

            $reasonText = $dto->reason !== null && trim($dto->reason) !== '' ? "\nBegründung: " . trim($dto->reason) : '';
            $commentBody = sprintf(
                "Test-Gate „%s“ wurde delegiert von [%s: %s] an [%s: %s].%s",
                $gate->gateTitle,
                $oldType,
                $oldValue,
                $type,
                $val,
                $reasonText
            );

            $this->procurementRepository->insertComment(
                procurementId:  $dto->procurementId,
                gateInstanceId: $gate->id,
                userId:         $dto->actorUserId,
                commentType:    'system_event',
                isInternal:     false,
                body:           $commentBody,
                createdAt:      $nowStr
            );

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_gate',
                entityId:    $gate->id,
                action:      'procurement.gate.delegated',
                oldValues:   ['assignee_type' => $oldType, 'assignee_value' => $oldValue],
                newValues:   [
                    'assignee_type'  => $type,
                    'assignee_value' => $val,
                    'reason'         => $dto->reason,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {}
            }
            throw $e;
        }
    }
}
