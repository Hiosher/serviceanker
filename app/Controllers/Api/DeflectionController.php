<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\TrackDeflectionEventDto;
use App\Enums\DeflectionAction;
use App\Services\KnowledgeBaseService;
use App\Services\TicketDeflectionService;
use Throwable;

/**
 * API-Controller für asynchrone Ticket-Deflection (Architekturregel 4).
 * Schlägt passende Artikel/Leistungen vor und erfasst Erfolgsmetriken (Gelöst durch KB, Katalog-Wahl, Incident).
 */
final readonly class DeflectionController
{
    public function __construct(
        private KnowledgeBaseService $kbService,
        private ?TicketDeflectionService $deflectionService = null,
    ) {}

    public function suggest(Request $request): void
    {
        $query = (string) ($request->query('q') ?? $request->input('q', ''));
        if (trim($query) === '') {
            $query = (string) ($request->query('title') ?? $request->input('title', ''));
        }

        try {
            $suggestions = $this->kbService->findDeflectionSuggestions($query, 5);

            Response::jsonSuccess([
                'suggestions' => $suggestions,
                'count'       => count($suggestions),
            ]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('tickets.messages.deflection_suggest_error', ['message' => $e->getMessage()]), 500);
        }
    }

    public function track(Request $request): void
    {
        if ($this->deflectionService === null) {
            Response::jsonError(Translator::trans('tickets.messages.deflection_unavailable'), 500);
            return;
        }

        $query = (string) ($request->input('search_query') ?? $request->query('search_query', ''));
        $actionRaw = (string) ($request->input('result_action') ?? $request->input('action', DeflectionAction::ABANDONED->value));
        $action = DeflectionAction::tryFrom($actionRaw) ?? DeflectionAction::ABANDONED;

        $kbIdRaw = $request->input('matched_kb_article_id');
        $catalogIdRaw = $request->input('matched_catalog_item_id');

        $kbId = ($kbIdRaw !== null && is_numeric($kbIdRaw) && (int) $kbIdRaw > 0) ? (int) $kbIdRaw : null;
        $catalogId = ($catalogIdRaw !== null && is_numeric($catalogIdRaw) && (int) $catalogIdRaw > 0) ? (int) $catalogIdRaw : null;
        $llmBoosted = !empty($request->input('llm_boosted'));
        $userId = (int) Session::get('user_id', 0) ?: null;

        try {
            $dto = new TrackDeflectionEventDto(
                searchQuery:          $query,
                action:               $action,
                userId:               $userId,
                matchedKbArticleId:   $kbId,
                matchedCatalogItemId: $catalogId,
                llmBoosted:           $llmBoosted,
            );

            $log = $this->deflectionService->trackEvent($dto);

            Response::jsonSuccess([
                'tracked' => true,
                'id'      => $log->id,
                'action'  => $log->resultAction->value,
            ]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('tickets.messages.deflection_track_error', ['message' => $e->getMessage()]), 500);
        }
    }
}
