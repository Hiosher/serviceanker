<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\TrackDeflectionEventDto;
use App\Enums\DeflectionAction;
use App\Models\TicketDeflectionLog;
use App\Repositories\KnowledgeBaseRepository;
use App\Repositories\TicketDeflectionLogRepository;
use DateTimeImmutable;

/**
 * Domänen-Service für die Erfassung und Auswertung von Ticket-Deflection-Ereignissen im Self-Service-Portal (F-017).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Protokolliert anonymisierte/benutzerbezogene Such- und Selbsthilfe-Interaktionen (`RESOLVED_BY_KB`,
 *   `SERVICE_SELECTED`, `INCIDENT_CREATED`, `ABANDONED`) und erhöht bei erfolgreicher KB-Selbsthilfe
 *   den Hilfreich-Zähler des Artikels.
 */
final readonly class TicketDeflectionService
{
    public function __construct(
        private TicketDeflectionLogRepository $logRepository,
        private KnowledgeBaseRepository $kbRepository,
        private ClockInterface $clock,
    ) {}

    public function trackEvent(TrackDeflectionEventDto $dto): TicketDeflectionLog
    {
        $now = $this->clock->now();

        // Wenn der Melder bestätigt, dass der KB-Artikel geholfen hat, Zähler erhöhen
        if ($dto->action === DeflectionAction::RESOLVED_BY_KB && $dto->matchedKbArticleId !== null) {
            $this->kbRepository->incrementHelpful($dto->matchedKbArticleId);
        }

        $log = new TicketDeflectionLog(
            id:                   0,
            userId:               $dto->userId,
            searchQuery:          function_exists('mb_substr') ? mb_substr(trim($dto->searchQuery), 0, 255) : substr(trim($dto->searchQuery), 0, 255),
            matchedKbArticleId:   $dto->matchedKbArticleId,
            matchedCatalogItemId: $dto->matchedCatalogItemId,
            resultAction:         $dto->action,
            llmBoosted:           $dto->llmBoosted,
            createdAt:            $now,
        );

        $insertedId = $this->logRepository->insert($log);

        return new TicketDeflectionLog(
            id:                   $insertedId,
            userId:               $log->userId,
            searchQuery:          $log->searchQuery,
            matchedKbArticleId:   $log->matchedKbArticleId,
            matchedCatalogItemId: $log->matchedCatalogItemId,
            resultAction:         $log->resultAction,
            llmBoosted:           $log->llmBoosted,
            createdAt:            $log->createdAt,
        );
    }

    /**
     * @return array{
     *     total: int,
     *     resolved_by_kb: int,
     *     service_selected: int,
     *     incident_created: int,
     *     abandoned: int,
     *     llm_boosted: int,
     *     deflection_rate_pct: float
     * }
     */
    public function getStats(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        return $this->logRepository->getDeflectionStats($from, $to);
    }
}
