<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\Procurement\SaveProcurementBlueprintDto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementBlueprint;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AuditLogRepository;
use PDO;
use Throwable;

/**
 * Verwaltet Prozess-Blueprints für die Anwendungsbeschaffung & App-Governance (F-046).
 *
 * Kapselt:
 * - Speicherung, Klonen und Seeding mehrstufiger Beschaffungs-Blueprints (SaaS/Cloud & On-Premise)
 * - Invariante Durchsetzung der 4 permanenten Governance-Pflichtfelder (federführendes Service-Center,
 *   Business Owner, fachliche und technische Administration)
 * - Automatische Voranstellung der Phase 0 (Triage & Rollenübernahme-Gates)
 * - Tiefensuche-basierte DAG-Zyklusprüfung (validateStagesAndDag) für parallele Prüf-Gates
 *
 * Alle schreibenden Operationen erfolgen atomar mit Audit-Log-Eintrag (Architekturregel 5).
 */
class AppProcurementBlueprintService
{
    /**
     * Unveränderliche Governance-Pflichtfelder in Schritt 2 jedes Beschaffungsantrags.
     * Dürfen im Blueprint-Editor weder deaktiviert noch als optional markiert werden,
     * da die Phase-0-Rollenübernahme-Gates und der spätere CMDB-/IRM-Handover zwingend darauf aufbauen.
     */
    public const PERMANENT_GOVERNANCE_KEYS = [
        'service_center_id',
        'business_owner',
        'functional_admin',
        'technical_owner',
    ];

    private PDO $pdo;
    private AppProcurementBlueprintRepository $blueprintRepository;
    private AuditLogRepository $auditLogRepository;
    private ClockInterface $clock;

    public function __construct(
        ?PDO $pdo = null,
        ?AppProcurementBlueprintRepository $blueprintRepository = null,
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
        $this->pdo                 = $resolvedPdo ?? new class extends PDO { public function __construct() {} };
        $this->blueprintRepository = $blueprintRepository ?? new AppProcurementBlueprintRepository($this->pdo);
        $this->auditLogRepository  = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->clock               = $clock ?? new SystemClock();
    }

    // =========================================================================
    // 1. Blueprint-Abruf, Persistenz & Klonen
    // =========================================================================

    /**
     * @return list<AppProcurementBlueprint>
     */
    public function getAllBlueprints(bool $onlyActive = false): array
    {
        $this->ensureDefaultBlueprintsSeeded();
        return $this->blueprintRepository->findAll($onlyActive);
    }

    public function getBlueprintById(int $id): AppProcurementBlueprint
    {
        $this->ensureDefaultBlueprintsSeeded();
        $bp = $this->blueprintRepository->findById($id);
        if ($bp === null) {
            throw new NotFoundException("Beschaffungs-Blueprint #{$id} wurde nicht gefunden.");
        }
        return $bp;
    }

    public function saveBlueprint(
        SaveProcurementBlueprintDto $dto,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementBlueprint {
        $name = trim($dto->name);
        $slug = strtolower(trim($dto->slug));
        if ($name === '' || strlen($name) < 3) {
            throw new ValidationException('Der Name des Blueprints muss mindestens 3 Zeichen lang sein.', ['name' => 'Mindestens 3 Zeichen erforderlich']);
        }
        if ($slug === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            throw new ValidationException('Das Kürzel (Slug) darf nur Kleinbuchstaben, Zahlen und Bindestriche enthalten.', ['slug' => 'Ungültiges Format']);
        }
        if ($dto->stagesDefinition === []) {
            throw new ValidationException('Ein Blueprint muss mindestens eine Prozess-Phase mit einem Prüf-Gate enthalten.', ['stages_definition' => 'Mindestens eine Phase erforderlich']);
        }

        if ($dto->defaultServiceCenterId === null || $dto->defaultServiceCenterId <= 0) {
            throw new ValidationException('Bitte wähle ein federführendes Standard-Service-Center für den Blueprint aus.', ['default_service_center_id' => 'Pflichtfeld']);
        }

        $allowedScIds = array_values(array_unique(array_filter(array_map('intval', $dto->allowedServiceCenterIds), fn(int $id) => $id > 0)));
        if ($allowedScIds === []) {
            $allowedScIds = [$dto->defaultServiceCenterId];
        } elseif (!in_array($dto->defaultServiceCenterId, $allowedScIds, true)) {
            throw new ValidationException('Das Standard-Service-Center muss in der Liste der freigegebenen Service-Center enthalten sein.', ['default_service_center_id' => 'Ungültige Auswahl']);
        }

        $normalizedGovSchema = [];
        $permanentGovKeys = ['service_center_id', 'business_owner', 'functional_admin', 'technical_owner'];
        foreach ($dto->governanceFormSchema as $govField) {
            if (is_array($govField) && in_array((string) ($govField['key'] ?? ''), $permanentGovKeys, true)) {
                $govField['required'] = true;
                if (array_key_exists('is_active', $govField)) {
                    $govField['is_active'] = true;
                }
            }
            $normalizedGovSchema[] = $govField;
        }
        $normalizedPdfConfig = $dto->pdfConfig;
        if (!isset($normalizedPdfConfig['transition_config']) || !is_array($normalizedPdfConfig['transition_config'])) {
            $normalizedPdfConfig['transition_config'] = self::getDefaultTransitionConfig();
        }

        $dtoToSave = new SaveProcurementBlueprintDto(
            id:                     $dto->id,
            name:                   $dto->name,
            slug:                   $dto->slug,
            description:            $dto->description,
            icon:                   $dto->icon,
            intakeFormSchema:       $dto->intakeFormSchema,
            stagesDefinition:       $dto->stagesDefinition,
            pdfConfig:              $normalizedPdfConfig,
            defaultServiceCenterId: $dto->defaultServiceCenterId,
            isActive:               $dto->isActive,
            completionRecipients:   $dto->completionRecipients,
            defaultCiType:          $dto->defaultCiType,
            governanceFormSchema:   $normalizedGovSchema,
            notificationRecipients: $dto->notificationRecipients,
            allowedServiceCenterIds: $allowedScIds,
            targetCompletionDays:   $dto->targetCompletionDays,
            slaProfileId:           $dto->slaProfileId,
            escalationConfig:       $dto->escalationConfig,
        );

        $this->validateStagesAndDag($dto->stagesDefinition);

        $existingBySlug = $this->blueprintRepository->findBySlug($slug);
        if ($existingBySlug !== null && $existingBySlug->id !== $dto->id) {
            throw new ValidationException('Das Kürzel (Slug) ist bereits durch einen anderen Blueprint belegt.', ['slug' => 'Bereits vergeben']);
        }

        $this->blueprintRepository->ensureCiTypeColumn();
        $this->blueprintRepository->ensureGovernanceSchemaColumn();

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            if ($dtoToSave->id !== null && $dtoToSave->id > 0) {
                $existing = $this->blueprintRepository->findById($dtoToSave->id);
                if ($existing === null) {
                    throw new NotFoundException("Blueprint #{$dtoToSave->id} nicht gefunden.");
                }
                $this->blueprintRepository->update($dtoToSave, $nowStr);
                $savedId = $dtoToSave->id;
                $action = 'procurement_blueprint.updated';
                $oldVals = [
                    'name'                      => $existing->name,
                    'slug'                      => $existing->slug,
                    'default_service_center_id' => $existing->defaultServiceCenterId,
                    'allowed_service_center_ids' => $existing->allowedServiceCenterIds,
                    'stage_count'               => $existing->getStageCount(),
                    'gate_count'                => $existing->getGateCount(),
                    'is_active'                 => $existing->isActive,
                ];
            } else {
                $savedId = $this->blueprintRepository->insert($dtoToSave, $actorUserId, $nowStr);
                $action = 'procurement_blueprint.created';
                $oldVals = null;
            }

            $saved = $this->blueprintRepository->findById($savedId);
            if ($saved === null) {
                throw new \RuntimeException('Blueprint konnte nach dem Speichern nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'app_procurement_blueprint',
                entityId:    $savedId,
                action:      $action,
                oldValues:   $oldVals,
                newValues:   [
                    'name'                      => $saved->name,
                    'slug'                      => $saved->slug,
                    'default_service_center_id' => $saved->defaultServiceCenterId,
                    'allowed_service_center_ids' => $saved->allowedServiceCenterIds,
                    'stage_count'               => $saved->getStageCount(),
                    'gate_count'                => $saved->getGateCount(),
                    'is_active'                 => $saved->isActive,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $saved;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Klont einen bestehenden Beschaffungs-Blueprint inklusive aller Intake-Felder,
     * Prozess-Phasen, Prüf-Gates, Checklisten und PDF-Konfigurationen in einen neuen Blueprint.
     */
    public function cloneBlueprint(
        int $sourceBlueprintId,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementBlueprint {
        $source = $this->getBlueprintById($sourceBlueprintId);

        $baseSlug = preg_replace('/-copy(?:-\d+)?$/', '', $source->slug) ?: $source->slug;
        $candidateSlug = $baseSlug . '-copy';
        $suffix = 2;
        while ($this->blueprintRepository->findBySlug($candidateSlug) !== null) {
            $candidateSlug = $baseSlug . '-copy-' . $suffix;
            $suffix++;
        }

        $candidateName = $source->name . ' (Kopie' . ($suffix > 2 ? ' ' . ($suffix - 1) : '') . ')';

        $dto = new SaveProcurementBlueprintDto(
            id:                     null,
            name:                   $candidateName,
            slug:                   $candidateSlug,
            description:            $source->description,
            icon:                   $source->icon,
            intakeFormSchema:       $source->intakeFormSchema,
            stagesDefinition:       $source->stagesDefinition,
            pdfConfig:              $source->pdfConfig,
            defaultServiceCenterId: $source->defaultServiceCenterId,
            isActive:               true,
            defaultCiType:          $source->defaultCiType,
            governanceFormSchema:   $source->governanceFormSchema,
            notificationRecipients: $source->notificationRecipients,
            allowedServiceCenterIds: $source->allowedServiceCenterIds,
            targetCompletionDays:   $source->targetCompletionDays,
            slaProfileId:           $source->slaProfileId,
            escalationConfig:       $source->escalationConfig,
        );

        $this->blueprintRepository->ensureCiTypeColumn();
        $this->blueprintRepository->ensureGovernanceSchemaColumn();

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $clonedId = $this->blueprintRepository->insert($dto, $actorUserId, $nowStr);
            $cloned   = $this->blueprintRepository->findById($clonedId);
            if ($cloned === null) {
                throw new \RuntimeException('Geklonter Blueprint konnte nach dem Speichern nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'app_procurement_blueprint',
                entityId:    $clonedId,
                action:      'procurement_blueprint.cloned',
                oldValues:   [
                    'source_blueprint_id'   => $source->id,
                    'source_blueprint_name' => $source->name,
                    'source_blueprint_slug' => $source->slug,
                ],
                newValues:   [
                    'name'        => $cloned->name,
                    'slug'        => $cloned->slug,
                    'stage_count' => $cloned->getStageCount(),
                    'gate_count'  => $cloned->getGateCount(),
                    'is_active'   => $cloned->isActive,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $cloned;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 2. Phasen- & DAG-Abhängigkeitsvalidierung (Zyklusfreiheit)
    // =========================================================================

    /**
     * Validiert Phasen, Gates und prüft den Gate-Abhängigkeitsgraphen (DAG) auf Zyklen.
     *
     * @param list<array<string, mixed>> $stages
     */
    public function validateStagesAndDag(array $stages): void
    {
        $allGates = [];
        $adj = [];

        foreach ($stages as $sIdx => $stage) {
            $stageKey   = trim((string) ($stage['stage_key'] ?? ''));
            $stageTitle = trim((string) ($stage['stage_title'] ?? $stage['title'] ?? ''));
            if ($stageKey === '' || $stageTitle === '') {
                throw new ValidationException("Phase #" . ($sIdx + 1) . " benötigt einen Schlüssel und einen Titel.");
            }
            $gates = $stage['gates'] ?? [];
            if (!is_array($gates) || $gates === []) {
                throw new ValidationException("Phase '{$stageTitle}' muss mindestens ein Prüf-Gate enthalten.");
            }
            foreach ($gates as $gate) {
                $gKey   = trim((string) ($gate['gate_key'] ?? ''));
                $gTitle = trim((string) ($gate['gate_title'] ?? $gate['title'] ?? ''));
                if ($gKey === '' || $gTitle === '') {
                    throw new ValidationException("Jedes Prüf-Gate in Phase '{$stageTitle}' benötigt einen Schlüssel und einen Titel.");
                }
                if (isset($allGates[$gKey])) {
                    throw new ValidationException("Der Gate-Schlüssel '{$gKey}' wird mehrfach verwendet. Gate-Schlüssel müssen eindeutig sein.");
                }
                $allGates[$gKey] = true;
                $deps = $gate['depends_on_gate_keys'] ?? [];
                $adj[$gKey] = is_array($deps) ? array_values(array_filter(array_map('strval', $deps))) : [];

                $aType = (string) ($gate['assignee_type'] ?? 'role');
                $allowedATypes = [
                    'role',
                    'service_center',
                    'service_center_lead',
                    'position',
                    'user',
                    'requester',
                    'business_owner',
                    'functional_admin',
                    'technical_owner',
                ];
                if (!in_array($aType, $allowedATypes, true)) {
                    throw new ValidationException("Ungültiger Zuständigkeitstyp '{$aType}' bei Gate '{$gKey}'.");
                }

                // SA-M19: Strikte numerische Validierung für required_approvals_count und sla_target_minutes
                if (array_key_exists('required_approvals_count', $gate) && $gate['required_approvals_count'] !== null && $gate['required_approvals_count'] !== '') {
                    $rawQuorum = $gate['required_approvals_count'];
                    if (is_bool($rawQuorum) || !is_numeric($rawQuorum) || (int) $rawQuorum < 1 || (int) $rawQuorum > 20 || (string) (int) $rawQuorum !== trim((string) $rawQuorum)) {
                        throw new ValidationException("Ungültiges Quorum (required_approvals_count) bei Gate '{$gKey}'. Erwartet wird eine Ganzzahl zwischen 1 und 20.");
                    }
                }
                if (array_key_exists('sla_target_minutes', $gate) && $gate['sla_target_minutes'] !== null && $gate['sla_target_minutes'] !== '') {
                    $rawSla = $gate['sla_target_minutes'];
                    if (is_bool($rawSla) || !is_numeric($rawSla) || (int) $rawSla < 0 || (int) $rawSla > 525600 || (string) (int) $rawSla !== trim((string) $rawSla)) {
                        throw new ValidationException("Ungültige Bearbeitungsfrist (sla_target_minutes) bei Gate '{$gKey}'. Erwartet wird eine Ganzzahl in Minuten.");
                    }
                }

                if (!empty($gate['condition']) && is_array($gate['condition'])) {
                    $this->validateConditionStructure($gate['condition'], $gKey);
                }
                if (!empty($gate['auto_approve_condition']) && is_array($gate['auto_approve_condition'])) {
                    $this->validateConditionStructure($gate['auto_approve_condition'], $gKey);
                }
            }
        }

        // Prüfe ob alle referenzierten depends_on_gate_keys existieren und zyklenfrei sind
        foreach ($adj as $gKey => $deps) {
            foreach ($deps as $depKey) {
                if ($depKey === $gKey) {
                    throw new ValidationException("Gate '{$gKey}' darf nicht von sich selbst abhängen.");
                }
                if (!isset($allGates[$depKey])) {
                    throw new ValidationException("Gate '{$gKey}' verweist auf ein unbekanntes Vorgänger-Gate '{$depKey}'.");
                }
            }
        }

        // Zykluserkennung mittels DFS (0 = unvisited, 1 = visiting, 2 = visited)
        $state = [];
        $visit = function (string $node) use (&$visit, &$state, $adj): void {
            $state[$node] = 1;
            foreach ($adj[$node] ?? [] as $neighbor) {
                $st = $state[$neighbor] ?? 0;
                if ($st === 1) {
                    throw new ValidationException("Zyklische Gate-Abhängigkeit entdeckt bei Gate '{$node}' -> '{$neighbor}'.");
                }
                if ($st === 0) {
                    $visit($neighbor);
                }
            }
            $state[$node] = 2;
        };

        foreach (array_keys($allGates) as $node) {
            if (($state[$node] ?? 0) === 0) {
                $visit($node);
            }
        }
    }

    /**
     * Validiert eine einfache Bedingung oder eine kombinierte UND/ODER-Regelgruppe.
     *
     * @param array<string, mixed> $cond
     */
    private function validateConditionStructure(array $cond, string $gateKey): void
    {
        if (isset($cond['rules']) && is_array($cond['rules'])) {
            $match = (string) ($cond['match'] ?? 'all');
            if (!in_array($match, ['all', 'any'], true)) {
                throw new ValidationException("Ungültiger Verknüpfungsmodus '{$match}' in der Bedingung von Gate '{$gateKey}'.");
            }
            foreach ($cond['rules'] as $rule) {
                if (!is_array($rule) || trim((string) ($rule['field'] ?? '')) === '') {
                    throw new ValidationException("Unvollständige Teilbedingung bei Gate '{$gateKey}'.");
                }
            }
            return;
        }

        if (trim((string) ($cond['field'] ?? '')) === '') {
            throw new ValidationException("Unvollständige Bedingung bei Gate '{$gateKey}': Feldname fehlt.");
        }
    }

    // =========================================================================
    // 3. Best-Practice-Seeding & Kanonische Governance-/Triage-Schemata
    // =========================================================================

    /**
     * Stellt sicher, dass Standard-Best-Practice-Blueprints vorhanden sind.
     */
    public function ensureDefaultBlueprintsSeeded(): void
    {
        try {
            $existing = $this->blueprintRepository->findAll(false);
            if ($existing !== []) {
                return;
            }

            $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
            foreach (self::getDefaultBlueprintDefinitions() as $def) {
                $this->blueprintRepository->insert($def, null, $nowStr);
            }
        } catch (Throwable) {
            // Ignorieren falls Tabelle noch nicht migriert ist
        }
    }

    /**
     * Liefert die vorkonfigurierten Best-Practice-Blueprints für SaaS/Cloud und On-Premise.
     *
     * @return list<SaveProcurementBlueprintDto>
     */
    public static function getDefaultBlueprintDefinitions(): array
    {
        $saasIntakeSchema = [
            [
                'key'         => 'business_justification',
                'label'       => 'Fachliche Bedarfsbegründung & Nutzen',
                'type'        => 'textarea',
                'required'    => true,
                'placeholder' => 'Welches Geschäftsproblem wird gelöst? Welche bestehenden Prozesse oder Altsysteme werden abgelöst?',
            ],
            [
                'key'      => 'personal_data',
                'label'    => 'Werden personenbezogene Daten (DSGVO) verarbeitet?',
                'type'     => 'select',
                'required' => true,
                'options'  => ['yes' => 'Ja – Mitarbeiter- oder Kundendaten', 'no' => 'Nein – Rein technische / anonyme Sachdaten'],
            ],
            [
                'key'      => 'data_categories',
                'label'    => 'Art der personenbezogenen Daten (falls Ja)',
                'type'     => 'text',
                'required' => false,
                'placeholder' => 'z. B. Namen, dienstliche E-Mail-Adressen, Personalnummern, Kundendaten',
                'depends_on' => ['field' => 'personal_data', 'operator' => 'equals', 'value' => 'yes'],
            ],
            [
                'key'      => 'uses_ai_features',
                'label'    => 'Beinhaltet die Anwendung KI- / LLM-Funktionen (EU AI Act)?',
                'type'     => 'select',
                'required' => true,
                'options'  => ['no' => 'Nein', 'yes' => 'Ja – Integrierte KI-/LLM-Funktionen'],
            ],
            [
                'key'      => 'works_council_relevant',
                'label'    => 'Ist die Anwendung zur Leistungs- oder Verhaltenskontrolle geeignet (§ 87 BetrVG)?',
                'type'     => 'select',
                'required' => true,
                'options'  => ['yes' => 'Ja / Unklar (Betriebsrat einbinden)', 'no' => 'Nein'],
            ],
            [
                'key'         => 'required_integrations',
                'label'       => 'Gewünschte Schnittstellen & Single Sign-On',
                'type'        => 'text',
                'required'    => false,
                'placeholder' => 'z. B. Entra ID / OIDC SSO, SCIM-Provisionierung, REST-API zu SAP',
            ],
        ];

        $saasStages = [
            self::getDefaultTriageStageDefinition(),
            [
                'stage_key'   => 'stage_1_architecture',
                'stage_title' => 'Phase 1: Vorprüfung & IT-Architektur',
                'stage_order' => 1,
                'gates'       => [
                    [
                        'gate_key'                => 'arch_review',
                        'gate_title'              => 'Enterprise Architecture & Technische Machbarkeit',
                        'gate_order'              => 1,
                        'assignee_type'           => 'role',
                        'assignee_value'          => 'teamlead',
                        'depends_on_gate_keys'    => [
                            'gate_acceptance_business_owner',
                            'gate_acceptance_functional_admin',
                            'gate_acceptance_technical_owner',
                        ],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['product_sheet', 'architecture_diagram'],
                        'form_schema'             => [
                            [
                                'key'      => 'redundancy_check',
                                'label'    => 'Ergebnis der Portfolio- & Redundanzprüfung (CMDB)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'no_overlap' => 'Keine Überschneidung – Neuer Anwendungsfall',
                                    'replaces_legacy' => 'Löst bestehendes Altsystem ab',
                                    'justified_exception' => 'Begründete Ausnahme trotz ähnlichem Bestandssystem',
                                ],
                            ],
                            [
                                'key'      => 'sso_protocol',
                                'label'    => 'Unterstützte Authentifizierung (SSO / MFA)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'oidc_saml' => 'OIDC / SAML 2.0 (Single Sign-On vorhanden)',
                                    'ldap'      => 'LDAP / Active Directory Anbindung',
                                    'local_mfa' => 'Lokale Konten mit zwingendem MFA',
                                    'local_only'=> 'Nur lokale Konten ohne MFA (Auflage erforderlich)',
                                ],
                            ],
                            [
                                'key'      => 'scim_support',
                                'label'    => 'Automatische Benutzerprovisionierung (SCIM 2.0 / IRM)',
                                'type'     => 'select',
                                'required' => false,
                                'options'  => ['yes' => 'Ja (SCIM 2.0 / API)', 'manual' => 'Manuelle Benutzerpflege (IRM Queue)'],
                            ],
                            [
                                'key'         => 'architecture_notes',
                                'label'       => 'Architekturbewertung & Systemintegration',
                                'type'        => 'textarea',
                                'required'    => false,
                                'placeholder' => 'Hinweise zu Mandantenfähigkeit, APIs, Firewall-Regeln oder Cloud-Konnektoren',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_2_compliance',
                'stage_title' => 'Phase 2: Informationssicherheit (ISB), Datenschutz (DSB) & Mitbestimmung',
                'stage_order' => 2,
                'gates'       => [
                    [
                        'gate_key'                => 'isb_security',
                        'gate_title'              => 'Informationssicherheit (ISB) & TOMs-Prüfung',
                        'gate_order'              => 1,
                        'assignee_type'           => 'role',
                        'assignee_value'          => 'agent',
                        'depends_on_gate_keys'    => ['arch_review'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['toms_security', 'security_certificate', 'product_sheet'],
                        'form_schema'             => [
                            [
                                'key'      => 'protection_level',
                                'label'    => 'Festgestellter Schutzbedarf (BSI IT-Grundschutz)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['normal' => 'Normal', 'high' => 'Hoch', 'very_high' => 'Sehr hoch'],
                            ],
                            [
                                'key'      => 'toms_evaluated',
                                'label'    => 'Technische & Organisatorische Maßnahmen (TOMs) des Herstellers geprüft?',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['complete' => 'Ja – Vollständig & ausreichend', 'with_gaps' => 'Ja – Mit Auflagen / Nachbesserungen', 'missing' => 'Unvollständig'],
                            ],
                            [
                                'key'      => 'certifications',
                                'label'    => 'Nachgewiesene Sicherheitszertifikate des Herstellers / Rechenzentrums',
                                'type'     => 'text',
                                'required' => false,
                                'placeholder' => 'z. B. ISO/IEC 27001, BSI C5 Testat, SOC 2 Type II',
                            ],
                            [
                                'key'      => 'encryption_standard',
                                'label'    => 'Verschlüsselung (In-Transit & At-Rest)',
                                'type'     => 'text',
                                'required' => true,
                                'placeholder' => 'z. B. TLS 1.3 / AES-256 inkl. Key-Management',
                            ],
                        ],
                    ],
                    [
                        'gate_key'                => 'dsb_gdpr',
                        'gate_title'              => 'Datenschutzbeauftragter (DSB) & AVV-Prüfung',
                        'gate_order'              => 2,
                        'assignee_type'           => 'role',
                        'assignee_value'          => 'approver',
                        'depends_on_gate_keys'    => ['arch_review'],
                        'condition'               => ['field' => 'personal_data', 'operator' => 'equals', 'value' => 'yes'],
                        'preferred_doc_categories'=> ['avv_gdpr', 'toms_security'],
                        'form_schema'             => [
                            [
                                'key'      => 'avv_status',
                                'label'    => 'Auftragsverarbeitungsvertrag (AVV gem. Art. 28 DSGVO)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'signed_ready' => 'AVV liegt prüffähig / unterzeichnet vor',
                                    'negotiation'  => 'AVV muss vor Vertragsabschluss gezeichnet werden (Auflage)',
                                    'not_needed'   => 'Keine Auftragsverarbeitung',
                                ],
                            ],
                            [
                                'key'      => 'hosting_location',
                                'label'    => 'Datenstandort / Drittlandtransfer (Sub-Auftragsverarbeiter)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'eu_eea'     => 'Ausschließlich EU / EWR',
                                    'adequacy'   => 'Drittland mit Angemessenheitsbeschluss (z. B. EU-US DPF)',
                                    'scc_tia'    => 'Drittland mit EU-Standardvertragsklauseln (SCC) & TIA',
                                ],
                            ],
                            [
                                'key'      => 'deletion_concept',
                                'label'    => 'DSGVO-Lösch- & Exportkonzept nachgewiesen?',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['yes' => 'Ja – Dokumentiert in TOMs / AVV', 'conditional' => 'Als Betriebsauflage zu regeln'],
                            ],
                        ],
                    ],
                    [
                        'gate_key'                => 'works_council',
                        'gate_title'              => 'Personal- / Betriebsrat (Mitbestimmung)',
                        'gate_order'              => 3,
                        'assignee_type'           => 'role',
                        'assignee_value'          => 'approver',
                        'depends_on_gate_keys'    => ['arch_review'],
                        'condition'               => ['field' => 'works_council_relevant', 'operator' => 'equals', 'value' => 'yes'],
                        'preferred_doc_categories'=> ['works_council', 'product_sheet'],
                        'form_schema'             => [
                            [
                                'key'      => 'agreement_type',
                                'label'    => 'Grundlage der Mitbestimmung',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'framework_agreement' => 'Abgedeckt durch bestehende Rahmen-Betriebsvereinbarung (IT-RBV)',
                                    'individual_agreement'=> 'Einzelvereinbarung / Zustimmung mit Auflagen (z. B. kein Leistungsmonitoring)',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_3_testing',
                'stage_title' => 'Phase 3: Test, Integration & Qualitätssicherung',
                'stage_order' => 3,
                'gates'       => [
                    [
                        'gate_key'                => 'test_technical',
                        'gate_title'              => 'Technischer Test & Bereitstellung',
                        'gate_order'              => 1,
                        'assignee_type'           => 'service_center',
                        'assignee_value'          => 'selected',
                        'depends_on_gate_keys'    => ['isb_security', 'dsb_gdpr'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['architecture_diagram', 'product_sheet'],
                        'form_schema'             => [
                            [
                                'key'         => 'tech_test_summary',
                                'label'       => 'Zusammenfassung des technischen Tests',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Bewertung von Authentifizierung, SSO, Netzwerkverbindung, Stabilität und Bereitstellung',
                            ],
                        ],
                        'default_test_cases'      => [
                            ['title' => 'SSO- & MFA-Authentifizierung', 'expected' => 'Erfolgreicher Login via Unternehmens-SSO (OIDC/SAML)'],
                            ['title' => 'Netzwerk- & Firewall-Konnektivität', 'expected' => 'Vollständige Erreichbarkeit aller benötigten Endpunkte/Ports'],
                            ['title' => 'Berechtigungs- & Rollenmodell', 'expected' => 'Rollenkonzept entspricht Minimal-Privilegien und greift fehlerfrei'],
                        ],
                    ],
                    [
                        'gate_key'                => 'test_functional_integration',
                        'gate_title'              => 'Fachliche Integration & Schnittstellen',
                        'gate_order'              => 2,
                        'assignee_type'           => 'requester',
                        'assignee_value'          => 'requester',
                        'depends_on_gate_keys'    => ['isb_security', 'dsb_gdpr'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['product_sheet'],
                        'form_schema'             => [
                            [
                                'key'         => 'integration_test_summary',
                                'label'       => 'Zusammenfassung der Integrationsprüfung',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Bewertung des Datenflusses und Schnittstellen zu vor- und nachgelagerten Systemen',
                            ],
                        ],
                        'default_test_cases'      => [
                            ['title' => 'End-to-End Datenfluss & Schnittstellen', 'expected' => 'Datenaustausch mit vor- und nachgelagerten Systemen funktioniert'],
                            ['title' => 'Import- & Exportfunktionen', 'expected' => 'Dateiexporte und -importe werden korrekt und vollständig verarbeitet'],
                        ],
                    ],
                    [
                        'gate_key'                => 'test_functional_features',
                        'gate_title'              => 'Fachliche Funktion & Kernanwendungsfälle',
                        'gate_order'              => 3,
                        'assignee_type'           => 'requester',
                        'assignee_value'          => 'requester',
                        'depends_on_gate_keys'    => ['isb_security', 'dsb_gdpr'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['product_sheet'],
                        'form_schema'             => [
                            [
                                'key'         => 'functional_test_summary',
                                'label'       => 'Zusammenfassung der Funktionsprüfung',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Bewertung der Fachlogik, Usability und Eignung für den Fachbereich',
                            ],
                        ],
                        'default_test_cases'      => [
                            ['title' => 'Kern-Geschäftslogik & Workflows', 'expected' => 'Fachliche Standard-Workflows lassen sich fehlerfrei durchführen'],
                            ['title' => 'Benutzeroberfläche & Usability', 'expected' => 'UI entspricht den fachlichen Anforderungen und Erwartungen'],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_4_commercial',
                'stage_title' => 'Phase 4: Einkauf, Lizenzmodell & Budgetfreigabe',
                'stage_order' => 4,
                'gates'       => [
                    [
                        'gate_key'                => 'commercial_procurement',
                        'gate_title'              => 'Einkauf, Vertragsprüfung & Budgetfreigabe',
                        'gate_order'              => 1,
                        'assignee_type'           => 'role',
                        'assignee_value'          => 'teamlead',
                        'depends_on_gate_keys'    => ['test_technical', 'test_functional_integration', 'test_functional_features', 'works_council'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['offer'],
                        'form_schema'             => [
                            [
                                'key'      => 'license_metric',
                                'label'    => 'Vereinbarte Lizenzmetrik',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'named_user'      => 'Named User (Pro Benutzer)',
                                    'concurrent_user' => 'Concurrent User (Gleichzeitige Nutzung)',
                                    'device_or_server'=> 'Pro Gerät / Server / Instanz',
                                    'enterprise_flat' => 'Unternehmenspauschale / Flatrate',
                                ],
                            ],
                            [
                                'key'      => 'contract_term_months',
                                'label'    => 'Mindestvertragslaufzeit & Kündigungsfrist',
                                'type'     => 'text',
                                'required' => true,
                                'placeholder' => 'z. B. 12 Monate Laufzeit, 90 Tage Kündigungsfrist zum Laufzeitende',
                            ],
                            [
                                'key'      => 'budget_approved',
                                'label'    => 'Budgetdeckung auf Kostenstelle geprüft?',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['yes' => 'Ja – Budget ist freigegeben', 'reallocated' => 'Ja – Durch Budgetumschichtung gedeckt'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $onPremStages = [
            self::getDefaultTriageStageDefinition(),
            [
                'stage_key'   => 'stage_1_infra',
                'stage_title' => 'Phase 1: Systemarchitektur & Server-Infrastruktur',
                'stage_order' => 1,
                'gates'       => [
                    [
                        'gate_key'                => 'infra_sizing',
                        'gate_title'              => 'Systembetrieb, Sizing & Datenbank-Anforderungen',
                        'gate_order'              => 1,
                        'assignee_type'           => 'role',
                        'assignee_value'          => 'agent',
                        'depends_on_gate_keys'    => [
                            'gate_acceptance_business_owner',
                            'gate_acceptance_functional_admin',
                            'gate_acceptance_technical_owner',
                        ],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['architecture_diagram', 'product_sheet'],
                        'form_schema'             => [
                            [
                                'key'         => 'server_os_requirements',
                                'label'       => 'Betriebssystem-, VM- & Datenbank-Anforderungen',
                                'type'        => 'text',
                                'required'    => true,
                                'placeholder' => 'z. B. Linux Ubuntu 24.04 LTS, 4 vCPU, 16 GB RAM, PostgreSQL 16',
                            ],
                            [
                                'key'      => 'backup_concept',
                                'label'    => 'Einbindung in zentrales Backup- & Patch-Management',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['standard_veeam' => 'Standard-VM-Snapshot & DB-Backup', 'custom_agent' => 'Spezifischer Backup-Agent erforderlich'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_2_security',
                'stage_title' => 'Phase 2: Informationssicherheit (ISB) & Compliance',
                'stage_order' => 2,
                'gates'       => [
                    [
                        'gate_key'                => 'onprem_security',
                        'gate_title'              => 'ISB-Freigabe & Netzwerksegmentierung',
                        'gate_order'              => 1,
                        'assignee_type'           => 'role',
                        'assignee_value'          => 'approver',
                        'depends_on_gate_keys'    => ['infra_sizing'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['toms_security', 'security_certificate'],
                        'form_schema'             => [
                            [
                                'key'      => 'network_zone',
                                'label'    => 'Ziel-Netzwerkzone / VLAN',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['internal_app' => 'Internes Applikationsnetz', 'dmz' => 'DMZ (Härtung & WAF Pflicht)', 'restricted' => 'Hochsicherheitssegment'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_3_testing',
                'stage_title' => 'Phase 3: Test, Integration & Qualitätssicherung',
                'stage_order' => 3,
                'gates'       => [
                    [
                        'gate_key'                => 'test_technical',
                        'gate_title'              => 'Technischer Test & Systembereitstellung',
                        'gate_order'              => 1,
                        'assignee_type'           => 'service_center',
                        'assignee_value'          => 'selected',
                        'depends_on_gate_keys'    => ['onprem_security'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['architecture_diagram', 'product_sheet'],
                        'form_schema'             => [
                            [
                                'key'         => 'tech_test_summary',
                                'label'       => 'Zusammenfassung technischer Installationstest',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Bewertung von Installation, Dienststart, OS-Paketen und Logging',
                            ],
                        ],
                        'default_test_cases'      => [
                            ['title' => 'Dienst-Start & Port-Bindung', 'expected' => 'Alle Applikationsdienste starten fehlerfrei'],
                            ['title' => 'Datenbank-Verbindung & Migrationen', 'expected' => 'Verbindung zur Datenbank ist stabil und Tabellen initialisiert'],
                        ],
                    ],
                    [
                        'gate_key'                => 'test_functional_integration',
                        'gate_title'              => 'Fachliche Integration & Datenanbindung',
                        'gate_order'              => 2,
                        'assignee_type'           => 'requester',
                        'assignee_value'          => 'requester',
                        'depends_on_gate_keys'    => ['onprem_security'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['product_sheet'],
                        'form_schema'             => [
                            [
                                'key'         => 'integration_test_summary',
                                'label'       => 'Zusammenfassung Integrationsprüfung',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Bewertung von Schnittstellen und Datenaustausch',
                            ],
                        ],
                        'default_test_cases'      => [
                            ['title' => 'Schnittstellen & Datenanbindung', 'expected' => 'Datenaustausch mit Partnersystemen funktioniert fehlerfrei'],
                        ],
                    ],
                    [
                        'gate_key'                => 'test_functional_features',
                        'gate_title'              => 'Fachliche Funktion & Abnahmetest',
                        'gate_order'              => 3,
                        'assignee_type'           => 'requester',
                        'assignee_value'          => 'requester',
                        'depends_on_gate_keys'    => ['onprem_security'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['product_sheet'],
                        'form_schema'             => [
                            [
                                'key'         => 'functional_test_summary',
                                'label'       => 'Zusammenfassung Funktionsprüfung',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Bewertung der Fachfunktionen durch den Anforderer',
                            ],
                        ],
                        'default_test_cases'      => [
                            ['title' => 'Kern-Fachfunktionen', 'expected' => 'Kernanwendungsfälle sind erfolgreich getestet'],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_4_commercial',
                'stage_title' => 'Phase 4: Einkauf & Wartungsvertrag',
                'stage_order' => 4,
                'gates'       => [
                    [
                        'gate_key'                => 'onprem_commercial',
                        'gate_title'              => 'Einkauf & Wartungsvertrag',
                        'gate_order'              => 1,
                        'assignee_type'           => 'role',
                        'assignee_value'          => 'teamlead',
                        'depends_on_gate_keys'    => ['test_technical', 'test_functional_integration', 'test_functional_features'],
                        'condition'               => null,
                        'preferred_doc_categories'=> ['offer'],
                        'form_schema'             => [
                            [
                                'key'      => 'support_sla',
                                'label'    => 'Hersteller-Support & Software-Maintenance',
                                'type'     => 'text',
                                'required' => true,
                                'placeholder' => 'z. B. 8x5 Hersteller-Support inkl. Sicherheits-Updates',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $defaultPdfConfig = [
            'completion_recipients'        => [],
            'custom_stages_include_triage' => true,
            'transition_config'            => self::getDefaultTransitionConfig(),
        ];

        return [
            new SaveProcurementBlueprintDto(
                id:                     null,
                name:                   'SaaS- & Cloud-Anwendungsbeschaffung (Standard)',
                slug:                   'saas-cloud-onboarding',
                description:            'Mehrstufiges Governance-Verfahren für neue Cloud-/SaaS-Lösungen inkl. Architektur-Review, ISB/TOMs-Prüfung, bedingtem DSGVO/AVV-Gate, Betriebsrat und Einkauf.',
                icon:                   'cloud',
                intakeFormSchema:       $saasIntakeSchema,
                stagesDefinition:       $saasStages,
                pdfConfig:              $defaultPdfConfig,
                defaultServiceCenterId: 1,
                isActive:               true,
                defaultCiType:          'cloud_service',
                governanceFormSchema:   self::getDefaultGovernanceFormSchema(),
                allowedServiceCenterIds: [1],
            ),
            new SaveProcurementBlueprintDto(
                id:                     null,
                name:                   'On-Premise Fachanwendung & Server-Software',
                slug:                   'on-premise-enterprise-app',
                description:            'Beschaffungs- und Einführungsworkflow für lokal betriebene Fachapplikationen und Server-Software inkl. Sizing, Netzwerksegmentierung und Wartungsvertrag.',
                icon:                   'server',
                intakeFormSchema:       array_slice($saasIntakeSchema, 0, 4),
                stagesDefinition:       $onPremStages,
                pdfConfig:              $defaultPdfConfig,
                defaultServiceCenterId: 1,
                isActive:               true,
                defaultCiType:          'software',
                governanceFormSchema:   self::getDefaultGovernanceFormSchema(),
                allowedServiceCenterIds: [1],
            ),
        ];
    }

    /**
     * Liefert die kanonische Vorlage für Phase 0 (Triage & Rollenübernahme).
     *
     * @return array<string, mixed>
     */
    public static function getDefaultTriageStageDefinition(): array
    {
        return [
            'stage_key'   => 'stage_0_triage',
            'stage_title' => 'Phase 0: Triage & Rollen-Zustimmung',
            'stage_order' => 0,
            'gates'       => [
                [
                    'gate_key'                     => 'gate_triage_sc',
                    'gate_title'                   => 'Service-Center Triage & Prozess-Freigabe',
                    'gate_order'                   => 1,
                    'assignee_type'                => 'service_center',
                    'assignee_value'               => 'selected',
                    'depends_on_gate_keys'         => [],
                    'condition'                    => null,
                    'auto_approve_condition'       => null,
                    'preferred_doc_categories'     => ['product_sheet', 'offer'],
                    'required_document_categories' => [],
                    'form_schema'                  => [
                        [
                            'key'      => 'triage_assessment',
                            'label'    => 'Ergebnis der Vorprüfung & Vollständigkeit',
                            'type'     => 'textarea',
                            'required' => true,
                        ],
                    ],
                ],
                [
                    'gate_key'                     => 'gate_acceptance_business_owner',
                    'gate_title'                   => 'Zustimmung Anwendungsverantwortung',
                    'gate_order'                   => 2,
                    'assignee_type'                => 'business_owner',
                    'assignee_value'               => 'selected',
                    'depends_on_gate_keys'         => ['gate_triage_sc'],
                    'condition'                    => null,
                    'auto_approve_condition'       => null,
                    'preferred_doc_categories'     => [],
                    'required_document_categories' => [],
                    'form_schema'                  => [
                        [
                            'key'      => 'owner_consent',
                            'label'    => 'Bestätigung der Anwendungsverantwortung für Betrieb & Daten',
                            'type'     => 'text',
                            'required' => false,
                        ],
                    ],
                ],
                [
                    'gate_key'                     => 'gate_acceptance_functional_admin',
                    'gate_title'                   => 'Zustimmung Fachliche Administration',
                    'gate_order'                   => 3,
                    'assignee_type'                => 'functional_admin',
                    'assignee_value'               => 'selected',
                    'depends_on_gate_keys'         => ['gate_triage_sc'],
                    'condition'                    => null,
                    'auto_approve_condition'       => null,
                    'preferred_doc_categories'     => [],
                    'required_document_categories' => [],
                    'form_schema'                  => [
                        [
                            'key'      => 'functional_consent',
                            'label'    => 'Bestätigung der fachlichen Administrationsverantwortung',
                            'type'     => 'text',
                            'required' => false,
                        ],
                    ],
                ],
                [
                    'gate_key'                     => 'gate_acceptance_technical_owner',
                    'gate_title'                   => 'Zustimmung Technische Administration',
                    'gate_order'                   => 4,
                    'assignee_type'                => 'technical_owner',
                    'assignee_value'               => 'selected',
                    'depends_on_gate_keys'         => ['gate_triage_sc'],
                    'condition'                    => null,
                    'auto_approve_condition'       => null,
                    'preferred_doc_categories'     => [],
                    'required_document_categories' => [],
                    'form_schema'                  => [
                        [
                            'key'      => 'tech_consent',
                            'label'    => 'Bestätigung der technischen Administrationsverantwortung',
                            'type'     => 'text',
                            'required' => false,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Liefert die Standard-Konfiguration für die Go-Live-Transition.
     *
     * @return array<string, array{default: bool, required: bool}>
     */
    public static function getDefaultTransitionConfig(): array
    {
        return [
            'create_cmdb_ci'          => ['default' => true, 'required' => false],
            'create_sam_contract'     => ['default' => true, 'required' => false],
            'create_sam_license_pool' => ['default' => true, 'required' => false],
            'create_rollout_change'   => ['default' => true, 'required' => false],
        ];
    }

    /**
     * Ergänzt bei Bestands-Blueprints ohne explizite Triage-Konfiguration die Standard-Triagephase
     * und verknüpft nachgelagerte Einstiegs-Gates automatisch mit den 3 Rollenübernahme-Gates.
     *
     * @param list<array<string, mixed>> $stages
     * @param array<string, mixed> $pdfConfig
     * @return list<array<string, mixed>>
     */
    public static function normalizeStagesWithTriage(array $stages, array $pdfConfig = []): array
    {
        if (!empty($pdfConfig['custom_stages_include_triage'])) {
            return $stages;
        }

        foreach ($stages as $st) {
            if (($st['stage_key'] ?? '') === 'stage_0_triage' || (int) ($st['stage_order'] ?? -1) === 0) {
                return $stages;
            }
            foreach (($st['gates'] ?? []) as $g) {
                if (in_array((string) ($g['gate_key'] ?? ''), [
                    'gate_triage_sc',
                    'gate_acceptance_business_owner',
                    'gate_acceptance_functional_admin',
                    'gate_acceptance_technical_owner',
                ], true)) {
                    return $stages;
                }
            }
        }

        $triageStage = self::getDefaultTriageStageDefinition();
        $acceptanceKeys = [
            'gate_acceptance_business_owner',
            'gate_acceptance_functional_admin',
            'gate_acceptance_technical_owner',
        ];

        $normalizedAfter = [];
        foreach ($stages as $sIdx => $stage) {
            $gates = [];
            foreach (($stage['gates'] ?? []) as $gate) {
                $deps = is_array($gate['depends_on_gate_keys'] ?? null)
                    ? array_values(array_filter(array_map('strval', $gate['depends_on_gate_keys'])))
                    : [];
                if ($deps === []) {
                    $gate['depends_on_gate_keys'] = $acceptanceKeys;
                }
                $gates[] = $gate;
            }
            $stage['gates'] = $gates;
            if (!isset($stage['stage_order']) || (int) $stage['stage_order'] <= 0) {
                $stage['stage_order'] = $sIdx + 1;
            }
            $normalizedAfter[] = $stage;
        }

        return array_merge([$triageStage], $normalizedAfter);
    }

    /**
     * Stellt sicher, dass die 4 permanenten Governance-Pflichtfelder immer aktiv und verpflichtend im Schema enthalten sind.
     *
     * @param list<array<string, mixed>> $schema
     * @return list<array<string, mixed>>
     */
    public static function ensurePermanentGovernanceFields(array $schema): array
    {
        $defaults = self::getDefaultGovernanceFormSchema();
        if ($schema === []) {
            return $defaults;
        }

        $permanentKeys = ['service_center_id', 'business_owner', 'functional_admin', 'technical_owner'];
        $defaultMap = [];
        foreach ($defaults as $def) {
            $defaultMap[(string) $def['key']] = $def;
        }

        $seenKeys = [];
        $normalized = [];
        foreach ($schema as $field) {
            if (!is_array($field)) {
                continue;
            }
            $key = trim((string) ($field['key'] ?? ''));
            if ($key === '') {
                continue;
            }
            if (in_array($key, $permanentKeys, true)) {
                $field['required']    = true;
                $field['is_active']   = true;
                $field['is_standard'] = true;
            }
            $seenKeys[$key] = true;
            $normalized[] = $field;
        }

        $missingPermanent = [];
        foreach ($permanentKeys as $pKey) {
            if (!isset($seenKeys[$pKey]) && isset($defaultMap[$pKey])) {
                $def = $defaultMap[$pKey];
                $def['required']    = true;
                $def['is_active']   = true;
                $def['is_standard'] = true;
                $missingPermanent[] = $def;
            }
        }

        return array_values(array_merge($missingPermanent, $normalized));
    }

    /**
     * Standard-Felder für Schritt 2 (Verantwortlichkeiten, Mengengerüst & Budget / TCO).
     *
     * @return list<array<string, mixed>>
     */
    public static function getDefaultGovernanceFormSchema(): array
    {
        return [
            [
                'key'            => 'service_center_id',
                'label'          => 'Federführendes Service-Center',
                'type'           => 'select',
                'options_source' => 'service_centers',
                'required'       => true,
                'is_standard'    => true,
                'help_text'      => 'Zuständiges Service-Center für Triage, Vorprüfung und Prozesskoordination (anhand des Blueprints vorbelegt).',
            ],
            [
                'key'            => 'business_owner',
                'label'          => 'Anwendungsverantwortung',
                'type'           => 'select',
                'options_source' => 'irm_positions',
                'required'       => true,
                'is_standard'    => true,
                'help_text'      => 'Organisatorische Stelle (IRM) hat Vorrang vor System-Rollen.',
            ],
            [
                'key'            => 'functional_admin',
                'label'          => 'Fachliche Administration',
                'type'           => 'select',
                'options_source' => 'irm_positions',
                'required'       => true,
                'is_standard'    => true,
                'help_text'      => 'Organisatorische Stelle (IRM) hat Vorrang vor System-Rollen.',
            ],
            [
                'key'            => 'technical_owner',
                'label'          => 'Technische Administration',
                'type'           => 'select',
                'options_source' => 'irm_positions',
                'required'       => true,
                'is_standard'    => true,
                'help_text'      => 'Organisatorische Stelle (IRM) hat Vorrang vor System-Rollen.',
            ],
            [
                'key'            => 'estimated_users_count',
                'label'          => 'Geschätzte Anzahl Nutzer / Lizenzen',
                'type'           => 'number',
                'required'       => false,
                'is_standard'    => true,
                'placeholder'    => 'z. B. 50',
                'help_text'      => '',
            ],
            [
                'key'            => 'cost_center',
                'label'          => 'Belastete Kostenstelle / Budgettopf',
                'type'           => 'text',
                'required'       => false,
                'is_standard'    => true,
                'placeholder'    => 'z. B. KST-4200 (Digitalisierung)',
                'help_text'      => '',
            ],
            [
                'key'            => 'estimated_one_time_cost',
                'label'          => 'Geschätzte Einmalkosten / Setup (€ netto)',
                'type'           => 'number',
                'required'       => false,
                'is_standard'    => true,
                'placeholder'    => '0.00',
                'help_text'      => '',
            ],
            [
                'key'            => 'estimated_annual_cost',
                'label'          => 'Geschätzte laufende Jahreskosten p. a. (€ netto)',
                'type'           => 'number',
                'required'       => false,
                'is_standard'    => true,
                'placeholder'    => 'z. B. 9600.00',
                'help_text'      => '',
            ],
        ];
    }
}
