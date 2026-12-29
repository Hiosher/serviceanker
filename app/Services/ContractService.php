<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\Contract\CreateContractDto;
use App\DTOs\Contract\UpdateContractDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Contract;
use App\Repositories\AuditLogRepository;
use App\Repositories\ContractAttachmentRepository;
use App\Repositories\ContractRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für das IT-Vertrags- und Lizenzlaufzeit-Management (F-035, F-110).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Verwaltet Wartungs-, Lizenz-, Leasing-, Rahmen- und Supportverträge (`Contract`), optionale
 *   Kosten-Erfassung (`hasCosts`) sowie Verknüpfungen zu CMDB-Assets (`contract_asset_links`).
 * - Löst nach Vertrags- und Asset-Änderungen unmittelbar eine inkrementelle Policy-Neubewertung aus
 *   und bereinigt physische Vertragsanhänge nach erfolgreichem Commit bei `deleteContract()`.
 * - Prüft im Rahmen des täglichen Cronjobs (`checkApproachingDeadlines`) aktive Verträge auf
 *   Kündigungsstichtage in exakt 90, 60 und 30 Tagen.
 */
class ContractService
{
    private PDO $pdo;
    private ContractRepository $contractRepository;
    private AuditLogRepository $auditLogRepository;
    private UserRepository $userRepository;
    private ClockInterface $clock;
    private DateTimeZone $utc;
    private ?ContractAttachmentRepository $attachmentRepository;
    private ?ContractAttachmentService $attachmentService;
    private ?ContractPolicyEvaluationService $policyService;

    public function __construct(
        ?PDO $pdo = null,
        ?ContractRepository $contractRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?UserRepository $userRepository = null,
        ?ClockInterface $clock = null,
        ?ContractAttachmentRepository $attachmentRepository = null,
        ?ContractAttachmentService $attachmentService = null,
        ?ContractPolicyEvaluationService $policyService = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo                  = $resolvedPdo ?? new PDO('sqlite::memory:');
        $this->contractRepository   = $contractRepository ?? new ContractRepository($this->pdo);
        $this->auditLogRepository   = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->userRepository       = $userRepository ?? new UserRepository($this->pdo);
        $this->clock                = $clock ?? new SystemClock();
        $this->utc                  = new DateTimeZone('UTC');
        $this->attachmentRepository = $attachmentRepository;
        $this->attachmentService    = $attachmentService;
        $this->policyService        = $policyService;
    }

    // =========================================================================
    // 1. VERTRAGS-LEBENSZYKLUS & ASSET-VERKNÜPFUNGEN
    // =========================================================================

    public function createContract(CreateContractDto $dto, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): Contract
    {
        $this->validateContractData($dto->title, $dto->contractNumber, $dto->vendorName, $dto->startDate, $dto->endDate, $dto->cancellationPeriodDays, $dto->autoRenewalMonths, $dto->responsibleUserId);

        // Prüfe Eindeutigkeit der Vertragsnummer
        $existing = $this->contractRepository->findByContractNumber(trim($dto->contractNumber));
        if ($existing !== null) {
            throw new ValidationException('Die Vertragsnummer ist bereits vergeben.', ['contract_number' => 'Bereits vergeben']);
        }

        $this->beginTransaction();
        try {
            $normalizedDto = $dto->hasCosts
                ? $dto
                : new CreateContractDto(
                    contractNumber:         $dto->contractNumber,
                    title:                  $dto->title,
                    contractType:           $dto->contractType,
                    vendorName:             $dto->vendorName,
                    costCenter:             $dto->costCenter,
                    costAmount:             null,
                    costInterval:           $dto->costInterval,
                    startDate:              $dto->startDate,
                    endDate:                $dto->endDate,
                    cancellationPeriodDays: $dto->cancellationPeriodDays,
                    autoRenewalMonths:      $dto->autoRenewalMonths,
                    status:                 $dto->status,
                    responsibleUserId:      $dto->responsibleUserId,
                    notes:                  $dto->notes,
                    hasCosts:               false,
                );

            try {
                $id = Database::runWithSavepoint($this->pdo, fn (): int => $this->contractRepository->insert($normalizedDto));
            } catch (Throwable $e) {
                if (Database::isUniqueConstraintViolation($e)) {
                    throw new ValidationException('Die Vertragsnummer ist bereits vergeben.', ['contract_number' => 'Bereits vergeben']);
                }
                throw $e;
            }
            $contract = $this->contractRepository->findById($id);

            if ($contract === null) {
                throw new \RuntimeException('Vertrag konnte nach dem Anlegen nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract',
                entityId:    $id,
                action:      'contract_created',
                oldValues:   null,
                newValues:   [
                    'contract_number' => $contract->contractNumber,
                    'title'           => $contract->title,
                    'contract_type'   => $contract->contractType->value,
                    'vendor_name'     => $contract->vendorName,
                    'has_costs'       => $contract->hasCosts,
                    'cost_amount'     => $contract->costAmount,
                    'status'          => $contract->status->value,
                    'start_date'      => $contract->startDate->format('Y-m-d'),
                    'end_date'        => $contract->endDate?->format('Y-m-d'),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            $this->reEvaluatePoliciesSafely($contract->id);
            return $contract;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function updateContract(UpdateContractDto $dto, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): Contract
    {
        $existing = $this->contractRepository->findById($dto->id);
        if ($existing === null) {
            throw new NotFoundException("Vertrag mit ID {$dto->id} nicht gefunden.");
        }

        $this->validateContractData($dto->title, $dto->contractNumber, $dto->vendorName, $dto->startDate, $dto->endDate, $dto->cancellationPeriodDays, $dto->autoRenewalMonths, $dto->responsibleUserId);

        // Wenn die Vertragsnummer geändert wird, prüfe Eindeutigkeit
        if ($dto->contractNumber !== $existing->contractNumber) {
            $other = $this->contractRepository->findByContractNumber(trim($dto->contractNumber));
            if ($other !== null && $other->id !== $dto->id) {
                throw new ValidationException('Die Vertragsnummer wird bereits von einem anderen Vertrag genutzt.', ['contract_number' => 'Bereits vergeben']);
            }
        }

        $this->beginTransaction();
        try {
            $normalizedDto = $dto->hasCosts
                ? $dto
                : new UpdateContractDto(
                    id:                     $dto->id,
                    contractNumber:         $dto->contractNumber,
                    title:                  $dto->title,
                    contractType:           $dto->contractType,
                    vendorName:             $dto->vendorName,
                    costCenter:             $dto->costCenter,
                    costAmount:             null,
                    costInterval:           $dto->costInterval,
                    startDate:              $dto->startDate,
                    endDate:                $dto->endDate,
                    cancellationPeriodDays: $dto->cancellationPeriodDays,
                    autoRenewalMonths:      $dto->autoRenewalMonths,
                    status:                 $dto->status,
                    responsibleUserId:      $dto->responsibleUserId,
                    notes:                  $dto->notes,
                    hasCosts:               false,
                );

            $this->contractRepository->update($normalizedDto);
            $updated = $this->contractRepository->findById($dto->id);

            if ($updated === null) {
                throw new \RuntimeException('Aktualisierter Vertrag konnte nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract',
                entityId:    $dto->id,
                action:      'contract_updated',
                oldValues:   [
                    'contract_number' => $existing->contractNumber,
                    'title'           => $existing->title,
                    'has_costs'       => $existing->hasCosts,
                    'cost_amount'     => $existing->costAmount,
                    'status'          => $existing->status->value,
                    'end_date'        => $existing->endDate?->format('Y-m-d'),
                ],
                newValues:   [
                    'contract_number' => $updated->contractNumber,
                    'title'           => $updated->title,
                    'has_costs'       => $updated->hasCosts,
                    'cost_amount'     => $updated->costAmount,
                    'status'          => $updated->status->value,
                    'end_date'        => $updated->endDate?->format('Y-m-d'),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            $this->reEvaluatePoliciesSafely($updated->id);
            if ($existing->status !== $updated->status) {
                $this->reEvaluateLinkedCisForContractSafely($updated->id);
            }
            return $updated;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function deleteContract(int $id, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): void
    {
        $existing = $this->contractRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException("Vertrag mit ID {$id} nicht gefunden.");
        }

        $storedFilenames = [];
        $linkedCiIds = [];
        try {
            $attRepo = $this->attachmentRepository ?? new ContractAttachmentRepository($this->pdo);
            $storedFilenames = $attRepo->findStoredFilenamesByContractId($id);
        } catch (Throwable) {
            $storedFilenames = [];
        }
        try {
            foreach ($this->contractRepository->getLinkedAssets($id) as $asset) {
                if (isset($asset['id'])) {
                    $linkedCiIds[] = (int) $asset['id'];
                }
            }
        } catch (Throwable) {
            $linkedCiIds = [];
        }

        $this->beginTransaction();
        try {
            $this->contractRepository->delete($id);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract',
                entityId:    $id,
                action:      'contract_deleted',
                oldValues:   [
                    'contract_number' => $existing->contractNumber,
                    'title'           => $existing->title,
                ],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            if ($linkedCiIds !== []) {
                $this->reEvaluateCiPoliciesSafely($linkedCiIds);
            }
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }

        if ($storedFilenames !== []) {
            try {
                $attService = $this->attachmentService ?? new ContractAttachmentService(
                    pdo:                  $this->pdo,
                    contractRepository:   $this->contractRepository,
                    attachmentRepository: $this->attachmentRepository,
                    auditLogRepository:   $this->auditLogRepository,
                    clock:                $this->clock,
                );
                $attService->deletePhysicalFiles($storedFilenames);
            } catch (Throwable) {
                // Best-Effort-Dateibereinigung nach Commit
            }
        }
    }

    public function linkAsset(int $contractId, int $ciItemId, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): void
    {
        $contract = $this->contractRepository->findById($contractId);
        if ($contract === null) {
            throw new NotFoundException("Vertrag mit ID {$contractId} nicht gefunden.");
        }

        if ($this->contractRepository->isAssetLinked($contractId, $ciItemId)) {
            return;
        }

        $this->beginTransaction();
        try {
            $this->contractRepository->linkAsset($contractId, $ciItemId);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract',
                entityId:    $contractId,
                action:      'contract_asset_linked',
                oldValues:   null,
                newValues:   ['ci_item_id' => $ciItemId],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            $this->reEvaluatePoliciesSafely($contractId);
            $this->reEvaluateCiPoliciesSafely([$ciItemId]);
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function unlinkAsset(int $contractId, int $ciItemId, ?int $actorUserId = null, ?string $ip = null, ?string $ua = null): void
    {
        $contract = $this->contractRepository->findById($contractId);
        if ($contract === null) {
            throw new NotFoundException("Vertrag mit ID {$contractId} nicht gefunden.");
        }

        $this->beginTransaction();
        try {
            $this->contractRepository->unlinkAsset($contractId, $ciItemId);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract',
                entityId:    $contractId,
                action:      'contract_asset_unlinked',
                oldValues:   ['ci_item_id' => $ciItemId],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            $this->reEvaluatePoliciesSafely($contractId);
            $this->reEvaluateCiPoliciesSafely([$ciItemId]);
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function getContractById(int $id): ?Contract
    {
        return $this->contractRepository->findById($id);
    }

    public function getContractByNumber(string $number): ?Contract
    {
        return $this->contractRepository->findByContractNumber($number);
    }

    /**
     * @return list<Contract>
     */
    public function getAllContracts(
        ?ContractStatus $status = null,
        ?ContractType $type = null,
        ?string $search = null,
        ?int $limit = null,
        int $offset = 0,
        ?bool $hasCosts = null,
    ): array {
        return $this->contractRepository->findAll($status, $type, $search, $limit, $offset, $hasCosts);
    }

    public function countContracts(
        ?ContractStatus $status = null,
        ?ContractType $type = null,
        ?string $search = null,
        ?bool $hasCosts = null,
    ): int {
        return $this->contractRepository->countAll($status, $type, $search, $hasCosts);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getLinkedAssets(int $contractId): array
    {
        return $this->contractRepository->getLinkedAssets($contractId);
    }

    /**
     * @return list<Contract>
     */
    public function getContractsForCi(int $ciItemId): array
    {
        return $this->contractRepository->getContractsForCi($ciItemId);
    }

    public function generateNextContractNumber(): string
    {
        return $this->contractRepository->nextContractNumber($this->clock->now());
    }

    // =========================================================================
    // 2. KÜNDIGUNGSFRIST-ÜBERWACHUNG & VALIDIERUNG
    // =========================================================================

    /**
     * Prüft alle Verträge auf herannahende Kündigungsfristen (90, 60, 30 Tage).
     * Stellt Warnmeldungen in die mail_queue ein.
     *
     * @return array{checked: int, alertsSent: int, warnings: list<array<string, mixed>>}
     */
    public function checkApproachingDeadlines(?DateTimeImmutable $refDate = null): array
    {
        $now = $refDate ?? $this->clock->now();
        $activeContracts = $this->contractRepository->findActiveContractsWithEndDate();

        $checked = count($activeContracts);
        $alertsSent = 0;
        $warnings = [];

        foreach ($activeContracts as $contract) {
            $daysLeft = $contract->getDaysUntilCancellationDeadline($now);
            if ($daysLeft === null) {
                continue;
            }

            // Exakte Schwellenwerte: 90, 60, 30 Tage
            if (!in_array($daysLeft, [90, 60, 30], true)) {
                continue;
            }

            $user = $this->userRepository->findById($contract->responsibleUserId);
            $userEmail = $user?->email;
            $userName = $user !== null ? $user->fullName() : 'Verantwortlicher';

            $deadlineStr = $contract->getCancellationDeadline()?->format('d.m.Y') ?? '—';
            $subject = sprintf(
                '[Fristen-Warnung] Kündigungsfrist Vertrag %s (%s) endet in %d Tagen',
                $contract->contractNumber,
                $contract->title,
                $daysLeft
            );

            $body = sprintf(
                "Hallo %s,\n\nder Vertrag \"%s\" (Vertragsnummer: %s, Lieferant: %s) erreicht in %d Tagen seinen Kündigungsstichtag am %s.\n\nKündigungsfrist: %d Tage\nLaufzeit bis: %s\n\nBitte prüfe rechtzeitig, ob der Vertrag verlängert, nachverhandelt oder gekündigt werden soll.\n\nDein ServiceAnker-System",
                $userName,
                $contract->title,
                $contract->contractNumber,
                $contract->vendorName,
                $daysLeft,
                $deadlineStr,
                $contract->cancellationPeriodDays,
                $contract->endDate?->format('d.m.Y') ?? 'unbefristet'
            );

            $messageId = sprintf(
                '<contract-alert-%d-%ddays-%s@serviceanker.local>',
                $contract->id,
                $daysLeft,
                $now->format('Ymd')
            );

            if ($userEmail) {
                $enqueued = $this->enqueueMailNotification(
                    recipientEmail: $userEmail,
                    recipientName:  $userName,
                    subject:        $subject,
                    bodyText:       $body,
                    messageIdHeader:$messageId
                );
                if ($enqueued) {
                    $alertsSent++;
                }
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'contract',
                entityId:    $contract->id,
                action:      'contract_cancellation_warning_sent',
                oldValues:   null,
                newValues:   [
                    'days_left'     => $daysLeft,
                    'deadline'      => $deadlineStr,
                    'recipient'     => $userEmail,
                ],
            ));

            $warnings[] = [
                'contract_id'     => $contract->id,
                'contract_number' => $contract->contractNumber,
                'days_left'       => $daysLeft,
                'recipient'       => $userEmail,
            ];
        }

        return [
            'checked'    => $checked,
            'alertsSent' => $alertsSent,
            'warnings'   => $warnings,
        ];
    }

    private function enqueueMailNotification(
        string $recipientEmail,
        string $recipientName,
        string $subject,
        string $bodyText,
        string $messageIdHeader
    ): bool {
        try {
            $checkStmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM `mail_queue`
                WHERE `message_id_header` = :message_id_header
            ");
            $checkStmt->execute([':message_id_header' => $messageIdHeader]);
            if ((int) $checkStmt->fetchColumn() > 0) {
                return false;
            }

            $nowStr = $this->clock->now()->setTimezone($this->utc)->format('Y-m-d H:i:s');
            $stmt = $this->pdo->prepare("
                INSERT INTO `mail_queue` (
                    `recipient_email`,
                    `recipient_name`,
                    `subject`,
                    `body_text`,
                    `event_name`,
                    `message_id_header`,
                    `status`,
                    `attempts`,
                    `max_attempts`,
                    `scheduled_at`,
                    `created_at`
                ) VALUES (
                    :recipient_email,
                    :recipient_name,
                    :subject,
                    :body_text,
                    'contract.cancellation_warning',
                    :message_id_header,
                    'queued',
                    0,
                    3,
                    :scheduled_at,
                    :created_at
                )
            ");

            return $stmt->execute([
                ':recipient_email'   => $recipientEmail,
                ':recipient_name'    => $recipientName,
                ':subject'           => $subject,
                ':body_text'         => $bodyText,
                ':message_id_header' => $messageIdHeader,
                ':scheduled_at'      => $nowStr,
                ':created_at'        => $nowStr,
            ]);
        } catch (Throwable) {
            return false;
        }
    }

    private function validateContractData(
        string $title,
        string $contractNumber,
        string $vendorName,
        DateTimeImmutable $startDate,
        ?DateTimeImmutable $endDate,
        int $cancellationPeriodDays,
        int $autoRenewalMonths,
        int $responsibleUserId
    ): void {
        $errors = [];

        if (trim($title) === '' || strlen(trim($title)) < 3) {
            $errors['title'] = 'Der Vertragstitel muss mindestens 3 Zeichen lang sein.';
        }

        if (trim($contractNumber) === '') {
            $errors['contract_number'] = 'Die Vertragsnummer ist ein Pflichtfeld.';
        }

        if (trim($vendorName) === '') {
            $errors['vendor_name'] = 'Der Lieferanten- bzw. Partnername ist ein Pflichtfeld.';
        }

        if ($endDate !== null && $endDate < $startDate) {
            $errors['end_date'] = 'Das Vertragsende darf nicht vor dem Vertragsbeginn liegen.';
        }

        if ($cancellationPeriodDays < 0) {
            $errors['cancellation_period_days'] = 'Die Kündigungsfrist darf nicht negativ sein.';
        }

        if ($autoRenewalMonths < 0) {
            $errors['auto_renewal_months'] = 'Die Verlängerungsdauer darf nicht negativ sein.';
        }

        if ($responsibleUserId <= 0) {
            $errors['responsible_user_id'] = 'Bitte wähle einen verantwortlichen Benutzer aus.';
        }

        if (!empty($errors)) {
            $first = reset($errors);
            throw new ValidationException((string) $first, $errors);
        }
    }

    private function reEvaluatePoliciesSafely(int $contractId): void
    {
        try {
            $service = $this->policyService ?? new ContractPolicyEvaluationService(
                pdo:                $this->pdo,
                contractRepository: $this->contractRepository,
                userRepository:     $this->userRepository,
                auditLogRepository: $this->auditLogRepository,
                clock:              $this->clock,
            );
            $service->evaluateContractById($contractId);
        } catch (Throwable) {
            // Best-Effort bei noch nicht migrierten Test-Umgebungen
        }
    }

    private function reEvaluateLinkedCisForContractSafely(int $contractId): void
    {
        try {
            $ciIds = [];
            foreach ($this->contractRepository->getLinkedAssets($contractId) as $asset) {
                if (isset($asset['id'])) {
                    $ciIds[] = (int) $asset['id'];
                }
            }
            if ($ciIds !== []) {
                $this->reEvaluateCiPoliciesSafely($ciIds);
            }
        } catch (Throwable) {
            // Best-Effort
        }
    }

    /**
     * @param list<int> $ciIds
     */
    private function reEvaluateCiPoliciesSafely(array $ciIds): void
    {
        if ($ciIds === []) {
            return;
        }
        try {
            $ciPolicyService = new CiPolicyEvaluationService(
                policyRepository: new \App\Repositories\CiPolicyRepository($this->pdo),
                cmdbRepository:   new \App\Repositories\CmdbRepository($this->pdo),
                auditLogger:      $this->auditLogRepository,
                pdo:              $this->pdo,
                clock:            $this->clock,
            );
            $ciPolicyService->evaluateCisByIds($ciIds);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne CMDB-Policy-Tabellen
        }
    }

    private function beginTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }
    }

    private function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
