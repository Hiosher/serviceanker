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
use App\Repositories\ContractRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für das IT-Vertrags- und Lizenzlaufzeit-Management (F-031).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Verwaltet Wartungs-, Lizenz-, Leasing- und Cloud-Verträge (`Contract`) sowie deren
 *   Verknüpfungen zu CMDB-Assets (`contract_asset_links`).
 * - Prüft im Rahmen des täglichen Cronjobs (`checkApproachingDeadlines`) aktive Verträge auf
 *   Kündigungsstichtage in exakt 90, 60 und 30 Tagen.
 * - Verhindert doppelte Fristenwarnungen am selben Tag durch deterministische `Message-ID`-Header
 *   (`<contract-alert-{id}-{days}days-{Ymd}@serviceanker.local>`) in Verbindung mit `INSERT IGNORE` auf `mail_queue`.
 */
class ContractService
{
    private PDO $pdo;
    private ContractRepository $contractRepository;
    private AuditLogRepository $auditLogRepository;
    private UserRepository $userRepository;
    private ClockInterface $clock;
    private DateTimeZone $utc;

    public function __construct(
        ?PDO $pdo = null,
        ?ContractRepository $contractRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?UserRepository $userRepository = null,
        ?ClockInterface $clock = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo                = $resolvedPdo ?? new PDO('sqlite::memory:');
        $this->contractRepository = $contractRepository ?? new ContractRepository($this->pdo);
        $this->auditLogRepository = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->userRepository     = $userRepository ?? new UserRepository($this->pdo);
        $this->clock              = $clock ?? new SystemClock();
        $this->utc                = new DateTimeZone('UTC');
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
            $id = $this->contractRepository->insert($dto);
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
                    'status'          => $contract->status->value,
                    'start_date'      => $contract->startDate->format('Y-m-d'),
                    'end_date'        => $contract->endDate?->format('Y-m-d'),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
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
            $this->contractRepository->update($dto);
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
                    'status'          => $existing->status->value,
                    'end_date'        => $existing->endDate?->format('Y-m-d'),
                ],
                newValues:   [
                    'contract_number' => $updated->contractNumber,
                    'title'           => $updated->title,
                    'status'          => $updated->status->value,
                    'end_date'        => $updated->endDate?->format('Y-m-d'),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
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
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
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
    ): array {
        return $this->contractRepository->findAll($status, $type, $search, $limit, $offset);
    }

    public function countContracts(?ContractStatus $status = null, ?ContractType $type = null, ?string $search = null): int
    {
        return $this->contractRepository->countAll($status, $type, $search);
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

            $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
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
