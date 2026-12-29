<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\AiReplySuggestionRequestDto;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\ServiceCenterScopeService;
use App\Services\TicketAiAssistantService;
use App\Repositories\TicketRepository;
use Throwable;

/**
 * Asynchrone REST-API für fachspezifische KI-Assistenten im Ticketsystem (F-028).
 * Strikte Trennung API vs. Web (Architekturregel 4), einheitlicher JSON-Envelope.
 */
final readonly class TicketAiApiController
{
    public function __construct(
        private TicketAiAssistantService $aiAssistantService,
        private ?ServiceCenterScopeService $scopeService = null,
        private ?TicketRepository $ticketRepository = null,
    ) {}

    /**
     * Generiert einen lösungsorientierten E-Mail-Antwortvorschlag.
     */
    public function suggestReply(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $this->enforceAiRateLimit($request, $actorUserId);
        Session::releaseLock();
        $preset = $request->input('intent_preset') !== null ? (string) $request->input('intent_preset') : null;
        $customNote = $request->input('custom_note') !== null ? (string) $request->input('custom_note') : null;

        try {
            $dto = new AiReplySuggestionRequestDto(
                ticketId:     $ticketId,
                intentPreset: $preset,
                customNote:   $customNote,
            );

            $res = $this->aiAssistantService->suggestReply($dto, $actorUserId);

            if (!$res->success) {
                Response::jsonError($res->error ?? Translator::trans('tickets.messages.ai_reply_failed'), 422);
                return;
            }

            Response::jsonSuccess($res->toArray());
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
        } catch (Throwable $e) {
            error_log('[TicketAiApiController::suggestReply] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }

    /**
     * Erstellt oder liefert die gecachte 3-Punkte-Ticketzusammenfassung.
     */
    public function summarize(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $this->enforceAiRateLimit($request, $actorUserId);
        Session::releaseLock();
        $forceRefresh = !empty($request->input('force_refresh'));

        try {
            $res = $this->aiAssistantService->summarizeTicket($ticketId, $actorUserId, $forceRefresh);

            if (!$res->success) {
                Response::jsonError($res->error ?? Translator::trans('tickets.messages.ai_summary_unavailable'), 422);
                return;
            }

            Response::jsonSuccess($res->toArray());
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
        } catch (Throwable $e) {
            error_log('[TicketAiApiController::summarize] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }

    /**
     * Ermittelt Klassifikations- und Prioritäts-Empfehlungen (Triage).
     */
    public function suggestTriage(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $this->enforceAiRateLimit($request, $actorUserId);
        Session::releaseLock();

        try {
            $res = $this->aiAssistantService->suggestTriage($ticketId, $actorUserId);

            if (!$res->success) {
                Response::jsonError($res->error ?? Translator::trans('tickets.messages.ai_triage_unavailable'), 422);
                return;
            }

            Response::jsonSuccess($res->toArray());
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
        } catch (Throwable $e) {
            error_log('[TicketAiApiController::suggestTriage] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }

    /**
     * Bestätigt und übernimmt eine Triage-Empfehlung auf das Ticket (Human-in-the-Loop).
     */
    public function applyTriage(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $expectedVersion = (int) $request->input('expected_version', 1);

        $typeRaw = $request->input('type');
        $priorityRaw = $request->input('priority');
        $category = $request->input('category') !== null ? trim((string) $request->input('category')) : null;
        $reasoning = $request->input('reasoning') !== null ? trim((string) $request->input('reasoning')) : null;

        $type = !empty($typeRaw) ? TicketType::tryFrom((string) $typeRaw) : null;
        if ($type !== null && !in_array($type, [TicketType::INCIDENT, TicketType::SERVICE_REQUEST], true)) {
            Response::jsonError('Über die KI-Triage sind ausschließlich die Ticket-Typen Incident und Service Request zulässig.', 422);
            return;
        }
        $priority = !empty($priorityRaw) ? Priority::tryFrom((string) $priorityRaw) : null;

        $roleSlug = (string) Session::get('role_slug', 'requester');

        // F-117: Typwechsel über KI-Triage erfordert fail-closed die Berechtigung ticket.reclassify
        if ($type !== null && $this->ticketRepository !== null) {
            $currentTicket = $this->ticketRepository->findById($ticketId);
            if ($currentTicket !== null && $currentTicket->type !== $type && $roleSlug !== 'admin') {
                if (Session::isReadOnlyRevisor() || !Session::hasPermission('ticket.reclassify')) {
                    Response::jsonError(Translator::trans('ai.errors.reclassify_permission_denied'), 403);
                    return;
                }
            }
        }

        if ($priority !== null) {
            if ($roleSlug !== 'admin') {
                if (Session::isReadOnlyRevisor() || !Session::hasPermission('sla.override')) {
                    Response::jsonError(Translator::trans('tickets.messages.ai_triage_no_permission'), 403);
                    return;
                }
                if ($this->scopeService !== null && $this->ticketRepository !== null) {
                    $ticketForScope = $this->ticketRepository->findById($ticketId);
                    if ($ticketForScope !== null && !$this->scopeService->canLeadCenter($actorUserId, $roleSlug, $ticketForScope->serviceCenterId, false)) {
                        Response::jsonError(Translator::trans('tickets.messages.ai_triage_no_permission'), 403);
                        return;
                    }
                }
            }
        }

        try {
            $this->aiAssistantService->applyTriage(
                ticketId:        $ticketId,
                type:            $type,
                priority:        $priority,
                category:        $category,
                actorUserId:     $actorUserId,
                expectedVersion: $expectedVersion,
                ipAddress:       $request->ip(),
                userAgent:       $request->userAgent(),
                reasoning:       $reasoning,
            );

            Response::jsonSuccess(['applied' => true]);
        } catch (NotFoundException $e) {
            Response::jsonError($e->getMessage(), 404);
        } catch (ConflictException $e) {
            Response::jsonError($e->getMessage(), 409);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
        } catch (Throwable $e) {
            error_log('[TicketAiApiController::applyTriage] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }

    /**
     * Entwirft einen didaktisch gegliederten Wissensdatenbank-Artikel aus einem gelösten Incident.
     */
    public function generateKbDraft(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $this->enforceAiRateLimit($request, $actorUserId);
        Session::releaseLock();

        try {
            $res = $this->aiAssistantService->draftKnowledgeArticle($ticketId, $actorUserId);

            if (!$res->success) {
                Response::jsonError($res->error ?? Translator::trans('tickets.messages.ai_kb_draft_failed'), 422);
                return;
            }

            Response::jsonSuccess($res->toArray());
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
        } catch (Throwable $e) {
            error_log('[TicketAiApiController::generateKbDraft] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }

    private function enforceAiRateLimit(Request $request, int $actorUserId): void
    {
        $subjectKey = $actorUserId > 0 ? 'u:' . $actorUserId : 'ip:' . $request->ip();
        $limit = RateLimiter::attempt('ai_ticket', $subjectKey, maxAttempts: 20, windowSeconds: 300);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Response::jsonError(Translator::trans('ai.errors.rate_limited'), 429);
        }
    }
}
