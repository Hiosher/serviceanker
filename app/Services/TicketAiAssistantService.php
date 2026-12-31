<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DatabaseConnection;
use App\Core\LocaleContext;
use App\Core\Translator;
use App\DTOs\AiKbDraftResponseDto;
use App\DTOs\AiReplySuggestionRequestDto;
use App\DTOs\AiReplySuggestionResponseDto;
use App\DTOs\AiSummaryResponseDto;
use App\DTOs\AiTriageResponseDto;
use App\DTOs\ReclassifyTicketDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\AiTask;
use App\Enums\LlmProvider;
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
use App\Services\Llm\AiPromptSanitizer;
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
    private const MAX_DESCRIPTION_CHARS = 4000;
    private const MAX_HISTORY_CHARS     = 12000;
    private const MAX_CUSTOM_NOTE_CHARS = 1000;
    private const MAX_COMMENTS_COUNT    = 30;

    public function __construct(
        private AiConfigurationService $aiConfigService,
        private TicketRepository $ticketRepository,
        private ServiceCenterRepository $serviceCenterRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private OllamaClient $llmClient,
        private PDO $pdo,
        private ?UserRepository $userRepository = null,
        private ?TicketReclassificationService $reclassificationService = null,
        private ?ServiceCenterScopeService $scopeService = null,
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
     * Maskiert personenbezogene Daten (PII) und neutralisiert XML-Delimiter vor der Übergabe an das Sprachmodell (Leitplanke 2 & 4).
     *
     * @param list<string> $redactNames Optional: bekannte Personennamen zur Redaktion bei Cloud-LLMs (HIGH-06).
     */
    public function sanitizeContext(string $text, ?string $locale = null, array $redactNames = []): string
    {
        return AiPromptSanitizer::sanitizeUntrustedInput(
            text:            $text,
            locale:          $locale ?? LocaleContext::current(),
            maskPii:         true,
            stripAllXmlTags: true,
            redactNames:     $redactNames,
        );
    }

    /**
     * Prüft, ob für ein vertrauliches Service-Center der Versand an ein externes Cloud-LLM blockiert werden muss (HIGH-06).
     */
    private function isExternalCloudBlockedForTicket(Ticket $ticket, LlmProvider $provider): bool
    {
        if ($provider === LlmProvider::OLLAMA || $ticket->serviceCenterId <= 0) {
            return false;
        }

        $center = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        return $center !== null && $center->isConfidential;
    }

    /**
     * Sammelt bekannte Klartextnamen eines Tickets (Melder, Bearbeiter, Kommentar-Autoren) zur Cloud-LLM-Redaktion.
     *
     * @param list<\App\Models\TicketComment> $comments
     * @return list<string>
     */
    private function collectKnownPersonNames(Ticket $ticket, array $comments = []): array
    {
        $names = [];
        if (trim($ticket->requesterName) !== '') {
            $names[] = $ticket->requesterName;
        }
        if ($ticket->assignedAgentName !== null && trim($ticket->assignedAgentName) !== '') {
            $names[] = $ticket->assignedAgentName;
        }
        foreach ($comments as $comment) {
            if (trim($comment->authorName) !== '') {
                $names[] = $comment->authorName;
            }
        }
        return array_values(array_unique($names));
    }

    /**
     * Generiert einen lösungsorientierten E-Mail-Antwortvorschlag für den Bearbeiter (AiTask::TICKET_REPLY).
     */
    public function suggestReply(AiReplySuggestionRequestDto $dto, int $actorUserId, ?string $locale = null): AiReplySuggestionResponseDto
    {
        $effectiveLocale = $locale ?? LocaleContext::current();

        // SA-M16: Autorisierung strikt VOR AI-Status-Prüfung (verhindert Existenz-/ai_enabled-Oracle für vertrauliche Tickets)
        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                error:         Translator::trans('ai.errors.ticket_not_found', [], $effectiveLocale)
            );
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId, true);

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

        $global = $this->aiConfigService->getGlobalConfig();
        $endpoint = AiConfigurationService::resolveEndpointForTask($taskConfig, $global);
        if ($this->isExternalCloudBlockedForTicket($ticket, $endpoint['provider'])) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                error:         Translator::trans('ai.errors.confidential_cloud_llm_blocked', [], $effectiveLocale)
            );
        }

        $isExternalCloud = $endpoint['provider'] !== LlmProvider::OLLAMA;

        // Für externe Antwortentwürfe niemals interne Agenten-Notizen einbeziehen; striktes Kommentar-/Zeichenbudget (MED-15)
        $comments = $this->ticketRepository->findCommentsByTicketId($ticket->id, false);
        if (count($comments) > self::MAX_COMMENTS_COUNT) {
            $comments = array_slice($comments, -self::MAX_COMMENTS_COUNT);
        }
        $redactNames = $isExternalCloud ? $this->collectKnownPersonNames($ticket, $comments) : [];

        $historyLines = [];
        foreach ($comments as $c) {
            if ($isExternalCloud) {
                $author = $c->authorRole->isStaff() ? 'Agent' : 'Requester';
            } else {
                $safeAuthorName = trim($this->sanitizeContext($c->authorName, $effectiveLocale));
                if ($c->authorRole->isStaff()) {
                    $author = Translator::trans('ai.ticket.support_author_prefix', ['name' => $safeAuthorName], $effectiveLocale);
                } elseif ($c->isEmail) {
                    $author = Translator::trans('ai.ticket.requester_email_author', [], $effectiveLocale);
                } else {
                    $author = Translator::trans('ai.ticket.requester_stream_prefix', ['name' => $safeAuthorName], $effectiveLocale);
                }
            }
            $body = $this->sanitizeContext($c->body, $effectiveLocale, $redactNames);
            $historyLines[] = "[{$author}]: {$body}";
        }
        $historyText = AiPromptSanitizer::truncateBudget(implode("\n\n", $historyLines), self::MAX_HISTORY_CHARS);

        $presetKey = match ($dto->intentPreset) {
            'solution', 'inquiry', 'status_update' => $dto->intentPreset,
            default => 'default',
        };
        $presetInstructions = Translator::trans('ai.ticket.reply_preset.' . $presetKey, [], $effectiveLocale);

        $customNoteXml = '';
        if ($dto->customNote !== null && trim($dto->customNote) !== '') {
            $boundedNote = AiPromptSanitizer::truncateBudget(trim($dto->customNote), self::MAX_CUSTOM_NOTE_CHARS);
            $safeNote = $this->sanitizeContext($boundedNote, $effectiveLocale, $redactNames);
            // Delimiter-Isolation für Bearbeiter-Hinweis gegen indirekte Prompt-Injection (MED-15)
            $customNoteXml = "\n<agent_guidance>" . $safeNote . "</agent_guidance>";
        }

        $languageName = AiConfigurationService::resolveLanguageName($effectiveLocale);
        $resolutionXml = '';
        if ($ticket->resolutionSummary !== null && trim($ticket->resolutionSummary) !== '') {
            $boundedRes = AiPromptSanitizer::truncateBudget($ticket->resolutionSummary, self::MAX_DESCRIPTION_CHARS);
            $resolutionXml = '<resolution_summary>' . $this->sanitizeContext($boundedRes, $effectiveLocale, $redactNames) . "</resolution_summary>\n";
        }

        $customerNamePrompt = $isExternalCloud
            ? '[Requester]'
            : $this->sanitizeContext($ticket->requesterName, $effectiveLocale);
        $boundedDescription = AiPromptSanitizer::truncateBudget($ticket->description, self::MAX_DESCRIPTION_CHARS);

        // Delimiter-Isolation gegen Prompt-Injection (Leitplanke 4):
        // Nur unvertrauenswürdige Ticketdaten liegen in <ticket_context>; die vertrauenswürdige Bearbeiter-Aufgabe
        // steht bewusst außerhalb der XML-Tags, damit das Modell sie befolgt und nicht als Untrusted Input ignoriert.
        $userPrompt = "<ticket_context>\n"
            . "<ticket_number>" . $this->sanitizeContext($ticket->ticketNumber, $effectiveLocale) . "</ticket_number>\n"
            . "<ticket_status>" . $this->sanitizeContext($ticket->status->label($effectiveLocale), $effectiveLocale) . "</ticket_status>\n"
            . "<ticket_title>" . $this->sanitizeContext($ticket->title, $effectiveLocale, $redactNames) . "</ticket_title>\n"
            . "<customer_name>" . $customerNamePrompt . "</customer_name>\n"
            . "<initial_description>" . $this->sanitizeContext($boundedDescription, $effectiveLocale, $redactNames) . "</initial_description>\n"
            . $resolutionXml
            . "<conversation_history>\n" . ($historyText !== '' ? $historyText : Translator::trans('ai.ticket.no_previous_comments', [], $effectiveLocale)) . "\n</conversation_history>\n"
            . "</ticket_context>\n\n"
            . Translator::trans('ai.ticket.reply_task_header', [], $effectiveLocale) . "\n"
            . $presetInstructions . $customNoteXml . "\n"
            . Translator::trans('ai.ticket.reply_output_cue', ['language' => $languageName], $effectiveLocale);

        $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, AiTask::TICKET_REPLY, $effectiveLocale);

        $res = $this->llmClient->executePrompt(
            apiUrl:         $endpoint['apiUrl'],
            modelName:      $taskConfig->modelName,
            systemPrompt:   $systemPrompt,
            userPrompt:     $userPrompt,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $endpoint['apiKey'],
            provider:       $endpoint['provider'],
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

        $cleanDraft = AiPromptSanitizer::cleanReplyDraft($res->textResult);
        if ($cleanDraft === null) {
            return new AiReplySuggestionResponseDto(
                success:       false,
                suggestedText: '',
                modelUsed:     $res->modelUsed,
                durationMs:    $res->durationMs,
                error:         Translator::trans('ai.errors.invalid_llm_output', [], $effectiveLocale)
            );
        }

        return new AiReplySuggestionResponseDto(
            success:       true,
            suggestedText: $cleanDraft,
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

        // SA-M16: Autorisierung strikt VOR AI-Status-Prüfung
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiSummaryResponseDto(
                success: false,
                summary: '',
                error:   Translator::trans('ai.errors.ticket_not_found', [], $effectiveLocale)
            );
        }
        // Zusammenfassung liest interne Bearbeiternotizen ein -> erfordert Staff-Rolle + Center-Mitgliedschaft bei vertraulichen Centern
        $this->assertActorCanAccessTicket($ticket, $actorUserId, true);

        if (!$this->isAiAllowedForTicket($ticketId)) {
            return new AiSummaryResponseDto(
                success:  false,
                summary:  '',
                error:    Translator::trans('ai.errors.ticket_ai_disabled', [], $effectiveLocale)
            );
        }

        // Caching-Prüfung (sofern nicht explizit neu angefordert und Cache keinen defekten Prompt-Echo-Eintrag enthält)
        $isOutdated = false;
        if (
            $ticket->aiSummary !== null
            && trim($ticket->aiSummary) !== ''
            && !AiPromptSanitizer::containsPromptDelimiterEcho($ticket->aiSummary)
            && $ticket->aiSummaryGeneratedAt !== null
        ) {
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

        $global = $this->aiConfigService->getGlobalConfig();
        $endpoint = AiConfigurationService::resolveEndpointForTask($taskConfig, $global);
        if ($this->isExternalCloudBlockedForTicket($ticket, $endpoint['provider'])) {
            return new AiSummaryResponseDto(
                success: false,
                summary: '',
                error:   Translator::trans('ai.errors.confidential_cloud_llm_blocked', [], $effectiveLocale)
            );
        }

        $isExternalCloud = $endpoint['provider'] !== LlmProvider::OLLAMA;
        // Interne Bearbeiternotizen niemals an externe Cloud-LLMs übermitteln (HIGH-06)
        $comments = $this->ticketRepository->findCommentsByTicketId($ticket->id, !$isExternalCloud);
        if (count($comments) > self::MAX_COMMENTS_COUNT) {
            $comments = array_slice($comments, -self::MAX_COMMENTS_COUNT);
        }
        $redactNames = $isExternalCloud ? $this->collectKnownPersonNames($ticket, $comments) : [];

        $safeRequesterName = $isExternalCloud
            ? '[Requester]'
            : trim($this->sanitizeContext($ticket->requesterName, $effectiveLocale));
        $boundedDesc = AiPromptSanitizer::truncateBudget($ticket->description, self::MAX_DESCRIPTION_CHARS);
        $stream = [];
        $stream[] = ($isExternalCloud ? '[Requester]' : Translator::trans('ai.ticket.requester_stream_prefix', ['name' => $safeRequesterName], $effectiveLocale))
            . ': ' . $this->sanitizeContext($boundedDesc, $effectiveLocale, $redactNames);
        foreach ($comments as $c) {
            if ($isExternalCloud) {
                $authorLabel = $c->authorRole->isStaff() ? 'Agent' : 'Requester';
            } else {
                $safeAuthor = trim($this->sanitizeContext($c->authorName, $effectiveLocale));
                $authorLabel = $c->authorRole->isStaff()
                    ? Translator::trans('ai.ticket.support_author_prefix', ['name' => $safeAuthor], $effectiveLocale)
                    : $safeAuthor;
            }
            $stream[] = "[{$authorLabel}]: " . $this->sanitizeContext($c->body, $effectiveLocale, $redactNames);
        }
        $streamText = AiPromptSanitizer::truncateBudget(implode("\n---\n", $stream), self::MAX_HISTORY_CHARS);

        $languageName = AiConfigurationService::resolveLanguageName($effectiveLocale);
        $resolutionXml = '';
        if ($ticket->resolutionSummary !== null && trim($ticket->resolutionSummary) !== '') {
            $boundedRes = AiPromptSanitizer::truncateBudget($ticket->resolutionSummary, self::MAX_DESCRIPTION_CHARS);
            $resolutionXml = '<resolution_summary>' . $this->sanitizeContext($boundedRes, $effectiveLocale, $redactNames) . "</resolution_summary>\n";
        }

        $userPrompt = Translator::trans('ai.ticket.summary_intro', ['language' => $languageName], $effectiveLocale) . "\n\n"
            . "<ticket_stream>\n"
            . "<ticket_number>" . $this->sanitizeContext($ticket->ticketNumber, $effectiveLocale) . "</ticket_number>\n"
            . "<ticket_status>" . $this->sanitizeContext($ticket->status->label($effectiveLocale), $effectiveLocale) . "</ticket_status>\n"
            . "<ticket_title>" . $this->sanitizeContext($ticket->title, $effectiveLocale, $redactNames) . "</ticket_title>\n"
            . $resolutionXml
            . $streamText . "\n"
            . "</ticket_stream>\n\n"
            . Translator::trans('ai.ticket.summary_output_cue', ['language' => $languageName], $effectiveLocale);

        $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, AiTask::TICKET_SUMMARY, $effectiveLocale);

        $res = $this->llmClient->executePrompt(
            apiUrl:         $endpoint['apiUrl'],
            modelName:      $taskConfig->modelName,
            systemPrompt:   $systemPrompt,
            userPrompt:     $userPrompt,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $endpoint['apiKey'],
            provider:       $endpoint['provider'],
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

        $summaryText = AiPromptSanitizer::cleanSummaryOutput($res->textResult);
        if ($summaryText === null) {
            return new AiSummaryResponseDto(
                success:    false,
                summary:    '',
                modelUsed:  $res->modelUsed,
                durationMs: $res->durationMs,
                error:      Translator::trans('ai.errors.invalid_llm_output', [], $effectiveLocale)
            );
        }

        $now = $this->clock->now();

        // Nur validierte Zusammenfassungen im Ticket persistieren (Leitplanke 3 & Performance)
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

        // SA-M16: Autorisierung strikt VOR AI-Status-Prüfung
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiTriageResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.ticket_not_found', [], $effectiveLocale)
            );
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId, true);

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

        $global = $this->aiConfigService->getGlobalConfig();
        $endpoint = AiConfigurationService::resolveEndpointForTask($taskConfig, $global);
        if ($this->isExternalCloudBlockedForTicket($ticket, $endpoint['provider'])) {
            return new AiTriageResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.confidential_cloud_llm_blocked', [], $effectiveLocale)
            );
        }

        $redactNames = $endpoint['provider'] !== LlmProvider::OLLAMA ? $this->collectKnownPersonNames($ticket) : [];
        $boundedDesc = AiPromptSanitizer::truncateBudget($ticket->description, self::MAX_DESCRIPTION_CHARS);

        $userPrompt = "<ticket_data>\n"
            . "<title>" . $this->sanitizeContext($ticket->title, $effectiveLocale, $redactNames) . "</title>\n"
            . "<description>" . $this->sanitizeContext($boundedDesc, $effectiveLocale, $redactNames) . "</description>\n"
            . "<current_category>" . $this->sanitizeContext($ticket->category, $effectiveLocale) . "</current_category>\n"
            . "</ticket_data>\n\n"
            . Translator::trans('ai.ticket.triage_output_cue', [], $effectiveLocale);

        $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, AiTask::TICKET_TRIAGE, $effectiveLocale);

        $res = $this->llmClient->executePrompt(
            apiUrl:         $endpoint['apiUrl'],
            modelName:      $taskConfig->modelName,
            systemPrompt:   $systemPrompt,
            userPrompt:     $userPrompt,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $endpoint['apiKey'],
            provider:       $endpoint['provider'],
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
        if ($suggestedCategory === '') {
            $suggestedCategory = null;
        }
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

        if ($ticketType === null && $priority === null && $suggestedCategory === null) {
            return new AiTriageResponseDto(
                success:    false,
                modelUsed:  $res->modelUsed,
                durationMs: $res->durationMs,
                error:      Translator::trans('ai.errors.invalid_json_response', [], $effectiveLocale)
            );
        }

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
     * Delegiert Typwechsel verbindlich an `TicketReclassificationService::reclassify()` (F-117),
     * damit neue Ticketnummer, Alias-Archivierung, SLA-Aktivierung und Guardrails einheitlich greifen.
     */
    public function applyTriage(
        int $ticketId,
        ?TicketType $type,
        ?Priority $priority,
        ?string $category,
        int $actorUserId,
        int $expectedVersion,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI',
        ?string $reasoning = null,
    ): bool {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException(Translator::trans('ai.errors.ticket_id_not_found', ['id' => $ticketId]));
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId, true);

        // SA-M16: Typwechsel über KI-Triage strikt auf incident/service_request beschränken (keine problem-/change-Eskalation)
        if ($type !== null && !in_array($type, [TicketType::INCIDENT, TicketType::SERVICE_REQUEST], true)) {
            throw new ValidationException('Über die KI-Triage sind ausschließlich die Ticket-Typen Incident und Service Request zulässig.');
        }

        // Fail-Closed Prüfung für Prioritätsänderungen (sla.override + F-095 SC-Lead)
        $priorityChanges = ($priority !== null && $priority !== $ticket->priority);
        if ($priorityChanges) {
            $actorInfo = $this->resolveActorRoleAndPerms($actorUserId);
            if ($actorInfo === null || $actorInfo['isReadOnly']) {
                throw new AuthorizationException(Translator::trans('tickets.messages.ai_triage_no_permission'));
            }
            if (!$actorInfo['isSystemAdmin']) {
                if (!in_array('sla.override', $actorInfo['permissions'], true)) {
                    throw new AuthorizationException(Translator::trans('tickets.messages.ai_triage_no_permission'));
                }
                if ($this->scopeService !== null && !$this->scopeService->canLeadCenter($actorUserId, $actorInfo['roleSlug'], $ticket->serviceCenterId, false)) {
                    throw new AuthorizationException(Translator::trans('tickets.messages.ai_triage_no_permission'));
                }
            }
        }

        $now = $this->clock->now();
        $isTypeChange = ($type !== null && $type !== $ticket->type);

        // F-117: Echte Umklassifizierung über TicketReclassificationService statt rohem Überschreiben von tickets.type
        if ($isTypeChange) {
            if ($this->reclassificationService === null) {
                throw new ValidationException(Translator::trans('ai.errors.reclassification_service_unavailable'));
            }

            $actorInfo = $this->resolveActorRoleAndPerms($actorUserId);
            $actorRole = $actorInfo['role'] ?? UserRole::AGENT;

            $cleanReason = trim((string) ($reasoning ?? ''));
            $reasonLen = function_exists('mb_strlen') ? mb_strlen($cleanReason, 'UTF-8') : strlen($cleanReason);
            if ($reasonLen < TicketReclassificationService::MIN_REASON_LENGTH) {
                $prefix = Translator::trans('ai.triage.default_reclassify_reason');
                $cleanReason = $cleanReason !== '' ? ($prefix . ': ' . $cleanReason) : $prefix;
            }

            $reclassDto = new ReclassifyTicketDto(
                ticketId:         $ticketId,
                targetType:       $type,
                reason:           $cleanReason,
                actorUserId:      $actorUserId,
                actorRole:        $actorRole,
                expectedVersion:  $expectedVersion,
                category:         ($category !== null && trim($category) !== '') ? trim($category) : null,
                catalogItemId:    null,
                impact:           null,
                urgency:          null,
                notifyRequester:  true,
                addPublicComment: false,
                aiAssisted:       true,
                ipAddress:        $ipAddress,
                userAgent:        $userAgent,
            );

            $this->pdo->beginTransaction();
            try {
                $reclassResult = $this->reclassificationService->reclassify($reclassDto, inExternalTransaction: true);

                if ($priorityChanges && $priority !== null && $priority !== $reclassResult->ticket->priority) {
                    $prioUpdated = $this->ticketRepository->updateTriage(
                        ticketId:        $ticketId,
                        type:            null,
                        priority:        $priority,
                        category:        null,
                        expectedVersion: $reclassResult->ticket->version,
                        nowUtc:          $now,
                    );
                    if (!$prioUpdated) {
                        throw new ConflictException(Translator::trans('ai.errors.ticket_optimistic_lock_conflict'));
                    }
                }

                // Revisionssicheres Audit-Log für KI-Triage (Leitplanke 5)
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'ticket',
                    entityId:    $ticketId,
                    action:      'ai_triage_applied',
                    oldValues:   [
                        'ticket_number' => $ticket->ticketNumber,
                        'type'          => $ticket->type->value,
                        'priority'      => $ticket->priority->value,
                        'category'      => $ticket->category,
                    ],
                    newValues:   [
                        'ticket_number' => $reclassResult->newTicketNumber,
                        'type'          => $reclassResult->newType->value,
                        'priority'      => $priority?->value ?? $reclassResult->ticket->priority->value,
                        'category'      => $reclassResult->ticket->category,
                        'ai_assisted'   => true,
                        'reclassified'  => true,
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

            // Event streng erst nach erfolgreichem Commit auslösen
            $this->reclassificationService->dispatchReclassifiedEvent($reclassResult, $reclassDto, null, $now);
            return true;
        }

        $this->pdo->beginTransaction();
        try {
            $updated = $this->ticketRepository->updateTriage(
                ticketId:        $ticketId,
                type:            null,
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
                    'type'        => $ticket->type->value,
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

        // SA-M16: Autorisierung strikt VOR AI-Status-Prüfung
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return new AiKbDraftResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.ticket_not_found', [], $effectiveLocale)
            );
        }
        $this->assertActorCanAccessTicket($ticket, $actorUserId, true);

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

        $resolution = $ticket->resolutionSummary;
        if ($resolution === null || trim($resolution) === '') {
            return new AiKbDraftResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.ticket_missing_resolution', [], $effectiveLocale)
            );
        }

        $global = $this->aiConfigService->getGlobalConfig();
        $endpoint = AiConfigurationService::resolveEndpointForTask($taskConfig, $global);
        if ($this->isExternalCloudBlockedForTicket($ticket, $endpoint['provider'])) {
            return new AiKbDraftResponseDto(
                success: false,
                error:   Translator::trans('ai.errors.confidential_cloud_llm_blocked', [], $effectiveLocale)
            );
        }

        $redactNames = $endpoint['provider'] !== LlmProvider::OLLAMA ? $this->collectKnownPersonNames($ticket) : [];
        $boundedDesc = AiPromptSanitizer::truncateBudget($ticket->description, self::MAX_DESCRIPTION_CHARS);
        $boundedResolution = AiPromptSanitizer::truncateBudget($resolution, self::MAX_DESCRIPTION_CHARS);

        $languageName = AiConfigurationService::resolveLanguageName($effectiveLocale);
        $userPrompt = "<resolved_ticket>\n"
            . "<title>" . $this->sanitizeContext($ticket->title, $effectiveLocale, $redactNames) . "</title>\n"
            . "<category>" . $this->sanitizeContext($ticket->category, $effectiveLocale) . "</category>\n"
            . "<problem_description>" . $this->sanitizeContext($boundedDesc, $effectiveLocale, $redactNames) . "</problem_description>\n"
            . "<resolution_notes>" . $this->sanitizeContext($boundedResolution, $effectiveLocale, $redactNames) . "</resolution_notes>\n"
            . "</resolved_ticket>\n\n"
            . Translator::trans('ai.ticket.kb_draft_output_cue', ['language' => $languageName], $effectiveLocale);

        $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, AiTask::KB_DRAFT, $effectiveLocale);

        $res = $this->llmClient->executePrompt(
            apiUrl:         $endpoint['apiUrl'],
            modelName:      $taskConfig->modelName,
            systemPrompt:   $systemPrompt,
            userPrompt:     $userPrompt,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $endpoint['apiKey'],
            provider:       $endpoint['provider'],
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

        $content = AiPromptSanitizer::cleanKbDraftOutput($res->textResult);
        if ($content === null) {
            return new AiKbDraftResponseDto(
                success:    false,
                modelUsed:  $res->modelUsed,
                durationMs: $res->durationMs,
                error:      Translator::trans('ai.errors.invalid_llm_output', [], $effectiveLocale)
            );
        }

        $title = $ticket->title;
        // Falls das Modell mit einer aussagekräftigen H1-Überschrift beginnt, diese als Titel extrahieren
        // (generische Abschnittsüberschriften wie "# Problembeschreibung" werden ignoriert)
        if (preg_match('/^#\s+(.+)$/m', $content, $m)) {
            $extractedTitle = trim($m[1]);
            $genericHeadings = [
                'problembeschreibung',
                'problem description',
                'ursache',
                'root cause',
                'lösung',
                'resolution',
                'schritt-für-schritt-lösung',
                'step-by-step resolution',
            ];
            $lowerTitle = function_exists('mb_strtolower') ? mb_strtolower($extractedTitle) : strtolower($extractedTitle);
            if ($extractedTitle !== '' && !in_array($lowerTitle, $genericHeadings, true)) {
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
            if (($this->userRepository !== null || DatabaseConnection::isRealConnection($this->pdo)) && $actorInfo === null) {
                throw new AuthorizationException(Translator::trans('ai.errors.triage_active_staff_only'));
            }
            if ($actorInfo !== null && ($actorInfo['isReadOnly'] || !$actorInfo['role']->isStaff())) {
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
        $isConfidential = ($center !== null && $center->isConfidential);

        $hasGlobalView = false;
        if ($actorInfo !== null) {
            if ($actorInfo['isSystemAdmin'] || $actorInfo['isReadOnly']) {
                $hasGlobalView = true;
            } elseif (in_array('service_center.view_all', $actorInfo['permissions'], true)) {
                $hasGlobalView = true;
            }
        }

        // Strikte Center-Mitgliedschaft bei vertraulichen Centern IMMER sowie bei Staff-KI-Aktionen auf allen Centern (AI-04)
        if ($isConfidential) {
            if (!$hasGlobalView && ($actorUserId <= 0 || !$this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $actorUserId))) {
                throw new AuthorizationException(Translator::trans('ai.errors.confidential_center_forbidden'));
            }
            return;
        }

        if ($requireStaffCenterMembership && $actorInfo !== null && !$hasGlobalView) {
            if ($actorUserId <= 0 || !$this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $actorUserId)) {
                throw new AuthorizationException(Translator::trans('ai.errors.confidential_center_forbidden'));
            }
        }
    }

    /**
     * @return array{role: UserRole, roleSlug: string, permissions: list<string>, isSystemAdmin: bool, isReadOnly: bool}|null
     */
    private function resolveActorRoleAndPerms(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        if ($this->userRepository !== null) {
            $user = $this->userRepository->findById($userId);
            if ($user === null || !$user->isActive || $user->isAnonymized) {
                return null;
            }
            $roleSlug = strtolower(trim($user->roleSlug !== '' ? $user->roleSlug : $user->role->value));
            return [
                'role'          => $user->role,
                'roleSlug'      => $roleSlug,
                'permissions'   => $this->userRepository->findPermissionSlugsByRoleId($user->roleId),
                'isSystemAdmin' => $user->isSystemAdmin(),
                'isReadOnly'    => $user->role->isReadOnly() || $roleSlug === 'revisor',
            ];
        }

        try {
            $stmt = $this->pdo->prepare('SELECT u.role_id, r.slug, r.base_role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id AND u.is_active = 1 AND u.is_anonymized = 0 LIMIT 1');
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
            $role = UserRole::tryFrom((string) ($row['base_role'] ?? $row['slug'] ?? ''));
            if ($role === null) {
                return null;
            }
            $roleSlug = strtolower(trim((string) ($row['slug'] ?? $role->value)));
            $pStmt = $this->pdo->prepare('SELECT p.slug FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = :rid');
            $pStmt->execute([':rid' => (int) ($row['role_id'] ?? 0)]);
            $perms = $pStmt->fetchAll(PDO::FETCH_COLUMN);
            return [
                'role'          => $role,
                'roleSlug'      => $roleSlug,
                'permissions'   => is_array($perms) ? array_values(array_map('strval', $perms)) : [],
                'isSystemAdmin' => $roleSlug === 'admin',
                'isReadOnly'    => $role->isReadOnly() || $roleSlug === 'revisor',
            ];
        } catch (Throwable) {
            return null;
        }
    }
}
