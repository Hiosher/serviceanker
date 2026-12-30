<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\Contract\RecordAssetDisposalDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CiStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AssetDisposal;
use App\Repositories\AssetDisposalRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CmdbRepository;
use PDO;
use Throwable;

/**
 * Revisionssicherer Nachweis-Service für die Hardware- und Datenträgervernichtung nach DIN 66399 (F-033).
 *
 * Setzt das betroffene CMDB Configuration Item (`configuration_items`) atomar auf den
 * Status `CiStatus::DECOMMISSIONED`, speichert das Entsorgungszertifikat (Entsorgungsfachbetrieb,
 * DIN-66399-Schutzklasse/Sicherheitsstufe, Zertifikatsnummer) und schreibt den Audit-Log-Eintrag
 * in einer gemeinsamen Transaktion (Architekturregel 5).
 */
class AssetDisposalService
{
    private PDO $pdo;
    private AssetDisposalRepository $disposalRepository;
    private CmdbRepository $cmdbRepository;
    private AuditLogRepository $auditLogRepository;
    private ClockInterface $clock;

    public function __construct(
        ?PDO $pdo = null,
        ?AssetDisposalRepository $disposalRepository = null,
        ?CmdbRepository $cmdbRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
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
        $this->disposalRepository = $disposalRepository ?? new AssetDisposalRepository($this->pdo);
        $this->cmdbRepository     = $cmdbRepository ?? new CmdbRepository($this->pdo);
        $this->auditLogRepository = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->clock              = $clock ?? new SystemClock();
    }

    public function recordDisposal(
        RecordAssetDisposalDto $dto,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null
    ): AssetDisposal {
        $ci = $this->cmdbRepository->findById($dto->ciItemId);
        if ($ci === null) {
            throw new NotFoundException(Translator::trans('pdf.disposal.ci_not_found', ['id' => $dto->ciItemId]));
        }

        $existingDisposal = $this->disposalRepository->findByCiId($dto->ciItemId);
        if ($existingDisposal !== null) {
            throw new ValidationException(Translator::trans('pdf.disposal.already_disposed'), [
                'ci_item_id' => Translator::trans('pdf.disposal.already_disposed_field'),
            ]);
        }

        $this->validateDisposalData($dto->disposalCompany, $dto->certificateNumber, $dto->securityLevel);

        $this->beginTransaction();
        try {
            // 1. Status des CIs irreversibel auf decommissioned setzen & persönliche Zuweisung abschließen (F-126)
            $oldStatus = $ci->status;
            $this->cmdbRepository->updateStatus($dto->ciItemId, CiStatus::DECOMMISSIONED);

            $assignmentService = new CiAssignmentService($this->pdo, $this->cmdbRepository, null, null, $this->auditLogRepository, $this->clock);
            $assignmentService->closeActiveAssignmentForDecommissioning(
                ciId:        $dto->ciItemId,
                actorUserId: $actorUserId ?? $dto->disposedByUserId,
                ipAddress:   $ip,
                userAgent:   $ua,
            );

            // 2. Entsorgungsnachweis anlegen
            $id = $this->disposalRepository->insert($dto);
            $disposal = $this->disposalRepository->findById($id);

            if ($disposal === null) {
                throw new \RuntimeException(Translator::trans('pdf.disposal.load_after_insert_failed'));
            }

            // 3. Revisionssicherer Audit-Trail
            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId ?? $dto->disposedByUserId,
                entityType:  'configuration_item',
                entityId:    $dto->ciItemId,
                action:      'asset_disposed_din66399',
                oldValues:   [
                    'status' => $oldStatus->value,
                ],
                newValues:   [
                    'status'             => CiStatus::DECOMMISSIONED->value,
                    'disposal_id'        => $id,
                    'disposal_company'   => $dto->disposalCompany,
                    'security_level'     => $dto->securityLevel,
                    'certificate_number' => $dto->certificateNumber,
                    'disposal_date'      => $dto->disposalDate->format('Y-m-d'),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
            $this->reEvaluateCiPoliciesSafely($dto->ciItemId);
            return $disposal;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function getDisposalForCi(int $ciItemId): ?AssetDisposal
    {
        return $this->disposalRepository->findByCiId($ciItemId);
    }

    /**
     * @return list<AssetDisposal>
     */
    public function getAllDisposals(): array
    {
        return $this->disposalRepository->findAll();
    }

    private function validateDisposalData(string $company, string $certNum, string $secLevel): void
    {
        $errors = [];

        if (trim($company) === '') {
            $errors['disposal_company'] = Translator::trans('pdf.disposal.company_required');
        }

        if (trim($certNum) === '') {
            $errors['certificate_number'] = Translator::trans('pdf.disposal.certificate_required');
        }

        if (trim($secLevel) === '') {
            $errors['security_level'] = Translator::trans('pdf.disposal.security_level_required');
        }

        if (!empty($errors)) {
            $first = reset($errors);
            throw new ValidationException((string) $first, $errors);
        }
    }

    private function reEvaluateCiPoliciesSafely(int $ciId): void
    {
        try {
            $service = new CiPolicyEvaluationService(
                policyRepository: new CiPolicyRepository($this->pdo),
                cmdbRepository:   $this->cmdbRepository,
                auditLogger:      $this->auditLogRepository,
                pdo:              $this->pdo,
                clock:            $this->clock,
            );
            $service->evaluateCiById($ciId);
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
