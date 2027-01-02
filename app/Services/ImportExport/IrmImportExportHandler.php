<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Repositories\AuditLogRepository;
use PDO;

/**
 * Domänen-Handler für den Import und Export im Identity & Rights Management (IRM, F-019, F-041).
 *
 * Unterstützt zwei Entitätstypen:
 * - `org_position`: Organisatorische Stellen inkl. Auflösung übergeordneter Stellen (`supervisor_position_code`).
 * - `irm_entitlement`: Anwendungsberechtigungen inkl. CMDB-CI-Referenzauflösung (`ci_name` / `ci_number`),
 *   Risikoeinstufung (`IrmRiskLevel`) und Bereitstellungsweg (`IrmProvisioningType`).
 */
final class IrmImportExportHandler implements DomainImportExportHandlerInterface, DomainImportExportCapabilitiesInterface
{
    private bool $canManageTechnicalProvisioning = true;
    private bool $canManageInternalServiceAnker = false;

    public function __construct(
        private PDO $pdo,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock
    ) {}

    /**
     * Steuert, ob der ausführende Benutzer technische Bereitstellungswege (`ldap_group`, `webhook`)
     * und `provisioning_target` importieren oder ändern darf (SA-H08).
     */
    public function setCanManageTechnicalProvisioning(bool $allowed): void
    {
        $this->canManageTechnicalProvisioning = $allowed;
    }

    /**
     * Steuert, ob der ausführende Benutzer (ausschließlich `role_slug === 'admin'`) den internen
     * ServiceAnker-Provisionierungsweg (`internal_serviceanker`) importieren oder ändern darf (F-124).
     */
    public function setCanManageInternalServiceAnker(bool $allowed): void
    {
        $this->canManageInternalServiceAnker = $allowed;
    }

    // =========================================================================
    // 1. METADATEN, FELDSCHEMATA & IDENTIFIKATOR-AUFLÖSUNG
    // =========================================================================

    public function getDomain(): ImportExportDomain
    {
        return ImportExportDomain::IRM;
    }

    public function getSupportedEntities(): array
    {
        return [
            'org_position'    => 'Organisatorische Stellen',
            'irm_entitlement' => 'Berechtigungen (Entitlements)',
        ];
    }

    public function getAvailableFields(string $entityType): array
    {
        if ($entityType === 'org_position') {
            return [
                'code' => [
                    'label'         => 'Stellencode / Kürzel (z. B. POS-DEV-01)',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => true,
                ],
                'name' => [
                    'label'         => 'Bezeichnung der Stelle',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => false,
                ],
                'department' => [
                    'label'         => 'Abteilung / Bereich',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'description' => [
                    'label'         => 'Stellenbeschreibung / Aufgaben',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'supervisor_position_code' => [
                    'label'         => 'Kürzel der Vorgesetzten-Stelle',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'is_active' => [
                    'label'         => 'Aktiv (1 / Ja, 0 / Nein)',
                    'type'          => 'boolean',
                    'required'      => false,
                    'is_identifier' => false,
                ],
            ];
        }

        // irm_entitlement
        return [
            'identifier' => [
                'label'         => 'Technischer Bezeichner (z. B. sap_fi_gl_read)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => true,
            ],
            'name' => [
                'label'         => 'Bezeichnung der Berechtigung',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'ci_name' => [
                'label'         => 'Zugehöriges CI / Anwendung (Name oder CI-Nummer)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'description' => [
                'label'         => 'Beschreibung des Berechtigungsumfangs',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'risk_level' => [
                'label'         => 'Risikostufe (low, medium, high, critical)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => array_map(static fn(IrmRiskLevel $r) => $r->value, IrmRiskLevel::cases()),
            ],
            'provisioning_type' => [
                'label'         => 'Bereitstellungsweg (manual_ticket, ldap_group, script, webhook)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => array_map(static fn(IrmProvisioningType $p) => $p->value, IrmProvisioningType::cases()),
            ],
            'provisioning_target' => [
                'label'         => 'Bereitstellungsziel (z. B. CN=Finance-Read,OU=Groups)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'is_active' => [
                'label'         => 'Aktiv (1 / Ja, 0 / Nein)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
        ];
    }

    public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value, ?int $ciId = null): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $cleanVal = trim((string) $value);
        $params = [':val' => $cleanVal];

        if ($entityType === 'org_position') {
            if ($matchingKey === 'code') {
                $stmt = $this->pdo->prepare("SELECT id FROM `org_positions` WHERE `code` = :val LIMIT 1");
            } elseif ($matchingKey === 'name') {
                $stmt = $this->pdo->prepare("SELECT id FROM `org_positions` WHERE `name` = :val LIMIT 1");
            } else {
                return null;
            }
        } else {
            // irm_entitlement: bei bekannter ci_id zwingend auf dieselbe Anwendung scopen (SA-H08)
            $ciClause = '';
            if ($ciId !== null && $ciId > 0) {
                $ciClause = ' AND `ci_id` = :ci_id';
                $params[':ci_id'] = $ciId;
            }
            if ($matchingKey === 'identifier') {
                $stmt = $this->pdo->prepare("SELECT id FROM `irm_entitlements` WHERE `identifier` = :val{$ciClause} LIMIT 1");
            } elseif ($matchingKey === 'name') {
                $stmt = $this->pdo->prepare("SELECT id FROM `irm_entitlements` WHERE `name` = :val{$ciClause} LIMIT 1");
            } else {
                return null;
            }
        }

        $stmt->execute($params);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    // =========================================================================
    // 2. ZEILEN-VALIDIERUNG (STELLEN & BERECHTIGUNGEN)
    // =========================================================================

    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        if ($entityType === 'org_position') {
            return $this->validatePositionRow($data, $matchingKey, $mode);
        }

        return $this->validateEntitlementRow($data, $matchingKey, $mode);
    }

    private function validatePositionRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $code = trim((string) ($data['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));

        // Identifikator prüfen
        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('org_position', $matchingKey, trim((string) $data[$matchingKey]));
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            $errors[] = "Stelle mit Identifikator '{$code}' existiert bereits (Modus: Nur Neu).";
            return ValidationResultDto::error($errors, $data, $existingId);
        }

        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            $errors[] = "Stelle mit Identifikator '{$code}' existiert nicht (Modus: Nur Aktualisieren).";
            return ValidationResultDto::error($errors, $data, null);
        }

        if ($existingId === null && $code === '') {
            $errors[] = "Pflichtfeld 'code' fehlt.";
        }
        if ($existingId === null && $name === '') {
            $errors[] = "Pflichtfeld 'name' fehlt.";
        }

        if ($existingId === null) {
            $normalized['code'] = $code;
            $normalized['name'] = $name;
            $normalized['department'] = !empty($data['department']) ? trim((string) $data['department']) : null;
            $normalized['description'] = !empty($data['description']) ? trim((string) $data['description']) : null;
            $rawActive = $data['is_active'] ?? '1';
            $normalized['is_active'] = in_array(strtolower((string) $rawActive), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        } else {
            if ($code !== '') {
                $normalized['code'] = $code;
            }
            if ($name !== '') {
                $normalized['name'] = $name;
            }
            if (array_key_exists('department', $data)) {
                $normalized['department'] = trim((string) $data['department']) !== '' ? trim((string) $data['department']) : null;
            }
            if (array_key_exists('description', $data)) {
                $normalized['description'] = trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null;
            }
            if (array_key_exists('is_active', $data) && trim((string) $data['is_active']) !== '') {
                $normalized['is_active'] = in_array(strtolower(trim((string) $data['is_active'])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            }
        }

        // Vorgesetzten-Stelle auflösen inkl. Selbstreferenz- und Zyklenprüfung (SA-H08)
        if (array_key_exists('supervisor_position_code', $data)) {
            $supCode = trim((string) ($data['supervisor_position_code'] ?? ''));
            if ($supCode !== '') {
                $stmt = $this->pdo->prepare("SELECT id FROM `org_positions` WHERE `code` = :code LIMIT 1");
                $stmt->execute([':code' => $supCode]);
                $supId = $stmt->fetchColumn();
                if ($supId === false) {
                    $errors[] = "Vorgesetzten-Stelle mit Kürzel '{$supCode}' wurde nicht gefunden.";
                } else {
                    $supInt = (int) $supId;
                    if ($existingId !== null && $supInt === $existingId) {
                        $errors[] = 'Eine Stelle darf nicht sich selbst als Vorgesetzten-Stelle referenzieren.';
                    } elseif ($existingId !== null && $this->wouldCreateSupervisorCycle($existingId, $supInt)) {
                        $errors[] = "Zyklische Vorgesetzten-Beziehung für Stelle '{$supCode}' erkannt.";
                    } else {
                        $normalized['supervisor_position_id'] = $supInt;
                    }
                }
            } else {
                $normalized['supervisor_position_id'] = null;
            }
        } elseif ($existingId === null) {
            $normalized['supervisor_position_id'] = null;
        }

        if (!empty($errors)) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        $action = $existingId !== null ? 'update' : 'insert';
        return ValidationResultDto::success($action, $normalized, $existingId);
    }

    private function wouldCreateSupervisorCycle(int $positionId, int $proposedSupervisorId): bool
    {
        $visited = [$positionId => true];
        $current = $proposedSupervisorId;
        for ($depth = 0; $depth < 50 && $current > 0; $depth++) {
            if (isset($visited[$current])) {
                return true;
            }
            $visited[$current] = true;
            $stmt = $this->pdo->prepare("SELECT `supervisor_position_id` FROM `org_positions` WHERE `id` = :id LIMIT 1");
            $stmt->execute([':id' => $current]);
            $next = $stmt->fetchColumn();
            if ($next === false || $next === null || (int) $next <= 0) {
                return false;
            }
            $current = (int) $next;
        }

        return false;
    }

    private function validateEntitlementRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $identifier = trim((string) ($data['identifier'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));

        // CI zuerst auflösen, um bestehende Berechtigungen strikt innerhalb derselben Anwendung zu matchen (SA-H08)
        $resolvedCiId = null;
        $ciRef = trim((string) ($data['ci_name'] ?? ''));
        if ($ciRef !== '') {
            $stmt = $this->pdo->prepare("SELECT id FROM `configuration_items` WHERE `name` = :ci_name OR `ci_number` = :ci_num LIMIT 1");
            $stmt->execute([':ci_name' => $ciRef, ':ci_num' => $ciRef]);
            $ciId = $stmt->fetchColumn();
            if ($ciId === false) {
                $errors[] = "Zugehöriges CI/Anwendung '{$ciRef}' wurde nicht in der CMDB gefunden.";
            } else {
                $resolvedCiId = (int) $ciId;
            }
        }

        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('irm_entitlement', $matchingKey, trim((string) $data[$matchingKey]), $resolvedCiId);
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            $errors[] = "Berechtigung mit Identifikator '{$identifier}' existiert bereits (Modus: Nur Neu).";
            return ValidationResultDto::error($errors, $data, $existingId);
        }

        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            $errors[] = "Berechtigung mit Identifikator '{$identifier}' existiert nicht (Modus: Nur Aktualisieren).";
            return ValidationResultDto::error($errors, $data, null);
        }

        if ($existingId === null) {
            if ($identifier === '') {
                $errors[] = "Pflichtfeld 'identifier' fehlt.";
            }
            if ($name === '') {
                $errors[] = "Pflichtfeld 'name' fehlt.";
            }
            if ($ciRef === '') {
                $errors[] = "Pflichtfeld 'ci_name' (Zugehörige Anwendung in CMDB) fehlt.";
            } elseif ($resolvedCiId !== null) {
                $normalized['ci_id'] = $resolvedCiId;
            }
        }

        // Bestehende Berechtigungsdaten bei Update prüfen (CI-Sperre + Schutz für internal_serviceanker)
        $existingProvType = null;
        $effectiveCiId = $resolvedCiId;
        if ($existingId !== null) {
            // SA-H08: Umhängen von ci_id bestehender Berechtigungen verhindern
            $stmtCiCheck = $this->pdo->prepare("SELECT `ci_id` FROM `irm_entitlements` WHERE `id` = :id LIMIT 1");
            $stmtCiCheck->execute([':id' => $existingId]);
            $existingCiId = $stmtCiCheck->fetchColumn();
            if ($existingCiId !== false) {
                $existingCiInt = (int) $existingCiId;
                if ($effectiveCiId === null && $existingCiInt > 0) {
                    $effectiveCiId = $existingCiInt;
                }
                if ($resolvedCiId !== null && $existingCiInt > 0 && $existingCiInt !== $resolvedCiId) {
                    $errors[] = 'Die CI-Zuordnung einer bestehenden Berechtigung darf per Import nicht geändert werden.';
                }
            }

            $stmtProvCheck = $this->pdo->prepare("SELECT `provisioning_type` FROM `irm_entitlements` WHERE `id` = :id LIMIT 1");
            $stmtProvCheck->execute([':id' => $existingId]);
            $existingProvRaw = $stmtProvCheck->fetchColumn();
            if ($existingProvRaw !== false && is_string($existingProvRaw)) {
                $existingProvType = $existingProvRaw;
            }
        }

        // Risikostufe: bei Update ungemappte Spalten niemals still auf 'low' zurücksetzen (SA-H08)
        if ($existingId === null || (array_key_exists('risk_level', $data) && trim((string) $data['risk_level']) !== '')) {
            $rawRisk = strtolower(trim((string) ($data['risk_level'] ?? 'low')));
            $riskEnum = IrmRiskLevel::tryFrom($rawRisk);
            if ($riskEnum === null) {
                $errors[] = "Ungültige Risikostufe '{$rawRisk}'. Erlaubt: low, medium, high, critical.";
            } else {
                $normalized['risk_level'] = $riskEnum->value;
            }
        }

        // Bereitstellungsweg & Provisionierungsziel: technische Ziele nur mit irm.entitlements.manage / irm.admin (SA-H08),
        // `internal_serviceanker` strikt nur für Systemadministratoren (`role_slug === 'admin'`, F-124).
        $effectiveProvType = $existingProvType ?? IrmProvisioningType::MANUAL_TICKET->value;
        if ($existingId === null || (array_key_exists('provisioning_type', $data) && trim((string) $data['provisioning_type']) !== '')) {
            $rawProv = strtolower(trim((string) ($data['provisioning_type'] ?? 'manual_ticket')));
            $provEnum = IrmProvisioningType::tryFrom($rawProv);
            if ($provEnum === null) {
                $errors[] = "Ungültiger Bereitstellungsweg '{$rawProv}'. Erlaubt: manual_ticket, ldap_group, webhook, internal_serviceanker.";
            } elseif ($provEnum === IrmProvisioningType::INTERNAL_SERVICEANKER && !$this->canManageInternalServiceAnker) {
                $errors[] = "Für den Bereitstellungsweg 'internal_serviceanker' ist die Systemadministrator-Rolle (admin) erforderlich.";
            } elseif ($provEnum !== IrmProvisioningType::MANUAL_TICKET && !$this->canManageTechnicalProvisioning) {
                $errors[] = "Für den technischen Bereitstellungsweg '{$provEnum->value}' fehlt die Berechtigung irm.entitlements.manage oder irm.admin.";
            } else {
                $normalized['provisioning_type'] = $provEnum->value;
                $effectiveProvType = $provEnum->value;
            }
        }

        if ($existingProvType === IrmProvisioningType::INTERNAL_SERVICEANKER->value && !$this->canManageInternalServiceAnker) {
            $errors[] = "Bestehende ServiceAnker-Berechtigungen ('internal_serviceanker') dürfen ausschließlich durch Systemadministratoren geändert werden.";
        }

        if (array_key_exists('provisioning_target', $data)) {
            $provTarget = trim((string) ($data['provisioning_target'] ?? ''));
            if ($provTarget !== '' && !$this->canManageTechnicalProvisioning) {
                $errors[] = 'Für das Setzen oder Ändern von provisioning_target fehlt die Berechtigung irm.entitlements.manage oder irm.admin.';
            } else {
                $normalized['provisioning_target'] = $provTarget !== '' ? $provTarget : null;
            }
        } elseif ($existingId === null) {
            $normalized['provisioning_target'] = null;
        }

        if ($effectiveProvType === IrmProvisioningType::INTERNAL_SERVICEANKER->value && $this->canManageInternalServiceAnker) {
            $internalValidation = $this->validateInternalServiceAnkerRow(
                ciId:               $effectiveCiId,
                provisioningTarget: isset($normalized['provisioning_target']) && is_string($normalized['provisioning_target'])
                    ? $normalized['provisioning_target']
                    : null,
                identifier:         $identifier,
            );
            if ($internalValidation['error'] !== null) {
                $errors[] = $internalValidation['error'];
            } else {
                $normalized['provisioning_target'] = $internalValidation['canonical_target'];
                $normalized['provisioning_connector_id'] = $internalValidation['connector_id'];
            }
        }

        if ($existingId === null) {
            $normalized['identifier'] = $identifier;
            $normalized['name'] = $name;
            $normalized['description'] = !empty($data['description']) ? trim((string) $data['description']) : null;
            $rawActive = $data['is_active'] ?? '1';
            $normalized['is_active'] = in_array(strtolower((string) $rawActive), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        } else {
            if ($identifier !== '') {
                $normalized['identifier'] = $identifier;
            }
            if ($name !== '') {
                $normalized['name'] = $name;
            }
            if (array_key_exists('description', $data)) {
                $normalized['description'] = trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null;
            }
            if (array_key_exists('is_active', $data) && trim((string) $data['is_active']) !== '') {
                $normalized['is_active'] = in_array(strtolower(trim((string) $data['is_active'])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            }
        }

        if (!empty($errors)) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        $action = $existingId !== null ? 'update' : 'insert';
        return ValidationResultDto::success($action, $normalized, $existingId);
    }

    // =========================================================================
    // 3. PERSISTENZ (INSERT / UPDATE) & DATENEXPORT
    // =========================================================================

    public function executeInsert(string $entityType, array $data, int $userId): int
    {
        $nowStr = $this->clock->now()->format('Y-m-d H:i:s');

        if ($entityType === 'org_position') {
            $stmt = $this->pdo->prepare("
                INSERT INTO `org_positions` (
                    `name`, `code`, `description`, `department`,
                    `supervisor_position_id`, `is_active`, `created_at`, `updated_at`
                ) VALUES (
                    :name, :code, :description, :department,
                    :supervisor_position_id, :is_active, :created_at, :updated_at
                )
            ");
            $stmt->execute([
                ':name'                   => $data['name'],
                ':code'                   => $data['code'],
                ':description'            => $data['description'] ?? null,
                ':department'             => $data['department'] ?? null,
                ':supervisor_position_id' => $data['supervisor_position_id'] ?? null,
                ':is_active'              => $data['is_active'] ?? 1,
                ':created_at'             => $nowStr,
                ':updated_at'             => $nowStr,
            ]);

            $newId = (int) $this->pdo->lastInsertId();

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $userId,
                    entityType: 'org_position',
                    entityId: $newId,
                    action: 'imported_insert',
                    oldValues: null,
                    newValues: $data
                ),
                $this->clock->now()
            );

            return $newId;
        }

        // irm_entitlement
        $hasConnectorId = array_key_exists('provisioning_connector_id', $data) && $data['provisioning_connector_id'] !== null;
        $isAuto = ($data['provisioning_type'] ?? '') !== IrmProvisioningType::MANUAL_TICKET->value ? 1 : 0;

        if ($hasConnectorId) {
            $stmt = $this->pdo->prepare("
                INSERT INTO `irm_entitlements` (
                    `ci_id`, `name`, `identifier`, `description`,
                    `risk_level`, `is_auto_provisionable`, `provisioning_type`,
                    `provisioning_target`, `provisioning_connector_id`, `is_active`, `created_at`, `updated_at`
                ) VALUES (
                    :ci_id, :name, :identifier, :description,
                    :risk_level, :is_auto_provisionable, :provisioning_type,
                    :provisioning_target, :provisioning_connector_id, :is_active, :created_at, :updated_at
                )
            ");
            $stmt->execute([
                ':ci_id'                     => $data['ci_id'],
                ':name'                      => $data['name'],
                ':identifier'                => $data['identifier'],
                ':description'               => $data['description'] ?? null,
                ':risk_level'                => $data['risk_level'] ?? IrmRiskLevel::LOW->value,
                ':is_auto_provisionable'     => $isAuto,
                ':provisioning_type'         => $data['provisioning_type'] ?? IrmProvisioningType::MANUAL_TICKET->value,
                ':provisioning_target'       => $data['provisioning_target'] ?? null,
                ':provisioning_connector_id' => (int) $data['provisioning_connector_id'],
                ':is_active'                 => $data['is_active'] ?? 1,
                ':created_at'                => $nowStr,
                ':updated_at'                => $nowStr,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO `irm_entitlements` (
                    `ci_id`, `name`, `identifier`, `description`,
                    `risk_level`, `is_auto_provisionable`, `provisioning_type`,
                    `provisioning_target`, `is_active`, `created_at`, `updated_at`
                ) VALUES (
                    :ci_id, :name, :identifier, :description,
                    :risk_level, :is_auto_provisionable, :provisioning_type,
                    :provisioning_target, :is_active, :created_at, :updated_at
                )
            ");
            $stmt->execute([
                ':ci_id'                 => $data['ci_id'],
                ':name'                  => $data['name'],
                ':identifier'            => $data['identifier'],
                ':description'           => $data['description'] ?? null,
                ':risk_level'            => $data['risk_level'] ?? IrmRiskLevel::LOW->value,
                ':is_auto_provisionable' => $isAuto,
                ':provisioning_type'     => $data['provisioning_type'] ?? IrmProvisioningType::MANUAL_TICKET->value,
                ':provisioning_target'   => $data['provisioning_target'] ?? null,
                ':is_active'             => $data['is_active'] ?? 1,
                ':created_at'            => $nowStr,
                ':updated_at'            => $nowStr,
            ]);
        }

        $newId = (int) $this->pdo->lastInsertId();

        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $userId,
                entityType: 'irm_entitlement',
                entityId: $newId,
                action: 'imported_insert',
                oldValues: null,
                newValues: $data
            ),
            $this->clock->now()
        );

        return $newId;
    }

    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void
    {
        $nowStr = $this->clock->now()->format('Y-m-d H:i:s');

        if ($entityType === 'org_position') {
            $stmtOld = $this->pdo->prepare("SELECT * FROM `org_positions` WHERE id = :id LIMIT 1");
            $stmtOld->execute([':id' => $id]);
            $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

            $fields = [];
            $params = [':id' => $id];

            foreach (['name', 'code', 'description', 'department', 'supervisor_position_id', 'is_active'] as $col) {
                if (array_key_exists($col, $data)) {
                    $fields[] = "`{$col}` = :{$col}";
                    $params[":{$col}"] = $data[$col];
                }
            }

            $fields[] = "`updated_at` = :updated_at";
            $params[':updated_at'] = $nowStr;

            $sql = "UPDATE `org_positions` SET " . implode(', ', $fields) . " WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $userId,
                    entityType: 'org_position',
                    entityId: $id,
                    action: 'imported_update',
                    oldValues: $oldRow ?: null,
                    newValues: $data
                ),
                $this->clock->now()
            );

            return;
        }

        // irm_entitlement
        $stmtOld = $this->pdo->prepare("SELECT * FROM `irm_entitlements` WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

        $fields = [];
        $params = [':id' => $id];

        // SA-H08: ci_id ist beim Update unveränderlich; is_auto_provisionable wird synchron mitgeführt
        foreach (['name', 'identifier', 'description', 'risk_level', 'provisioning_type', 'provisioning_target', 'provisioning_connector_id', 'is_active'] as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "`{$col}` = :{$col}";
                $params[":{$col}"] = $data[$col];
            }
        }
        if (array_key_exists('provisioning_type', $data)) {
            $fields[] = "`is_auto_provisionable` = :is_auto_provisionable";
            $params[':is_auto_provisionable'] = ($data['provisioning_type'] !== IrmProvisioningType::MANUAL_TICKET->value) ? 1 : 0;
        }

        $fields[] = "`updated_at` = :updated_at";
        $params[':updated_at'] = $nowStr;

        $sql = "UPDATE `irm_entitlements` SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $userId,
                entityType: 'irm_entitlement',
                entityId: $id,
                action: 'imported_update',
                oldValues: $oldRow ?: null,
                newValues: $data
            ),
            $this->clock->now()
        );
    }

    public function getExportData(string $entityType, ?array $filters = null): array
    {
        $params = [];
        if ($entityType === 'org_position') {
            $sql = "
                SELECT p.code, p.name, p.department, p.description,
                       sup.code as supervisor_position_code,
                       p.is_active, p.created_at, p.updated_at
                FROM `org_positions` p
                LEFT JOIN `org_positions` sup ON p.supervisor_position_id = sup.id
                WHERE 1=1
            ";
            if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
                $sql .= " AND p.is_active = :is_active";
                $params[':is_active'] = in_array(strtolower((string) $filters['is_active']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            }
            if (!empty($filters['department'])) {
                $deptNeedle = '%' . strtr(trim((string) $filters['department']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $sql .= " AND p.department LIKE :dept ESCAPE '!'";
                $params[':dept'] = $deptNeedle;
            }
            if (!empty($filters['search'])) {
                $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $sql .= " AND (p.code LIKE :q1 ESCAPE '!' OR p.name LIKE :q2 ESCAPE '!' OR p.department LIKE :q3 ESCAPE '!')";
                $params[':q1'] = $needle;
                $params[':q2'] = $needle;
                $params[':q3'] = $needle;
            }
            $sql .= " ORDER BY p.code ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $rows[] = $row;
            }
            return $rows;
        }

        $sql = "
            SELECT e.identifier, e.name, ci.name as ci_name, e.description,
                   e.risk_level, e.provisioning_type, e.provisioning_target,
                   e.is_active, e.created_at, e.updated_at
            FROM `irm_entitlements` e
            LEFT JOIN `configuration_items` ci ON e.ci_id = ci.id
            WHERE 1=1
        ";
        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $sql .= " AND e.is_active = :is_active";
            $params[':is_active'] = in_array(strtolower((string) $filters['is_active']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        }
        if (!empty($filters['risk_level'])) {
            $sql .= " AND e.risk_level = :risk_level";
            $params[':risk_level'] = trim((string) $filters['risk_level']);
        }
        if (!empty($filters['provisioning_type'])) {
            $sql .= " AND e.provisioning_type = :provisioning_type";
            $params[':provisioning_type'] = trim((string) $filters['provisioning_type']);
        }
        if (!empty($filters['search'])) {
            $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (e.identifier LIKE :q1 ESCAPE '!' OR e.name LIKE :q2 ESCAPE '!' OR ci.name LIKE :q3 ESCAPE '!')";
            $params[':q1'] = $needle;
            $params[':q2'] = $needle;
            $params[':q3'] = $needle;
        }
        $sql .= " ORDER BY e.identifier ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function getExportFilterDefinitions(string $entityType): array
    {
        if ($entityType === 'org_position') {
            return [
                'is_active' => [
                    'label'   => 'Aktiv-Status',
                    'type'    => 'select',
                    'options' => ['1' => 'Aktiv', '0' => 'Inaktiv'],
                ],
                'department' => [
                    'label'       => 'Abteilung',
                    'type'        => 'text',
                    'placeholder' => 'z. B. Finanzen oder IT',
                ],
                'search' => [
                    'label'       => 'Suchbegriff (Kürzel, Bezeichnung, Abteilung)',
                    'type'        => 'text',
                    'placeholder' => 'z. B. POS-IT',
                ],
            ];
        }

        $riskOptions = [];
        foreach (IrmRiskLevel::cases() as $r) {
            $riskOptions[$r->value] = $r->label();
        }
        $provOptions = [];
        foreach (IrmProvisioningType::cases() as $p) {
            $provOptions[$p->value] = $p->label();
        }

        return [
            'is_active' => [
                'label'   => 'Aktiv-Status',
                'type'    => 'select',
                'options' => ['1' => 'Aktiv', '0' => 'Inaktiv'],
            ],
            'risk_level' => [
                'label'   => 'Risikostufe',
                'type'    => 'select',
                'options' => $riskOptions,
            ],
            'provisioning_type' => [
                'label'   => 'Bereitstellungsweg',
                'type'    => 'select',
                'options' => $provOptions,
            ],
            'search' => [
                'label'       => 'Suchbegriff (Bezeichner, Name, Anwendung)',
                'type'        => 'text',
                'placeholder' => 'z. B. SAP oder role:',
            ],
        ];
    }

    public function getSampleRows(string $entityType): array
    {
        if ($entityType === 'org_position') {
            return [
                [
                    'code'                     => 'POS-IT-LEAD',
                    'name'                     => 'Leitung IT-Betrieb',
                    'department'               => 'IT',
                    'description'              => 'Fachliche und disziplinarische Leitung des IT-Betriebs',
                    'supervisor_position_code' => '',
                    'is_active'                => '1',
                ],
                [
                    'code'                     => 'POS-IT-ADM-01',
                    'name'                     => 'Systemadministrator',
                    'department'               => 'IT',
                    'description'              => 'Betrieb der zentralen Server- und Netzwerkinfrastruktur',
                    'supervisor_position_code' => 'POS-IT-LEAD',
                    'is_active'                => '1',
                ],
            ];
        }

        return [
            [
                'identifier'          => 'erp_fi_read',
                'name'                => 'ERP Finanzen (Lesend)',
                'ci_name'             => 'ERP-Kernsystem',
                'description'         => 'Lesezugriff auf Buchungsjournale und Auswertungen',
                'risk_level'          => 'low',
                'provisioning_type'   => 'manual_ticket',
                'provisioning_target' => '',
                'is_active'           => '1',
            ],
            [
                'identifier'          => 'erp_fi_post',
                'name'                => 'ERP Finanzen (Buchen)',
                'ci_name'             => 'ERP-Kernsystem',
                'description'         => 'Erfassung und Buchung von Kreditorenbelegen',
                'risk_level'          => 'high',
                'provisioning_type'   => 'manual_ticket',
                'provisioning_target' => '',
                'is_active'           => '1',
            ],
        ];
    }

    public function getFieldAliases(string $entityType): array
    {
        if ($entityType === 'org_position') {
            return [
                'code'                     => ['kuerzel', 'stellencode', 'stellennummer', 'pos_code', 'position_code', 'id'],
                'name'                     => ['bezeichnung', 'stellenbezeichnung', 'stelle', 'title', 'position_name'],
                'department'               => ['abteilung', 'bereich', 'fachbereich', 'org_unit', 'oe'],
                'description'              => ['beschreibung', 'aufgaben', 'details', 'notes'],
                'supervisor_position_code' => ['vorgesetzter', 'vorgesetzten_stelle', 'parent_code', 'parent_position', 'supervisor'],
                'is_active'                => ['aktiv', 'active', 'status'],
            ];
        }

        return [
            'identifier'          => ['bezeichner', 'tech_id', 'key', 'slug', 'entitlement_key', 'recht_id'],
            'name'                => ['bezeichnung', 'berechtigung', 'rolle', 'entitlement_name', 'title'],
            'ci_name'             => ['anwendung', 'system', 'ci', 'ci_number', 'ci_nummer', 'application', 'app'],
            'description'         => ['beschreibung', 'umfang', 'details', 'notes'],
            'risk_level'          => ['risiko', 'risikostufe', 'risk', 'kritikalitaet'],
            'provisioning_type'   => ['bereitstellungsweg', 'provisionierung', 'channel', 'provisioning'],
            'provisioning_target' => ['bereitstellungsziel', 'ziel', 'ldap_gruppe', 'target', 'dn'],
            'is_active'           => ['aktiv', 'active', 'status'],
        ];
    }

    public function getDefaultMatchingKey(string $entityType): ?string
    {
        return $entityType === 'org_position' ? 'code' : 'identifier';
    }

    /**
     * Validiert CI-Bindung und kanonisches Ziel für eine importierte `internal_serviceanker`-Zeile (F-124).
     *
     * @return array{error: ?string, connector_id: ?int, canonical_target: ?string}
     */
    private function validateInternalServiceAnkerRow(
        ?int $ciId,
        ?string $provisioningTarget,
        string $identifier,
    ): array {
        $connRepo = new \App\Repositories\IrmProvisioningConnectorRepository($this->pdo);
        $systemConnector = $connRepo->findInternalServiceAnker();
        if ($systemConnector === null || $systemConnector->ciId === null || $systemConnector->ciId <= 0) {
            return [
                'error'            => 'Der integrierte ServiceAnker-Konnektor muss zuerst an ein CMDB-CI gebunden werden.',
                'connector_id'     => null,
                'canonical_target' => null,
            ];
        }

        if ($ciId === null || $ciId !== $systemConnector->ciId) {
            return [
                'error'            => sprintf(
                    "Berechtigungen mit 'internal_serviceanker' dürfen nur für das am System-Konnektor gebundene CI (%s) angelegt werden.",
                    (string) ($systemConnector->ciName ?? ('#' . $systemConnector->ciId))
                ),
                'connector_id'     => null,
                'canonical_target' => null,
            ];
        }

        $rawTarget = $provisioningTarget !== null && trim($provisioningTarget) !== ''
            ? trim($provisioningTarget)
            : trim($identifier);

        try {
            $roleRepo = new \App\Repositories\RoleRepository($this->pdo);
            $permRepo = new \App\Repositories\PermissionRepository($this->pdo);
            $auditLogger = new \App\Services\AuditLoggerService($this->auditLogRepository, $this->clock);
            $roleService = new \App\Services\RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);
            $svc = new \App\Services\IrmServiceAnkerConnectorService(
                pdo:                     $this->pdo,
                connectorRepository:     $connRepo,
                irmRepository:           new \App\Repositories\IrmRepository($this->pdo),
                targetSystemRepository:  new \App\Repositories\IrmTargetSystemRepository($this->pdo),
                cmdbRepository:          new \App\Repositories\CmdbRepository($this->pdo),
                userRepository:          new \App\Repositories\UserRepository($this->pdo),
                roleRepository:          $roleRepo,
                serviceCenterRepository: new \App\Repositories\ServiceCenterRepository($this->pdo),
                customGroupRepository:   new \App\Repositories\CustomGroupRepository($this->pdo),
                roleService:             $roleService,
                auditLogger:             $auditLogger,
                clock:                   $this->clock,
            );
            $validated = $svc->validateTargetOrFail($rawTarget, allowPrivilegedRoles: true);

            return [
                'error'            => null,
                'connector_id'     => $systemConnector->id,
                'canonical_target' => $validated['canonical'],
            ];
        } catch (\Throwable $e) {
            return [
                'error'            => $e->getMessage(),
                'connector_id'     => null,
                'canonical_target' => null,
            ];
        }
    }
}
