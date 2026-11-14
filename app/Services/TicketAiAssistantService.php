<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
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
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AiTaskConfiguration;
use App\Models\Ticket;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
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
     * Maskiert personenbezogene Daten (PII) vor der Übergabe an das Sprachmodell (Leitplanke 2).
     */
    public function sanitizeContext(string $text): string
    {
        // 1. E-Mail-Adressen maskieren
        $text = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '[E-Mail-Adresse maskiert]', $text) ?? $text;

        // 2. IPv4-Adressen maskieren
        $text = preg_replace('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[IP-Adresse maskiert]', $text) ?? $text;

        // 3. Telefonnummern maskieren (deutsche und internationale Muster)
        $text = preg_replace('/(?:\+49|0049|0)[\s\/\-]?[1-9][0-9\s\/\-]{4,14}[0-9]/', '[Telefonnummer maskiert]', $text) ?? $text;

        return $text;
    }

    /**
     * Generiert einen lösungsorientierten E-Mail-Antwortvorschlag für den Bearbeiter (AiTask::TICKET_REPLY).
     */
    public function suggestReply(AiReplySuggestionRequestDto $dto, int $actorUserId): AiReplySuggestionResponseDto
    {
        if (!$this->isAiAllowedForTicket($dto->ticketId)) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                error:         'KI-Assistenz ist für dieses Ticket oder Service-Center deaktiviert.'
            );
        }

        $taskConfig = $this->aiConfigService->getActiveTaskConfig(AiTask::TICKET_REPLY);
        if ($taskConfig === null) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                error:         'Der KI-Task für E-Mail-Antwortvorschläge ist derzeit inaktiv.'
            );
        }

        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                error:         'Ticket nicht gefunden.'
            );
        }

        $comments = $this->ticketRepository->findCommentsByTicketId($ticket->id, true);
        $historyLines = [];
        foreach ($comments as $c) {
            $author = $c->isEmail ? 'Melder (E-Mail)' : $c->authorName;
            $body = $this->sanitizeContext($c->body);
            $historyLines[] = "[{$author}]: {$body}";
        }
        $historyText = implode("\n\n", $historyLines);

        $presetInstructions = match ($dto->intentPreset) {
            'solution'      => 'Fokussiere auf eine freundliche Erklärung der durchgeführten Lösung und bitte um kurze Rückmeldung, ob alles wieder funktioniert.',
            'inquiry'       => 'Formuliere präzise Rückfragen zu fehlenden Details, genauen Fehlermeldungen oder Screenshots, die für die Analyse benötigt werden.',
            'status_update' => 'Informiere den Melder höflich über den aktuellen Zwischenstand und dass das Ticket aktiv in Bearbeitung ist.',
            default         => 'Formuliere eine verständliche, hilfsbereite und lösungsorientierte Antwort auf das Kundenanliegen.',
        };

        if ($dto->customNote !== null && trim($dto->customNote) !== '') {
            $presetInstructions .= "\nZusätzlicher Leitfaden des Bearbeiters: " . $this->sanitizeContext(trim($dto->customNote));
        }

        // Delimiter-Isolation gegen Prompt-Injection (Leitplanke 4)
        $userPrompt = "<ticket_context>\n"
            . "<ticket_title>" . $this->sanitizeContext($ticket->title) . "</ticket_title>\n"
            . "<customer_name>" . $this->sanitizeContext($ticket->requesterName) . "</customer_name>\n"
            . "<initial_description>" . $this->sanitizeContext($ticket->description) . "</initial_description>\n"
            . "<conversation_history>\n" . ($historyText !== '' ? $historyText : 'Keine bisherigen Kommentare.') . "\n</conversation_history>\n"
            . "<task_instructions>\n" . $presetInstructions . "\n</task_instructions>\n"
            . "</ticket_context>";

        $systemPrompt = $taskConfig->systemPrompt;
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
                error:         $res->error ?? 'Keine Antwort vom Sprachmodell erhalten.'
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
    public function summarizeTicket(int $ticketId, int $actorUserId, bool $forceRefresh = false): AiSummaryResponseDto
    {
        if (!$this->isAiAllowedForTicket($ticketId)) {
            return new AiSummaryResponseDto(
                success:  false,
                summary:  '',
                error:    'KI-Assistenz ist für dieses Ticket oder Service-Center deaktiviert.'
            );
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiSummaryResponseDto(
                success: false,
                summary: '',
                error:   'Ticket nicht gefunden.'
            );
        }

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
                error:   'Der KI-Task für Ticket-Zusammenfassungen ist derzeit inaktiv.'
            );
        }

        $comments = $this->ticketRepository->findCommentsByTicketId($ticket->id, true);
        $stream = [];
        $stream[] = "Melder [{$ticket->requesterName}]: " . $this->sanitizeContext($ticket->description);
        foreach ($comments as $c) {
            $stream[] = "[{$c->authorName}]: " . $this->sanitizeContext($c->body);
        }

        $userPrompt = "<ticket_stream>\n"
            . "<ticket_title>" . $this->sanitizeContext($ticket->title) . "</ticket_title>\n"
            . implode("\n---\n", $stream) . "\n"
            . "</ticket_stream>";

        $global = $this->aiConfigService->getGlobalConfig();
        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;

        $res = $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $taskConfig->systemPrompt,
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
                error:      $res->error ?? 'Keine Antwort vom Sprachmodell erhalten.'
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
    public function suggestTriage(int $ticketId, int $actorUserId): AiTriageResponseDto
    {
        if (!$this->isAiAllowedForTicket($ticketId)) {
            return new AiTriageResponseDto(
                success: false,
                error:   'KI-Assistenz ist für dieses Ticket oder Service-Center deaktiviert.'
            );
        }

        $taskConfig = $this->aiConfigService->getActiveTaskConfig(AiTask::TICKET_TRIAGE);
        if ($taskConfig === null) {
            return new AiTriageResponseDto(
                success: false,
                error:   'Der KI-Task für Ticket-Triage ist derzeit inaktiv.'
            );
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiTriageResponseDto(
                success: false,
                error:   'Ticket nicht gefunden.'
            );
        }

        $userPrompt = "<ticket_data>\n"
            . "<title>" . $this->sanitizeContext($ticket->title) . "</title>\n"
            . "<description>" . $this->sanitizeContext($ticket->description) . "</description>\n"
            . "<current_category>" . $this->sanitizeContext($ticket->category) . "</current_category>\n"
            . "</ticket_data>";

        $global = $this->aiConfigService->getGlobalConfig();
        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;

        $res = $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $taskConfig->systemPrompt,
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
                error:      $res->error ?? 'Ungültige oder fehlende JSON-Antwort von der KI.'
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
            'change'                              => TicketType::CHANGE,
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
            throw new NotFoundException("Ticket #{$ticketId} nicht gefunden.");
        }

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
                throw new ConflictException("Optimistic-Locking-Konflikt: Das Ticket wurde zwischenzeitlich verändert.");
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
    public function draftKnowledgeArticle(int $ticketId, int $actorUserId): AiKbDraftResponseDto
    {
        if (!$this->isAiAllowedForTicket($ticketId)) {
            return new AiKbDraftResponseDto(
                success: false,
                error:   'KI-Assistenz ist für dieses Ticket oder Service-Center deaktiviert.'
            );
        }

        $taskConfig = $this->aiConfigService->getActiveTaskConfig(AiTask::KB_DRAFT);
        if ($taskConfig === null) {
            return new AiKbDraftResponseDto(
                success: false,
                error:   'Der KI-Task für Wissensartikel-Entwürfe ist derzeit inaktiv.'
            );
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiKbDraftResponseDto(
                success: false,
                error:   'Ticket nicht gefunden.'
            );
        }

        $resolution = $ticket->resolutionSummary;
        if ($resolution === null || trim($resolution) === '') {
            return new AiKbDraftResponseDto(
                success: false,
                error:   'Für dieses Ticket ist noch kein Lösungstext hinterlegt.'
            );
        }

        $userPrompt = "<resolved_ticket>\n"
            . "<title>" . $this->sanitizeContext($ticket->title) . "</title>\n"
            . "<category>" . $this->sanitizeContext($ticket->category) . "</category>\n"
            . "<problem_description>" . $this->sanitizeContext($ticket->description) . "</problem_description>\n"
            . "<resolution_notes>" . $this->sanitizeContext($resolution) . "</resolution_notes>\n"
            . "</resolved_ticket>";

        $global = $this->aiConfigService->getGlobalConfig();
        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;

        $res = $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $taskConfig->systemPrompt,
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
                error:      $res->error ?? 'Keine Antwort vom Sprachmodell erhalten.'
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
}
