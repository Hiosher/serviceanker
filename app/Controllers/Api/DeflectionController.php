<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Services\KnowledgeBaseService;
use Throwable;

/**
 * API-Controller für asynchrone Ticket-Deflection (Architekturregel 4).
 * Schlägt während der Titeleingabe im Self-Service-Portal passende Artikel aus der Wissensdatenbank vor.
 */
final readonly class DeflectionController
{
    public function __construct(
        private KnowledgeBaseService $kbService,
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
            Response::jsonError('Fehler beim Abrufen der Vorschläge: ' . $e->getMessage(), 500);
        }
    }
}
