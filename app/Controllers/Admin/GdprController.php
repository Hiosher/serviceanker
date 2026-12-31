<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\LocaleFormatter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\GdprAnonymizationRequestDto;
use App\DTOs\PaginationDto;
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
        $allLogs = $this->gdprService->getRecentCleanupLogs(250);
        $pagedLogs = PaginationDto::paginateArray(
            allItems: $allLogs,
            request:  $request,
            basePath: '/admin/gdpr',
        );

        View::render('admin/gdpr', [
            'pageTitle'  => Translator::trans('admin.gdpr.page_title'),
            'logs'       => $pagedLogs['items'],
            'pagination' => $pagedLogs['pagination'],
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
                ipAddress:         $request->ip(),
                userAgent:         $request->userAgent(),
            );

            $result = $this->gdprService->runCleanup($dto);

            if (!$result->success) {
                $errorDetail = $result->logMessages !== []
                    ? (string) end($result->logMessages)
                    : Translator::trans('errors.http.500_message');
                Session::flash('error', Translator::trans('admin.gdpr.flash.cleanup_error', ['message' => $errorDetail]));
                Response::redirect('/admin/gdpr');
                return;
            }

            $flashKey = $dto->dryRun
                ? 'admin.gdpr.flash.cleanup_success_dry_run'
                : 'admin.gdpr.flash.cleanup_success';

            Session::flash(
                'success',
                Translator::trans($flashKey, [
                    'users'       => LocaleFormatter::formatNumber($result->usersAnonymized),
                    'tickets'     => LocaleFormatter::formatNumber($result->ticketsScrubbed),
                    'attachments' => LocaleFormatter::formatNumber($result->attachmentsDeleted),
                ])
            );
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.gdpr.flash.cleanup_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/gdpr');
    }
}
