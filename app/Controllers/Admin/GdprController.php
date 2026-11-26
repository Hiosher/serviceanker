<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\GdprAnonymizationRequestDto;
use App\Services\GdprAnonymizerService;
use Throwable;

/**
 * Controller für die administrative DSGVO-Verwaltung & Pseudonymisierung (Meilenstein 5).
 */
final readonly class GdprController
{
    public function __construct(
        private GdprAnonymizerService $gdprService,
    ) {}

    public function index(Request $request): void
    {
        $logs = $this->gdprService->getRecentCleanupLogs(30);

        View::render('admin/gdpr', [
            'pageTitle' => 'DSGVO-Datenbereinigung – ServiceAnker',
            'logs'      => $logs,
        ]);
    }

    public function run(Request $request): void
    {
        $userId        = (int) Session::get('user_id', 0);
        $retentionDays = max(30, (int) $request->input('retention_days', 365));
        $dryRun        = (bool) $request->input('dry_run', 0);

        try {
            $dto = new GdprAnonymizationRequestDto(
                retentionDays:     $retentionDays,
                dryRun:            $dryRun,
                triggeredByUserId: $userId,
            );

            $result = $this->gdprService->runCleanup($dto);

            $suffix = $result->dryRun
                ? ' (Testlauf - Dry-Run: Keine Änderungen in der Datenbank persistiert)'
                : '.';

            Session::flash(
                'success',
                sprintf(
                    'DSGVO-Bereinigung erfolgreich ausgeführt: %d Benutzer pseudonymisiert, %d Tickets bereinigt, %d Dateianhänge entfernt%s',
                    $result->anonymizedUsersCount,
                    $result->scrubbedTicketsCount,
                    $result->deletedAttachmentsCount,
                    $suffix
                )
            );
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler bei der DSGVO-Bereinigung: ' . $e->getMessage());
        }

        Response::redirect('/admin/gdpr');
    }
}
