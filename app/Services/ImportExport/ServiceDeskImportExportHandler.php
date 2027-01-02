<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Enums\ServiceCenterSupportLevel;
use App\Repositories\AuditLogRepository;
use PDO;
use Throwable;

/**
 * Domänen-Handler für Service-Desk-Stammdaten (F-002, F-032, F-044, F-127, F-135).
 *
 * Unterstützt drei Entitätstypen:
 * - `ticket_category`: Zentrale Ticket- und KB-Kategorien inkl. n:m Service-Center-Zuordnung (`service_center_slugs`).
 * - `canned_response`: Wiederverwendbare Textbausteine inkl. optionalem Service-Center-Scope (`service_center_slug`).
 * - `service_center`: Organisationseinheiten (IT, Orga, HR etc.) inkl. Support-Ebene (`support_level`)
 *   und zugewiesener benutzerdefinierter Gruppen (`custom_group_slugs`).
 *
 * Sicherheits-Invarianten:
 * - Isoliert vertrauliche Service-Center (`is_confidential = 1`) und deren Textbausteine strikt
 *   über `ActorScopedImportExportHandlerInterface` (Fail-Closed).
 * - Das Anlegen vertraulicher Service-Center oder Ändern von `is_confidential` bleibt Systemadministratoren vorbehalten.
 */
final class ServiceDeskImportExportHandler implements
    DomainImportExportHandlerInterface,
    DomainImportExportCapabilitiesInterface,
    ActorScopedImportExportHandlerInterface
{
    private int $actorUserId = 0;
    private bool $isSystemAdmin = false;
    private bool $canViewAllServiceCenters = false;

    /** @var list<int>|null null = unbeschränkt (System-Admin / service_center.view_all) */
    private ?array $allowedServiceCenterIds = [];

    public function __construct(
        private PDO $pdo,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
    ) {}

    public function setActorContext(int $actorUserId, bool $isSystemAdmin, bool $canViewAllServiceCenters): void
    {
        $this->actorUserId = $actorUserId;
        $this->isSystemAdmin = $isSystemAdmin;
        $this->canViewAllServiceCenters = $canViewAllServiceCenters;
        $this->allowedServiceCenterIds = $this->resolveAccessibleServiceCenterIds();
    }

    // =========================================================================
    // 1. METADATEN, FELDSCHEMATA & IDENTIFIKATOR-AUFLÖSUNG
    // =========================================================================

    public function getDomain(): ImportExportDomain
    {
        return ImportExportDomain::SERVICE_DESK;
    }

    public function getSupportedEntities(): array
    {
        return [
            'ticket_category' => 'Kategorien & Service-Center-Zuordnung',
            'canned_response' => 'Textbausteine (Canned Responses)',
            'service_center'  => 'Service-Center (Organisationseinheiten)',
        ];
    }

    public function getAvailableFields(string $entityType): array
    {
        if ($entityType === 'canned_response') {
            return [
                'shortcut' => [
                    'label'         => 'Slash-Kürzel (z. B. /pwdreset, eindeutig)',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => true,
                ],
                'title' => [
                    'label'         => 'Titel des Textbausteins',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => true,
                ],
                'category' => [
                    'label'         => 'Kategorie (Standard: Allgemein)',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'service_center_slug' => [
                    'label'         => 'Service-Center (Slug, leer = global für alle Center)',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'content' => [
                    'label'         => 'Textinhalt (inkl. {{placeholder}}-Syntax)',
                    'type'          => 'string',
                    'required'      => true,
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

        if ($entityType === 'service_center') {
            return [
                'slug' => [
                    'label'         => 'Technischer Schlüssel / Slug (z. B. it, hr, facility)',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => true,
                ],
                'code_prefix' => [
                    'label'         => 'Kurzzeichen / Prefix (max. 10 Zeichen, z. B. IT)',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => false,
                ],
                'name' => [
                    'label'         => 'Anzeigename des Service-Centers',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => false,
                ],
                'description' => [
                    'label'         => 'Beschreibung',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'contact_email' => [
                    'label'         => 'Kontakt- / Gruppen-E-Mail',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'support_level' => [
                    'label'         => 'Support-Ebene (first_level, second_level)',
                    'type'          => 'enum',
                    'required'      => false,
                    'is_identifier' => false,
                    'options'       => array_map(static fn(ServiceCenterSupportLevel $l): string => $l->value, ServiceCenterSupportLevel::cases()),
                ],
                'is_confidential' => [
                    'label'         => 'Vertrauliches Service-Center (1 / 0 – nur System-Admin)',
                    'type'          => 'boolean',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'is_active' => [
                    'label'         => 'Aktiv (1 / Ja, 0 / Nein)',
                    'type'          => 'boolean',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'is_csat_enabled' => [
                    'label'         => 'CSAT-Feedback aktiv (1 / 0)',
                    'type'          => 'boolean',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'ai_enabled' => [
                    'label'         => 'KI-Assistenten aktiv (1 / 0)',
                    'type'          => 'boolean',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'allow_requester_co_requesters' => [
                    'label'         => 'Mitmelder / Im-Auftrag für Endanwender erlauben (1 / 0)',
                    'type'          => 'boolean',
                    'required'      => false,
                    'is_identifier' => false,
                ],
                'custom_group_slugs' => [
                    'label'         => 'Zugewiesene benutzerdefinierte Gruppen (Slugs, mit Semikolon getrennt)',
                    'type'          => 'string',
                    'required'      => false,
                    'is_identifier' => false,
                ],
            ];
        }

        // ticket_category
        return [
            'slug' => [
                'label'         => 'Kategorie-Slug (z. B. network-vpn)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => true,
            ],
            'name' => [
                'label'         => 'Anzeigename der Kategorie',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'description' => [
                'label'         => 'Beschreibung / Ausfüllhinweis',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'icon' => [
                'label'         => 'Icon-Schlüssel (Standard: folder)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'color' => [
                'label'         => 'Badge-Farbe (z. B. blue, green, amber, red, purple, slate)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'is_global' => [
                'label'         => 'Global für alle Service-Center (1 / 0)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
            'applies_to_tickets' => [
                'label'         => 'Für Tickets auswählbar (1 / 0)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
            'applies_to_kb' => [
                'label'         => 'Für Wissensdatenbank auswählbar (1 / 0)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
            'is_active' => [
                'label'         => 'Aktiv (1 / Ja, 0 / Nein)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
            'sort_order' => [
                'label'         => 'Sortierreihenfolge (Ganzzahl)',
                'type'          => 'integer',
                'required'      => false,
                'is_identifier' => false,
            ],
            'service_center_slugs' => [
                'label'         => 'Zugeordnete Service-Center (Slugs, mit Semikolon getrennt)',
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

        if ($entityType === 'ticket_category') {
            if ($matchingKey !== 'slug') {
                return null;
            }
            $stmt = $this->pdo->prepare("SELECT `id` FROM `ticket_categories` WHERE `slug` = :val LIMIT 1");
            $stmt->execute([':val' => strtolower($clean)]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }

        if ($entityType === 'canned_response') {
            if ($matchingKey === 'shortcut') {
                $stmt = $this->pdo->prepare("SELECT `id` FROM `canned_responses` WHERE `shortcut` = :val LIMIT 1");
                $stmt->execute([':val' => $clean]);
                $id = $stmt->fetchColumn();
                return $id !== false ? (int) $id : null;
            }
            if ($matchingKey === 'title') {
                $stmt = $this->pdo->prepare("SELECT `id` FROM `canned_responses` WHERE `title` = :val LIMIT 1");
                $stmt->execute([':val' => $clean]);
                $id = $stmt->fetchColumn();
                return $id !== false ? (int) $id : null;
            }
            return null;
        }

        if ($entityType === 'service_center') {
            if ($matchingKey !== 'slug') {
                return null;
            }
            $stmt = $this->pdo->prepare("SELECT `id` FROM `service_centers` WHERE `slug` = :val LIMIT 1");
            $stmt->execute([':val' => strtolower($clean)]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }

        return null;
    }

    // =========================================================================
    // 2. ZEILEN-VALIDIERUNG (KATEGORIEN, TEXTBAUSTEINE, SERVICE-CENTER)
    // =========================================================================

    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        return match ($entityType) {
            'canned_response' => $this->validateCannedResponseRow($data, $matchingKey, $mode),
            'service_center'  => $this->validateServiceCenterRow($data, $matchingKey, $mode),
            default           => $this->validateCategoryRow($data, $matchingKey, $mode),
        };
    }

    private function validateCategoryRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));

        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('ticket_category', $matchingKey, trim((string) $data[$matchingKey]));
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["Kategorie '{$slug}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["Kategorie '{$slug}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        if ($existingId === null) {
            if ($slug === '') {
                $errors[] = "Pflichtfeld 'slug' fehlt.";
            } elseif (!preg_match('/^[a-z0-9_-]{2,100}$/', $slug)) {
                $errors[] = "Ungültiges Kategorie-Slug-Format '{$slug}'.";
            }
            if ($name === '') {
                $errors[] = "Pflichtfeld 'name' fehlt.";
            }
        }
        if ($slug !== '') {
            $normalized['slug'] = $slug;
        }
        if ($name !== '') {
            $normalized['name'] = $name;
        }

        if (array_key_exists('description', $data)) {
            $desc = trim((string) ($data['description'] ?? ''));
            $normalized['description'] = $desc !== '' ? $desc : null;
        } elseif ($existingId === null) {
            $normalized['description'] = null;
        }

        if (array_key_exists('icon', $data) && trim((string) $data['icon']) !== '') {
            $normalized['icon'] = substr(trim((string) $data['icon']), 0, 50);
        } elseif ($existingId === null) {
            $normalized['icon'] = 'folder';
        }

        if (array_key_exists('color', $data) && trim((string) $data['color']) !== '') {
            $normalized['color'] = substr(trim((string) $data['color']), 0, 20);
        } elseif ($existingId === null) {
            $normalized['color'] = 'slate';
        }

        foreach (['is_global' => 0, 'applies_to_tickets' => 1, 'applies_to_kb' => 1, 'is_active' => 1] as $boolCol => $defaultVal) {
            if (array_key_exists($boolCol, $data) && trim((string) $data[$boolCol]) !== '') {
                $normalized[$boolCol] = in_array(strtolower(trim((string) $data[$boolCol])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            } elseif ($existingId === null) {
                $normalized[$boolCol] = $defaultVal;
            }
        }

        if (array_key_exists('sort_order', $data) && trim((string) $data['sort_order']) !== '') {
            if (!is_numeric($data['sort_order'])) {
                $errors[] = "Ungültige Sortierreihenfolge '{$data['sort_order']}'.";
            } else {
                $normalized['sort_order'] = (int) $data['sort_order'];
            }
        } elseif ($existingId === null) {
            $normalized['sort_order'] = 0;
        }

        // Inline-Referenz: Zugeordnete Service-Center (`service_center_slugs`)
        if (array_key_exists('service_center_slugs', $data)) {
            $rawScs = trim((string) ($data['service_center_slugs'] ?? ''));
            if ($rawScs === '') {
                $normalized['_service_center_ids'] = [];
            } else {
                $scIds = [];
                foreach ($this->splitMultiValue($rawScs) as $scSlug) {
                    $scRow = $this->findServiceCenterBySlug($scSlug);
                    if ($scRow === null || !$this->isServiceCenterAccessible((int) $scRow['id'], (bool) $scRow['is_confidential'])) {
                        $errors[] = "Service-Center '{$scSlug}' wurde nicht gefunden (oder kein Zugriff).";
                    } else {
                        $scIds[(int) $scRow['id']] = (int) $scRow['id'];
                    }
                }
                $normalized['_service_center_ids'] = array_values($scIds);
            }
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        return ValidationResultDto::success($existingId !== null ? 'update' : 'insert', $normalized, $existingId);
    }

    private function validateCannedResponseRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $shortcut = trim((string) ($data['shortcut'] ?? ''));
        $title = trim((string) ($data['title'] ?? ''));

        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('canned_response', $matchingKey, trim((string) $data[$matchingKey]));
        } elseif ($shortcut !== '') {
            $existingId = $this->findExistingIdentifier('canned_response', 'shortcut', $shortcut);
        }
        // Fallback für Textbausteine ohne Kürzel (idempotenter Export->Upsert-Roundtrip ohne Duplikate)
        if ($existingId === null && $shortcut === '' && $title !== '') {
            $existingId = $this->findExistingIdentifier('canned_response', 'title', $title);
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["Textbaustein '{$title}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["Textbaustein '{$title}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        // Bestehenden Textbaustein auf SC-Vertraulichkeit prüfen
        if ($existingId !== null) {
            $stmtEx = $this->pdo->prepare("
                SELECT cr.`service_center_id`, sc.`is_confidential`
                FROM `canned_responses` cr
                LEFT JOIN `service_centers` sc ON sc.`id` = cr.`service_center_id`
                WHERE cr.`id` = :id
                LIMIT 1
            ");
            $stmtEx->execute([':id' => $existingId]);
            $exRow = $stmtEx->fetch(PDO::FETCH_ASSOC);
            if (is_array($exRow) && !empty($exRow['service_center_id'])) {
                if (!$this->isServiceCenterAccessible((int) $exRow['service_center_id'], (bool) ($exRow['is_confidential'] ?? false))) {
                    $errors[] = 'Kein Zugriff auf Textbausteine dieses vertraulichen Service-Centers.';
                }
            }
        }

        if ($existingId === null) {
            if ($title === '') {
                $errors[] = "Pflichtfeld 'title' fehlt.";
            }
            if (trim((string) ($data['content'] ?? '')) === '') {
                $errors[] = "Pflichtfeld 'content' fehlt.";
            }
        }

        if ($shortcut !== '') {
            if (strlen($shortcut) > 32) {
                $errors[] = 'Kürzel überschreitet 32 Zeichen.';
            } else {
                $scOwner = $this->findExistingIdentifier('canned_response', 'shortcut', $shortcut);
                if ($scOwner !== null && $scOwner !== $existingId) {
                    $errors[] = "Kürzel '{$shortcut}' wird bereits verwendet.";
                } else {
                    $normalized['shortcut'] = $shortcut;
                }
            }
        } elseif ($existingId === null) {
            $normalized['shortcut'] = null;
        }

        if ($title !== '') {
            $normalized['title'] = $title;
        }
        if (array_key_exists('category', $data) && trim((string) $data['category']) !== '') {
            $normalized['category'] = substr(trim((string) $data['category']), 0, 64);
        } elseif ($existingId === null) {
            $normalized['category'] = 'Allgemein';
        }
        if (array_key_exists('content', $data) && trim((string) $data['content']) !== '') {
            $normalized['content'] = (string) $data['content'];
        }
        if (array_key_exists('is_active', $data) && trim((string) $data['is_active']) !== '') {
            $normalized['is_active'] = in_array(strtolower(trim((string) $data['is_active'])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        } elseif ($existingId === null) {
            $normalized['is_active'] = 1;
        }

        if (array_key_exists('service_center_slug', $data)) {
            $scSlug = trim((string) ($data['service_center_slug'] ?? ''));
            if ($scSlug === '') {
                $normalized['service_center_id'] = null;
            } else {
                $scRow = $this->findServiceCenterBySlug($scSlug);
                if ($scRow === null || !$this->isServiceCenterAccessible((int) $scRow['id'], (bool) $scRow['is_confidential'])) {
                    $errors[] = "Service-Center '{$scSlug}' wurde nicht gefunden (oder kein Zugriff).";
                } else {
                    $normalized['service_center_id'] = (int) $scRow['id'];
                }
            }
        } elseif ($existingId === null) {
            $normalized['service_center_id'] = null;
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        return ValidationResultDto::success($existingId !== null ? 'update' : 'insert', $normalized, $existingId);
    }

    private function validateServiceCenterRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $codePrefix = strtoupper(trim((string) ($data['code_prefix'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));

        $existingId = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('service_center', $matchingKey, trim((string) $data[$matchingKey]));
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["Service-Center '{$slug}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["Service-Center '{$slug}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        $existingConfidential = false;
        if ($existingId !== null) {
            $stmtEx = $this->pdo->prepare("SELECT `id`, `is_confidential` FROM `service_centers` WHERE `id` = :id LIMIT 1");
            $stmtEx->execute([':id' => $existingId]);
            $exRow = $stmtEx->fetch(PDO::FETCH_ASSOC);
            if (is_array($exRow)) {
                $existingConfidential = (bool) ($exRow['is_confidential'] ?? false);
                if (!$this->isServiceCenterAccessible($existingId, $existingConfidential)) {
                    $errors[] = "Kein Zugriff auf das vertrauliche Service-Center '{$slug}'.";
                }
            }
        }

        if ($existingId === null) {
            if ($slug === '') {
                $errors[] = "Pflichtfeld 'slug' fehlt.";
            } elseif (!preg_match('/^[a-z0-9_-]{2,50}$/', $slug)) {
                $errors[] = "Ungültiges Service-Center-Slug-Format '{$slug}'.";
            }
            if ($codePrefix === '') {
                $errors[] = "Pflichtfeld 'code_prefix' fehlt.";
            }
            if ($name === '') {
                $errors[] = "Pflichtfeld 'name' fehlt.";
            }
        }

        if ($slug !== '') {
            $normalized['slug'] = $slug;
        }
        if ($codePrefix !== '') {
            if (strlen($codePrefix) > 10) {
                $errors[] = "Prefix 'code_prefix' darf maximal 10 Zeichen lang sein.";
            } else {
                $normalized['code_prefix'] = $codePrefix;
            }
        }
        if ($name !== '') {
            $normalized['name'] = $name;
        }
        if (array_key_exists('description', $data)) {
            $desc = trim((string) ($data['description'] ?? ''));
            $normalized['description'] = $desc !== '' ? $desc : null;
        } elseif ($existingId === null) {
            $normalized['description'] = null;
        }
        if (array_key_exists('contact_email', $data)) {
            $cMail = trim((string) ($data['contact_email'] ?? ''));
            if ($cMail === '') {
                $normalized['contact_email'] = null;
            } elseif (!filter_var($cMail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Ungültige Kontakt-E-Mail '{$cMail}'.";
            } else {
                $normalized['contact_email'] = $cMail;
            }
        } elseif ($existingId === null) {
            $normalized['contact_email'] = null;
        }

        if ($existingId === null || (array_key_exists('support_level', $data) && trim((string) $data['support_level']) !== '')) {
            $rawLevel = strtolower(trim((string) ($data['support_level'] ?? ServiceCenterSupportLevel::FIRST_LEVEL->value)));
            $levelEnum = ServiceCenterSupportLevel::tryFrom($rawLevel);
            if ($levelEnum === null) {
                $errors[] = "Ungültige Support-Ebene '{$rawLevel}'. Erlaubt: first_level, second_level.";
            } else {
                $normalized['support_level'] = $levelEnum->value;
            }
        }

        // Sicherheits-Guard für is_confidential: nur System-Admin darf Vertraulichkeit setzen oder ändern
        if (array_key_exists('is_confidential', $data) && trim((string) $data['is_confidential']) !== '') {
            $wantConf = in_array(strtolower(trim((string) $data['is_confidential'])), ['1', 'true', 'ja', 'yes'], true);
            $confChanged = $existingId === null ? $wantConf : ($wantConf !== $existingConfidential);
            if ($confChanged && !$this->isSystemAdmin) {
                $errors[] = 'Sicherheitsblockade: Das Vertraulichkeits-Flag (is_confidential) darf ausschließlich durch Systemadministratoren geändert werden.';
            } else {
                $normalized['is_confidential'] = $wantConf ? 1 : 0;
            }
        } elseif ($existingId === null) {
            $normalized['is_confidential'] = 0;
        }

        foreach (['is_active' => 1, 'is_csat_enabled' => 0, 'ai_enabled' => 1, 'allow_requester_co_requesters' => 1] as $boolCol => $defaultVal) {
            if (array_key_exists($boolCol, $data) && trim((string) $data[$boolCol]) !== '') {
                $normalized[$boolCol] = in_array(strtolower(trim((string) $data[$boolCol])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            } elseif ($existingId === null) {
                $normalized[$boolCol] = $defaultVal;
            }
        }

        // Inline-Referenz: Benutzerdefinierte Bearbeiter-Gruppen (`custom_group_slugs`)
        if (array_key_exists('custom_group_slugs', $data)) {
            $rawGroups = trim((string) ($data['custom_group_slugs'] ?? ''));
            if ($rawGroups === '') {
                $normalized['_custom_group_ids'] = [];
            } else {
                $groupIds = [];
                foreach ($this->splitMultiValue($rawGroups) as $gSlug) {
                    $stmtG = $this->pdo->prepare("SELECT `id` FROM `custom_groups` WHERE `slug` = :slug LIMIT 1");
                    $stmtG->execute([':slug' => strtolower($gSlug)]);
                    $gid = $stmtG->fetchColumn();
                    if ($gid === false) {
                        $errors[] = "Benutzerdefinierte Gruppe '{$gSlug}' wurde nicht gefunden.";
                    } else {
                        $groupIds[(int) $gid] = (int) $gid;
                    }
                }
                $normalized['_custom_group_ids'] = array_values($groupIds);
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

        if ($entityType === 'canned_response') {
            $stmt = $this->pdo->prepare("
                INSERT INTO `canned_responses` (
                    `service_center_id`, `category`, `title`, `shortcut`, `content`,
                    `is_active`, `created_by_user_id`, `created_at`, `updated_at`
                ) VALUES (
                    :service_center_id, :category, :title, :shortcut, :content,
                    :is_active, :created_by_user_id, :created_at, :updated_at
                )
            ");
            $stmt->execute([
                ':service_center_id'  => $data['service_center_id'] ?? null,
                ':category'           => (string) ($data['category'] ?? 'Allgemein'),
                ':title'              => (string) $data['title'],
                ':shortcut'           => $data['shortcut'] ?? null,
                ':content'            => (string) $data['content'],
                ':is_active'          => (int) ($data['is_active'] ?? 1),
                ':created_by_user_id' => $userId,
                ':created_at'         => $nowStr,
                ':updated_at'         => $nowStr,
            ]);
            $newId = (int) $this->pdo->lastInsertId();
            $this->auditLogRepository->insert(
                new RecordAuditLogDto($userId, 'canned_response', $newId, 'imported_insert', null, $data),
                $now
            );
            return $newId;
        }

        if ($entityType === 'service_center') {
            $stmt = $this->pdo->prepare("
                INSERT INTO `service_centers` (
                    `slug`, `code_prefix`, `name`, `description`, `contact_email`,
                    `support_level`, `is_confidential`, `is_active`, `is_csat_enabled`,
                    `ai_enabled`, `allow_requester_co_requesters`, `created_at`, `updated_at`
                ) VALUES (
                    :slug, :code_prefix, :name, :description, :contact_email,
                    :support_level, :is_confidential, :is_active, :is_csat_enabled,
                    :ai_enabled, :allow_requester_co_requesters, :created_at, :updated_at
                )
            ");
            $stmt->execute([
                ':slug'                          => (string) $data['slug'],
                ':code_prefix'                   => (string) $data['code_prefix'],
                ':name'                          => (string) $data['name'],
                ':description'                   => $data['description'] ?? null,
                ':contact_email'                 => $data['contact_email'] ?? null,
                ':support_level'                 => (string) ($data['support_level'] ?? ServiceCenterSupportLevel::FIRST_LEVEL->value),
                ':is_confidential'               => (int) ($data['is_confidential'] ?? 0),
                ':is_active'                     => (int) ($data['is_active'] ?? 1),
                ':is_csat_enabled'               => (int) ($data['is_csat_enabled'] ?? 0),
                ':ai_enabled'                    => (int) ($data['ai_enabled'] ?? 1),
                ':allow_requester_co_requesters' => (int) ($data['allow_requester_co_requesters'] ?? 1),
                ':created_at'                    => $nowStr,
                ':updated_at'                    => $nowStr,
            ]);
            $newId = (int) $this->pdo->lastInsertId();

            if (array_key_exists('_custom_group_ids', $data) && is_array($data['_custom_group_ids'])) {
                $this->syncServiceCenterCustomGroups($newId, $data['_custom_group_ids'], $nowStr);
            }

            $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto($userId, 'service_center', $newId, 'imported_insert', null, $auditNew),
                $now
            );
            return $newId;
        }

        // ticket_category
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_categories` (
                `name`, `slug`, `description`, `icon`, `color`,
                `is_global`, `applies_to_tickets`, `applies_to_kb`, `is_active`,
                `sort_order`, `created_at`, `updated_at`
            ) VALUES (
                :name, :slug, :description, :icon, :color,
                :is_global, :applies_to_tickets, :applies_to_kb, :is_active,
                :sort_order, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            ':name'               => (string) $data['name'],
            ':slug'               => (string) $data['slug'],
            ':description'        => $data['description'] ?? null,
            ':icon'               => (string) ($data['icon'] ?? 'folder'),
            ':color'              => (string) ($data['color'] ?? 'slate'),
            ':is_global'          => (int) ($data['is_global'] ?? 0),
            ':applies_to_tickets' => (int) ($data['applies_to_tickets'] ?? 1),
            ':applies_to_kb'      => (int) ($data['applies_to_kb'] ?? 1),
            ':is_active'          => (int) ($data['is_active'] ?? 1),
            ':sort_order'         => (int) ($data['sort_order'] ?? 0),
            ':created_at'         => $nowStr,
            ':updated_at'         => $nowStr,
        ]);
        $newId = (int) $this->pdo->lastInsertId();

        if (array_key_exists('_service_center_ids', $data) && is_array($data['_service_center_ids'])) {
            $this->syncCategoryServiceCenters($newId, $data['_service_center_ids'], $nowStr);
        }

        $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'ticket_category', $newId, 'imported_insert', null, $auditNew),
            $now
        );
        return $newId;
    }

    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        if ($entityType === 'canned_response') {
            $stmtOld = $this->pdo->prepare("SELECT * FROM `canned_responses` WHERE `id` = :id LIMIT 1");
            $stmtOld->execute([':id' => $id]);
            $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

            $fields = [];
            $params = [':id' => $id];
            foreach (['service_center_id', 'category', 'title', 'shortcut', 'content', 'is_active'] as $col) {
                if (array_key_exists($col, $data)) {
                    $fields[] = "`{$col}` = :{$col}";
                    $params[':' . $col] = $data[$col];
                }
            }
            $fields[] = "`updated_at` = :updated_at";
            $params[':updated_at'] = $nowStr;

            $stmt = $this->pdo->prepare("UPDATE `canned_responses` SET " . implode(', ', $fields) . " WHERE `id` = :id");
            $stmt->execute($params);

            $this->auditLogRepository->insert(
                new RecordAuditLogDto($userId, 'canned_response', $id, 'imported_update', $oldRow ?: null, $data),
                $now
            );
            return;
        }

        if ($entityType === 'service_center') {
            $stmtOld = $this->pdo->prepare("SELECT * FROM `service_centers` WHERE `id` = :id LIMIT 1");
            $stmtOld->execute([':id' => $id]);
            $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

            $fields = [];
            $params = [':id' => $id];
            foreach ([
                'slug', 'code_prefix', 'name', 'description', 'contact_email',
                'support_level', 'is_confidential', 'is_active', 'is_csat_enabled',
                'ai_enabled', 'allow_requester_co_requesters',
            ] as $col) {
                if (array_key_exists($col, $data)) {
                    $fields[] = "`{$col}` = :{$col}";
                    $params[':' . $col] = $data[$col];
                }
            }
            $fields[] = "`updated_at` = :updated_at";
            $params[':updated_at'] = $nowStr;

            $stmt = $this->pdo->prepare("UPDATE `service_centers` SET " . implode(', ', $fields) . " WHERE `id` = :id");
            $stmt->execute($params);

            if (array_key_exists('_custom_group_ids', $data) && is_array($data['_custom_group_ids'])) {
                $this->syncServiceCenterCustomGroups($id, $data['_custom_group_ids'], $nowStr);
            }

            $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto($userId, 'service_center', $id, 'imported_update', $oldRow ?: null, $auditNew),
                $now
            );
            return;
        }

        // ticket_category
        $stmtOld = $this->pdo->prepare("SELECT * FROM `ticket_categories` WHERE `id` = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

        $fields = [];
        $params = [':id' => $id];
        foreach (['name', 'slug', 'description', 'icon', 'color', 'is_global', 'applies_to_tickets', 'applies_to_kb', 'is_active', 'sort_order'] as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "`{$col}` = :{$col}";
                $params[':' . $col] = $data[$col];
            }
        }
        $fields[] = "`updated_at` = :updated_at";
        $params[':updated_at'] = $nowStr;

        $stmt = $this->pdo->prepare("UPDATE `ticket_categories` SET " . implode(', ', $fields) . " WHERE `id` = :id");
        $stmt->execute($params);

        if (array_key_exists('_service_center_ids', $data) && is_array($data['_service_center_ids'])) {
            $this->syncCategoryServiceCenters($id, $data['_service_center_ids'], $nowStr);
        }

        $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'ticket_category', $id, 'imported_update', $oldRow ?: null, $auditNew),
            $now
        );
    }

    // =========================================================================
    // 4. DATENEXPORT (MIT VERTRAULICHKEITS-ISOLATION), FILTER & MUSTERDATEN
    // =========================================================================

    public function getExportData(string $entityType, ?array $filters = null): array
    {
        $params = [];

        if ($entityType === 'canned_response') {
            $sql = "
                SELECT cr.shortcut, cr.title, cr.category,
                       sc.slug AS service_center_slug, sc.id AS _sc_id, sc.is_confidential AS _sc_conf,
                       cr.content, cr.is_active, cr.created_at, cr.updated_at
                FROM `canned_responses` cr
                LEFT JOIN `service_centers` sc ON sc.id = cr.service_center_id
                WHERE 1=1
            ";
            if (!empty($filters['service_center_slug'])) {
                $sql .= " AND sc.slug = :sc_slug";
                $params[':sc_slug'] = trim((string) $filters['service_center_slug']);
            }
            if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
                $sql .= " AND cr.is_active = :is_active";
                $params[':is_active'] = in_array(strtolower((string) $filters['is_active']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            }
            if (!empty($filters['search'])) {
                $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $sql .= " AND (cr.title LIKE :q1 ESCAPE '!' OR cr.shortcut LIKE :q2 ESCAPE '!' OR cr.category LIKE :q3 ESCAPE '!')";
                $params[':q1'] = $needle;
                $params[':q2'] = $needle;
                $params[':q3'] = $needle;
            }
            $sql .= " ORDER BY cr.category ASC, cr.title ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $scId = isset($row['_sc_id']) && $row['_sc_id'] !== null ? (int) $row['_sc_id'] : null;
                $scConf = (bool) ($row['_sc_conf'] ?? false);
                if ($scId !== null && !$this->isServiceCenterAccessible($scId, $scConf)) {
                    continue;
                }
                unset($row['_sc_id'], $row['_sc_conf']);
                $rows[] = $row;
            }
            return $rows;
        }

        if ($entityType === 'service_center') {
            $sql = "
                SELECT sc.id, sc.slug, sc.code_prefix, sc.name, sc.description, sc.contact_email,
                       sc.support_level, sc.is_confidential, sc.is_active, sc.is_csat_enabled,
                       sc.ai_enabled, sc.allow_requester_co_requesters, sc.created_at, sc.updated_at
                FROM `service_centers` sc
                WHERE 1=1
            ";
            if (!empty($filters['support_level'])) {
                $sql .= " AND sc.support_level = :support_level";
                $params[':support_level'] = trim((string) $filters['support_level']);
            }
            if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
                $sql .= " AND sc.is_active = :is_active";
                $params[':is_active'] = in_array(strtolower((string) $filters['is_active']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            }
            if (isset($filters['is_confidential']) && $filters['is_confidential'] !== '' && $filters['is_confidential'] !== null) {
                $sql .= " AND sc.is_confidential = :is_confidential";
                $params[':is_confidential'] = in_array(strtolower((string) $filters['is_confidential']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            }
            if (!empty($filters['search'])) {
                $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $sql .= " AND (sc.slug LIKE :q1 ESCAPE '!' OR sc.name LIKE :q2 ESCAPE '!' OR sc.code_prefix LIKE :q3 ESCAPE '!')";
                $params[':q1'] = $needle;
                $params[':q2'] = $needle;
                $params[':q3'] = $needle;
            }
            $sql .= " ORDER BY sc.name ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            $groupsBySc = $this->fetchCustomGroupSlugsByServiceCenterId();
            $rows = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $scId = (int) $row['id'];
                if (!$this->isServiceCenterAccessible($scId, (bool) ($row['is_confidential'] ?? false))) {
                    continue;
                }
                unset($row['id']);
                $row['custom_group_slugs'] = isset($groupsBySc[$scId]) ? implode('; ', $groupsBySc[$scId]) : '';
                $rows[] = $row;
            }
            return $rows;
        }

        // ticket_category
        $sql = "
            SELECT c.id, c.slug, c.name, c.description, c.icon, c.color,
                   c.is_global, c.applies_to_tickets, c.applies_to_kb, c.is_active,
                   c.sort_order, c.created_at, c.updated_at
            FROM `ticket_categories` c
            WHERE 1=1
        ";
        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $sql .= " AND c.is_active = :is_active";
            $params[':is_active'] = in_array(strtolower((string) $filters['is_active']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        }
        if (isset($filters['is_global']) && $filters['is_global'] !== '' && $filters['is_global'] !== null) {
            $sql .= " AND c.is_global = :is_global";
            $params[':is_global'] = in_array(strtolower((string) $filters['is_global']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        }
        if (!empty($filters['search'])) {
            $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (c.slug LIKE :q1 ESCAPE '!' OR c.name LIKE :q2 ESCAPE '!')";
            $params[':q1'] = $needle;
            $params[':q2'] = $needle;
        }
        $sql .= " ORDER BY c.sort_order ASC, c.name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $scsByCategory = $this->fetchAccessibleServiceCenterSlugsByCategoryId();
        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $catId = (int) $row['id'];
            unset($row['id']);
            $row['service_center_slugs'] = isset($scsByCategory[$catId]) ? implode('; ', $scsByCategory[$catId]) : '';
            $rows[] = $row;
        }
        return $rows;
    }

    public function getExportFilterDefinitions(string $entityType): array
    {
        if ($entityType === 'canned_response') {
            return [
                'service_center_slug' => [
                    'label'       => 'Service-Center (Slug)',
                    'type'        => 'text',
                    'placeholder' => 'z. B. it oder orga',
                ],
                'is_active' => [
                    'label'   => 'Aktiv-Status',
                    'type'    => 'select',
                    'options' => ['1' => 'Aktiv', '0' => 'Inaktiv'],
                ],
                'search' => [
                    'label'       => 'Suchbegriff (Titel, Kürzel, Kategorie)',
                    'type'        => 'text',
                    'placeholder' => 'z. B. /pwdreset',
                ],
            ];
        }

        if ($entityType === 'service_center') {
            $levelOptions = [];
            foreach (ServiceCenterSupportLevel::cases() as $l) {
                $levelOptions[$l->value] = $l->label();
            }
            return [
                'support_level' => [
                    'label'   => 'Support-Ebene',
                    'type'    => 'select',
                    'options' => $levelOptions,
                ],
                'is_active' => [
                    'label'   => 'Aktiv-Status',
                    'type'    => 'select',
                    'options' => ['1' => 'Aktiv', '0' => 'Außer Betrieb'],
                ],
                'is_confidential' => [
                    'label'   => 'Vertraulichkeit',
                    'type'    => 'select',
                    'options' => ['0' => 'Standard', '1' => 'Vertraulich'],
                ],
                'search' => [
                    'label'       => 'Suchbegriff (Slug, Name, Prefix)',
                    'type'        => 'text',
                    'placeholder' => 'z. B. IT oder facility',
                ],
            ];
        }

        return [
            'is_active' => [
                'label'   => 'Aktiv-Status',
                'type'    => 'select',
                'options' => ['1' => 'Aktiv', '0' => 'Inaktiv'],
            ],
            'is_global' => [
                'label'   => 'Gültigkeit',
                'type'    => 'select',
                'options' => ['1' => 'Global', '0' => 'Center-spezifisch'],
            ],
            'search' => [
                'label'       => 'Suchbegriff (Slug oder Name)',
                'type'        => 'text',
                'placeholder' => 'z. B. Netzwerk',
            ],
        ];
    }

    public function getSampleRows(string $entityType): array
    {
        if ($entityType === 'canned_response') {
            return [
                [
                    'shortcut'            => '/welcome',
                    'title'               => 'Eingangsbestätigung IT-Support',
                    'category'            => 'Allgemein',
                    'service_center_slug' => 'it',
                    'content'             => 'Hallo {{requester.name}}, wir haben dein Ticket {{ticket.number}} erhalten und melden uns kurzfristig.',
                    'is_active'           => '1',
                ],
            ];
        }

        if ($entityType === 'service_center') {
            return [
                [
                    'slug'                          => 'facility',
                    'code_prefix'                   => 'FAC',
                    'name'                          => 'Facility Management',
                    'description'                   => 'Gebäudetechnik, Zutrittskarten und Raumverwaltung',
                    'contact_email'                 => 'facility@serviceanker.local',
                    'support_level'                 => 'first_level',
                    'is_confidential'               => '0',
                    'is_active'                     => '1',
                    'is_csat_enabled'               => '1',
                    'ai_enabled'                    => '1',
                    'allow_requester_co_requesters' => '1',
                    'custom_group_slugs'            => '',
                ],
            ];
        }

        return [
            [
                'slug'                 => 'workplace-peripherals',
                'name'                 => 'Arbeitsplatz & Peripherie',
                'description'          => 'Monitore, Dockingstations, Tastaturen und Headsets',
                'icon'                 => 'monitor',
                'color'                => 'blue',
                'is_global'            => '0',
                'applies_to_tickets'   => '1',
                'applies_to_kb'        => '1',
                'is_active'            => '1',
                'sort_order'           => '35',
                'service_center_slugs' => 'it',
            ],
        ];
    }

    public function getFieldAliases(string $entityType): array
    {
        if ($entityType === 'canned_response') {
            return [
                'shortcut'            => ['kuerzel', 'slash_command', 'command', 'code'],
                'title'               => ['titel', 'bezeichnung', 'name'],
                'category'            => ['kategorie', 'gruppe'],
                'service_center_slug' => ['service_center', 'center', 'sc_slug'],
                'content'             => ['inhalt', 'text', 'vorlage', 'body'],
                'is_active'           => ['aktiv', 'active', 'status'],
            ];
        }

        if ($entityType === 'service_center') {
            return [
                'slug'                          => ['schluessel', 'key', 'sc_slug'],
                'code_prefix'                   => ['prefix', 'kuerzel', 'code'],
                'name'                          => ['bezeichnung', 'titel'],
                'description'                   => ['beschreibung', 'details'],
                'contact_email'                 => ['kontakt_email', 'email', 'postfach'],
                'support_level'                 => ['ebene', 'level', 'support_ebene'],
                'is_confidential'               => ['vertraulich', 'confidential'],
                'is_active'                     => ['aktiv', 'active', 'status'],
                'is_csat_enabled'               => ['csat', 'feedback'],
                'ai_enabled'                    => ['ki', 'ai', 'ki_aktiv'],
                'allow_requester_co_requesters' => ['mitmelder', 'co_requesters'],
                'custom_group_slugs'            => ['gruppen', 'groups', 'bearbeitergruppen'],
            ];
        }

        return [
            'slug'                 => ['schluessel', 'key', 'kategorie_slug'],
            'name'                 => ['bezeichnung', 'titel', 'kategorie'],
            'description'          => ['beschreibung', 'hinweis'],
            'icon'                 => ['symbol'],
            'color'                => ['farbe', 'badge_color'],
            'is_global'            => ['global', 'alle_center'],
            'applies_to_tickets'   => ['tickets', 'fuer_tickets'],
            'applies_to_kb'        => ['kb', 'wissensdatenbank', 'fuer_kb'],
            'is_active'            => ['aktiv', 'active', 'status'],
            'sort_order'           => ['sortierung', 'reihenfolge'],
            'service_center_slugs' => ['service_center', 'center', 'scs'],
        ];
    }

    public function getDefaultMatchingKey(string $entityType): ?string
    {
        return match ($entityType) {
            'canned_response' => 'shortcut',
            default           => 'slug',
        };
    }

    // =========================================================================
    // 5. INTERNE HELFER (SC-VERTRAULICHKEITS-ISOLATION & SYNC)
    // =========================================================================

    /**
     * @return list<int>|null null = unbeschränkt
     */
    private function resolveAccessibleServiceCenterIds(): ?array
    {
        if ($this->isSystemAdmin || $this->canViewAllServiceCenters) {
            return null;
        }
        if ($this->actorUserId <= 0) {
            return [];
        }

        try {
            $ids = [];
            // Direkte Mitgliedschaften
            $stmt1 = $this->pdo->prepare("SELECT `service_center_id` FROM `service_center_users` WHERE `user_id` = :uid");
            $stmt1->execute([':uid' => $this->actorUserId]);
            while ($val = $stmt1->fetchColumn()) {
                $ids[(int) $val] = (int) $val;
            }
            // Indirekte Mitgliedschaften über aktive benutzerdefinierte Gruppen
            $stmt2 = $this->pdo->prepare("
                SELECT DISTINCT scg.`service_center_id`
                FROM `service_center_groups` scg
                INNER JOIN `custom_groups` cg ON cg.`id` = scg.`custom_group_id` AND cg.`is_active` = 1
                INNER JOIN `custom_group_members` cgm ON cgm.`group_id` = cg.`id`
                WHERE scg.`group_type` = 'custom' AND cgm.`user_id` = :uid
            ");
            $stmt2->execute([':uid' => $this->actorUserId]);
            while ($val = $stmt2->fetchColumn()) {
                $ids[(int) $val] = (int) $val;
            }
            return array_values($ids);
        } catch (Throwable) {
            // Fail-Closed: im Fehlerfall keinen Zugang zu vertraulichen SCs gewähren
            return [];
        }
    }

    private function isServiceCenterAccessible(int $serviceCenterId, bool $isConfidential): bool
    {
        if (!$isConfidential) {
            return true;
        }
        if ($this->allowedServiceCenterIds === null) {
            return true;
        }
        return in_array($serviceCenterId, $this->allowedServiceCenterIds, true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findServiceCenterBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare("SELECT `id`, `slug`, `is_confidential` FROM `service_centers` WHERE `slug` = :slug LIMIT 1");
        $stmt->execute([':slug' => strtolower(trim($slug))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param list<int> $serviceCenterIds
     */
    private function syncCategoryServiceCenters(int $categoryId, array $serviceCenterIds, string $nowStr): void
    {
        $del = $this->pdo->prepare("DELETE FROM `category_service_centers` WHERE `category_id` = :cid");
        $del->execute([':cid' => $categoryId]);

        if ($serviceCenterIds === []) {
            return;
        }
        $ins = $this->pdo->prepare("
            INSERT INTO `category_service_centers` (`category_id`, `service_center_id`, `assigned_at`)
            VALUES (:cid, :scid, :assigned_at)
        ");
        foreach (array_unique($serviceCenterIds) as $scId) {
            $ins->execute([':cid' => $categoryId, ':scid' => (int) $scId, ':assigned_at' => $nowStr]);
        }
    }

    /**
     * Synchronisiert ausschließlich Custom-Gruppen eines Service-Centers (LDAP-Gruppen bleiben unberührt).
     *
     * @param list<int> $customGroupIds
     */
    private function syncServiceCenterCustomGroups(int $serviceCenterId, array $customGroupIds, string $nowStr): void
    {
        $del = $this->pdo->prepare("
            DELETE FROM `service_center_groups`
            WHERE `service_center_id` = :scid AND `group_type` = 'custom'
        ");
        $del->execute([':scid' => $serviceCenterId]);

        if ($customGroupIds === []) {
            return;
        }
        $ins = $this->pdo->prepare("
            INSERT INTO `service_center_groups` (`service_center_id`, `group_type`, `custom_group_id`, `assigned_at`)
            VALUES (:scid, 'custom', :gid, :assigned_at)
        ");
        foreach (array_unique($customGroupIds) as $gid) {
            $ins->execute([':scid' => $serviceCenterId, ':gid' => (int) $gid, ':assigned_at' => $nowStr]);
        }
    }

    /**
     * @return array<int, list<string>>
     */
    private function fetchAccessibleServiceCenterSlugsByCategoryId(): array
    {
        $map = [];
        try {
            $stmt = $this->pdo->query("
                SELECT csc.category_id, sc.id AS sc_id, sc.slug, sc.is_confidential
                FROM `category_service_centers` csc
                INNER JOIN `service_centers` sc ON sc.id = csc.service_center_id
                ORDER BY sc.slug ASC
            ");
            if ($stmt !== false) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if (!$this->isServiceCenterAccessible((int) $row['sc_id'], (bool) ($row['is_confidential'] ?? false))) {
                        continue;
                    }
                    $map[(int) $row['category_id']][] = (string) $row['slug'];
                }
            }
        } catch (Throwable) {
        }
        return $map;
    }

    /**
     * @return array<int, list<string>>
     */
    private function fetchCustomGroupSlugsByServiceCenterId(): array
    {
        $map = [];
        try {
            $stmt = $this->pdo->query("
                SELECT scg.service_center_id, cg.slug
                FROM `service_center_groups` scg
                INNER JOIN `custom_groups` cg ON cg.id = scg.custom_group_id
                WHERE scg.group_type = 'custom'
                ORDER BY cg.slug ASC
            ");
            if ($stmt !== false) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $map[(int) $row['service_center_id']][] = (string) $row['slug'];
                }
            }
        } catch (Throwable) {
        }
        return $map;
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
}
