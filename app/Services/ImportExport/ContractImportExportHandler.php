<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Enums\LicenseModel;
use App\Repositories\AuditLogRepository;
use PDO;

/**
 * Domänen-Handler für IT-Verträge und Software-Lizenzen (SAM, F-035, F-110, F-135).
 *
 * Unterstützt zwei Entitätstypen inkl. bereichsübergreifender Inline-Referenzen:
 * - `contract`: Verträge inkl. optionaler Kosten (`has_costs`), Kündigungs-/Verlängerungsfristen,
 *   Verantwortlichem (`responsible_user_email`) sowie verknüpfter CMDB-CIs (`linked_ci_numbers` -> `contract_asset_links`).
 * - `software_license`: Lizenzpools inkl. Vertragszuordnung (`contract_number`) sowie
 *   Benutzer- und CI-Zuweisungen (`assigned_user_emails`, `assigned_ci_numbers` -> `license_assignments`).
 */
final class ContractImportExportHandler implements DomainImportExportHandlerInterface, DomainImportExportCapabilitiesInterface
{
    private const ALLOWED_COST_INTERVALS = ['monthly', 'yearly', 'one_time'];

    public function __construct(
        private PDO $pdo,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
    ) {}

    // =========================================================================
    // 1. METADATEN, FELDSCHEMATA & IDENTIFIKATOR-AUFLÖSUNG
    // =========================================================================

    public function getDomain(): ImportExportDomain
    {
        return ImportExportDomain::CONTRACTS;
    }

    public function getSupportedEntities(): array
    {
        return [
            'contract'         => 'Verträge (Wartung, SaaS, Leasing, Rahmenverträge)',
            'software_license' => 'Software-Lizenzen (Pools & Zuweisungen)',
        ];
    }

    public function getAvailableFields(string $entityType): array
    {
        if ($entityType === 'software_license') {
            return [
                'name' => [
                    'label'         => 'Lizenz-Bezeichnung / Produktname',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => true,
                ],
                'publisher' => [
                    'label'         => 'Hersteller / Publisher',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => false,
                ],
                'license_model' => [
                    'label'         => 'Lizenzmodell (named_user, device, per_core, site_enterprise)',
                    'type'          => 'enum',
                    'required'      => true,
                    'is_identifier' => false,
                    'options'       => array_map(static fn(LicenseModel $m): string => $m->value, LicenseModel::cases()),
                ],
                'total_quantity' => [
                    'label'         => 'Beschaffte Gesamtmenge (Anzahl)',
                    'type'          => 'integer',
                    'required'      => true,
                    'is_identifier' => false,
                ],
                'contract_number' => [
                    'label'         => 'Zugehörige Vertragsnummer (optional)',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'expiry_date' => [
                    'label'         => 'Ablaufdatum (JJJJ-MM-TT, optional)',
                    'type'          => 'date',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'assigned_user_emails' => [
                    'label'         => 'Zugewiesene Benutzer (E-Mails, mit Semikolon getrennt)',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'assigned_ci_numbers' => [
                    'label'         => 'Zugewiesene CMDB-CIs (CI-Nummern/-Namen, mit Semikolon getrennt)',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
            ];
        }

        // contract
        return [
            'contract_number' => [
                'label'         => 'Vertragsnummer (eindeutig, z. B. VTR-2026-001)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => true,
            ],
            'title' => [
                'label'         => 'Vertragstitel / Bezeichnung',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'contract_type' => [
                'label'         => 'Vertragstyp (maintenance, leasing, saas, framework, support)',
                'type'          => 'enum',
                'required'      => true,
                'is_identifier' => false,
                'options'       => array_map(static fn(ContractType $t): string => $t->value, ContractType::cases()),
            ],
            'vendor_name' => [
                'label'         => 'Lieferant / Vertragspartner',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'has_costs' => [
                'label'         => 'Enthält direkte Kosten (1 / Ja, 0 / Nein)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
            'cost_center' => [
                'label'         => 'Kostenstelle',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'cost_amount' => [
                'label'         => 'Betrag (EUR, Dezimalzahl)',
                'type'          => 'number',
                'required'      => false,
                'is_identifier' => false,
            ],
            'cost_interval' => [
                'label'         => 'Abrechnungsintervall (monthly, yearly, one_time)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => self::ALLOWED_COST_INTERVALS,
            ],
            'start_date' => [
                'label'         => 'Vertragsbeginn (JJJJ-MM-TT)',
                'type'          => 'date',
                'required'      => true,
                'is_identifier' => false,
            ],
            'end_date' => [
                'label'         => 'Vertragsende (JJJJ-MM-TT, optional)',
                'type'          => 'date',
                'required'      => false,
                'is_identifier' => false,
            ],
            'cancellation_period_days' => [
                'label'         => 'Kündigungsfrist in Tagen (Standard: 90)',
                'type'          => 'integer',
                'required'      => false,
                'is_identifier' => false,
            ],
            'auto_renewal_months' => [
                'label'         => 'Automatische Verlängerung in Monaten (Standard: 12)',
                'type'          => 'integer',
                'required'      => false,
                'is_identifier' => false,
            ],
            'status' => [
                'label'         => 'Status (active, terminating, expired, cancelled)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => array_map(static fn(ContractStatus $s): string => $s->value, ContractStatus::cases()),
            ],
            'responsible_user_email' => [
                'label'         => 'Vertragsverantwortlicher (E-Mail)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'linked_ci_numbers' => [
                'label'         => 'Verknüpfte CMDB-Assets (CI-Nummern/-Namen, mit Semikolon getrennt)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'notes' => [
                'label'         => 'Notizen / Bemerkungen',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
        ];
    }

    public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $clean = trim((string) $value);

        if ($entityType === 'software_license') {
            if ($matchingKey !== 'name') {
                return null;
            }
            $stmt = $this->pdo->prepare("SELECT `id` FROM `software_licenses` WHERE `name` = :val LIMIT 1");
            $stmt->execute([':val' => $clean]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }

        if ($matchingKey === 'contract_number') {
            $stmt = $this->pdo->prepare("SELECT `id` FROM `contracts` WHERE `contract_number` = :val LIMIT 1");
            $stmt->execute([':val' => $clean]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }

        return null;
    }

    // =========================================================================
    // 2. ZEILEN-VALIDIERUNG (VERTRÄGE & SOFTWARE-LIZENZEN)
    // =========================================================================

    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        if ($entityType === 'software_license') {
            return $this->validateLicenseRow($data, $matchingKey, $mode);
        }

        return $this->validateContractRow($data, $matchingKey, $mode);
    }

    private function validateContractRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $contractNumber = trim((string) ($data['contract_number'] ?? ''));
        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('contract', $matchingKey, trim((string) $data[$matchingKey]));
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["Vertrag '{$contractNumber}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["Vertrag '{$contractNumber}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        $title = trim((string) ($data['title'] ?? ''));
        $vendor = trim((string) ($data['vendor_name'] ?? ''));

        if ($existingId === null) {
            if ($contractNumber === '') {
                $errors[] = "Pflichtfeld 'contract_number' fehlt.";
            }
            if ($title === '') {
                $errors[] = "Pflichtfeld 'title' fehlt.";
            }
            if ($vendor === '') {
                $errors[] = "Pflichtfeld 'vendor_name' fehlt.";
            }
        }

        if ($contractNumber !== '') {
            $normalized['contract_number'] = $contractNumber;
        }
        if ($title !== '') {
            $normalized['title'] = $title;
        }
        if ($vendor !== '') {
            $normalized['vendor_name'] = $vendor;
        }

        // Vertragstyp
        $rawType = strtolower(trim((string) ($data['contract_type'] ?? '')));
        if ($rawType !== '') {
            $typeEnum = ContractType::tryFrom($rawType);
            if ($typeEnum === null) {
                $errors[] = "Ungültiger Vertragstyp '{$rawType}'. Erlaubt: maintenance, leasing, saas, framework, support.";
            } else {
                $normalized['contract_type'] = $typeEnum->value;
            }
        } elseif ($existingId === null) {
            $errors[] = "Pflichtfeld 'contract_type' fehlt.";
        }

        // Status
        if ($existingId === null || (array_key_exists('status', $data) && trim((string) $data['status']) !== '')) {
            $rawStatus = strtolower(trim((string) ($data['status'] ?? ContractStatus::ACTIVE->value)));
            $statusEnum = ContractStatus::tryFrom($rawStatus);
            if ($statusEnum === null) {
                $errors[] = "Ungültiger Vertragsstatus '{$rawStatus}'. Erlaubt: active, terminating, expired, cancelled.";
            } else {
                $normalized['status'] = $statusEnum->value;
            }
        }

        // Kosten-Logik (F-110: has_costs optional)
        $hasCosts = null;
        if (array_key_exists('has_costs', $data) && trim((string) $data['has_costs']) !== '') {
            $hasCosts = in_array(strtolower(trim((string) $data['has_costs'])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            $normalized['has_costs'] = $hasCosts;
        } elseif ($existingId === null) {
            $hasCosts = 1;
            $normalized['has_costs'] = 1;
        }

        if (array_key_exists('cost_center', $data)) {
            $cc = trim((string) ($data['cost_center'] ?? ''));
            $normalized['cost_center'] = $cc !== '' ? $cc : null;
        } elseif ($existingId === null) {
            $normalized['cost_center'] = null;
        }

        if ($hasCosts === 0) {
            $normalized['cost_amount'] = null;
        } elseif (array_key_exists('cost_amount', $data)) {
            $rawAmt = str_replace(',', '.', trim((string) ($data['cost_amount'] ?? '')));
            if ($rawAmt === '') {
                $normalized['cost_amount'] = null;
            } elseif (!is_numeric($rawAmt) || (float) $rawAmt < 0) {
                $errors[] = "Ungültiger Kostenbetrag '{$data['cost_amount']}'.";
            } else {
                $normalized['cost_amount'] = round((float) $rawAmt, 2);
            }
        } elseif ($existingId === null) {
            $normalized['cost_amount'] = null;
        }

        if ($existingId === null || (array_key_exists('cost_interval', $data) && trim((string) $data['cost_interval']) !== '')) {
            $interval = strtolower(trim((string) ($data['cost_interval'] ?? 'yearly')));
            if (!in_array($interval, self::ALLOWED_COST_INTERVALS, true)) {
                $errors[] = "Ungültiges Abrechnungsintervall '{$interval}'. Erlaubt: monthly, yearly, one_time.";
            } else {
                $normalized['cost_interval'] = $interval;
            }
        }

        // Laufzeitdaten
        $startDate = trim((string) ($data['start_date'] ?? ''));
        if ($startDate !== '') {
            if (!$this->isValidIsoDate($startDate)) {
                $errors[] = "Ungültiges Startdatum 'start_date': '{$startDate}' (JJJJ-MM-TT erwartet).";
            } else {
                $normalized['start_date'] = $startDate;
            }
        } elseif ($existingId === null) {
            $errors[] = "Pflichtfeld 'start_date' (JJJJ-MM-TT) fehlt.";
        }

        if (array_key_exists('end_date', $data)) {
            $endDate = trim((string) ($data['end_date'] ?? ''));
            if ($endDate === '') {
                $normalized['end_date'] = null;
            } elseif (!$this->isValidIsoDate($endDate)) {
                $errors[] = "Ungültiges Enddatum 'end_date': '{$endDate}' (JJJJ-MM-TT erwartet).";
            } elseif ($startDate !== '' && $this->isValidIsoDate($startDate) && $endDate < $startDate) {
                $errors[] = "Enddatum '{$endDate}' darf nicht vor Startdatum '{$startDate}' liegen.";
            } else {
                $normalized['end_date'] = $endDate;
            }
        } elseif ($existingId === null) {
            $normalized['end_date'] = null;
        }

        if (array_key_exists('cancellation_period_days', $data) && trim((string) $data['cancellation_period_days']) !== '') {
            if (!ctype_digit(trim((string) $data['cancellation_period_days']))) {
                $errors[] = "Kündigungsfrist muss eine nicht-negative Ganzzahl sein.";
            } else {
                $normalized['cancellation_period_days'] = (int) $data['cancellation_period_days'];
            }
        } elseif ($existingId === null) {
            $normalized['cancellation_period_days'] = 90;
        }

        if (array_key_exists('auto_renewal_months', $data) && trim((string) $data['auto_renewal_months']) !== '') {
            if (!ctype_digit(trim((string) $data['auto_renewal_months']))) {
                $errors[] = "Verlängerungszeitraum muss eine nicht-negative Ganzzahl sein.";
            } else {
                $normalized['auto_renewal_months'] = (int) $data['auto_renewal_months'];
            }
        } elseif ($existingId === null) {
            $normalized['auto_renewal_months'] = 12;
        }

        // Verantwortlicher Benutzer (kein user_id = 1 Fallback!)
        $respEmail = trim((string) ($data['responsible_user_email'] ?? ''));
        if ($respEmail !== '') {
            $respUserId = $this->resolveUserIdByEmail($respEmail);
            if ($respUserId === null) {
                $errors[] = "Vertragsverantwortlicher mit E-Mail '{$respEmail}' wurde nicht gefunden.";
            } else {
                $normalized['responsible_user_id'] = $respUserId;
            }
        } elseif ($existingId === null) {
            $errors[] = "Pflichtfeld 'responsible_user_email' fehlt.";
        }

        if (array_key_exists('notes', $data)) {
            $notes = trim((string) ($data['notes'] ?? ''));
            $normalized['notes'] = $notes !== '' ? $notes : null;
        } elseif ($existingId === null) {
            $normalized['notes'] = null;
        }

        // Inline-Referenz: Verknüpfte CIs (`linked_ci_numbers`)
        if (array_key_exists('linked_ci_numbers', $data)) {
            $rawCis = trim((string) ($data['linked_ci_numbers'] ?? ''));
            if ($rawCis === '') {
                $normalized['_linked_ci_ids'] = [];
            } else {
                $ciIds = [];
                foreach ($this->splitMultiValue($rawCis) as $ciRef) {
                    $ciId = $this->resolveCiId($ciRef);
                    if ($ciId === null) {
                        $errors[] = "Verknüpftes CMDB-CI '{$ciRef}' wurde nicht gefunden.";
                    } else {
                        $ciIds[$ciId] = $ciId;
                    }
                }
                $normalized['_linked_ci_ids'] = array_values($ciIds);
            }
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        return ValidationResultDto::success($existingId !== null ? 'update' : 'insert', $normalized, $existingId);
    }

    private function validateLicenseRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $name = trim((string) ($data['name'] ?? ''));
        $publisher = trim((string) ($data['publisher'] ?? ''));

        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('software_license', $matchingKey, trim((string) $data[$matchingKey]));
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["Software-Lizenz '{$name}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["Software-Lizenz '{$name}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        if ($existingId === null) {
            if ($name === '') {
                $errors[] = "Pflichtfeld 'name' fehlt.";
            }
            if ($publisher === '') {
                $errors[] = "Pflichtfeld 'publisher' fehlt.";
            }
        }
        if ($name !== '') {
            $normalized['name'] = $name;
        }
        if ($publisher !== '') {
            $normalized['publisher'] = $publisher;
        }

        $rawModel = strtolower(trim((string) ($data['license_model'] ?? '')));
        if ($rawModel !== '') {
            $modelEnum = LicenseModel::tryFrom($rawModel);
            if ($modelEnum === null) {
                $errors[] = "Ungültiges Lizenzmodell '{$rawModel}'. Erlaubt: named_user, device, per_core, site_enterprise.";
            } else {
                $normalized['license_model'] = $modelEnum->value;
            }
        } elseif ($existingId === null) {
            $errors[] = "Pflichtfeld 'license_model' fehlt.";
        }

        if (array_key_exists('total_quantity', $data) && trim((string) $data['total_quantity']) !== '') {
            $qtyStr = trim((string) $data['total_quantity']);
            if (!ctype_digit($qtyStr) || (int) $qtyStr < 1) {
                $errors[] = "Gesamtmenge 'total_quantity' muss eine Ganzzahl >= 1 sein.";
            } else {
                $normalized['total_quantity'] = (int) $qtyStr;
            }
        } elseif ($existingId === null) {
            $normalized['total_quantity'] = 1;
        }

        if (array_key_exists('contract_number', $data)) {
            $cNum = trim((string) ($data['contract_number'] ?? ''));
            if ($cNum === '') {
                $normalized['contract_id'] = null;
            } else {
                $cId = $this->findExistingIdentifier('contract', 'contract_number', $cNum);
                if ($cId === null) {
                    $errors[] = "Zugehöriger Vertrag '{$cNum}' wurde nicht gefunden.";
                } else {
                    $normalized['contract_id'] = $cId;
                }
            }
        } elseif ($existingId === null) {
            $normalized['contract_id'] = null;
        }

        if (array_key_exists('expiry_date', $data)) {
            $exp = trim((string) ($data['expiry_date'] ?? ''));
            if ($exp === '') {
                $normalized['expiry_date'] = null;
            } elseif (!$this->isValidIsoDate($exp)) {
                $errors[] = "Ungültiges Ablaufdatum 'expiry_date': '{$exp}' (JJJJ-MM-TT erwartet).";
            } else {
                $normalized['expiry_date'] = $exp;
            }
        } elseif ($existingId === null) {
            $normalized['expiry_date'] = null;
        }

        // Inline-Referenzen: Zugewiesene Benutzer & CIs (`license_assignments`)
        if (array_key_exists('assigned_user_emails', $data)) {
            $rawUsers = trim((string) ($data['assigned_user_emails'] ?? ''));
            if ($rawUsers === '') {
                $normalized['_assigned_user_ids'] = [];
            } else {
                $userIds = [];
                foreach ($this->splitMultiValue($rawUsers) as $email) {
                    $uid = $this->resolveUserIdByEmail($email);
                    if ($uid === null) {
                        $errors[] = "Zugewiesener Lizenz-Benutzer '{$email}' wurde nicht gefunden.";
                    } else {
                        $userIds[$uid] = $uid;
                    }
                }
                $normalized['_assigned_user_ids'] = array_values($userIds);
            }
        }

        if (array_key_exists('assigned_ci_numbers', $data)) {
            $rawCis = trim((string) ($data['assigned_ci_numbers'] ?? ''));
            if ($rawCis === '') {
                $normalized['_assigned_ci_ids'] = [];
            } else {
                $ciIds = [];
                foreach ($this->splitMultiValue($rawCis) as $ciRef) {
                    $cid = $this->resolveCiId($ciRef);
                    if ($cid === null) {
                        $errors[] = "Zugewiesenes Lizenz-CI '{$ciRef}' wurde nicht gefunden.";
                    } else {
                        $ciIds[$cid] = $cid;
                    }
                }
                $normalized['_assigned_ci_ids'] = array_values($ciIds);
            }
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        return ValidationResultDto::success($existingId !== null ? 'update' : 'insert', $normalized, $existingId);
    }

    // =========================================================================
    // 3. PERSISTENZ (INSERT / UPDATE) & INLINE-VERKNÜPFUNGEN
    // =========================================================================

    public function executeInsert(string $entityType, array $data, int $userId): int
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        if ($entityType === 'software_license') {
            $stmt = $this->pdo->prepare("
                INSERT INTO `software_licenses` (
                    `name`, `publisher`, `license_model`, `total_quantity`,
                    `contract_id`, `expiry_date`, `created_at`, `updated_at`
                ) VALUES (
                    :name, :publisher, :license_model, :total_quantity,
                    :contract_id, :expiry_date, :created_at, :updated_at
                )
            ");
            $stmt->execute([
                ':name'           => (string) $data['name'],
                ':publisher'      => (string) $data['publisher'],
                ':license_model'  => (string) $data['license_model'],
                ':total_quantity' => (int) ($data['total_quantity'] ?? 1),
                ':contract_id'    => $data['contract_id'] ?? null,
                ':expiry_date'    => $data['expiry_date'] ?? null,
                ':created_at'     => $nowStr,
                ':updated_at'     => $nowStr,
            ]);
            $newId = (int) $this->pdo->lastInsertId();

            if (array_key_exists('_assigned_user_ids', $data) && is_array($data['_assigned_user_ids'])) {
                $this->syncLicenseUserAssignments($newId, $data['_assigned_user_ids'], $nowStr);
            }
            if (array_key_exists('_assigned_ci_ids', $data) && is_array($data['_assigned_ci_ids'])) {
                $this->syncLicenseCiAssignments($newId, $data['_assigned_ci_ids'], $nowStr);
            }

            $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto($userId, 'software_license', $newId, 'imported_insert', null, $auditNew),
                $now
            );
            return $newId;
        }

        // contract
        $stmt = $this->pdo->prepare("
            INSERT INTO `contracts` (
                `contract_number`, `title`, `contract_type`, `vendor_name`,
                `cost_center`, `has_costs`, `cost_amount`, `cost_interval`,
                `start_date`, `end_date`, `cancellation_period_days`, `auto_renewal_months`,
                `status`, `responsible_user_id`, `notes`, `created_at`, `updated_at`
            ) VALUES (
                :contract_number, :title, :contract_type, :vendor_name,
                :cost_center, :has_costs, :cost_amount, :cost_interval,
                :start_date, :end_date, :cancellation_period_days, :auto_renewal_months,
                :status, :responsible_user_id, :notes, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            ':contract_number'          => (string) $data['contract_number'],
            ':title'                    => (string) $data['title'],
            ':contract_type'            => (string) $data['contract_type'],
            ':vendor_name'              => (string) $data['vendor_name'],
            ':cost_center'              => $data['cost_center'] ?? null,
            ':has_costs'                => (int) ($data['has_costs'] ?? 1),
            ':cost_amount'              => $data['cost_amount'] ?? null,
            ':cost_interval'            => (string) ($data['cost_interval'] ?? 'yearly'),
            ':start_date'               => (string) $data['start_date'],
            ':end_date'                 => $data['end_date'] ?? null,
            ':cancellation_period_days' => (int) ($data['cancellation_period_days'] ?? 90),
            ':auto_renewal_months'      => (int) ($data['auto_renewal_months'] ?? 12),
            ':status'                   => (string) ($data['status'] ?? ContractStatus::ACTIVE->value),
            ':responsible_user_id'      => (int) $data['responsible_user_id'],
            ':notes'                    => $data['notes'] ?? null,
            ':created_at'               => $nowStr,
            ':updated_at'               => $nowStr,
        ]);

        $newId = (int) $this->pdo->lastInsertId();

        if (array_key_exists('_linked_ci_ids', $data) && is_array($data['_linked_ci_ids'])) {
            $this->syncContractAssetLinks($newId, $data['_linked_ci_ids'], $nowStr);
        }

        $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'contract', $newId, 'imported_insert', null, $auditNew),
            $now
        );
        return $newId;
    }

    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        if ($entityType === 'software_license') {
            $stmtOld = $this->pdo->prepare("SELECT * FROM `software_licenses` WHERE `id` = :id LIMIT 1");
            $stmtOld->execute([':id' => $id]);
            $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

            $fields = [];
            $params = [':id' => $id];
            foreach (['name', 'publisher', 'license_model', 'total_quantity', 'contract_id', 'expiry_date'] as $col) {
                if (array_key_exists($col, $data)) {
                    $fields[] = "`{$col}` = :{$col}";
                    $params[':' . $col] = $data[$col];
                }
            }
            $fields[] = "`updated_at` = :updated_at";
            $params[':updated_at'] = $nowStr;

            $stmt = $this->pdo->prepare("UPDATE `software_licenses` SET " . implode(', ', $fields) . " WHERE `id` = :id");
            $stmt->execute($params);

            if (array_key_exists('_assigned_user_ids', $data) && is_array($data['_assigned_user_ids'])) {
                $this->syncLicenseUserAssignments($id, $data['_assigned_user_ids'], $nowStr);
            }
            if (array_key_exists('_assigned_ci_ids', $data) && is_array($data['_assigned_ci_ids'])) {
                $this->syncLicenseCiAssignments($id, $data['_assigned_ci_ids'], $nowStr);
            }

            $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto($userId, 'software_license', $id, 'imported_update', $oldRow ?: null, $auditNew),
                $now
            );
            return;
        }

        // contract
        $stmtOld = $this->pdo->prepare("SELECT * FROM `contracts` WHERE `id` = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

        $fields = [];
        $params = [':id' => $id];
        foreach ([
            'contract_number', 'title', 'contract_type', 'vendor_name',
            'cost_center', 'has_costs', 'cost_amount', 'cost_interval',
            'start_date', 'end_date', 'cancellation_period_days', 'auto_renewal_months',
            'status', 'responsible_user_id', 'notes',
        ] as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "`{$col}` = :{$col}";
                $params[':' . $col] = $data[$col];
            }
        }
        $fields[] = "`updated_at` = :updated_at";
        $params[':updated_at'] = $nowStr;

        $stmt = $this->pdo->prepare("UPDATE `contracts` SET " . implode(', ', $fields) . " WHERE `id` = :id");
        $stmt->execute($params);

        if (array_key_exists('_linked_ci_ids', $data) && is_array($data['_linked_ci_ids'])) {
            $this->syncContractAssetLinks($id, $data['_linked_ci_ids'], $nowStr);
        }

        $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'contract', $id, 'imported_update', $oldRow ?: null, $auditNew),
            $now
        );
    }

    // =========================================================================
    // 4. DATENEXPORT, FILTER, MUSTERDATEN & ALIASE
    // =========================================================================

    public function getExportData(string $entityType, ?array $filters = null): array
    {
        $params = [];

        if ($entityType === 'software_license') {
            $sql = "
                SELECT sl.id, sl.name, sl.publisher, sl.license_model, sl.total_quantity,
                       c.contract_number, sl.expiry_date, sl.created_at, sl.updated_at
                FROM `software_licenses` sl
                LEFT JOIN `contracts` c ON c.id = sl.contract_id
                WHERE 1=1
            ";
            if (!empty($filters['license_model'])) {
                $sql .= " AND sl.license_model = :license_model";
                $params[':license_model'] = trim((string) $filters['license_model']);
            }
            if (!empty($filters['search'])) {
                $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $sql .= " AND (sl.name LIKE :q1 ESCAPE '!' OR sl.publisher LIKE :q2 ESCAPE '!' OR c.contract_number LIKE :q3 ESCAPE '!')";
                $params[':q1'] = $needle;
                $params[':q2'] = $needle;
                $params[':q3'] = $needle;
            }
            $sql .= " ORDER BY sl.name ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            $userAssignments = $this->fetchLicenseUserAssignmentsMap();
            $ciAssignments = $this->fetchLicenseCiAssignmentsMap();

            $rows = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $licId = (int) $row['id'];
                unset($row['id']);
                $row['assigned_user_emails'] = isset($userAssignments[$licId]) ? implode('; ', $userAssignments[$licId]) : '';
                $row['assigned_ci_numbers'] = isset($ciAssignments[$licId]) ? implode('; ', $ciAssignments[$licId]) : '';
                $rows[] = $row;
            }
            return $rows;
        }

        // contract
        $sql = "
            SELECT c.id, c.contract_number, c.title, c.contract_type, c.vendor_name,
                   c.has_costs, c.cost_center, c.cost_amount, c.cost_interval,
                   c.start_date, c.end_date, c.cancellation_period_days, c.auto_renewal_months,
                   c.status, u.email AS responsible_user_email, c.notes, c.created_at, c.updated_at
            FROM `contracts` c
            LEFT JOIN `users` u ON u.id = c.responsible_user_id
            WHERE 1=1
        ";
        if (!empty($filters['contract_type'])) {
            $sql .= " AND c.contract_type = :contract_type";
            $params[':contract_type'] = trim((string) $filters['contract_type']);
        }
        if (!empty($filters['status'])) {
            $sql .= " AND c.status = :status";
            $params[':status'] = trim((string) $filters['status']);
        }
        if (isset($filters['has_costs']) && $filters['has_costs'] !== '' && $filters['has_costs'] !== null) {
            $sql .= " AND c.has_costs = :has_costs";
            $params[':has_costs'] = in_array(strtolower((string) $filters['has_costs']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        }
        if (!empty($filters['search'])) {
            $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (c.contract_number LIKE :q1 ESCAPE '!' OR c.title LIKE :q2 ESCAPE '!' OR c.vendor_name LIKE :q3 ESCAPE '!')";
            $params[':q1'] = $needle;
            $params[':q2'] = $needle;
            $params[':q3'] = $needle;
        }
        $sql .= " ORDER BY c.contract_number ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $cisByContract = $this->fetchLinkedCiNumbersByContractId();
        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cId = (int) $row['id'];
            unset($row['id']);
            $row['linked_ci_numbers'] = isset($cisByContract[$cId]) ? implode('; ', $cisByContract[$cId]) : '';
            $rows[] = $row;
        }
        return $rows;
    }

    public function getExportFilterDefinitions(string $entityType): array
    {
        if ($entityType === 'software_license') {
            $modelOptions = [];
            foreach (LicenseModel::cases() as $m) {
                $modelOptions[$m->value] = $m->label();
            }
            return [
                'license_model' => [
                    'label'   => 'Lizenzmodell',
                    'type'    => 'select',
                    'options' => $modelOptions,
                ],
                'search' => [
                    'label'       => 'Suchbegriff (Lizenzname, Hersteller, Vertragsnummer)',
                    'type'        => 'text',
                    'placeholder' => 'z. B. Microsoft oder VTR-2026',
                ],
            ];
        }

        $typeOptions = [];
        foreach (ContractType::cases() as $t) {
            $typeOptions[$t->value] = $t->label();
        }
        $statusOptions = [];
        foreach (ContractStatus::cases() as $s) {
            $statusOptions[$s->value] = $s->label();
        }
        return [
            'contract_type' => [
                'label'   => 'Vertragstyp',
                'type'    => 'select',
                'options' => $typeOptions,
            ],
            'status' => [
                'label'   => 'Status',
                'type'    => 'select',
                'options' => $statusOptions,
            ],
            'has_costs' => [
                'label'   => 'Kostenpflichtig',
                'type'    => 'select',
                'options' => ['1' => 'Ja (mit Kosten)', '0' => 'Nein (kostenfrei)'],
            ],
            'search' => [
                'label'       => 'Suchbegriff (Vertragsnr., Titel, Lieferant)',
                'type'        => 'text',
                'placeholder' => 'z. B. VTR-2026 oder SaaS',
            ],
        ];
    }

    public function getSampleRows(string $entityType): array
    {
        if ($entityType === 'software_license') {
            return [
                [
                    'name'                 => 'Microsoft 365 E3',
                    'publisher'            => 'Microsoft',
                    'license_model'        => 'named_user',
                    'total_quantity'       => '150',
                    'contract_number'      => 'VTR-2026-001',
                    'expiry_date'          => '2027-12-31',
                    'assigned_user_emails' => 'admin@serviceanker.local',
                    'assigned_ci_numbers'  => '',
                ],
            ];
        }

        return [
            [
                'contract_number'          => 'VTR-2026-001',
                'title'                    => 'Enterprise SaaS Rahmenvertrag',
                'contract_type'            => 'saas',
                'vendor_name'              => 'Muster-Cloud GmbH',
                'has_costs'                => '1',
                'cost_center'              => 'KST-IT-400',
                'cost_amount'              => '24000.00',
                'cost_interval'            => 'yearly',
                'start_date'               => '2026-01-01',
                'end_date'                 => '2027-12-31',
                'cancellation_period_days' => '90',
                'auto_renewal_months'      => '12',
                'status'                   => 'active',
                'responsible_user_email'   => 'admin@serviceanker.local',
                'linked_ci_numbers'        => 'CI-SW-260001',
                'notes'                    => 'Jährliche Lizenzanpassung möglich',
            ],
        ];
    }

    public function getFieldAliases(string $entityType): array
    {
        if ($entityType === 'software_license') {
            return [
                'name'                 => ['lizenz', 'produkt', 'bezeichnung', 'license_name'],
                'publisher'            => ['hersteller', 'anbieter', 'vendor'],
                'license_model'        => ['modell', 'lizenzmodell', 'metrik'],
                'total_quantity'       => ['menge', 'anzahl', 'lizenzen', 'quantity', 'seats'],
                'contract_number'      => ['vertrag', 'vertragsnummer', 'contract'],
                'expiry_date'          => ['ablaufdatum', 'gueltig_bis', 'end_date'],
                'assigned_user_emails' => ['benutzer', 'users', 'nutzer', 'assigned_users'],
                'assigned_ci_numbers'  => ['cis', 'geraete', 'assets', 'assigned_cis'],
            ];
        }

        return [
            'contract_number'          => ['vertragsnummer', 'vertragsnr', 'nummer', 'contract_no'],
            'title'                    => ['titel', 'bezeichnung', 'name', 'vertrag'],
            'contract_type'            => ['typ', 'vertragstyp', 'kategorie', 'art'],
            'vendor_name'              => ['lieferant', 'anbieter', 'vertragspartner', 'vendor', 'hersteller'],
            'has_costs'                => ['kostenpflichtig', 'mit_kosten'],
            'cost_center'              => ['kostenstelle', 'kst'],
            'cost_amount'              => ['betrag', 'kosten', 'preis', 'amount'],
            'cost_interval'            => ['intervall', 'zyklus', 'abrechnung'],
            'start_date'               => ['beginn', 'startdatum', 'gueltig_ab'],
            'end_date'                 => ['ende', 'enddatum', 'laufzeitende', 'gueltig_bis'],
            'cancellation_period_days' => ['kuendigungsfrist', 'frist_tage'],
            'auto_renewal_months'      => ['verlaengerung', 'verlaengerung_monate'],
            'status'                   => ['zustand', 'state'],
            'responsible_user_email'   => ['verantwortlicher', 'owner', 'ansprechpartner', 'email'],
            'linked_ci_numbers'        => ['cis', 'assets', 'verknuepfte_cis', 'linked_cis'],
            'notes'                    => ['notizen', 'bemerkungen', 'beschreibung'],
        ];
    }

    public function getDefaultMatchingKey(string $entityType): ?string
    {
        return $entityType === 'software_license' ? 'name' : 'contract_number';
    }

    // =========================================================================
    // 5. INTERNE HELFER
    // =========================================================================

    private function resolveUserIdByEmail(string $email): ?int
    {
        $stmt = $this->pdo->prepare("SELECT `id` FROM `users` WHERE `email` = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    private function resolveCiId(string $ref): ?int
    {
        $stmt = $this->pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `ci_number` = :cnum OR `name` = :cname LIMIT 1");
        $stmt->execute([':cnum' => $ref, ':cname' => $ref]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    private function isValidIsoDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $dt !== false && $dt->format('Y-m-d') === $value;
    }

    /**
     * @return list<string>
     */
    private function splitMultiValue(string $raw): array
    {
        $parts = preg_split('/[;,]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $t = trim($p);
            if ($t !== '') {
                $out[] = $t;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * @param list<int> $ciIds
     */
    private function syncContractAssetLinks(int $contractId, array $ciIds, string $nowStr): void
    {
        $del = $this->pdo->prepare("DELETE FROM `contract_asset_links` WHERE `contract_id` = :cid");
        $del->execute([':cid' => $contractId]);

        if ($ciIds === []) {
            return;
        }
        $ins = $this->pdo->prepare("
            INSERT INTO `contract_asset_links` (`contract_id`, `ci_item_id`, `created_at`)
            VALUES (:cid, :ci_id, :created_at)
        ");
        foreach (array_unique($ciIds) as $ciId) {
            $ins->execute([':cid' => $contractId, ':ci_id' => (int) $ciId, ':created_at' => $nowStr]);
        }
    }

    /**
     * @param list<int> $userIds
     */
    private function syncLicenseUserAssignments(int $licenseId, array $userIds, string $nowStr): void
    {
        $del = $this->pdo->prepare("DELETE FROM `license_assignments` WHERE `license_id` = :lid AND `user_id` IS NOT NULL");
        $del->execute([':lid' => $licenseId]);

        if ($userIds === []) {
            return;
        }
        $ins = $this->pdo->prepare("
            INSERT INTO `license_assignments` (`license_id`, `user_id`, `ci_item_id`, `assigned_at`)
            VALUES (:lid, :uid, NULL, :assigned_at)
        ");
        foreach (array_unique($userIds) as $uid) {
            $ins->execute([':lid' => $licenseId, ':uid' => (int) $uid, ':assigned_at' => $nowStr]);
        }
    }

    /**
     * @param list<int> $ciIds
     */
    private function syncLicenseCiAssignments(int $licenseId, array $ciIds, string $nowStr): void
    {
        $del = $this->pdo->prepare("DELETE FROM `license_assignments` WHERE `license_id` = :lid AND `ci_item_id` IS NOT NULL");
        $del->execute([':lid' => $licenseId]);

        if ($ciIds === []) {
            return;
        }
        $ins = $this->pdo->prepare("
            INSERT INTO `license_assignments` (`license_id`, `user_id`, `ci_item_id`, `assigned_at`)
            VALUES (:lid, NULL, :ci_id, :assigned_at)
        ");
        foreach (array_unique($ciIds) as $ciId) {
            $ins->execute([':lid' => $licenseId, ':ci_id' => (int) $ciId, ':assigned_at' => $nowStr]);
        }
    }

    /**
     * @return array<int, list<string>>
     */
    private function fetchLinkedCiNumbersByContractId(): array
    {
        $map = [];
        $stmt = $this->pdo->query("
            SELECT cal.contract_id, ci.ci_number, ci.name
            FROM `contract_asset_links` cal
            INNER JOIN `configuration_items` ci ON ci.id = cal.ci_item_id
            ORDER BY ci.ci_number ASC
        ");
        if ($stmt !== false) {
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $label = !empty($row['ci_number']) ? (string) $row['ci_number'] : (string) $row['name'];
                $map[(int) $row['contract_id']][] = $label;
            }
        }
        return $map;
    }

    /**
     * @return array<int, list<string>>
     */
    private function fetchLicenseUserAssignmentsMap(): array
    {
        $map = [];
        $stmt = $this->pdo->query("
            SELECT la.license_id, u.email
            FROM `license_assignments` la
            INNER JOIN `users` u ON u.id = la.user_id
            WHERE la.user_id IS NOT NULL
            ORDER BY u.email ASC
        ");
        if ($stmt !== false) {
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $map[(int) $row['license_id']][] = (string) $row['email'];
            }
        }
        return $map;
    }

    /**
     * @return array<int, list<string>>
     */
    private function fetchLicenseCiAssignmentsMap(): array
    {
        $map = [];
        $stmt = $this->pdo->query("
            SELECT la.license_id, ci.ci_number, ci.name
            FROM `license_assignments` la
            INNER JOIN `configuration_items` ci ON ci.id = la.ci_item_id
            WHERE la.ci_item_id IS NOT NULL
            ORDER BY ci.ci_number ASC
        ");
        if ($stmt !== false) {
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $label = !empty($row['ci_number']) ? (string) $row['ci_number'] : (string) $row['name'];
                $map[(int) $row['license_id']][] = $label;
            }
        }
        return $map;
    }
}
