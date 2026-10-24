<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Services\ChangeManagementService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * API-Controller für das Enterprise Change Management (F-018):
 * Live-Prüfung auf Termin- und Ressourcen-Überschneidungen.
 */
final readonly class ChangeApiController
{
    public function __construct(
        private ChangeManagementService $changeService,
    ) {}

    /**
     * GET /api/changes/conflicts?start=...&end=...&ci_ids=1,2&deployment_type_id=3&exclude_ticket_id=10
     */
    public function conflicts(Request $request): void
    {
        $startRaw       = trim((string) $request->input('start', ''));
        $endRaw         = trim((string) $request->input('end', ''));
        $ciIdsRaw       = $request->input('ci_ids', '');
        $depTypeId      = (int) $request->input('deployment_type_id', 0);
        $excludeTicket  = (int) $request->input('exclude_ticket_id', 0);

        if ($startRaw === '' || $endRaw === '') {
            Response::jsonSuccess(['conflicts' => [], 'count' => 0]);
        }

        try {
            $utc = new DateTimeZone('UTC');
            $startUtc = (new DateTimeImmutable($startRaw))->setTimezone($utc);
            $endUtc   = (new DateTimeImmutable($endRaw))->setTimezone($utc);

            $ciIds = [];
            if (is_array($ciIdsRaw)) {
                $ciIds = array_values(array_filter(array_map('intval', $ciIdsRaw), static fn(int $id): bool => $id > 0));
            } elseif (is_string($ciIdsRaw) && trim($ciIdsRaw) !== '') {
                $parts = explode(',', $ciIdsRaw);
                $ciIds = array_values(array_filter(array_map('intval', $parts), static fn(int $id): bool => $id > 0));
            }

            $rawConflicts = $this->changeService->detectConflicts(
                startUtc:         $startUtc,
                endUtc:           $endUtc,
                ciIds:            $ciIds,
                deploymentTypeId: $depTypeId > 0 ? $depTypeId : null,
                excludeTicketId:  $excludeTicket > 0 ? $excludeTicket : null,
            );

            $items = [];
            foreach ($rawConflicts as $row) {
                $t = $row['ticket'];
                $d = $row['detail'];
                $items[] = [
                    'ticket_id'        => $t->id,
                    'ticket_number'    => $t->ticketNumber,
                    'title'            => $t->title,
                    'change_category'  => $d->changeCategory->label(),
                    'change_phase'     => $d->changePhase->label(),
                    'planned_start_at' => $d->plannedStartAt->format('d.m.Y H:i') . ' UTC',
                    'planned_end_at'   => $d->plannedEndAt->format('d.m.Y H:i') . ' UTC',
                    'conflict_reason'  => $row['conflict_reason'],
                ];
            }

            Response::jsonSuccess([
                'conflicts' => $items,
                'count'     => count($items),
            ]);
        } catch (Throwable $e) {
            Response::jsonError('Fehler bei der Konfliktprüfung: ' . $e->getMessage(), 400);
        }
    }
}
