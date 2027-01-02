<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AppVersion;
use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\Session;
use App\DTOs\DataPackageEntityPreviewDto;
use App\DTOs\DataPackageExecutionRequestDto;
use App\DTOs\DataPackageExecutionResultDto;
use App\DTOs\DataPackageExportRequestDto;
use App\DTOs\DataPackagePreviewResultDto;
use App\DTOs\ExportDocumentDto;
use App\DTOs\ImportRowPreviewDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\DataAccessAction;
use App\Enums\DataPackageFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportJobStatus;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use App\Exceptions\AuthorizationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\ImportJobRepository;
use App\Services\ImportExport\ActorScopedImportExportHandlerInterface;
use App\Services\ImportExport\DataPackageArchiveCodec;
use App\Services\ImportExport\DomainImportExportCapabilitiesInterface;
use App\Services\ImportExport\DomainImportExportHandlerInterface;
use App\Services\ImportExport\ImportExportRegistry;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Orchestrierungs-Service für fachbereichsübergreifende Datenpakete (Cross-Domain Data Packages / Bundles, F-136).
 *
 * Verantwortlichkeiten & Sicherheits-Invarianten:
 * - Verwaltet die kanonische 16-stufige topologische Abhängigkeitsreihenfolge über alle 7 Domänen,
 *   sodass Referenzen (Standorte → Benutzer → Gruppen → Service-Center → Stellen → CMDB/Topologie →
 *   Verträge/Lizenzen → IRM-Berechtigungen/Soll-Ist → Wissensdatenbank) in einem Lauf aufgelöst werden.
 * - Bietet 5 kuratierte 1-Klick-Presets, freie Zielobjekt-Auswahl sowie 1-Klick-Musterpakete als ZIP oder JSON.
 * - Erzwingt Fail-Closed-Zielobjekt-Berechtigungen (`DataAccessPolicyService`), aktive Systemmodule,
 *   Revisor-Schreibsperre, Akteur-Scoping für vertrauliche Service-Center (`ActorScopedImportExportHandlerInterface`)
 *   und IRM-Konnektor-/4AP-Grenzen für JEDES einzelne Zielobjekt im Paket.
 * - Führt den paketweiten Dry-Run (`previewPackage`) innerhalb einer garantiert per `rollBack()` zurückgerollten
 *   Transaktion (inkl. Zeilen-Savepoints) aus, sodass paketinterne Quer-Referenzen realitätsgetreu ohne
 *   Datenbankänderung geprüft werden.
 * - Führt geprüfte Pakete (`executePackage`) per benutzergebundenem, atomar gelocktem Staging-Token (`SA-M18`)
 *   entweder vollständig atomar (`ROLLBACK_ON_ERROR`) oder zeilenweise fehlertolerant (`SKIP_ERRORS`) aus und
 *   historisiert jede Entität in `import_jobs` sowie das Gesamtpaket in `audit_logs`.
 */
final class DataPackageService
{
    /**
     * Verbindliche azyklische Abhängigkeitsreihenfolge über alle 16 Zielobjekte (F-136).
     * Jede Fremdreferenz zeigt strikt auf eine frühere Position in dieser Liste.
     *
     * @var list<string>
     */
    public const TOPOLOGICAL_ORDER = [
        'locations:location',
        'users:user',
        'users:custom_group',
        'service_desk:service_center',
        'service_desk:ticket_category',
        'service_desk:canned_response',
        'irm:org_position',
        'irm:user_position',
        'cmdb:configuration_item',
        'cmdb:ci_relationship',
        'contracts:contract',
        'contracts:software_license',
        'irm:irm_entitlement',
        'irm:position_entitlement',
        'irm:irm_user_entitlement',
        'knowledge:kb_article',
    ];

    /**
     * Kuratierte 1-Klick-Presets für häufige Migrations-, Backup- und Governance-Pakete.
     *
     * @var array<string, list<string>>
     */
    public const PRESET_DEFINITIONS = [
        'cmdb_assets_complete' => [
            'locations:location',
            'cmdb:configuration_item',
            'cmdb:ci_relationship',
            'contracts:contract',
            'contracts:software_license',
        ],
        'irm_governance_complete' => [
            'irm:org_position',
            'irm:user_position',
            'irm:irm_entitlement',
            'irm:position_entitlement',
            'irm:irm_user_entitlement',
        ],
        'org_and_service_desk' => [
            'locations:location',
            'users:user',
            'users:custom_group',
            'service_desk:service_center',
            'service_desk:ticket_category',
            'service_desk:canned_response',
        ],
        'knowledge_and_text_blocks' => [
            'knowledge:kb_article',
            'service_desk:canned_response',
        ],
        'full_system_snapshot' => self::TOPOLOGICAL_ORDER,
    ];

    private string $storageBasePath;

    public function __construct(
        private PDO $pdo,
        private ImportExportRegistry $registry,
        private DataAccessPolicyService $policyService,
        private ImportJobRepository $jobRepository,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
        private DataPackageArchiveCodec $codec,
        ?string $storageBasePath = null,
    ) {
        $this->storageBasePath = $storageBasePath ?? dirname(__DIR__, 2) . '/storage/imports';
        $this->ensureDirectories();
    }

    // =========================================================================
    // 1. KATALOG, TOPOLOGIE & KURATIERTE PRESETS
    // =========================================================================

    /**
     * Liefert alle registrierten Zielobjekte in topologischer Reihenfolge samt Berechtigungsstatus
     * für den aktuellen Session-Benutzer.
     *
     * @return list<array{
     *     order: int,
     *     key: string,
     *     domain: ImportExportDomain,
     *     domain_label: string,
     *     entity_type: string,
     *     entity_label: string,
     *     allowed: bool
     * }>
     */
    public function getOrderedCatalogForCurrentUser(DataAccessAction $action): array
    {
        $catalog = [];
        $order = 1;

        foreach (self::TOPOLOGICAL_ORDER as $key) {
            [$domainStr, $entityType] = explode(':', $key, 2);
            $domain = ImportExportDomain::tryFrom($domainStr);
            if ($domain === null || !$this->registry->hasHandler($domain)) {
                continue;
            }
            $supported = $this->registry->getHandler($domain)->getSupportedEntities();
            if (!isset($supported[$entityType])) {
                continue;
            }

            $catalog[] = [
                'order'        => $order++,
                'key'          => $key,
                'domain'       => $domain,
                'domain_label' => $domain->label(),
                'entity_type'  => $entityType,
                'entity_label' => $supported[$entityType],
                'allowed'      => $this->policyService->canCurrentUserAccessEntity($domain, $entityType, $action),
            ];
        }

        return $catalog;
    }

    /**
     * Liefert alle kuratierten Presets angereichert um die für den Benutzer tatsächlich freigegebenen Zielobjekte.
     *
     * @return list<array{
     *     key: string,
     *     target_keys: list<string>,
     *     allowed_target_keys: list<string>,
     *     blocked_count: int
     * }>
     */
    public function getPresetsForCurrentUser(DataAccessAction $action): array
    {
        $catalog = $this->getOrderedCatalogForCurrentUser($action);
        $allowedMap = [];
        foreach ($catalog as $item) {
            if ($item['allowed']) {
                $allowedMap[$item['key']] = true;
            }
        }

        $presets = [];
        foreach (self::PRESET_DEFINITIONS as $presetKey => $keys) {
            $allowedKeys = [];
            foreach ($keys as $k) {
                if (isset($allowedMap[$k])) {
                    $allowedKeys[] = $k;
                }
            }
            $presets[] = [
                'key'                 => $presetKey,
                'target_keys'         => $keys,
                'allowed_target_keys' => $allowedKeys,
                'blocked_count'       => count($keys) - count($allowedKeys),
            ];
        }

        return $presets;
    }

    /**
     * Sortiert eine beliebige Liste von `<domain>:<entity_type>`-Schlüsseln eindeutig nach `TOPOLOGICAL_ORDER`.
     *
     * @param list<string> $targetKeys
     * @return list<string>
     */
    public function sortTargetKeysTopologically(array $targetKeys): array
    {
        $rank = array_flip(self::TOPOLOGICAL_ORDER);
        $unique = [];
        foreach ($targetKeys as $rawKey) {
            $k = trim($rawKey);
            if ($k !== '' && isset($rank[$k])) {
                $unique[$k] = $rank[$k];
            }
        }
        asort($unique);
        return array_keys($unique);
    }

    // =========================================================================
    // 2. PAKET-EXPORT & MUSTERPAKET-ERZEUGUNG (ZIP / MULTI-ENTITY-JSON)
    // =========================================================================

    public function exportPackage(DataPackageExportRequestDto $dto): ExportDocumentDto
    {
        $rawKeys = $dto->targetKeys;
        if ($rawKeys === [] && $dto->presetKey !== null && isset(self::PRESET_DEFINITIONS[$dto->presetKey])) {
            $rawKeys = self::PRESET_DEFINITIONS[$dto->presetKey];
        }

        $orderedKeys = $this->sortTargetKeysTopologically($rawKeys);
        if ($orderedKeys === []) {
            throw new InvalidArgumentException('Bitte wähle mindestens ein gültiges Zielobjekt für das Datenpaket aus.');
        }

        // Fail-Closed: jedes einzelne Zielobjekt gegen Policy, RBAC, aktives Modul und Revisor-Regel prüfen
        $this->assertTargetsAuthorizedForUser($dto->userId, $orderedKeys, DataAccessAction::EXPORT);

        $includesContracts = in_array('contracts:contract', $orderedKeys, true);
        $includesCustomGroups = in_array('users:custom_group', $orderedKeys, true);
        $payloadEntities = [];
        $summaryCounts = [];

        foreach ($orderedKeys as $targetKey) {
            [$domainStr, $entityType] = explode(':', $targetKey, 2);
            $domain = ImportExportDomain::from($domainStr);
            $handler = $this->registry->getHandler($domain);
            $this->configureHandlerActorContext($handler, $dto->userId);

            $fields = $handler->getAvailableFields($entityType);
            $columns = array_keys($fields);
            $matchingKey = $this->resolveDefaultMatchingKey($handler, $entityType, $fields);

            $rows = $handler->getExportData($entityType, []);
            $rows = $this->sortHierarchicalRecords($targetKey, $rows);

            // Vermeidet zirkuläre Referenzen innerhalb desselben Pakets:
            // - Verträge (#11) tragen `linked_ci_numbers` (statt CI #9 `contract_numbers`).
            // - Benutzerdefinierte Gruppen (#3) tragen `member_emails` (statt Benutzer #2 `group_slugs`).
            if ($targetKey === 'cmdb:configuration_item' && $includesContracts) {
                foreach ($rows as &$row) {
                    $row['contract_numbers'] = '';
                }
                unset($row);
            }
            if ($targetKey === 'users:user' && $includesCustomGroups) {
                foreach ($rows as &$row) {
                    $row['group_slugs'] = '';
                }
                unset($row);
            }

            $payloadEntities[] = [
                'domain'       => $domain->value,
                'entity_type'  => $entityType,
                'matching_key' => $matchingKey,
                'columns'      => $columns,
                'records'      => $rows,
            ];
            $summaryCounts[$targetKey] = count($rows);
        }

        $now = $this->clock->now();
        $meta = [
            'app_version' => AppVersion::current(),
            'exported_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'preset'      => $dto->presetKey,
            'is_sample'   => false,
        ];

        $content = $dto->format === DataPackageFormat::ZIP
            ? $this->codec->encodeZip($meta, $payloadEntities)
            : $this->codec->encodeJson($meta, $payloadEntities);

        $presetSlug = $dto->presetKey !== null && isset(self::PRESET_DEFINITIONS[$dto->presetKey])
            ? $dto->presetKey
            : 'custom';
        $filename = sprintf(
            'serviceanker_package_%s_%s.%s',
            $presetSlug,
            $now->format('Y-m-d_His'),
            $dto->format->fileExtension()
        );

        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $dto->userId > 0 ? $dto->userId : null,
                entityType:  'data_package',
                entityId:    0,
                action:      'data_package_exported',
                oldValues:   null,
                newValues:   [
                    'format'        => $dto->format->value,
                    'preset'        => $dto->presetKey,
                    'entities'      => $orderedKeys,
                    'row_counts'    => $summaryCounts,
                    'total_rows'    => array_sum($summaryCounts),
                    'size_bytes'    => strlen($content),
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ),
            $now
        );

        return new ExportDocumentDto(
            filename:  $filename,
            mimeType:  $dto->format->mimeType(),
            content:   $content,
            sizeBytes: strlen($content),
        );
    }

    /**
     * Erzeugt ein schema-konformes 1-Klick-Musterpaket (ZIP oder Multi-Entity-JSON) für ein Preset oder ausgewählte Zielobjekte.
     *
     * @param list<string> $targetKeys
     */
    public function generateSamplePackage(
        DataPackageFormat $format,
        array $targetKeys,
        ?string $presetKey,
        int $actorUserId,
    ): ExportDocumentDto {
        $rawKeys = $targetKeys;
        if ($rawKeys === [] && $presetKey !== null && isset(self::PRESET_DEFINITIONS[$presetKey])) {
            $rawKeys = self::PRESET_DEFINITIONS[$presetKey];
        }

        $orderedKeys = $this->sortTargetKeysTopologically($rawKeys);
        if ($orderedKeys === []) {
            throw new InvalidArgumentException('Bitte wähle mindestens ein gültiges Zielobjekt für das Musterpaket aus.');
        }

        // Musterpakete setzen Import-, Export- oder Vorlagenrecht für jedes enthaltene Zielobjekt voraus
        $ctx = $this->resolveActorPolicyContext($actorUserId);
        foreach ($orderedKeys as $targetKey) {
            [$domainStr, $entityType] = explode(':', $targetKey, 2);
            $domain = ImportExportDomain::from($domainStr);
            $ok = $this->policyService->canAccessEntity($ctx['role_id'], $ctx['role_slug'], $ctx['permissions'], $ctx['is_revisor'], $domain, $entityType, DataAccessAction::IMPORT)
                || $this->policyService->canAccessEntity($ctx['role_id'], $ctx['role_slug'], $ctx['permissions'], $ctx['is_revisor'], $domain, $entityType, DataAccessAction::EXPORT)
                || $this->policyService->canAccessEntity($ctx['role_id'], $ctx['role_slug'], $ctx['permissions'], $ctx['is_revisor'], $domain, $entityType, DataAccessAction::MANAGE_TEMPLATES);
            if (!$ok) {
                throw new AuthorizationException("Keine Berechtigung für Zielobjekt '{$entityType}' im Fachbereich '{$domain->label()}'.");
            }
        }

        $includesContracts = in_array('contracts:contract', $orderedKeys, true);
        $includesCustomGroups = in_array('users:custom_group', $orderedKeys, true);
        $payloadEntities = [];

        foreach ($orderedKeys as $targetKey) {
            [$domainStr, $entityType] = explode(':', $targetKey, 2);
            $domain = ImportExportDomain::from($domainStr);
            $handler = $this->registry->getHandler($domain);

            $fields = $handler->getAvailableFields($entityType);
            $columns = array_keys($fields);
            $matchingKey = $this->resolveDefaultMatchingKey($handler, $entityType, $fields);
            $rows = $this->resolveSampleRows($handler, $entityType, $fields);

            if ($targetKey === 'cmdb:configuration_item' && $includesContracts) {
                foreach ($rows as &$row) {
                    $row['contract_numbers'] = '';
                }
                unset($row);
            }
            if ($targetKey === 'users:user' && $includesCustomGroups) {
                foreach ($rows as &$row) {
                    $row['group_slugs'] = '';
                }
                unset($row);
            }

            $payloadEntities[] = [
                'domain'       => $domain->value,
                'entity_type'  => $entityType,
                'matching_key' => $matchingKey,
                'columns'      => $columns,
                'records'      => $rows,
            ];
        }

        $now = $this->clock->now();
        $meta = [
            'app_version' => AppVersion::current(),
            'exported_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'preset'      => $presetKey,
            'is_sample'   => true,
        ];

        $content = $format === DataPackageFormat::ZIP
            ? $this->codec->encodeZip($meta, $payloadEntities)
            : $this->codec->encodeJson($meta, $payloadEntities);

        $presetSlug = $presetKey !== null && isset(self::PRESET_DEFINITIONS[$presetKey]) ? $presetKey : 'custom';
        $filename = sprintf('sample_package_%s.%s', $presetSlug, $format->fileExtension());

        return new ExportDocumentDto(
            filename:  $filename,
            mimeType:  $format->mimeType(),
            content:   $content,
            sizeBytes: strlen($content),
        );
    }

    // =========================================================================
    // 3. PAKET-DRY-RUN (TRANSAKTIONALE CROSS-ENTITY-VALIDIERUNG MIT ROLLBACK)
    // =========================================================================

    public function previewPackage(
        string $uploadedTmpPath,
        string $originalFilename,
        ImportMode $mode,
        ImportTransactionMode $transactionMode,
        int $actorUserId,
    ): DataPackagePreviewResultDto {
        if ($actorUserId <= 0) {
            throw new AuthorizationException('Nicht authentifiziert.');
        }

        $format = $this->codec->detectFormat($uploadedTmpPath, $originalFilename);
        $this->pruneStaleStagingFiles();

        $stagingDir = $this->storageBasePath . '/staging';
        $stagingToken = bin2hex(random_bytes(16));
        $ext = $format->fileExtension();
        $stagingFile = $stagingDir . '/pkg_' . $stagingToken . '.' . $ext;
        $metaFile = $stagingDir . '/pkg_' . $stagingToken . '.meta.json';

        if (!copy($uploadedTmpPath, $stagingFile)) {
            throw new RuntimeException('Paketdatei konnte nicht im Staging-Verzeichnis zwischengespeichert werden.');
        }
        @chmod($stagingFile, 0640);

        try {
            $decoded = $this->codec->decodeFile($stagingFile, $format);
        } catch (Throwable $e) {
            @unlink($stagingFile);
            @unlink($metaFile);
            throw $e;
        }

        $orderedEntities = $this->orderDecodedEntitiesTopologically($decoded['entities']);
        $ctx = $this->resolveActorPolicyContext($actorUserId);

        $entityPreviews = [];
        $totalRows = 0;
        $totalInserts = 0;
        $totalUpdates = 0;
        $totalSkips = 0;
        $totalErrors = 0;
        $unauthorizedCount = 0;

        // Transaktionaler Dry-Run: alle validen Zeilen werden im Rollback-Kontext angewendet,
        // damit nachgelagerte Entitäten paketintern neu angelegte Eltern-Datensätze auflösen können.
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $orderIdx = 1;
            foreach ($orderedEntities as $entry) {
                $domain = ImportExportDomain::tryFrom($entry['domain']);
                $entityType = $entry['entity_type'];
                $targetKey = $entry['domain'] . ':' . $entityType;
                $rows = $this->sortHierarchicalRecords($targetKey, $entry['records']);
                $rowCount = count($rows);
                $totalRows += $rowCount;

                if ($domain === null || !$this->registry->hasHandler($domain)) {
                    $unauthorizedCount++;
                    $totalErrors += max(1, $rowCount);
                    $entityPreviews[] = new DataPackageEntityPreviewDto(
                        orderIndex:     $orderIdx++,
                        domain:         ImportExportDomain::CMDB,
                        entityType:     $entityType,
                        entityLabel:    $entityType,
                        sourceFile:     $entry['source_file'],
                        matchingKey:    $entry['matching_key'],
                        totalRows:      $rowCount,
                        insertCount:    0,
                        updateCount:    0,
                        skipCount:      0,
                        errorCount:     max(1, $rowCount),
                        authorized:     false,
                        sampleRows:     [],
                        blockingErrors: ["Unbekannter oder nicht registrierter Fachbereich '{$entry['domain']}'."],
                    );
                    continue;
                }

                $handler = $this->registry->getHandler($domain);
                $supported = $handler->getSupportedEntities();
                $entityLabel = $supported[$entityType] ?? $entityType;

                if (!isset($supported[$entityType])) {
                    $unauthorizedCount++;
                    $totalErrors += max(1, $rowCount);
                    $entityPreviews[] = new DataPackageEntityPreviewDto(
                        orderIndex:     $orderIdx++,
                        domain:         $domain,
                        entityType:     $entityType,
                        entityLabel:    $entityLabel,
                        sourceFile:     $entry['source_file'],
                        matchingKey:    $entry['matching_key'],
                        totalRows:      $rowCount,
                        insertCount:    0,
                        updateCount:    0,
                        skipCount:      0,
                        errorCount:     max(1, $rowCount),
                        authorized:     false,
                        sampleRows:     [],
                        blockingErrors: ["Unbekanntes Zielobjekt '{$entityType}' im Fachbereich '{$domain->label()}'."],
                    );
                    continue;
                }

                $isAuthorized = $this->policyService->canAccessEntity(
                    roleId:      $ctx['role_id'],
                    roleSlug:    $ctx['role_slug'],
                    permissions: $ctx['permissions'],
                    isRevisor:   $ctx['is_revisor'],
                    domain:      $domain,
                    entityType:  $entityType,
                    action:      DataAccessAction::IMPORT,
                );

                if (!$isAuthorized) {
                    $unauthorizedCount++;
                    $entityPreviews[] = new DataPackageEntityPreviewDto(
                        orderIndex:     $orderIdx++,
                        domain:         $domain,
                        entityType:     $entityType,
                        entityLabel:    $entityLabel,
                        sourceFile:     $entry['source_file'],
                        matchingKey:    $entry['matching_key'],
                        totalRows:      $rowCount,
                        insertCount:    0,
                        updateCount:    0,
                        skipCount:      0,
                        errorCount:     0,
                        authorized:     false,
                        sampleRows:     [],
                        blockingErrors: ["Keine Import-Berechtigung (oder deaktiviertes Modul) für '{$entityLabel}' im Fachbereich '{$domain->label()}'."],
                    );
                    continue;
                }

                $this->configureHandlerActorContext($handler, $actorUserId);
                $fields = $handler->getAvailableFields($entityType);
                $matchingKey = $entry['matching_key'];
                if ($matchingKey === null || !array_key_exists($matchingKey, $fields)) {
                    $matchingKey = $this->resolveDefaultMatchingKey($handler, $entityType, $fields);
                }

                $ins = 0;
                $upd = 0;
                $skp = 0;
                $err = 0;
                $samples = [];

                foreach ($rows as $rowIdx => $rawRow) {
                    $rowNumber = $rowIdx + 1;
                    $mapped = $this->projectRowToAvailableFields($rawRow, $fields);

                    try {
                        $val = Database::runWithSavepoint($this->pdo, function () use ($handler, $entityType, $mapped, $matchingKey, $mode, $actorUserId) {
                            $v = $handler->validateRow($entityType, $mapped, $matchingKey, $mode);
                            if ($v->isValid) {
                                if ($v->action === 'update' && $v->existingId !== null) {
                                    $handler->executeUpdate($entityType, $v->existingId, $v->normalizedData, $actorUserId);
                                } elseif ($v->action === 'insert') {
                                    $handler->executeInsert($entityType, $v->normalizedData, $actorUserId);
                                }
                            }
                            return $v;
                        });

                        if (!$val->isValid) {
                            $err++;
                            $action = 'error';
                            $rowErrors = $val->errors;
                        } elseif ($val->action === 'update') {
                            $upd++;
                            $action = 'update';
                            $rowErrors = [];
                        } elseif ($val->action === 'skip') {
                            $skp++;
                            $action = 'skip';
                            $rowErrors = [];
                        } else {
                            $ins++;
                            $action = 'insert';
                            $rowErrors = [];
                        }
                    } catch (Throwable $rowEx) {
                        $err++;
                        $action = 'error';
                        $rowErrors = ['Validierungs-/Simulationsfehler: ' . $rowEx->getMessage()];
                    }

                    if ($rowNumber <= 15 || ($action === 'error' && $err <= 20)) {
                        $identifierVal = ($matchingKey !== null && isset($mapped[$matchingKey]))
                            ? (string) $mapped[$matchingKey]
                            : null;
                        $samples[] = new ImportRowPreviewDto(
                            rowNumber:       $rowNumber,
                            action:          $action,
                            identifierValue: $identifierVal,
                            mappedData:      $mapped,
                            errors:          $rowErrors,
                        );
                    }
                }

                $totalInserts += $ins;
                $totalUpdates += $upd;
                $totalSkips += $skp;
                $totalErrors += $err;

                $entityPreviews[] = new DataPackageEntityPreviewDto(
                    orderIndex:     $orderIdx++,
                    domain:         $domain,
                    entityType:     $entityType,
                    entityLabel:    $entityLabel,
                    sourceFile:     $entry['source_file'],
                    matchingKey:    $matchingKey,
                    totalRows:      $rowCount,
                    insertCount:    $ins,
                    updateCount:    $upd,
                    skipCount:      $skp,
                    errorCount:     $err,
                    authorized:     true,
                    sampleRows:     $samples,
                );
            }
        } finally {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }

        $canExecute = false;
        if ($unauthorizedCount === 0 && $totalRows > 0) {
            if ($transactionMode === ImportTransactionMode::ROLLBACK_ON_ERROR) {
                $canExecute = ($totalErrors === 0) && (($totalInserts + $totalUpdates + $totalSkips) > 0);
            } else {
                $canExecute = (($totalInserts + $totalUpdates) > 0);
            }
        }

        file_put_contents($metaFile, json_encode([
            'is_package'        => true,
            'format'            => $format->value,
            'extension'         => $ext,
            'original_filename' => $originalFilename,
            'user_id'           => $actorUserId,
            'entity_keys'       => array_map(
                static fn(DataPackageEntityPreviewDto $e): string => $e->domain->value . ':' . $e->entityType,
                $entityPreviews
            ),
            'created_at'        => $this->clock->now()->format('Y-m-d H:i:s'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        @chmod($metaFile, 0640);

        return new DataPackagePreviewResultDto(
            stagingToken:            $stagingToken,
            filename:                $originalFilename,
            format:                  $format,
            manifestMeta:            $decoded['meta'],
            totalEntities:           count($entityPreviews),
            totalRows:               $totalRows,
            insertCount:             $totalInserts,
            updateCount:             $totalUpdates,
            skipCount:               $totalSkips,
            errorCount:              $totalErrors,
            unauthorizedEntityCount: $unauthorizedCount,
            entities:                $entityPreviews,
            canExecute:              $canExecute,
            mode:                    $mode,
            transactionMode:         $transactionMode,
        );
    }

    // =========================================================================
    // 4. ATOMARE / FEHLERTOLERANTE PAKET-AUSFÜHRUNG
    // =========================================================================

    public function executePackage(DataPackageExecutionRequestDto $dto): DataPackageExecutionResultDto
    {
        if ($dto->userId <= 0) {
            throw new AuthorizationException('Nicht authentifiziert.');
        }
        if (!preg_match('/^[a-f0-9]{32}$/', $dto->stagingToken)) {
            throw new RuntimeException('Ungültiger Paket-Import-Token.');
        }

        $stagingDir = $this->storageBasePath . '/staging';
        $metaFile = $stagingDir . '/pkg_' . $dto->stagingToken . '.meta.json';
        $metaLockFile = $metaFile . '.lock';

        // SA-M18: Atomares rename() auf .lock verhindert paralleles Replay desselben Staging-Tokens
        if (!is_file($metaFile) || !@rename($metaFile, $metaLockFile)) {
            throw new RuntimeException('Ungültiger, bereits verwendeter oder abgelaufener Paket-Import-Token.');
        }

        $meta = json_decode((string) file_get_contents($metaLockFile), true);
        if (!is_array($meta) || empty($meta['is_package'])) {
            @unlink($metaLockFile);
            throw new RuntimeException('Ungültige Metadaten für Paket-Import-Token.');
        }

        if ((int) ($meta['user_id'] ?? 0) !== $dto->userId) {
            // Fremdzugriff darf Token des Eigentümers nicht zerstören
            @rename($metaLockFile, $metaFile);
            throw new AuthorizationException('Dieser Paket-Import-Token ist nicht für deinen Benutzer autorisiert.');
        }

        $ext = strtolower((string) ($meta['extension'] ?? 'zip'));
        $format = DataPackageFormat::tryFrom((string) ($meta['format'] ?? $ext));
        if ($format === null || !in_array($ext, ['zip', 'json'], true)) {
            @unlink($metaLockFile);
            throw new RuntimeException('Ungültiges Paketformat im Staging-Token.');
        }

        $stagingFile = $stagingDir . '/pkg_' . $dto->stagingToken . '.' . $ext;
        if (!is_file($stagingFile)) {
            @unlink($metaLockFile);
            throw new RuntimeException('Paket-Quelldatei für Token nicht mehr vorhanden.');
        }

        $originalFilename = (string) ($meta['original_filename'] ?? 'package.' . $ext);

        try {
            $decoded = $this->codec->decodeFile($stagingFile, $format);
            $orderedEntities = $this->orderDecodedEntitiesTopologically($decoded['entities']);

            $entityKeys = [];
            foreach ($orderedEntities as $entry) {
                $entityKeys[] = $entry['domain'] . ':' . $entry['entity_type'];
            }
            // Fail-Closed Rechteprüfung vor Transaktionsbeginn (inkl. Modul-Status & Revisor-Sperre)
            $this->assertTargetsAuthorizedForUser($dto->userId, $entityKeys, DataAccessAction::IMPORT);

            $fileHash = (string) hash_file('sha256', $stagingFile);
            $relativeArchive = $this->archiveStagingFile($stagingFile, $originalFilename, $ext);

            if ($dto->transactionMode === ImportTransactionMode::ROLLBACK_ON_ERROR) {
                return $this->executePackageStrictAtomic($orderedEntities, $dto, $originalFilename, $relativeArchive, $fileHash);
            }

            return $this->executePackageBestEffort($orderedEntities, $dto, $originalFilename, $relativeArchive, $fileHash);
        } finally {
            @unlink($metaLockFile);
            @unlink($metaFile);
            @unlink($stagingFile);
        }
    }

    /**
     * @param list<array{domain: string, entity_type: string, matching_key: ?string, source_file: string, records: list<array<string, mixed>>}> $orderedEntities
     */
    private function executePackageStrictAtomic(
        array $orderedEntities,
        DataPackageExecutionRequestDto $dto,
        string $originalFilename,
        string $relativeArchive,
        string $fileHash,
    ): DataPackageExecutionResultDto {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        $jobIdsByKey = [];
        $totalRowsAll = 0;
        foreach ($orderedEntities as $entry) {
            $targetKey = $entry['domain'] . ':' . $entry['entity_type'];
            $cnt = count($entry['records']);
            $totalRowsAll += $cnt;
            $jobIdsByKey[$targetKey] = $this->jobRepository->insert([
                'template_id'      => null,
                'domain'           => $entry['domain'],
                'entity_type'      => $entry['entity_type'],
                'mode'             => $dto->mode->value,
                'transaction_mode' => $dto->transactionMode->value,
                'status'           => ImportJobStatus::RUNNING->value,
                'source_filename'  => $originalFilename . ' [' . $entry['source_file'] . ']',
                'stored_filepath'  => $relativeArchive,
                'file_hash_sha256' => $fileHash,
                'total_rows'       => $cnt,
                'inserted_rows'    => 0,
                'updated_rows'     => 0,
                'skipped_rows'     => 0,
                'failed_rows'      => 0,
                'error_summary'    => null,
                'error_filepath'   => null,
                'user_id'          => $dto->userId,
                'created_at'       => $nowStr,
            ]);
        }

        $this->pdo->beginTransaction();
        $touchedCmdbIds = [];
        $entityResults = [];
        $sumInserted = 0;
        $sumUpdated = 0;
        $sumSkipped = 0;

        try {
            foreach ($orderedEntities as $entry) {
                $domain = ImportExportDomain::from($entry['domain']);
                $entityType = $entry['entity_type'];
                $targetKey = $entry['domain'] . ':' . $entityType;
                $handler = $this->registry->getHandler($domain);
                $this->configureHandlerActorContext($handler, $dto->userId);

                $supported = $handler->getSupportedEntities();
                $entityLabel = $supported[$entityType] ?? $entityType;
                $fields = $handler->getAvailableFields($entityType);
                $matchingKey = $entry['matching_key'];
                if ($matchingKey === null || !array_key_exists($matchingKey, $fields)) {
                    $matchingKey = $this->resolveDefaultMatchingKey($handler, $entityType, $fields);
                }

                $rows = $this->sortHierarchicalRecords($targetKey, $entry['records']);
                $ins = 0;
                $upd = 0;
                $skp = 0;

                foreach ($rows as $rowIdx => $rawRow) {
                    $rowNum = $rowIdx + 1;
                    $mapped = $this->projectRowToAvailableFields($rawRow, $fields);
                    $val = $handler->validateRow($entityType, $mapped, $matchingKey, $dto->mode);

                    if (!$val->isValid) {
                        throw new RuntimeException("{$entityLabel} (Zeile {$rowNum}): " . implode('; ', $val->errors));
                    }

                    if ($val->action === 'update' && $val->existingId !== null) {
                        $handler->executeUpdate($entityType, $val->existingId, $val->normalizedData, $dto->userId);
                        $upd++;
                        if ($domain === ImportExportDomain::CMDB && $entityType === 'configuration_item') {
                            $touchedCmdbIds[] = $val->existingId;
                        }
                    } elseif ($val->action === 'skip') {
                        $skp++;
                    } else {
                        $newId = $handler->executeInsert($entityType, $val->normalizedData, $dto->userId);
                        $ins++;
                        if ($domain === ImportExportDomain::CMDB && $entityType === 'configuration_item' && $newId > 0) {
                            $touchedCmdbIds[] = $newId;
                        }
                    }
                }

                $jobId = $jobIdsByKey[$targetKey];
                $this->jobRepository->update($jobId, [
                    'status'        => ImportJobStatus::COMPLETED->value,
                    'inserted_rows' => $ins,
                    'updated_rows'  => $upd,
                    'skipped_rows'  => $skp,
                    'failed_rows'   => 0,
                    'completed_at'  => $this->clock->now()->format('Y-m-d H:i:s'),
                ]);

                $sumInserted += $ins;
                $sumUpdated += $upd;
                $sumSkipped += $skp;
                $entityResults[] = [
                    'domain'       => $domain->value,
                    'entity_type'  => $entityType,
                    'entity_label' => $entityLabel,
                    'job_id'       => $jobId,
                    'total'        => count($rows),
                    'inserted'     => $ins,
                    'updated'      => $upd,
                    'skipped'      => $skp,
                    'failed'       => 0,
                ];
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $dto->userId,
                    entityType:  'data_package',
                    entityId:    0,
                    action:      'data_package_imported',
                    oldValues:   null,
                    newValues:   [
                        'file'            => $originalFilename,
                        'sha256'          => $fileHash,
                        'mode'            => $dto->mode->value,
                        'tx_mode'         => $dto->transactionMode->value,
                        'entities_count'  => count($entityResults),
                        'inserted'        => $sumInserted,
                        'updated'         => $sumUpdated,
                        'skipped'         => $sumSkipped,
                        'failed'          => 0,
                        'entity_results'  => $entityResults,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $this->clock->now()
            );

            $this->pdo->commit();

            if ($touchedCmdbIds !== []) {
                $this->reEvaluateCmdbPoliciesSafely($touchedCmdbIds);
            }

            return new DataPackageExecutionResultDto(
                status:        ImportJobStatus::COMPLETED,
                totalEntities: count($entityResults),
                totalRows:     $totalRowsAll,
                insertedCount: $sumInserted,
                updatedCount:  $sumUpdated,
                skippedCount:  $sumSkipped,
                failedCount:   0,
                entityResults: $entityResults,
                message:       "Datenpaket erfolgreich importiert (" . count($entityResults) . " Zielobjekte: {$sumInserted} neu, {$sumUpdated} aktualisiert, {$sumSkipped} übersprungen).",
            );
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            foreach ($orderedEntities as $entry) {
                $targetKey = $entry['domain'] . ':' . $entry['entity_type'];
                $this->jobRepository->update($jobIdsByKey[$targetKey], [
                    'status'        => ImportJobStatus::ROLLED_BACK->value,
                    'failed_rows'   => count($entry['records']),
                    'error_summary' => ['error' => $e->getMessage()],
                    'completed_at'  => $this->clock->now()->format('Y-m-d H:i:s'),
                ]);
            }

            return new DataPackageExecutionResultDto(
                status:        ImportJobStatus::ROLLED_BACK,
                totalEntities: count($orderedEntities),
                totalRows:     $totalRowsAll,
                insertedCount: 0,
                updatedCount:  0,
                skippedCount:  0,
                failedCount:   $totalRowsAll,
                entityResults: [],
                message:       'Datenpaket-Import abgebrochen und vollständig zurückgerollt: ' . $e->getMessage(),
            );
        }
    }

    /**
     * @param list<array{domain: string, entity_type: string, matching_key: ?string, source_file: string, records: list<array<string, mixed>>}> $orderedEntities
     */
    private function executePackageBestEffort(
        array $orderedEntities,
        DataPackageExecutionRequestDto $dto,
        string $originalFilename,
        string $relativeArchive,
        string $fileHash,
    ): DataPackageExecutionResultDto {
        $touchedCmdbIds = [];
        $entityResults = [];
        $sumRows = 0;
        $sumInserted = 0;
        $sumUpdated = 0;
        $sumSkipped = 0;
        $sumFailed = 0;

        foreach ($orderedEntities as $entry) {
            $domain = ImportExportDomain::from($entry['domain']);
            $entityType = $entry['entity_type'];
            $targetKey = $entry['domain'] . ':' . $entityType;
            $handler = $this->registry->getHandler($domain);
            $this->configureHandlerActorContext($handler, $dto->userId);

            $supported = $handler->getSupportedEntities();
            $entityLabel = $supported[$entityType] ?? $entityType;
            $fields = $handler->getAvailableFields($entityType);
            $matchingKey = $entry['matching_key'];
            if ($matchingKey === null || !array_key_exists($matchingKey, $fields)) {
                $matchingKey = $this->resolveDefaultMatchingKey($handler, $entityType, $fields);
            }

            $rows = $this->sortHierarchicalRecords($targetKey, $entry['records']);
            $rowCount = count($rows);
            $sumRows += $rowCount;

            $jobId = $this->jobRepository->insert([
                'template_id'      => null,
                'domain'           => $domain->value,
                'entity_type'      => $entityType,
                'mode'             => $dto->mode->value,
                'transaction_mode' => $dto->transactionMode->value,
                'status'           => ImportJobStatus::RUNNING->value,
                'source_filename'  => $originalFilename . ' [' . $entry['source_file'] . ']',
                'stored_filepath'  => $relativeArchive,
                'file_hash_sha256' => $fileHash,
                'total_rows'       => $rowCount,
                'inserted_rows'    => 0,
                'updated_rows'     => 0,
                'skipped_rows'     => 0,
                'failed_rows'      => 0,
                'error_summary'    => null,
                'error_filepath'   => null,
                'user_id'          => $dto->userId,
                'created_at'       => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);

            $ins = 0;
            $upd = 0;
            $skp = 0;
            $fail = 0;
            $sampleErrors = [];

            foreach ($rows as $rowIdx => $rawRow) {
                $rowNum = $rowIdx + 1;
                $mapped = $this->projectRowToAvailableFields($rawRow, $fields);
                $val = $handler->validateRow($entityType, $mapped, $matchingKey, $dto->mode);

                if (!$val->isValid) {
                    $fail++;
                    if (count($sampleErrors) < 10) {
                        $sampleErrors[] = ['row' => $rowNum, 'errors' => implode('; ', $val->errors)];
                    }
                    continue;
                }

                $this->pdo->beginTransaction();
                try {
                    if ($val->action === 'update' && $val->existingId !== null) {
                        $handler->executeUpdate($entityType, $val->existingId, $val->normalizedData, $dto->userId);
                        $upd++;
                        if ($domain === ImportExportDomain::CMDB && $entityType === 'configuration_item') {
                            $touchedCmdbIds[] = $val->existingId;
                        }
                    } elseif ($val->action === 'skip') {
                        $skp++;
                    } else {
                        $newId = $handler->executeInsert($entityType, $val->normalizedData, $dto->userId);
                        $ins++;
                        if ($domain === ImportExportDomain::CMDB && $entityType === 'configuration_item' && $newId > 0) {
                            $touchedCmdbIds[] = $newId;
                        }
                    }
                    $this->pdo->commit();
                } catch (Throwable $rowEx) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    $fail++;
                    if (count($sampleErrors) < 10) {
                        $sampleErrors[] = ['row' => $rowNum, 'errors' => 'DB-Fehler: ' . $rowEx->getMessage()];
                    }
                }
            }

            $jobStatus = ($ins > 0 || $upd > 0 || $fail === 0) ? ImportJobStatus::COMPLETED : ImportJobStatus::FAILED;
            $this->jobRepository->update($jobId, [
                'status'        => $jobStatus->value,
                'inserted_rows' => $ins,
                'updated_rows'  => $upd,
                'skipped_rows'  => $skp,
                'failed_rows'   => $fail,
                'error_summary' => $fail > 0 ? ['failed_count' => $fail, 'sample_errors' => $sampleErrors] : null,
                'completed_at'  => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);

            $sumInserted += $ins;
            $sumUpdated += $upd;
            $sumSkipped += $skp;
            $sumFailed += $fail;
            $entityResults[] = [
                'domain'       => $domain->value,
                'entity_type'  => $entityType,
                'entity_label' => $entityLabel,
                'job_id'       => $jobId,
                'total'        => $rowCount,
                'inserted'     => $ins,
                'updated'      => $upd,
                'skipped'      => $skp,
                'failed'       => $fail,
            ];
        }

        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'data_package',
                entityId:    0,
                action:      'data_package_imported',
                oldValues:   null,
                newValues:   [
                    'file'           => $originalFilename,
                    'sha256'         => $fileHash,
                    'mode'           => $dto->mode->value,
                    'tx_mode'        => $dto->transactionMode->value,
                    'entities_count' => count($entityResults),
                    'inserted'       => $sumInserted,
                    'updated'        => $sumUpdated,
                    'skipped'        => $sumSkipped,
                    'failed'         => $sumFailed,
                    'entity_results' => $entityResults,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ),
            $this->clock->now()
        );

        if ($touchedCmdbIds !== []) {
            $this->reEvaluateCmdbPoliciesSafely($touchedCmdbIds);
        }

        $overallStatus = ($sumInserted > 0 || $sumUpdated > 0 || $sumFailed === 0)
            ? ImportJobStatus::COMPLETED
            : ImportJobStatus::FAILED;

        return new DataPackageExecutionResultDto(
            status:        $overallStatus,
            totalEntities: count($entityResults),
            totalRows:     $sumRows,
            insertedCount: $sumInserted,
            updatedCount:  $sumUpdated,
            skippedCount:  $sumSkipped,
            failedCount:   $sumFailed,
            entityResults: $entityResults,
            message:       "Datenpaket verarbeitet (" . count($entityResults) . " Zielobjekte: {$sumInserted} neu, {$sumUpdated} aktualisiert, {$sumSkipped} übersprungen, {$sumFailed} Fehler).",
        );
    }

    // =========================================================================
    // 5. AUTORISIERUNG, AKTEUR-KONTEXT & HILFSFUNKTIONEN
    // =========================================================================

    /**
     * @param list<string> $targetKeys
     */
    private function assertTargetsAuthorizedForUser(int $actorUserId, array $targetKeys, DataAccessAction $action): void
    {
        if ($actorUserId <= 0) {
            throw new AuthorizationException('Nicht authentifiziert.');
        }

        $ctx = $this->resolveActorPolicyContext($actorUserId);
        foreach ($targetKeys as $targetKey) {
            [$domainStr, $entityType] = array_pad(explode(':', $targetKey, 2), 2, '');
            $domain = ImportExportDomain::tryFrom($domainStr);
            if ($domain === null || $entityType === '') {
                throw new InvalidArgumentException("Ungültiges Zielobjekt '{$targetKey}'.");
            }
            if (!$this->policyService->canAccessEntity(
                roleId:      $ctx['role_id'],
                roleSlug:    $ctx['role_slug'],
                permissions: $ctx['permissions'],
                isRevisor:   $ctx['is_revisor'],
                domain:      $domain,
                entityType:  $entityType,
                action:      $action,
            )) {
                throw new AuthorizationException(
                    "Keine Berechtigung ({$action->value}) für Zielobjekt '{$entityType}' im Fachbereich '{$domain->label()}'."
                );
            }
        }
    }

    /**
     * @return array{role_id: int, role_slug: string, permissions: list<string>, is_revisor: bool}
     */
    private function resolveActorPolicyContext(int $actorUserId): array
    {
        if ($actorUserId <= 0) {
            return ['role_id' => 0, 'role_slug' => 'requester', 'permissions' => [], 'is_revisor' => false];
        }

        if (Session::has('user_id') && (int) Session::get('user_id', 0) === $actorUserId) {
            $rawPerms = Session::get('permissions', []);
            $perms = [];
            if (is_array($rawPerms)) {
                foreach ($rawPerms as $p) {
                    if (is_string($p) && $p !== '') {
                        $perms[] = $p;
                    }
                }
            }
            return [
                'role_id'     => (int) Session::get('role_id', 0),
                'role_slug'   => (string) Session::get('role_slug', 'requester'),
                'permissions' => $perms,
                'is_revisor'  => Session::isReadOnlyRevisor(),
            ];
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT u.`is_active`, u.`is_anonymized`, u.`role_id`, r.`slug` AS `role_slug`, r.`base_role`
                FROM `users` u
                INNER JOIN `roles` r ON r.`id` = u.`role_id`
                WHERE u.`id` = :uid
                LIMIT 1
            ");
            if ($stmt === false) {
                return ['role_id' => 0, 'role_slug' => 'requester', 'permissions' => [], 'is_revisor' => false];
            }
            $stmt->execute([':uid' => $actorUserId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !(bool) ($row['is_active'] ?? false) || (bool) ($row['is_anonymized'] ?? false)) {
                return ['role_id' => 0, 'role_slug' => 'requester', 'permissions' => [], 'is_revisor' => false];
            }

            $roleId = (int) ($row['role_id'] ?? 0);
            $roleSlug = (string) ($row['role_slug'] ?? 'requester');
            $baseRole = (string) ($row['base_role'] ?? $roleSlug);
            $isRevisor = ($roleSlug === 'revisor' || $baseRole === 'revisor');

            $perms = [];
            if ($roleId > 0) {
                $pStmt = $this->pdo->prepare("
                    SELECT p.`slug`
                    FROM `role_permissions` rp
                    INNER JOIN `permissions` p ON p.`id` = rp.`permission_id`
                    WHERE rp.`role_id` = :rid
                ");
                if ($pStmt !== false) {
                    $pStmt->execute([':rid' => $roleId]);
                    while ($pRow = $pStmt->fetch(PDO::FETCH_ASSOC)) {
                        $slug = (string) ($pRow['slug'] ?? '');
                        if ($slug !== '') {
                            $perms[] = $slug;
                        }
                    }
                }
            }

            return [
                'role_id'     => $roleId,
                'role_slug'   => $roleSlug,
                'permissions' => $perms,
                'is_revisor'  => $isRevisor,
            ];
        } catch (Throwable) {
            return ['role_id' => 0, 'role_slug' => 'requester', 'permissions' => [], 'is_revisor' => false];
        }
    }

    private function configureHandlerActorContext(DomainImportExportHandlerInterface $handler, int $actorUserId): void
    {
        $ctx = $this->resolveActorPolicyContext($actorUserId);
        $isAdmin = $ctx['role_slug'] === 'admin';
        $canViewAllSc = $isAdmin
            || $ctx['is_revisor']
            || in_array('service_center.view_all', $ctx['permissions'], true);

        if ($handler instanceof \App\Services\ImportExport\IrmImportExportHandler) {
            $canTech = $isAdmin
                || in_array('irm.admin', $ctx['permissions'], true)
                || in_array('irm.entitlements.manage', $ctx['permissions'], true);
            $handler->setCanManageTechnicalProvisioning($canTech);
            $handler->setCanManageInternalServiceAnker($isAdmin);
        }

        if ($handler instanceof ActorScopedImportExportHandlerInterface) {
            $handler->setActorContext(
                actorUserId:              $actorUserId,
                isSystemAdmin:            $isAdmin,
                canViewAllServiceCenters: $canViewAllSc,
            );
        }
    }

    /**
     * @param list<array{domain: string, entity_type: string, matching_key: ?string, source_file: string, records: list<array<string, mixed>>}> $entries
     * @return list<array{domain: string, entity_type: string, matching_key: ?string, source_file: string, records: list<array<string, mixed>>}>
     */
    private function orderDecodedEntitiesTopologically(array $entries): array
    {
        $rank = array_flip(self::TOPOLOGICAL_ORDER);
        usort($entries, static function (array $a, array $b) use ($rank): int {
            $ka = $a['domain'] . ':' . $a['entity_type'];
            $kb = $b['domain'] . ':' . $b['entity_type'];
            $ra = $rank[$ka] ?? 9999;
            $rb = $rank[$kb] ?? 9999;
            return $ra <=> $rb;
        });
        return array_values($entries);
    }

    /**
     * Sortiert selbstreferenzielle Hierarchien (`locations:location` und `irm:org_position`)
     * zuverlässig Eltern-vor-Kind, damit Export & Import in einem Durchlauf gelingen.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function sortHierarchicalRecords(string $targetKey, array $rows): array
    {
        if (count($rows) <= 1) {
            return $rows;
        }

        if ($targetKey === 'locations:location') {
            $typeRank = ['site' => 0, 'building' => 1, 'floor' => 2, 'room' => 3];
            usort($rows, static function (array $a, array $b) use ($typeRank): int {
                $ta = $typeRank[strtolower(trim((string) ($a['type'] ?? '')))] ?? 9;
                $tb = $typeRank[strtolower(trim((string) ($b['type'] ?? '')))] ?? 9;
                if ($ta !== $tb) {
                    return $ta <=> $tb;
                }
                $da = substr_count((string) ($a['full_path'] ?? ''), '/');
                $db = substr_count((string) ($b['full_path'] ?? ''), '/');
                if ($da !== $db) {
                    return $da <=> $db;
                }
                return strcmp((string) ($a['full_path'] ?? $a['code'] ?? ''), (string) ($b['full_path'] ?? $b['code'] ?? ''));
            });
            return array_values($rows);
        }

        if ($targetKey === 'irm:org_position') {
            $byCode = [];
            foreach ($rows as $idx => $r) {
                $code = strtoupper(trim((string) ($r['code'] ?? '')));
                if ($code !== '') {
                    $byCode[$code] = $idx;
                }
            }
            $visited = [];
            $inStack = [];
            $ordered = [];

            $visit = static function (int $idx) use (&$visit, &$visited, &$inStack, &$ordered, $rows, $byCode): void {
                if (isset($visited[$idx]) || isset($inStack[$idx])) {
                    return;
                }
                $inStack[$idx] = true;
                $sup = strtoupper(trim((string) ($rows[$idx]['supervisor_position_code'] ?? '')));
                if ($sup !== '' && isset($byCode[$sup]) && $byCode[$sup] !== $idx) {
                    $visit($byCode[$sup]);
                }
                unset($inStack[$idx]);
                $visited[$idx] = true;
                $ordered[] = $rows[$idx];
            };

            foreach (array_keys($rows) as $idx) {
                $visit($idx);
            }
            return $ordered;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $rawRow
     * @param array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}> $availableFields
     * @return array<string, mixed>
     */
    private function projectRowToAvailableFields(array $rawRow, array $availableFields): array
    {
        $mapped = [];
        foreach ($availableFields as $fKey => $_meta) {
            if (array_key_exists($fKey, $rawRow)) {
                $val = $rawRow[$fKey];
                $mapped[$fKey] = is_scalar($val) ? trim((string) $val) : $val;
                if ($mapped[$fKey] === '') {
                    $mapped[$fKey] = null;
                }
            }
        }
        return $mapped;
    }

    /**
     * @param array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}> $fields
     */
    private function resolveDefaultMatchingKey(
        DomainImportExportHandlerInterface $handler,
        string $entityType,
        array $fields,
    ): ?string {
        if ($handler instanceof DomainImportExportCapabilitiesInterface) {
            $key = $handler->getDefaultMatchingKey($entityType);
            if ($key !== null && array_key_exists($key, $fields)) {
                return $key;
            }
        }
        foreach ($fields as $fKey => $meta) {
            if (!empty($meta['is_identifier'])) {
                return (string) $fKey;
            }
        }
        return null;
    }

    /**
     * @param array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}> $fields
     * @return list<array<string, mixed>>
     */
    private function resolveSampleRows(
        DomainImportExportHandlerInterface $handler,
        string $entityType,
        array $fields,
    ): array {
        if ($handler instanceof DomainImportExportCapabilitiesInterface) {
            $rows = $handler->getSampleRows($entityType);
            if ($rows !== []) {
                return $rows;
            }
        }
        $row = [];
        foreach ($fields as $key => $meta) {
            $type = (string) ($meta['type'] ?? 'string');
            $options = $meta['options'] ?? [];
            if ($type === 'enum' && is_array($options) && $options !== []) {
                $first = reset($options);
                $row[$key] = is_string($first) ? $first : '';
            } elseif ($type === 'boolean' || $type === 'integer' || $type === 'number') {
                $row[$key] = '1';
            } else {
                $row[$key] = 'example_' . $key;
            }
        }
        return [$row];
    }

    private function ensureDirectories(): void
    {
        foreach ([
            $this->storageBasePath,
            $this->storageBasePath . '/staging',
            $this->storageBasePath . '/archive',
        ] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
        }
    }

    private function pruneStaleStagingFiles(): void
    {
        $stagingDir = $this->storageBasePath . '/staging';
        $cutoff = time() - 7200;
        foreach (glob($stagingDir . '/pkg_*') ?: [] as $staleFile) {
            if (is_file($staleFile) && (@filemtime($staleFile) ?: 0) < $cutoff) {
                @unlink($staleFile);
            }
        }
    }

    private function archiveStagingFile(string $stagingFile, string $originalFilename, string $ext): string
    {
        $year = $this->clock->now()->format('Y');
        $archiveDir = $this->storageBasePath . '/archive/' . $year;
        if (!is_dir($archiveDir)) {
            @mkdir($archiveDir, 0750, true);
        }
        $baseNameClean = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($originalFilename, PATHINFO_FILENAME)) ?: 'package';
        $baseNameClean = substr($baseNameClean, 0, 80);
        $archiveFilename = bin2hex(random_bytes(8)) . '_' . $baseNameClean . '.' . $ext;
        $archivePath = $archiveDir . '/' . $archiveFilename;

        copy($stagingFile, $archivePath);
        @chmod($archivePath, 0640);

        return 'archive/' . $year . '/' . $archiveFilename;
    }

    /**
     * @param list<int> $ciIds
     */
    private function reEvaluateCmdbPoliciesSafely(array $ciIds): void
    {
        try {
            $policyService = new CiPolicyEvaluationService(
                policyRepository: new \App\Repositories\CiPolicyRepository($this->pdo),
                cmdbRepository:   new \App\Repositories\CmdbRepository($this->pdo),
                auditLogger:      $this->auditLogRepository,
                pdo:              $this->pdo,
                clock:            $this->clock,
            );
            $policyService->evaluateCisByIds($ciIds);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne CMDB-Policy-Tabellen
        }
    }
}
