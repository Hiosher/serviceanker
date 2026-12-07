<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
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
            'pageTitle'      => Translator::trans('irm.page_titles.queue_index'),
        ]);
    }

    public function retry(Request $request, string $id): void
    {
        $queueId = (int) $id;

        try {
            $this->irmRepository->retryQueueItem($queueId);
            Session::flash('success', Translator::trans('irm.messages.queue_retry_success', ['id' => $queueId]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/queue');
    }

    public function runBatch(Request $request): void
    {
        try {
            $res = $this->provisioningService->processBatch(50);
            Session::flash('success', Translator::trans('irm.messages.queue_batch_completed', [
                'processed'      => $res['processed'],
                'granted'        => $res['granted'],
                'revoked'        => $res['revoked'],
                'manual_tickets' => $res['manual_tickets'],
                'failed'         => $res['failed'],
            ]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/queue');
    }
}
