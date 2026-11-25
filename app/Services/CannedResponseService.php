<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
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
     * @return list<CannedResponse>
     */
    public function listActiveForServiceCenter(?int $serviceCenterId = null, ?string $searchQuery = null): array
    {
        if (!$this->isModuleEnabled()) {
            return [];
        }

        return $this->cannedResponseRepository->findActiveForServiceCenter($serviceCenterId, $searchQuery);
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
     * Liefert die Übersicht aller unterstützten dynamischen Platzhalter für das UI.
     *
     * @return array<string, string>
     */
    public function getSupportedPlaceholders(): array
    {
        return [
            '{{requester.name}}'       => 'Vollständiger Name des Melders (z. B. Max Mustermann)',
            '{{requester.first_name}}' => 'Vorname des Melders (z. B. Max)',
            '{{requester.email}}'      => 'E-Mail-Adresse des Melders',
            '{{requester.department}}' => 'Abteilung des Melders',
            '{{ticket.number}}'        => 'Ticket-Nummer (z. B. INC#2026-10-31-0001)',
            '{{ticket.id}}'            => 'Interne Ticket-ID',
            '{{ticket.title}}'         => 'Betreff / Titel des Tickets',
            '{{ticket.status}}'        => 'Aktueller Ticket-Status (Label)',
            '{{ticket.priority}}'      => 'Priorität des Tickets (z. B. P2 – Hoch)',
            '{{ticket.category}}'      => 'Kategorie des Tickets',
            '{{ticket.service_center}}'=> 'Zuständiges Service-Center',
            '{{agent.name}}'           => 'Vollständiger Name des Bearbeiters',
            '{{agent.first_name}}'     => 'Vorname des Bearbeiters',
            '{{agent.email}}'          => 'E-Mail-Adresse des Bearbeiters',
            '{{date.today}}'           => 'Aktuelles Datum (TT.MM.JJJJ)',
        ];
    }

    /**
     * Erzeugt die aufgelöste Schlüssel-Wert-Map für einen konkreten Ticket- und Bearbeiter-Kontext.
     * Alle Werte werden gegen HTML-/Script-Injektionen bereinigt.
     *
     * @return array<string, string>
     */
    public function buildPlaceholderMap(?Ticket $ticket = null, ?User $agent = null, bool $escapeHtml = false): array
    {
        $requesterName = $ticket?->requesterName ?? 'Kunde';
        $requesterParts = preg_split('/\s+/', trim($requesterName)) ?: [];
        $requesterFirstName = $requesterParts[0] ?? $requesterName;

        $agentName = $agent !== null ? $agent->fullName() : ($ticket?->assignedAgentName ?? 'Service Desk');
        $agentFirstName = $agent !== null ? $agent->firstName : ((preg_split('/\s+/', trim($agentName)) ?: [])[0] ?? $agentName);

        $rawMap = [
            'requester.name'        => $requesterName,
            'requester.first_name'  => $requesterFirstName,
            'requester.email'       => (string) ($ticket?->requesterEmail ?? ''),
            'requester.department'  => (string) ($ticket?->requesterDepartment ?? ''),
            'ticket.number'         => (string) ($ticket?->ticketNumber ?? ''),
            'ticket.id'             => $ticket !== null ? (string) $ticket->id : '',
            'ticket.title'          => (string) ($ticket?->title ?? ''),
            'ticket.status'         => $ticket !== null ? $ticket->status->label() : '',
            'ticket.priority'       => $ticket !== null ? $ticket->priority->label() : '',
            'ticket.category'       => (string) ($ticket?->category ?? ''),
            'ticket.service_center' => (string) ($ticket?->serviceCenterName ?? 'Service Desk'),
            'agent.name'            => $agentName,
            'agent.first_name'      => $agentFirstName,
            'agent.email'           => (string) ($agent?->email ?? ''),
            'date.today'            => $this->clock->now()->format('d.m.Y'),
        ];

        $sanitized = [];
        foreach ($rawMap as $key => $val) {
            $sanitized[$key] = $this->sanitizePlaceholderValue($val, $escapeHtml);
        }

        return $sanitized;
    }

    /**
     * Löst alle bekannten {{placeholder}}-Variablen in einem Vorlagentext in einem einzigen Durchgang auf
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
                $key = strtolower(trim($matches[1]));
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
        if ($actorRole === UserRole::ADMIN) {
            if ($serviceCenterId !== null && $this->serviceCenterRepository !== null) {
                $sc = $this->serviceCenterRepository->findById($serviceCenterId);
                if ($sc === null) {
                    throw new ValidationException('Das ausgewählte Service-Center existiert nicht.');
                }
            }
            return;
        }

        if ($actorRole === UserRole::TEAMLEAD) {
            if ($serviceCenterId === null) {
                throw new AuthorizationException(
                    'Teamleads dürfen Textbausteine nur für ihre zugewiesenen Service-Center verwalten (globale Vorlagen sind Administratoren vorbehalten).'
                );
            }
            if ($this->serviceCenterRepository !== null) {
                $sc = $this->serviceCenterRepository->findById($serviceCenterId);
                if ($sc === null) {
                    throw new ValidationException('Das ausgewählte Service-Center existiert nicht.');
                }
                if (!$this->serviceCenterRepository->isUserAssignedToCenter($serviceCenterId, $actorUserId)) {
                    throw new AuthorizationException('Du kannst nur Textbausteine für dein eigenes Service-Center verwalten.');
                }
            }
            return;
        }

        throw new AuthorizationException('Du besitzt keine Berechtigung zum Verwalten von Textbausteinen.');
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

        if ($role === UserRole::ADMIN || $role === UserRole::REVISOR) {
            return;
        }

        if ($this->userRepository !== null && $userId > 0) {
            $user = $this->userRepository->findById($userId);
            if ($user !== null && $user->isActive) {
                $perms = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
                if (in_array('service_center.view_all', $perms, true)) {
                    return;
                }
            }
        }

        if ($userId <= 0 || !$this->serviceCenterRepository->isUserAssignedToCenter($serviceCenterId, $userId)) {
            throw new AuthorizationException('Du besitzt keine Berechtigung für dieses vertrauliche Service-Center.');
        }
    }
}
