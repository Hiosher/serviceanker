<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\LocaleFormatter;
use App\Core\Translator;
use App\DTOs\Macro\CreateCannedResponseDto;
use App\DTOs\Macro\UpdateCannedResponseDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CannedResponse;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\CannedResponseRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für wiederverwendbare Textbausteine (Canned Responses) und
 * dynamische Platzhalter-Interpolation (PlaceholderEngine, F-032).
 */
final readonly class CannedResponseService
{
    public function __construct(
        private PDO $pdo,
        private CannedResponseRepository $cannedResponseRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?UserRepository $userRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ServiceCenterScopeService $scopeService = null,
    ) {}

    // =========================================================================
    // 1. MODUL-STATUS & ABFRAGEN
    // =========================================================================

    public function isModuleEnabled(): bool
    {
        if ($this->moduleService === null) {
            return true;
        }

        return $this->moduleService->isEnabled(SystemModule::CANNED_RESPONSES_MACROS);
    }

    public function assertModuleEnabled(): void
    {
        if (!$this->isModuleEnabled()) {
            throw new AuthorizationException(
                'Das Modul "Textbausteine & Aktions-Makros" ist in den Systemeinstellungen derzeit deaktiviert.'
            );
        }
    }

    /**
     * @return list<CannedResponse>
     */
    public function listAll(
        ?int $serviceCenterId = null,
        ?string $category = null,
        ?string $searchQuery = null,
        bool $onlyActive = false,
    ): array {
        return $this->cannedResponseRepository->findAll(
            serviceCenterId:           $serviceCenterId,
            category:                  $category,
            searchQuery:               $searchQuery,
            onlyActive:                $onlyActive,
            includeGlobalWhenFiltered: true,
        );
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<CannedResponse>
     */
    public function listActiveForServiceCenter(?int $serviceCenterId = null, ?string $searchQuery = null, ?array $allowedServiceCenterIds = null): array
    {
        if (!$this->isModuleEnabled()) {
            return [];
        }

        return $this->cannedResponseRepository->findActiveForServiceCenter($serviceCenterId, $searchQuery, $allowedServiceCenterIds);
    }

    /**
     * @return list<string>
     */
    public function listCategories(): array
    {
        return $this->cannedResponseRepository->findDistinctCategories();
    }

    public function findById(int $id): ?CannedResponse
    {
        return $this->cannedResponseRepository->findById($id);
    }

    public function requireById(int $id): CannedResponse
    {
        $item = $this->cannedResponseRepository->findById($id);
        if ($item === null) {
            throw new NotFoundException("Textbaustein #{$id} wurde nicht gefunden.");
        }

        return $item;
    }

    // =========================================================================
    // 2. SCHREIBOPERATIONEN (CRUD & AUDIT-TRAIL)
    // =========================================================================

    /**
     * Legt einen neuen Textbaustein an und protokolliert die Erstellung atomar im Audit-Trail.
     */
    public function createCannedResponse(CreateCannedResponseDto $dto): CannedResponse
    {
        $this->assertModuleEnabled();
        $this->assertCanManageScope($dto->actorUserId, $dto->actorRole, $dto->serviceCenterId);

        $title    = trim($dto->title);
        $content  = trim($dto->content);
        $category = trim($dto->category) !== '' ? trim($dto->category) : 'Allgemein';
        $shortcut = $this->normalizeAndValidateShortcut($dto->shortcut, null);

        $errors = [];
        $titleLen = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        $catLen   = function_exists('mb_strlen') ? mb_strlen($category) : strlen($category);
        if ($titleLen < 2 || $titleLen > 150) {
            $errors['title'] = 'Bitte einen aussagekräftigen Titel für den Textbaustein (2 bis 150 Zeichen) angeben.';
        }
        if ($content === '') {
            $errors['content'] = 'Der Inhalt des Textbausteins darf nicht leer sein.';
        }
        if ($catLen > 64) {
            $errors['category'] = 'Die Kategorie darf maximal 64 Zeichen lang sein.';
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        $now = $this->clock->now();

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $id = $this->cannedResponseRepository->insert(
                serviceCenterId: $dto->serviceCenterId,
                category:        $category,
                title:           $title,
                shortcut:        $shortcut,
                content:         $content,
                isActive:        $dto->isActive,
                createdByUserId: $dto->actorUserId,
                nowUtc:          $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'canned_response',
                entityId:    $id,
                action:      'canned_response_created',
                oldValues:   null,
                newValues:   [
                    'title'             => $title,
                    'category'          => $category,
                    'shortcut'          => $shortcut,
                    'service_center_id' => $dto->serviceCenterId,
                    'is_active'         => $dto->isActive,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->requireById($id);
    }

    /**
     * Aktualisiert einen bestehenden Textbaustein atomar inkl. Audit-Log.
     */
    public function updateCannedResponse(UpdateCannedResponseDto $dto): CannedResponse
    {
        $this->assertModuleEnabled();
        $existing = $this->requireById($dto->id);
        $this->assertCanManageScope($dto->actorUserId, $dto->actorRole, $existing->serviceCenterId);
        $this->assertCanManageScope($dto->actorUserId, $dto->actorRole, $dto->serviceCenterId);

        $title    = trim($dto->title);
        $content  = trim($dto->content);
        $category = trim($dto->category) !== '' ? trim($dto->category) : 'Allgemein';
        $shortcut = $this->normalizeAndValidateShortcut($dto->shortcut, $existing->id);

        $errors = [];
        $titleLen = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        $catLen   = function_exists('mb_strlen') ? mb_strlen($category) : strlen($category);
        if ($titleLen < 2 || $titleLen > 150) {
            $errors['title'] = 'Bitte einen aussagekräftigen Titel für den Textbaustein (2 bis 150 Zeichen) angeben.';
        }
        if ($content === '') {
            $errors['content'] = 'Der Inhalt des Textbausteins darf nicht leer sein.';
        }
        if ($catLen > 64) {
            $errors['category'] = 'Die Kategorie darf maximal 64 Zeichen lang sein.';
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        $now = $this->clock->now();

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->cannedResponseRepository->update(
                id:              $existing->id,
                serviceCenterId: $dto->serviceCenterId,
                category:        $category,
                title:           $title,
                shortcut:        $shortcut,
                content:         $content,
                isActive:        $dto->isActive,
                nowUtc:          $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'canned_response',
                entityId:    $existing->id,
                action:      'canned_response_updated',
                oldValues:   [
                    'title'             => $existing->title,
                    'category'          => $existing->category,
                    'shortcut'          => $existing->shortcut,
                    'service_center_id' => $existing->serviceCenterId,
                    'is_active'         => $existing->isActive,
                ],
                newValues:   [
                    'title'             => $title,
                    'category'          => $category,
                    'shortcut'          => $shortcut,
                    'service_center_id' => $dto->serviceCenterId,
                    'is_active'         => $dto->isActive,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->requireById($existing->id);
    }

    public function toggleCannedResponse(
        int $id,
        bool $isActive,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?UserRole $actorRole = null,
    ): CannedResponse {
        $this->assertModuleEnabled();
        $existing = $this->requireById($id);
        if ($actorRole !== null) {
            $this->assertCanManageScope($actorUserId, $actorRole, $existing->serviceCenterId);
        }
        $now = $this->clock->now();

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->cannedResponseRepository->updateActiveState($existing->id, $isActive, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'canned_response',
                entityId:    $existing->id,
                action:      'canned_response_toggled',
                oldValues:   ['is_active' => $existing->isActive],
                newValues:   ['is_active' => $isActive, 'title' => $existing->title],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->requireById($existing->id);
    }

    public function deleteCannedResponse(
        int $id,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?UserRole $actorRole = null,
    ): void {
        $this->assertModuleEnabled();
        $existing = $this->requireById($id);
        if ($actorRole !== null) {
            $this->assertCanManageScope($actorUserId, $actorRole, $existing->serviceCenterId);
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->cannedResponseRepository->delete($existing->id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'canned_response',
                entityId:    $existing->id,
                action:      'canned_response_deleted',
                oldValues:   [
                    'title'             => $existing->title,
                    'category'          => $existing->category,
                    'shortcut'          => $existing->shortcut,
                    'service_center_id' => $existing->serviceCenterId,
                ],
                newValues:   null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 3. PLATZHALTER-INTERPOLATION (PLACEHOLDER ENGINE)
    // =========================================================================

    /**
     * Abwärtskompatible Alias-Zuordnung für häufige Schreibweisen (z. B. Unterstrich-Syntax
     * aus Seed-Daten/E-Mail-Vorlagen sowie `service_center.name` → `ticket.service_center`).
     *
     * @var array<string, string>
     */
    private const PLACEHOLDER_ALIASES = [
        'requester_name'        => 'requester.name',
        'requester_first_name'  => 'requester.first_name',
        'requester_email'       => 'requester.email',
        'requester_department'  => 'requester.department',
        'ticket_number'         => 'ticket.number',
        'ticket_id'             => 'ticket.id',
        'ticket_title'          => 'ticket.title',
        'ticket_status'         => 'ticket.status',
        'ticket_priority'       => 'ticket.priority',
        'ticket_category'       => 'ticket.category',
        'ticket_service_center' => 'ticket.service_center',
        'service_center.name'   => 'ticket.service_center',
        'service_center_name'   => 'ticket.service_center',
        'agent_name'            => 'agent.name',
        'agent_first_name'      => 'agent.first_name',
        'agent_email'           => 'agent.email',
        'date_today'            => 'date.today',
    ];

    /**
     * Liefert die Übersicht aller unterstützten dynamischen Platzhalter für das UI.
     *
     * @return array<string, string>
     */
    public function getSupportedPlaceholders(): array
    {
        return [
            '{{requester.name}}'        => Translator::trans('admin_templates.canned_responses.placeholders.requester_name'),
            '{{requester.first_name}}'  => Translator::trans('admin_templates.canned_responses.placeholders.requester_first_name'),
            '{{requester.email}}'       => Translator::trans('admin_templates.canned_responses.placeholders.requester_email'),
            '{{requester.department}}'  => Translator::trans('admin_templates.canned_responses.placeholders.requester_department'),
            '{{ticket.number}}'         => Translator::trans('admin_templates.canned_responses.placeholders.ticket_number'),
            '{{ticket.id}}'             => Translator::trans('admin_templates.canned_responses.placeholders.ticket_id'),
            '{{ticket.title}}'          => Translator::trans('admin_templates.canned_responses.placeholders.ticket_title'),
            '{{ticket.status}}'         => Translator::trans('admin_templates.canned_responses.placeholders.ticket_status'),
            '{{ticket.priority}}'       => Translator::trans('admin_templates.canned_responses.placeholders.ticket_priority'),
            '{{ticket.category}}'       => Translator::trans('admin_templates.canned_responses.placeholders.ticket_category'),
            '{{ticket.service_center}}' => Translator::trans('admin_templates.canned_responses.placeholders.ticket_service_center'),
            '{{agent.name}}'            => Translator::trans('admin_templates.canned_responses.placeholders.agent_name'),
            '{{agent.first_name}}'      => Translator::trans('admin_templates.canned_responses.placeholders.agent_first_name'),
            '{{agent.email}}'           => Translator::trans('admin_templates.canned_responses.placeholders.agent_email'),
            '{{date.today}}'            => Translator::trans('admin_templates.canned_responses.placeholders.date_today'),
        ];
    }

    /**
     * Erzeugt die aufgelöste Schlüssel-Wert-Map für einen konkreten Ticket- und Bearbeiter-Kontext.
     * Alle Werte werden gegen HTML-/Script-Injektionen bereinigt.
     *
     * Warum bedingte Befüllung: Ohne Ticket-Kontext (`$ticket === null`) dürfen Ticket-/Melder-Platzhalter
     * nicht durch leere Strings überschrieben werden, damit Vorlagen bei Kontext-losen API-Abrufen lesbar bleiben.
     *
     * @return array<string, string>
     */
    public function buildPlaceholderMap(?Ticket $ticket = null, ?User $agent = null, bool $escapeHtml = false): array
    {
        $rawMap = [
            'date.today' => LocaleFormatter::formatDate($this->clock->now()),
        ];

        $resolvedAgent = $agent;
        if (
            $resolvedAgent === null
            && $ticket !== null
            && $ticket->assignedAgentId !== null
            && $ticket->assignedAgentId > 0
            && $this->userRepository !== null
        ) {
            try {
                $resolvedAgent = $this->userRepository->findById($ticket->assignedAgentId);
            } catch (Throwable) {
                $resolvedAgent = null;
            }
        }

        if ($ticket !== null) {
            $requesterName       = trim($ticket->requesterName);
            $requesterEmail      = trim((string) ($ticket->requesterEmail ?? ''));
            $requesterDepartment = trim((string) ($ticket->requesterDepartment ?? ''));
            $requesterFirstName  = '';

            if (
                $ticket->requesterId > 0
                && $this->userRepository !== null
                && ($requesterName === '' || $requesterEmail === '' || $requesterDepartment === '')
            ) {
                try {
                    $requesterUser = $this->userRepository->findById($ticket->requesterId);
                    if ($requesterUser !== null) {
                        if ($requesterName === '') {
                            $full = trim($requesterUser->fullName());
                            $requesterName = $full !== '' ? $full : trim($requesterUser->username);
                        }
                        if ($requesterFirstName === '' && trim($requesterUser->firstName) !== '') {
                            $requesterFirstName = trim($requesterUser->firstName);
                        }
                        if ($requesterEmail === '') {
                            $requesterEmail = trim($requesterUser->email);
                        }
                        if ($requesterDepartment === '' && $requesterUser->department !== null) {
                            $requesterDepartment = trim($requesterUser->department);
                        }
                    }
                } catch (Throwable) {
                    // Fallback auf vorhandene Ticket-Daten
                }
            }

            if ($requesterName === '') {
                $requesterName = Translator::trans('admin_templates.canned_responses.fallbacks.requester');
            }
            if ($requesterFirstName === '') {
                $requesterParts     = preg_split('/\s+/', $requesterName) ?: [];
                $requesterFirstName = $requesterParts[0] ?? $requesterName;
            }

            $serviceCenterName = trim((string) ($ticket->serviceCenterName ?? ''));
            if ($serviceCenterName === '' && $ticket->serviceCenterId > 0 && $this->serviceCenterRepository !== null) {
                try {
                    $sc = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
                    if ($sc !== null) {
                        $serviceCenterName = trim($sc->name);
                    }
                } catch (Throwable) {
                    // Fallback unten
                }
            }
            if ($serviceCenterName === '') {
                $serviceCenterName = 'Service Desk';
            }

            $rawMap['requester.name']        = $requesterName;
            $rawMap['requester.first_name']  = $requesterFirstName;
            $rawMap['requester.email']       = $requesterEmail;
            $rawMap['requester.department']  = $requesterDepartment;
            $rawMap['ticket.number']         = $ticket->ticketNumber;
            $rawMap['ticket.id']             = (string) $ticket->id;
            $rawMap['ticket.title']          = $ticket->title;
            $rawMap['ticket.status']         = $ticket->status->label();
            $rawMap['ticket.priority']       = $ticket->priority->label();
            $rawMap['ticket.category']       = $ticket->category;
            $rawMap['ticket.service_center'] = $serviceCenterName;
        }

        if ($resolvedAgent !== null || $ticket !== null) {
            $agentName = '';
            if ($resolvedAgent !== null) {
                $agentName = trim($resolvedAgent->fullName());
                if ($agentName === '') {
                    $agentName = trim($resolvedAgent->username);
                }
            }
            if ($agentName === '' && $ticket !== null) {
                $agentName = trim((string) ($ticket->assignedAgentName ?? ''));
            }
            if ($agentName === '') {
                $agentName = 'Service Desk';
            }

            $agentFirstName = ($resolvedAgent !== null && trim($resolvedAgent->firstName) !== '')
                ? trim($resolvedAgent->firstName)
                : ((preg_split('/\s+/', $agentName) ?: [])[0] ?? $agentName);

            $rawMap['agent.name']       = $agentName;
            $rawMap['agent.first_name'] = $agentFirstName;
            $rawMap['agent.email']      = trim((string) ($resolvedAgent?->email ?? ''));
        }

        $sanitized = [];
        foreach ($rawMap as $key => $val) {
            $sanitized[$key] = $this->sanitizePlaceholderValue($val, $escapeHtml);
        }

        return $sanitized;
    }

    /**
     * Löst alle bekannten {{placeholder}}-Variablen (inkl. abwärtskompatibler Aliase)
     * in einem Vorlagentext in einem einzigen Durchgang auf
     * (verhindert rekursive Placeholder-Injection und neutralisiert HTML-Injections).
     */
    public function interpolate(
        string $template,
        ?Ticket $ticket = null,
        ?User $agent = null,
        bool $escapeHtml = false,
    ): string {
        if ($template === '' || !str_contains($template, '{{')) {
            return $template;
        }

        $map = $this->buildPlaceholderMap($ticket, $agent, $escapeHtml);

        $result = preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/',
            static function (array $matches) use ($map): string {
                $rawKey = strtolower(trim($matches[1]));
                $key    = self::PLACEHOLDER_ALIASES[$rawKey] ?? $rawKey;
                if (array_key_exists($key, $map)) {
                    return $map[$key];
                }
                return $matches[0];
            },
            $template
        );

        return is_string($result) ? $result : $template;
    }

    // =========================================================================
    // 4. INTERNE HILFSMETHODEN & BERECHTIGUNGSPRÜFUNG
    // =========================================================================

    private function sanitizePlaceholderValue(string $value, bool $escapeHtml): string
    {
        // Entferne eingebettete <script>/<style>-Blöcke samt Inhalt sowie jegliche HTML-Tags
        $cleaned = (string) preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $value);
        $cleaned = strip_tags($cleaned);
        // Entferne spitze Klammern, falls unvollständige HTML-Fragmente enthalten waren
        $cleaned = str_replace(['<', '>'], '', $cleaned);

        if ($escapeHtml) {
            return htmlspecialchars($cleaned, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return trim($cleaned);
    }

    private function normalizeAndValidateShortcut(?string $shortcut, ?int $excludeId): ?string
    {
        if ($shortcut === null || trim($shortcut) === '') {
            return null;
        }

        $clean = strtolower(trim($shortcut));
        if (!str_starts_with($clean, '/')) {
            $clean = '/' . $clean;
        }

        if (!preg_match('/^\/[a-z0-9_-]{2,31}$/', $clean)) {
            throw new ValidationException(
                'Der Schnellbefehl (Shortcut) muss mit "/" beginnen und aus 2 bis 31 Zeichen (Buchstaben, Zahlen, Bindestrich, Unterstrich) bestehen, z. B. "/pwdreset".',
                ['shortcut' => 'Ungültiges Shortcut-Format']
            );
        }

        $existing = $this->cannedResponseRepository->findByShortcut($clean, $excludeId);
        if ($existing !== null) {
            throw new ValidationException(
                "Der Schnellbefehl '{$clean}' ist bereits an den Textbaustein '{$existing->title}' vergeben.",
                ['shortcut' => 'Shortcut bereits vergeben']
            );
        }

        return $clean;
    }

    private function assertCanManageScope(int $actorUserId, UserRole $actorRole, ?int $serviceCenterId): void
    {
        if ($actorRole->isReadOnly()) {
            throw new AuthorizationException('Schreibschutz aktiv: Prüfer dürfen keine Textbausteine verwalten.');
        }

        $actorUser     = ($this->userRepository !== null && $actorUserId > 0) ? $this->userRepository->findById($actorUserId) : null;
        $isSystemAdmin = $actorUser !== null
            ? $actorUser->isSystemAdmin()
            : ($this->userRepository === null && $actorRole === UserRole::ADMIN);
        if ($actorUser !== null && $actorUser->role->isReadOnly()) {
            throw new AuthorizationException('Schreibschutz aktiv: Prüfer dürfen keine Textbausteine verwalten.');
        }

        if ($isSystemAdmin) {
            if ($serviceCenterId !== null && $this->serviceCenterRepository !== null) {
                $sc = $this->serviceCenterRepository->findById($serviceCenterId);
                if ($sc === null) {
                    throw new ValidationException('Das ausgewählte Service-Center existiert nicht.');
                }
            }
            return;
        }

        // F-095: Nicht-Admin benötigt RBAC-Berechtigung (bzw. Teamlead-Rolle in isolierten Tests) UND SC-Lead-Mandat
        $hasPermission = $actorRole === UserRole::TEAMLEAD;
        if ($actorUser !== null) {
            $perms = $this->userRepository->findPermissionSlugsByRoleId($actorUser->roleId);
            if ($perms !== []) {
                $hasPermission = in_array('canned_response.manage', $perms, true);
            }
        }
        if (!$hasPermission) {
            throw new AuthorizationException('Du besitzt keine Berechtigung zum Verwalten von Textbausteinen.');
        }

        if ($serviceCenterId === null) {
            throw new AuthorizationException(
                'Teamleads dürfen Textbausteine nur für Service-Center mit Teamleitungs-Mandat verwalten (globale Vorlagen sind Administratoren vorbehalten).'
            );
        }

        if ($this->serviceCenterRepository !== null) {
            $sc = $this->serviceCenterRepository->findById($serviceCenterId);
            if ($sc === null) {
                throw new ValidationException('Das ausgewählte Service-Center existiert nicht.');
            }
            $isLead = $this->scopeService !== null
                ? $this->scopeService->canLeadCenter($actorUserId, $actorUser?->roleSlug ?? $actorRole->value, $serviceCenterId)
                : $this->serviceCenterRepository->isUserLeadOfCenter($serviceCenterId, $actorUserId);
            if (!$isLead) {
                throw new AuthorizationException('Du kannst Textbausteine nur für Service-Center verwalten, in denen du als Teamleitung eingetragen bist.');
            }
        }
    }

    public function assertUserCanAccessServiceCenterScope(
        int $userId,
        UserRole $role,
        ?int $serviceCenterId,
        ?int $ticketRequesterId = null,
    ): void {
        if ($serviceCenterId === null || $serviceCenterId <= 0 || $this->serviceCenterRepository === null) {
            return;
        }
        if ($ticketRequesterId !== null && $ticketRequesterId === $userId) {
            return;
        }

        $center = $this->serviceCenterRepository->findById($serviceCenterId);
        if ($center === null || !$center->isConfidential) {
            return;
        }

        if ($this->userRepository !== null && $userId > 0) {
            $user = $this->userRepository->findById($userId);
            if ($user !== null && $user->isActive) {
                if ($user->isSystemAdmin() || $user->role === UserRole::REVISOR) {
                    return;
                }
                $perms = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
                if (in_array('service_center.view_all', $perms, true)) {
                    return;
                }
            }
        } elseif ($role === UserRole::ADMIN || $role === UserRole::REVISOR) {
            return;
        }

        if ($userId <= 0 || !$this->serviceCenterRepository->isUserAssignedToCenter($serviceCenterId, $userId)) {
            throw new AuthorizationException('Du besitzt keine Berechtigung für dieses vertrauliche Service-Center.');
        }
    }
}
