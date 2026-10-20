<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Enums\IrmQueueStatus;
use App\Repositories\IrmRepository;
use App\Services\IrmProvisioningService;
use Throwable;

final readonly class ProvisioningQueueController
{
    public function __construct(
        private IrmRepository $irmRepository,
        private IrmProvisioningService $provisioningService,
    ) {}

    public function index(Request $request): void
    {
        $statusRaw = $request->input('status');
        $status = $statusRaw !== null && $statusRaw !== '' ? IrmQueueStatus::tryFrom((string) $statusRaw) : null;

        $items = $this->irmRepository->findAllQueueItems($status, 100);

        View::render('irm/queue_index', [
            'items'          => $items,
            'selectedStatus' => $statusRaw,
            'statuses'       => IrmQueueStatus::cases(),
            'pageTitle'      => 'Provisionierungs-Warteschlange – IRM',
        ]);
    }

    public function retry(Request $request, string $id): void
    {
        $queueId = (int) $id;

        try {
            $this->irmRepository->retryQueueItem($queueId);
            Session::flash('success', "Queue-Job #{$queueId} wurde erneut zur Verarbeitung freigegeben.");
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/queue');
    }

    public function runBatch(Request $request): void
    {
        try {
            $res = $this->provisioningService->processBatch(50);
            Session::flash('success', sprintf(
                'Provisionierungs-Lauf abgeschlossen: %d Jobs verarbeitet (%d vergeben, %d entzogen, %d manuelle Tickets, %d fehlgeschlagen).',
                $res['processed'],
                $res['granted'],
                $res['revoked'],
                $res['manual_tickets'],
                $res['failed']
            ));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/queue');
    }
}
