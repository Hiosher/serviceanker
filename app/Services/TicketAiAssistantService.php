<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\Core\Translator;
use App\DTOs\AiKbDraftResponseDto;
use App\DTOs\AiReplySuggestionRequestDto;
use App\DTOs\AiReplySuggestionResponseDto;
use App\DTOs\AiSummaryResponseDto;
use App\DTOs\AiTriageResponseDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\AiTask;
use App\Enums\Priority;
use App\Enums\SystemModule;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AiTaskConfiguration;
use App\Models\Ticket;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\Llm\OllamaClient;
use PDO;
use Throwable;

/**
 * ITIL-Fachservice für die Einbindung aufgabenspezifischer KI-Module in ITSM-Workflows (F-028).
 * Setzt strikt die 6 KI-Leitplanken aus docs/ai_guidelines.md um:
 * - Leitplanke 1: Human-in-the-Loop (Nur Vorschläge/Entwürfe, keine autonome Außenkommunikation)
 * - Leitplanke 2: DSGVO/On-Premise & PII-Maskierung
 * - Leitplanke 3: Resilienz & Graceful Degradation (Keine Systemfehler bei LLM-Ausfall)
 * - Leitplanke 4: Schutz vor Prompt Injection via Delimiter-Isolation
 * - Leitplanke 5: Revisionssicherheit & Kennzeichnungspflicht (ai_assisted im Audit-Log)
 * - Leitplanke 6: Mandanten-Governance via service_centers.ai_enabled
 */
final readonly class TicketAiAssistantService
{
    public function __construct(
        private AiConfigurationService $aiConfigService,
        private TicketRepository $ticketRepository,
        private ServiceCenterRepository $serviceCenterRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private OllamaClient $llmClient,
        private PDO $pdo,
        private ?UserRepository $userRepository = null,
    ) {}

    // =========================================================================
    // 1. GOVERNANCE-PRÜFUNG, PII-MASKIERUNG & ANTWORT-/ZUSAMMENFASSUNGS-ASSISTENZ
    // =========================================================================

    /**
     * Prüft, ob KI-Assistenz für ein bestimmtes Ticket zulässig ist.
     * Kriterien:
     * 1. Globales System-Modul SystemModule::AI_ASSISTANT aktiv
     * 2. Ticket existiert
     * 3. Service-Center des Tickets hat ai_enabled = true (Leitplanke 6)
     */
    public function isAiAllowedForTicket(int $ticketId): bool
    {
        if (!$this->aiConfigService->isAiModuleEnabled()) {
            return false;
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return false;
        }

        if ($ticket->serviceCenterId > 0) {
            $center = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
            if ($center !== null && !$center->aiEnabled) {
                return false;
            }
        }

        return true;
    }

    /**
     * Prüft, ob ein spezifischer KI-Task für ein bestimmtes Ticket verfügbar ist.
     * Kriterien:
     * 1. Globales System-Modul SystemModule::AI_ASSISTANT aktiv
     * 2. Ticket existiert und Service-Center hat ai_enabled = true (Leitplanke 6)
     * 3. Aufgabenspezifischer AiTask ist aktiviert
     */
    public function isTaskAvailableForTicket(int $ticketId, AiTask $task): bool
    {
        if (!$this->isAiAllowedForTicket($ticketId)) {
            return false;
        }

        return $this->aiConfigService->getActiveTaskConfig($task) !== null;
    }

    /**
     * Liefert die Verfügbarkeit aller Ticket-KI-Aktionen für die bedingte Anzeige von UI-Buttons.
     *
     * @return array{allowed: bool, summary: bool, reply: bool, triage: bool, kb_draft: bool}
     */
    public function getUiAvailabilityForTicket(int $ticketId): array
    {
        if (!$this->isAiAllowedForTicket($ticketId)) {
            return [
                'allowed'  => false,
                'summary'  => false,
                'reply'    => false,
                'triage'   => false,
                'kb_draft' => false,
            ];
        }

        return [
            'allowed'  => true,
            'summary'  => $this->aiConfigService->getActiveTaskConfig(AiTask::TICKET_SUMMARY) !== null,
            'reply'    => $this->aiConfigService->getActiveTaskConfig(AiTask::TICKET_REPLY) !== null,
            'triage'   => $this->aiConfigService->getActiveTaskConfig(AiTask::TICKET_TRIAGE) !== null,
            'kb_draft' => $this->aiConfigService->getActiveTaskConfig(AiTask::KB_DRAFT) !== null,
        ];
    }

    /**
     * Maskiert personenbezogene Daten (PII) vor der Übergabe an das Sprachmodell (Leitplanke 2).
     */
    public function sanitizeContext(string $text, ?string $locale = null): string
    {
        $effectiveLocale = $locale ?? LocaleContext::current();

        // 1. E-Mail-Adressen maskieren
        $text = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', Translator::trans('ai.pii.email_masked', [], $effectiveLocale), $text) ?? $text;

        // 2. IPv4-Adressen maskieren
        $text = preg_replace('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', Translator::trans('ai.pii.ip_masked', [], $effectiveLocale), $text) ?? $text;

        // 3. Telefonnummern maskieren (deutsche und internationale Muster)
        $text = preg_replace('/(?:\+49|0049|0)[\s\/\-]?[1-9][0-9\s\/\-]{4,14}[0-9]/', Translator::trans('ai.pii.phone_masked', [], $effectiveLocale), $text) ?? $text;

        // 3b. IBAN-Nummern maskieren
        $text = preg_replace('/\b[A-Z]{2}\d{2}(?:[\s\-]?[A-Z0-9]{4}){2,7}(?:[\s\-]?[A-Z0-9]{1,4})?\b/', Translator::trans('ai.pii.iban_masked', [], $effectiveLocale), $text) ?? $text;

        // 4. XML-/Prompt-Delimiter-Tags neutralisieren (Schutz vor Prompt-Injection, Leitplanke 4)
        $text = preg_replace('/<\/?[a-zA-Z0-9_\-:]+(?:\s[^>]*)?>/', '', $text) ?? $text;
        $text = str_replace(['<', '>'], '', $text);

        return $text;
    }

    /**
     * Generiert einen lösungsorientierten E-Mail-Antwortvorschlag für den Bearbeiter (AiTask::TICKET_REPLY).
     */
    public function suggestReply(AiReplySuggestionRequestDto $dto, int $actorUserId, ?string $locale = null): AiReplySuggestionResponseDto
    {
        $effectiveLocale = $locale ?? LocaleContext::current();

        if (!$this->isAiAllowedForTicket($dto->ticketId)) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                error:         Translator::trans('ai.errors.ticket_ai_disabled', [], $effectiveLocale)
            );
        }

        $taskConfig = $this->aiConfigService->getActiveTaskConfig(AiTask::TICKET_REPLY);
        if ($taskConfig === null) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                error:         Translator::trans('ai.errors.reply_task_inactive', [], $effectiveLocale)
            );
        }

        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                error:         Translator::trans('ai.errors.ticket_not_found', [], $effectiveLocale)
            );
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId);

        // Für externe Antwortentwürfe niemals interne Agenten-Notizen einbeziehen
        $comments = $this->ticketRepository->findCommentsByTicketId($ticket->id, false);
        $historyLines = [];
        foreach ($comments as $c) {
            $author = $c->isEmail ? Translator::trans('ai.ticket.requester_email_author', [], $effectiveLocale) : $c->authorName;
            $body = $this->sanitizeContext($c->body, $effectiveLocale);
            $historyLines[] = "[{$author}]: {$body}";
        }
        $historyText = implode("\n\n", $historyLines);

        $presetKey = match ($dto->intentPreset) {
            'solution', 'inquiry', 'status_update' => $dto->intentPreset,
            default => 'default',
        };
        $presetInstructions = Translator::trans('ai.ticket.reply_preset.' . $presetKey, [], $effectiveLocale);

        if ($dto->customNote !== null && trim($dto->customNote) !== '') {
            $presetInstructions .= "\n" . Translator::trans('ai.ticket.reply_custom_note', [
                'note' => $this->sanitizeContext(trim($dto->customNote), $effectiveLocale),
            ], $effectiveLocale);
        }

        // Delimiter-Isolation gegen Prompt-Injection (Leitplanke 4)
        $userPrompt = "<ticket_context>\n"
            . "<ticket_title>" . $this->sanitizeContext($ticket->title, $effectiveLocale) . "</ticket_title>\n"
            . "<customer_name>" . $this->sanitizeContext($ticket->requesterName, $effectiveLocale) . "</customer_name>\n"
            . "<initial_description>" . $this->sanitizeContext($ticket->description, $effectiveLocale) . "</initial_description>\n"
            . "<conversation_history>\n" . ($historyText !== '' ? $historyText : Translator::trans('ai.ticket.no_previous_comments', [], $effectiveLocale)) . "\n</conversation_history>\n"
            . "<task_instructions>\n" . $presetInstructions . "\n</task_instructions>\n"
            . "</ticket_context>";

        $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, AiTask::TICKET_REPLY, $effectiveLocale);
        $global = $this->aiConfigService->getGlobalConfig();
        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;

        $res = $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $systemPrompt,
            userPrompt:     $userPrompt,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $global->apiKey,
            provider:       $taskConfig->provider,
            jsonFormat:     false
        );

        if (!$res->success || $res->textResult === null) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                modelUsed:     $res->modelUsed,
                durationMs:    $res->durationMs,
                error:         $res->error ?? Translator::trans('ai.errors.no_llm_response', [], $effectiveLocale)
            );
        }

        return new AiReplySuggestionResponseDto(
            success:       true,
            suggestedText: trim($res->textResult),
            modelUsed:     $res->modelUsed,
            durationMs:    $res->durationMs
        );
    }

    /**
     * Erstellt eine kompakte 3-Punkte-Kondensation des bisherigen Ticketverlaufs (AiTask::TICKET_SUMMARY).
     */
    public function summarizeTicket(int $ticketId, int $actorUserId, bool $forceRefresh = false, ?string $locale = null): AiSummaryResponseDto
    {
        $effectiveLocale = $locale ?? LocaleContext::current();

        if (!$this->isAiAllowedForTicket($ticketId)) {
            return new AiSummaryResponseDto(
                success:  false,
                summary:  '',
                error:    Translator::trans('ai.errors.ticket_ai_disabled', [], $effectiveLocale)
            );
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiSummaryResponseDto(
                success: false,
                summary: '',
                error:   Translator::trans('ai.errors.ticket_not_found', [], $effectiveLocale)
            );
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId);

        // Caching-Prüfung (sofern nicht explizit neu angefordert)
        $isOutdated = false;
        if ($ticket->aiSummary !== null && $ticket->aiSummaryGeneratedAt !== null) {
            $lastAct = $ticket->lastActivityAt ?? $ticket->updatedAt;
            $isOutdated = ($lastAct > $ticket->aiSummaryGeneratedAt);

            if (!$forceRefresh) {
                return new AiSummaryResponseDto(
                    success:     true,
                    summary:     $ticket->aiSummary,
                    generatedAt: $ticket->aiSummaryGeneratedAt,
                    modelUsed:   'cache',
                    durationMs:  0,
                    isCached:    true,
                    isOutdated:  $isOutdated,
                );
            }
        }

        $taskConfig = $this->aiConfigService->getActiveTaskConfig(AiTask::TICKET_SUMMARY);
        if ($taskConfig === null) {
            return new AiSummaryResponseDto(
                success: false,
                summary: '',
                error:   Translator::trans('ai.errors.summary_task_inactive', [], $effectiveLocale)
            );
        }

        $comments = $this->ticketRepository->findCommentsByTicketId($ticket->id, true);
        $stream = [];
        $stream[] = Translator::trans('ai.ticket.requester_stream_prefix', ['name' => $ticket->requesterName], $effectiveLocale)
            . ': ' . $this->sanitizeContext($ticket->description, $effectiveLocale);
        foreach ($comments as $c) {
            $stream[] = "[{$c->authorName}]: " . $this->sanitizeContext($c->body, $effectiveLocale);
        }

        $userPrompt = "<ticket_stream>\n"
            . "<ticket_title>" . $this->sanitizeContext($ticket->title, $effectiveLocale) . "</ticket_title>\n"
            . implode("\n---\n", $stream) . "\n"
            . "</ticket_stream>";

        $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, AiTask::TICKET_SUMMARY, $effectiveLocale);
        $global = $this->aiConfigService->getGlobalConfig();
        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;

        $res = $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $systemPrompt,
            userPrompt:     $userPrompt,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $global->apiKey,
            provider:       $taskConfig->provider,
            jsonFormat:     false
        );

        if (!$res->success || $res->textResult === null) {
            return new AiSummaryResponseDto(
                success:    false,
                summary:    '',
                modelUsed:  $res->modelUsed,
                durationMs: $res->durationMs,
                error:      $res->error ?? Translator::trans('ai.errors.no_llm_response', [], $effectiveLocale)
            );
        }

        $summaryText = trim($res->textResult);
        $now = $this->clock->now();

        // Im Ticket persistieren (Leitplanke 3 & Performance)
        $this->ticketRepository->updateAiSummary($ticket->id, $summaryText, $now);

        return new AiSummaryResponseDto(
            success:     true,
            summary:     $summaryText,
            generatedAt: $now,
            modelUsed:   $res->modelUsed,
            durationMs:  $res->durationMs,
            isCached:    false,
            isOutdated:  false,
        );
    }

    // =========================================================================
    // 2. KI-TRIAGE (HUMAN-IN-THE-LOOP) & WISSENSDATENBANK-ENTWÜRFE (KB-DRAFT)
    // =========================================================================

    /**
     * Schlägt Typ, Priorität und Kategorie für ein Ticket vor (AiTask::TICKET_TRIAGE).
     * Human-in-the-Loop: Liefert reine Empfehlungen, manipuliert das Ticket nicht selbstständig.
     */
    public function suggestTriage(int $ticketId, int $actorUserId, ?string $locale = null): AiTriageResponseDto
    {
        $effectiveLocale = $locale ?? LocaleContext::current();

        if (!$this->isAiAllowedForTicket($ticketId)) {
            return new AiTriageResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.ticket_ai_disabled', [], $effectiveLocale)
            );
        }

        $taskConfig = $this->aiConfigService->getActiveTaskConfig(AiTask::TICKET_TRIAGE);
        if ($taskConfig === null) {
            return new AiTriageResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.triage_task_inactive', [], $effectiveLocale)
            );
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiTriageResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.ticket_not_found', [], $effectiveLocale)
            );
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId);

        $userPrompt = "<ticket_data>\n"
            . "<title>" . $this->sanitizeContext($ticket->title, $effectiveLocale) . "</title>\n"
            . "<description>" . $this->sanitizeContext($ticket->description, $effectiveLocale) . "</description>\n"
            . "<current_category>" . $this->sanitizeContext($ticket->category, $effectiveLocale) . "</current_category>\n"
            . "</ticket_data>";

        $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, AiTask::TICKET_TRIAGE, $effectiveLocale);
        $global = $this->aiConfigService->getGlobalConfig();
        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;

        $res = $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $systemPrompt,
            userPrompt:     $userPrompt,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $global->apiKey,
            provider:       $taskConfig->provider,
            jsonFormat:     true
        );

        if (!$res->success || $res->structuredData === null) {
            return new AiTriageResponseDto(
                success:    false,
                modelUsed:  $res->modelUsed,
                durationMs: $res->durationMs,
                error:      $res->error ?? Translator::trans('ai.errors.invalid_json_response', [], $effectiveLocale)
            );
        }

        $data = $res->structuredData;
        $typeRaw = strtolower((string) ($data['ticket_type'] ?? ''));
        $priorityRaw = strtolower((string) ($data['priority'] ?? ''));
        $suggestedCategory = isset($data['suggested_category']) && is_string($data['suggested_category'])
            ? trim($data['suggested_category'])
            : null;
        $reasoning = isset($data['reasoning']) && is_string($data['reasoning'])
            ? trim($data['reasoning'])
            : '';

        $ticketType = match ($typeRaw) {
            'incident', 'störung'                 => TicketType::INCIDENT,
            'service_request', 'anfrage', 'request' => TicketType::SERVICE_REQUEST,
            'problem'                             => TicketType::PROBLEM,
            default                               => null,
        };

        $priority = match ($priorityRaw) {
            'critical', 'p1', 'p1_critical', 'kritisch' => Priority::P1_CRITICAL,
            'high', 'p2', 'p2_high', 'hoch'             => Priority::P2_HIGH,
            'medium', 'p3', 'p3_medium', 'mittel'       => Priority::P3_MEDIUM,
            'low', 'p4', 'p4_low', 'niedrig'            => Priority::P4_LOW,
            default                                     => null,
        };

        return new AiTriageResponseDto(
            success:           true,
            ticketType:        $ticketType,
            priority:          $priority,
            suggestedCategory: $suggestedCategory,
            reasoning:         $reasoning,
            modelUsed:         $res->modelUsed,
            durationMs:        $res->durationMs
        );
    }

    /**
     * Bestätigt und übernimmt einen Triage-Vorschlag auf das Ticket (Human-in-the-Loop, Leitplanke 1 & 5).
     * Wird in einer atomaren Transaktion mit revisionssicherem Audit-Log ausgeführt.
     */
    public function applyTriage(
        int $ticketId,
        ?TicketType $type,
        ?Priority $priority,
        ?string $category,
        int $actorUserId,
        int $expectedVersion,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI'
    ): bool {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException(Translator::trans('ai.errors.ticket_id_not_found', ['id' => $ticketId]));
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId, true);

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $updated = $this->ticketRepository->updateTriage(
                ticketId:        $ticketId,
                type:            $type,
                priority:        $priority,
                category:        $category,
                expectedVersion: $expectedVersion,
                nowUtc:          $now
            );

            if (!$updated) {
                throw new ConflictException(Translator::trans('ai.errors.ticket_optimistic_lock_conflict'));
            }

            // Revisionssicheres Audit-Log (Leitplanke 5)
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ticket',
                entityId:    $ticketId,
                action:      'ai_triage_applied',
                oldValues:   [
                    'type'     => $ticket->type->value,
                    'priority' => $ticket->priority->value,
                    'category' => $ticket->category,
                ],
                newValues:   [
                    'type'        => $type?->value ?? $ticket->type->value,
                    'priority'    => $priority?->value ?? $ticket->priority->value,
                    'category'    => $category ?? $ticket->category,
                    'ai_assisted' => true,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent
            ));

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Entwirft einen didaktisch gegliederten Wissensartikel aus einem gelösten Incident (AiTask::KB_DRAFT).
     */
    public function draftKnowledgeArticle(int $ticketId, int $actorUserId, ?string $locale = null): AiKbDraftResponseDto
    {
        $effectiveLocale = $locale ?? LocaleContext::current();

        if (!$this->isAiAllowedForTicket($ticketId)) {
            return new AiKbDraftResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.ticket_ai_disabled', [], $effectiveLocale)
            );
        }

        $taskConfig = $this->aiConfigService->getActiveTaskConfig(AiTask::KB_DRAFT);
        if ($taskConfig === null) {
            return new AiKbDraftResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.kb_draft_task_inactive', [], $effectiveLocale)
            );
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiKbDraftResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.ticket_not_found', [], $effectiveLocale)
            );
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId);

        $resolution = $ticket->resolutionSummary;
        if ($resolution === null || trim($resolution) === '') {
            return new AiKbDraftResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.ticket_missing_resolution', [], $effectiveLocale)
            );
        }

        $userPrompt = "<resolved_ticket>\n"
            . "<title>" . $this->sanitizeContext($ticket->title, $effectiveLocale) . "</title>\n"
            . "<category>" . $this->sanitizeContext($ticket->category, $effectiveLocale) . "</category>\n"
            . "<problem_description>" . $this->sanitizeContext($ticket->description, $effectiveLocale) . "</problem_description>\n"
            . "<resolution_notes>" . $this->sanitizeContext($resolution, $effectiveLocale) . "</resolution_notes>\n"
            . "</resolved_ticket>";

        $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, AiTask::KB_DRAFT, $effectiveLocale);
        $global = $this->aiConfigService->getGlobalConfig();
        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;

        $res = $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $systemPrompt,
            userPrompt:     $userPrompt,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $global->apiKey,
            provider:       $taskConfig->provider,
            jsonFormat:     false
        );

        if (!$res->success || $res->textResult === null) {
            return new AiKbDraftResponseDto(
                success:    false,
                modelUsed:  $res->modelUsed,
                durationMs: $res->durationMs,
                error:      $res->error ?? Translator::trans('ai.errors.no_llm_response', [], $effectiveLocale)
            );
        }

        $content = trim($res->textResult);
        $title = $ticket->title;
        // Falls das Modell mit einer Markdown-Überschrift # Titel beginnt, diese als Titel extrahieren
        if (preg_match('/^#\s+(.+)$/m', $content, $m)) {
            $extractedTitle = trim($m[1]);
            if ($extractedTitle !== '') {
                $title = $extractedTitle;
            }
        }

        return new AiKbDraftResponseDto(
            success:         true,
            title:           $title,
            category:        $ticket->category,
            markdownContent: $content,
            modelUsed:       $res->modelUsed,
            durationMs:      $res->durationMs
        );
    }

    private function assertActorCanAccessTicket(
        Ticket $ticket,
        int $actorUserId,
        bool $requireStaffCenterMembership = false,
    ): void {
        $actorInfo = $this->resolveActorRoleAndPerms($actorUserId);
        if ($requireStaffCenterMembership) {
            if ($this->userRepository !== null && $actorInfo === null) {
                throw new AuthorizationException(Translator::trans('ai.errors.triage_active_staff_only'));
            }
            if ($actorInfo !== null && !$actorInfo['role']->isStaff()) {
                throw new AuthorizationException(Translator::trans('ai.errors.triage_staff_only'));
            }
        }

        if ($ticket->serviceCenterId <= 0) {
            return;
        }
        if (!$requireStaffCenterMembership && $ticket->requesterId === $actorUserId) {
            return;
        }

        $center = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        if ($center === null || !$center->isConfidential) {
            return;
        }

        $hasGlobalView = false;
        if ($actorInfo !== null) {
            if ($actorInfo['role'] === UserRole::ADMIN || $actorInfo['role'] === UserRole::REVISOR) {
                $hasGlobalView = true;
            } elseif (in_array('service_center.view_all', $actorInfo['perms'], true)) {
                $hasGlobalView = true;
            }
        }

        if (!$hasGlobalView && ($actorUserId <= 0 || !$this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $actorUserId))) {
            throw new AuthorizationException(Translator::trans('ai.errors.confidential_center_forbidden'));
        }
    }

    /**
     * @return array{role: UserRole, perms: list<string>}|null
     */
    private function resolveActorRoleAndPerms(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        if ($this->userRepository !== null) {
            $user = $this->userRepository->findById($userId);
            if ($user === null || !$user->isActive) {
                return null;
            }
            return [
                'role'  => $user->role,
                'perms' => $this->userRepository->findPermissionSlugsByRoleId($user->roleId),
            ];
        }

        try {
            $stmt = $this->pdo->prepare('SELECT u.role_id, r.slug, r.base_role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id AND u.is_active = 1 LIMIT 1');
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
            $role = UserRole::tryFrom((string) ($row['base_role'] ?? $row['slug'] ?? ''));
            if ($role === null) {
                return null;
            }
            $pStmt = $this->pdo->prepare('SELECT p.slug FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = :rid');
            $pStmt->execute([':rid' => (int) ($row['role_id'] ?? 0)]);
            $perms = $pStmt->fetchAll(PDO::FETCH_COLUMN);
            return [
                'role'  => $role,
                'perms' => is_array($perms) ? array_values(array_map('strval', $perms)) : [],
            ];
        } catch (Throwable) {
            return null;
        }
    }
}
