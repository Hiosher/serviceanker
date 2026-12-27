<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateTargetImportTemplateDto;
use App\DTOs\CreateTargetSystemSnapshotDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateTargetImportTemplateDto;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmEntitlementMappingField;
use App\Enums\IrmUserMappingField;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\IrmTargetImportTemplate;
use App\Models\IrmTargetSystemSnapshot;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\UserRepository;
use App\Services\ImportExport\CsvParser;
use PDO;
use Throwable;

/**
 * Domänen-Service für Zielsystem-Import-Vorlagen, Stichtags-Snapshots und den 4-Zustände-Soll-Ist-Abgleich (F-041).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Korreliert importierte CSV-Ist-Bestände eines Zielsystems gegen das aktive Soll-Rechteprofil
 *   aus Stellen- und Direktzuweisungen (`CONFORM`, `UNAUTHORIZED`, `ORPHAN`, `MISSING`).
 * - Atomare Persistenz von Snapshots und Bereinigungsaktionen inkl. Append-Only Audit-Trail (Architekturregel 5 & 7).
 */
class IrmTargetSystemService
{
    public function __construct(
        protected PDO $pdo,
        protected IrmTargetSystemRepository $targetSystemRepo,
        protected IrmRepository $irmRepo,
        protected CmdbRepository $cmdbRepo,
        protected UserRepository $userRepo,
        protected AuditLoggerService $auditLogger,
        protected ClockInterface $clock,
        protected ?CsvParser $csvParser = null,
    ) {
        $this->csvParser = $csvParser ?? new CsvParser();
    }

    // =========================================================================
    // 1. IMPORT-VORLAGEN & STICHTAGS-SNAPSHOTS
    // =========================================================================

    /**
     * @return list<IrmTargetImportTemplate>
     */
    public function getTemplates(?int $ciId = null): array
    {
        return $this->targetSystemRepo->findTemplates($ciId);
    }

    public function getTemplate(int $id): ?IrmTargetImportTemplate
    {
        return $this->targetSystemRepo->findTemplateById($id);
    }

    public function createTemplate(
        CreateTargetImportTemplateDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmTargetImportTemplate {
        $name = trim($dto->name);
        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException('Der Name der Import-Vorlage darf nicht leer sein und maximal 150 Zeichen haben.');
        }

        if (trim($dto->userColumnName) === '') {
            throw new ValidationException('Bitte den Namen der Spalte für den Benutzer-Identifikator angeben.');
        }

        if (trim($dto->entitlementColumnName) === '') {
            throw new ValidationException('Bitte den Namen der Spalte für den Berechtigungs-Identifikator angeben.');
        }

        $id = $this->targetSystemRepo->insertTemplate($dto);

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'irm_target_import_template',
            entityId:    $id,
            action:      'irm_target_template_created',
            oldValues:   null,
            newValues:   [
                'name'               => $name,
                'ci_id'              => $dto->ciId,
                'user_mapping'       => $dto->userMappingField->value,
                'user_column'        => $dto->userColumnName,
                'entitlement_mapping'=> $dto->entitlementMappingField->value,
                'entitlement_column' => $dto->entitlementColumnName,
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        $template = $this->targetSystemRepo->findTemplateById($id);
        if ($template === null) {
            throw new NotFoundException("Erstellte Import-Vorlage #{$id} konnte nicht geladen werden.");
        }

        return $template;
    }

    public function updateTemplate(
        int $id,
        UpdateTargetImportTemplateDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmTargetImportTemplate {
        $existing = $this->targetSystemRepo->findTemplateById($id);
        if ($existing === null) {
            throw new NotFoundException("Import-Vorlage #{$id} nicht gefunden.");
        }

        $name = trim($dto->name);
        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException('Der Name der Import-Vorlage darf nicht leer sein.');
        }

        $this->targetSystemRepo->updateTemplate($id, $dto);

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'irm_target_import_template',
            entityId:    $id,
            action:      'irm_target_template_updated',
            oldValues:   [
                'name' => $existing->name,
                'user_column' => $existing->userColumnName,
                'entitlement_column' => $existing->entitlementColumnName,
            ],
            newValues:   [
                'name' => $name,
                'user_column' => $dto->userColumnName,
                'entitlement_column' => $dto->entitlementColumnName,
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return $this->targetSystemRepo->findTemplateById($id) ?? $existing;
    }

    public function deleteTemplate(
        int $id,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): void {
        $existing = $this->targetSystemRepo->findTemplateById($id);
        if ($existing === null) {
            throw new NotFoundException("Import-Vorlage #{$id} nicht gefunden.");
        }

        $this->targetSystemRepo->deleteTemplate($id);

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'irm_target_import_template',
            entityId:    $id,
            action:      'irm_target_template_deleted',
            oldValues:   ['name' => $existing->name],
            newValues:   null,
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));
    }

    /**
     * @return list<IrmTargetSystemSnapshot>
     */
    public function getSnapshots(?int $ciId = null): array
    {
        return $this->targetSystemRepo->findSnapshots($ciId);
    }

    public function getSnapshot(int $id): ?IrmTargetSystemSnapshot
    {
        return $this->targetSystemRepo->findSnapshotById($id);
    }

    /**
     * Importiert eine CSV-Datei mit Ist-Berechtigungen eines Zielsystems und erzeugt einen Stichtags-Snapshot.
     */
    public function importSnapshotFromCsv(
        int $ciId,
        ?int $templateId,
        string $name,
        string $snapshotDate,
        string $filename,
        string $filePath,
        int $importedByUserId,
        ?string $notes = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmTargetSystemSnapshot {
        $ci = $this->cmdbRepo->findById($ciId);
        if ($ci === null) {
            throw new NotFoundException("Anwendung / CI #{$ciId} nicht gefunden.");
        }

        $template = null;
        if ($templateId !== null && $templateId > 0) {
            $template = $this->targetSystemRepo->findTemplateById($templateId);
        }

        $userCol = $template?->userColumnName ?? 'email';
        $userMappingField = $template?->userMappingField ?? IrmUserMappingField::EMAIL;

        $entCol = $template?->entitlementColumnName ?? 'entitlement';
        $entMappingField = $template?->entitlementMappingField ?? IrmEntitlementMappingField::IDENTIFIER;

        $nameCol = $template?->accountNameColumn ?? 'name';
        $statusCol = $template?->accountStatusColumn ?? 'status';
        $validUntilCol = $template?->validUntilColumn ?? 'valid_until';

        // Größen- und Zeilenlimit gegen CSV-Memory-/DoS-Exhaustion (LOW-05)
        $maxSnapshotBytes = CsvParser::MAX_FILE_BYTES;
        $maxSnapshotRows = CsvParser::MAX_ROWS;
        if (is_file($filePath)) {
            $fileBytes = @filesize($filePath);
            if ($fileBytes === false || $fileBytes <= 0 || $fileBytes > $maxSnapshotBytes) {
                throw new ValidationException('Die CSV-Snapshot-Datei darf nicht leer sein und maximal 10 MB groß sein.');
            }
        }

        $parsed = $this->csvParser->parseFile($filePath);
        $headers = $parsed['headers'];
        $rows = $parsed['rows'];

        if (empty($rows)) {
            throw new ValidationException('Die hochgeladene Datei enthält keine Datenzeilen.');
        }
        if (count($rows) > $maxSnapshotRows) {
            throw new ValidationException("Die CSV-Snapshot-Datei überschreitet das Limit von {$maxSnapshotRows} Zeilen.");
        }

        // Benutzer-Cache vorbereiten für schnelles Mapping
        $allUsers = $this->userRepo->findAll();
        $userByEmail = [];
        $userByUsername = [];
        $userById = [];

        foreach ($allUsers as $u) {
            $userByEmail[strtolower(trim($u->email))] = $u->id;
            $userByUsername[strtolower(trim($u->username))] = $u->id;
            $userById[(string) $u->id] = $u->id;
        }

        // Berechtigungen des CI cachen
        $ciEntitlements = $this->irmRepo->findEntitlementsByCi($ciId);
        $entByIdentifier = [];
        $entByName = [];
        foreach ($ciEntitlements as $e) {
            $entByIdentifier[strtolower(trim($e->identifier))] = $e->id;
            $entByName[strtolower(trim($e->name))] = $e->id;
        }

        $records = [];
        foreach ($rows as $row) {
            // Flexible Spaltensuche (case-insensitive)
            $rawUser = '';
            $rawEnt = '';
            $rawName = null;
            $rawStatus = null;
            $rawValidUntil = null;

            foreach ($row as $col => $val) {
                $colLower = strtolower(trim($col));
                if ($colLower === strtolower($userCol) || ($rawUser === '' && in_array($colLower, ['email', 'mail', 'user', 'username', 'login', 'konto', 'userprincipalname']))) {
                    $rawUser = trim((string) $val);
                }
                if ($colLower === strtolower($entCol) || ($rawEnt === '' && in_array($colLower, ['entitlement', 'berechtigung', 'rolle', 'role', 'group', 'gruppe', 'identifier']))) {
                    $rawEnt = trim((string) $val);
                }
                if ($nameCol !== null && $colLower === strtolower($nameCol)) {
                    $rawName = trim((string) $val);
                }
                if ($statusCol !== null && $colLower === strtolower($statusCol)) {
                    $rawStatus = trim((string) $val);
                }
                if ($validUntilCol !== null && $colLower === strtolower($validUntilCol)) {
                    $rawValidUntil = trim((string) $val);
                }
            }

            if ($rawUser === '' || $rawEnt === '') {
                continue;
            }

            // Benutzer auflösen
            $matchedUserId = null;
            $rawUserNorm = strtolower($rawUser);
            if ($userMappingField === IrmUserMappingField::EMAIL && isset($userByEmail[$rawUserNorm])) {
                $matchedUserId = $userByEmail[$rawUserNorm];
            } elseif ($userMappingField === IrmUserMappingField::USERNAME && isset($userByUsername[$rawUserNorm])) {
                $matchedUserId = $userByUsername[$rawUserNorm];
            } elseif ($userMappingField === IrmUserMappingField::EMPLOYEE_ID && isset($userById[$rawUserNorm])) {
                $matchedUserId = $userById[$rawUserNorm];
            } else {
                // Fallbacks: E-Mail oder Username versuchen
                if (isset($userByEmail[$rawUserNorm])) {
                    $matchedUserId = $userByEmail[$rawUserNorm];
                } elseif (isset($userByUsername[$rawUserNorm])) {
                    $matchedUserId = $userByUsername[$rawUserNorm];
                }
            }

            // Berechtigung auflösen
            $matchedEntId = null;
            $rawEntNorm = strtolower($rawEnt);
            if ($entMappingField === IrmEntitlementMappingField::IDENTIFIER && isset($entByIdentifier[$rawEntNorm])) {
                $matchedEntId = $entByIdentifier[$rawEntNorm];
            } elseif ($entMappingField === IrmEntitlementMappingField::NAME && isset($entByName[$rawEntNorm])) {
                $matchedEntId = $entByName[$rawEntNorm];
            } else {
                // Fallback
                if (isset($entByIdentifier[$rawEntNorm])) {
                    $matchedEntId = $entByIdentifier[$rawEntNorm];
                } elseif (isset($entByName[$rawEntNorm])) {
                    $matchedEntId = $entByName[$rawEntNorm];
                }
            }

            $records[] = [
                'raw_user_identifier'        => $rawUser,
                'raw_entitlement_identifier' => $rawEnt,
                'raw_account_name'          => $rawName,
                'raw_account_status'        => $rawStatus,
                'raw_valid_until'           => $rawValidUntil,
                'matched_user_id'           => $matchedUserId,
                'matched_entitlement_id'     => $matchedEntId,
            ];
        }

        if (empty($records)) {
            throw new ValidationException("Keine gültigen Datensätze in der Datei gefunden. Bitte Spaltenzuordnung prüfen.");
        }

        $dto = new CreateTargetSystemSnapshotDto(
            ciId:             $ciId,
            importTemplateId: $templateId,
            name:             $name,
            snapshotDate:     $snapshotDate,
            filename:         $filename,
            notes:            $notes,
            records:          $records,
        );

        $this->pdo->beginTransaction();
        try {
            $snapshotId = $this->targetSystemRepo->insertSnapshot($dto, $importedByUserId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $importedByUserId,
                entityType:  'irm_target_system_snapshot',
                entityId:    $snapshotId,
                action:      'irm_target_snapshot_created',
                oldValues:   null,
                newValues:   [
                    'ci_id'         => $ciId,
                    'name'          => $name,
                    'snapshot_date' => $snapshotDate,
                    'total_records' => count($records),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $snapshot = $this->targetSystemRepo->findSnapshotById($snapshotId);
        if ($snapshot === null) {
            throw new NotFoundException("Snapshot #{$snapshotId} konnte nicht geladen werden.");
        }

        return $snapshot;
    }

    // =========================================================================
    // 2. SOLL-IST-ABGLEICH (4-ZUSTÄNDE-RECONCILIATION)
    // =========================================================================

    /**
     * Ermittelt alle Soll-Berechtigungen für ein CI:
     * 1. Aus aktiven Stellen von Mitarbeitern (`user_positions` -> `irm_position_entitlements`)
     * 2. Aus aktiven direkten Ausnahmen (`irm_user_entitlements` mit status = active)
     *
     * @return array<string, array{
     *     user_id: int,
     *     entitlement_id: int,
     *     user_entitlement_id: ?int,
     *     source_type: string
    /**
     * Ermittelt alle aktiven Soll-Berechtigungen für ein CI (inkl. optionaler Ausschlussliste
     * für Rechte, die in Phase 1 einer zweistufigen Kombi-Kampagne gerade entzogen wurden).
     *
     * @param array<string, true> $excludedKeys Schlüssel im Format "u{userId}_e{entitlementId}"
     * @return array<string, array{
     *     user_id: int,
     *     entitlement_id: int,
     *     user_entitlement_id: ?int,
     *     source_type: string
     * }> Key ist "u{userId}_e{entitlementId}"
     */
    public function getActiveSollMapForCi(int $ciId, array $excludedKeys = []): array
    {
        $map = [];

        // 1. Aus aktiven irm_user_entitlements (sowohl stellenbasiert als auch Direktzuweisungen)
        $activeUes = $this->irmRepo->findActiveUserEntitlementsByCi($ciId);
        foreach ($activeUes as $ue) {
            $key = "u{$ue->userId}_e{$ue->entitlementId}";
            if (isset($excludedKeys[$key])) {
                continue;
            }
            $map[$key] = [
                'user_id'             => $ue->userId,
                'entitlement_id'      => $ue->entitlementId,
                'user_entitlement_id' => $ue->id,
                'source_type'         => $ue->assignmentType->value,
            ];
        }

        // 2. Zusätzlich direkt prüfen, ob jemand laut aktiver Stelle Anrecht hat (SA-I01: portables :today statt CURRENT_DATE)
        $todayStr = $this->clock->now()->format('Y-m-d');
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT up.user_id, pe.entitlement_id
            FROM user_positions up
            JOIN irm_position_entitlements pe ON up.position_id = pe.position_id
            JOIN irm_entitlements e ON pe.entitlement_id = e.id
            WHERE e.ci_id = :ci_id
              AND (up.valid_until IS NULL OR up.valid_until >= :today_until)
              AND up.valid_from <= :today_from
        ");
        $stmt->execute([
            ':ci_id'       => $ciId,
            ':today_until' => $todayStr,
            ':today_from'  => $todayStr,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $r) {
            $uId = (int) $r['user_id'];
            $eId = (int) $r['entitlement_id'];
            $key = "u{$uId}_e{$eId}";
            if (isset($excludedKeys[$key])) {
                continue;
            }
            if (!isset($map[$key])) {
                $map[$key] = [
                    'user_id'             => $uId,
                    'entitlement_id'      => $eId,
                    'user_entitlement_id' => null,
                    'source_type'         => 'position_based',
                ];
            }
        }

        return $map;
    }

    /**
     * Führt den 4-Zustände-Abgleich zwischen Soll und Ist durch:
     * - UNAUTHORIZED (Ist ohne Soll / Wildwuchs)
     * - ORPHAN (Verwaistes Zielsystem-Konto)
     * - CONFORM (Soll = Ist)
     * - MISSING (Soll ohne Ist)
     *
     * @param array<string, true> $excludedSollKeys Optional in Phase 1 entzogene Schlüssel "u{uid}_e{eid}"
     * @return list<array{
     *     delta_status: IrmDeltaStatus,
     *     user_id: ?int,
     *     entitlement_id: ?int,
     *     user_entitlement_id: ?int,
     *     snapshot_item_id: ?int,
     *     target_user_identifier: ?string,
     *     target_entitlement_identifier: ?string,
     *     target_account_name: ?string
     * }>
     */
    public function reconcileSollIst(int $ciId, int $snapshotId): array
    {
        return $this->reconcileSollIstExcluding($ciId, $snapshotId, []);
    }

    /**
     * Wie `reconcileSollIst()`, schließt aber optional bereits in Phase 1 einer Kombi-Kampagne
     * entzogene Benutzer-Berechtigungs-Kombinationen (`"u{userId}_e{entitlementId}" => true`)
     * explizit aus der Soll-Menge aus (F-106).
     *
     * @param array<string, true> $excludedSollKeys
     * @return list<array{
     *     delta_status: IrmDeltaStatus,
     *     user_id: ?int,
     *     entitlement_id: ?int,
     *     user_entitlement_id: ?int,
     *     snapshot_item_id: ?int,
     *     target_user_identifier: ?string,
     *     target_entitlement_identifier: ?string,
     *     target_account_name: ?string
     * }>
     */
    public function reconcileSollIstExcluding(int $ciId, int $snapshotId, array $excludedSollKeys = []): array
    {
        $snapshot = $this->targetSystemRepo->findSnapshotById($snapshotId);
        if ($snapshot === null || $snapshot->ciId !== $ciId) {
            throw new NotFoundException("Snapshot #{$snapshotId} existiert nicht für dieses CI.");
        }

        $sollMap = $this->getActiveSollMapForCi($ciId, $excludedSollKeys);
        $snapshotItems = $this->targetSystemRepo->findSnapshotItems($snapshotId);

        $matchedSollKeys = [];
        $reconciled = [];

        foreach ($snapshotItems as $item) {
            // 1. Verwaistes Konto (Orphan)
            if ($item->matchedUserId === null) {
                $reconciled[] = [
                    'delta_status'                 => IrmDeltaStatus::ORPHAN,
                    'user_id'                      => null,
                    'entitlement_id'               => $item->matchedEntitlementId,
                    'user_entitlement_id'          => null,
                    'snapshot_item_id'             => $item->id,
                    'target_user_identifier'       => $item->rawUserIdentifier,
                    'target_entitlement_identifier'=> $item->rawEntitlementIdentifier,
                    'target_account_name'          => $item->rawAccountName,
                ];
                continue;
            }

            // 2. Hat der Benutzer ein Soll-Recht?
            $entId = $item->matchedEntitlementId;
            $sollKey = ($entId !== null) ? "u{$item->matchedUserId}_e{$entId}" : null;

            if ($sollKey !== null && isset($sollMap[$sollKey])) {
                // 3. Konform (Soll = Ist)
                $matchedSollKeys[$sollKey] = true;
                $sollData = $sollMap[$sollKey];

                $reconciled[] = [
                    'delta_status'                 => IrmDeltaStatus::CONFORM,
                    'user_id'                      => $item->matchedUserId,
                    'entitlement_id'               => $entId,
                    'user_entitlement_id'          => $sollData['user_entitlement_id'],
                    'snapshot_item_id'             => $item->id,
                    'target_user_identifier'       => $item->rawUserIdentifier,
                    'target_entitlement_identifier'=> $item->rawEntitlementIdentifier,
                    'target_account_name'          => $item->rawAccountName,
                ];
            } else {
                // 4. Unberechtigt / Wildwuchs (Ist ohne Soll)
                $reconciled[] = [
                    'delta_status'                 => IrmDeltaStatus::UNAUTHORIZED,
                    'user_id'                      => $item->matchedUserId,
                    'entitlement_id'               => $entId,
                    'user_entitlement_id'          => null,
                    'snapshot_item_id'             => $item->id,
                    'target_user_identifier'       => $item->rawUserIdentifier,
                    'target_entitlement_identifier'=> $item->rawEntitlementIdentifier,
                    'target_account_name'          => $item->rawAccountName,
                ];
            }
        }

        // 5. Fehlende Berechtigungen (Soll ohne Ist)
        foreach ($sollMap as $sKey => $sollData) {
            if (!isset($matchedSollKeys[$sKey])) {
                $reconciled[] = [
                    'delta_status'                 => IrmDeltaStatus::MISSING,
                    'user_id'                      => $sollData['user_id'],
                    'entitlement_id'               => $sollData['entitlement_id'],
                    'user_entitlement_id'          => $sollData['user_entitlement_id'],
                    'snapshot_item_id'             => null,
                    'target_user_identifier'       => null,
                    'target_entitlement_identifier'=> null,
                    'target_account_name'          => null,
                ];
            }
        }

        return $reconciled;
    }

    /**
     * Löscht einen Stichtags-Snapshot revisionssicher (SA-M05): blockiert das Löschen, sobald der
     * Snapshot von mindestens einer Rezertifizierungs-Kampagne referenziert wird, und schreibt Audit-Log.
     */
    public function deleteSnapshot(
        int $snapshotId,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/App',
    ): void {
        $snapshot = $this->targetSystemRepo->findSnapshotById($snapshotId);
        if ($snapshot === null) {
            throw new NotFoundException("Snapshot #{$snapshotId} nicht gefunden.");
        }

        if ($this->targetSystemRepo->countCampaignsReferencingSnapshot($snapshotId) > 0) {
            throw new ValidationException('Dieser Stichtags-Snapshot wird als Revisionsnachweis von mindestens einer Rezertifizierungs-Kampagne referenziert und darf nicht gelöscht werden.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->targetSystemRepo->deleteSnapshot($snapshotId);
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_target_system_snapshot',
                entityId:    $snapshotId,
                action:      'irm_target_snapshot_deleted',
                oldValues:   [
                    'ci_id'         => $snapshot->ciId,
                    'name'          => $snapshot->name,
                    'snapshot_date' => $snapshot->snapshotDate,
                    'total_records' => $snapshot->totalRecords,
                ],
                newValues:   null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
