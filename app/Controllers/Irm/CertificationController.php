<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\CsvSafetyHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\PaginationDto;
use App\DTOs\RegularizeCertificationItemDto;
use App\Enums\IrmCampaignType;
use App\Enums\IrmDecision;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\UserRepository;
use App\Services\IrmService;
use Throwable;

final readonly class CertificationController
{
    public function __construct(
        private IrmService $irmService,
        private IrmRepository $irmRepository,
        private CmdbRepository $cmdbRepository,
        private UserRepository $userRepository,
        private ?IrmTargetSystemRepository $targetSystemRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRevisor = Session::isReadOnlyRevisor();
        // Nur Audit-/Admin-Rollen sehen fremde Kampagnen; reine Prüfer sehen nur ihre eigenen Kampagnen.
        $canViewAllCampaigns = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.admin');
        $canCreateCampaign = !$isRevisor
            && ($roleSlug === 'admin'
                || Session::hasPermission('irm.certification.review')
                || Session::hasPermission('irm.admin'));

        if ($canViewAllCampaigns) {
            $campaigns = $this->irmRepository->findAllCampaigns();
        } else {
            $campaigns = $this->irmRepository->findCampaignsForReviewer($currentUserId);
            if ($campaigns === [] && !$canCreateCampaign) {
                Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
                return;
            }
        }

        $loadCreateOptions = $canViewAllCampaigns || $canCreateCampaign;
        $cis = $loadCreateOptions ? $this->cmdbRepository->findAll() : [];
        $users = $loadCreateOptions ? $this->userRepository->findAll() : [];

        $snapshots = [];
        if ($loadCreateOptions && $this->targetSystemRepository !== null) {
            $snapshots = $this->targetSystemRepository->findSnapshots();
        }

        $pagedCampaigns = PaginationDto::paginateArray(
            allItems:        $campaigns,
            request:         $request,
            basePath:        '/irm/certification',
            queryParams:     [],
            autoModeEnabled: true,
            viewportKey:     'irm_certification',
        );

        View::render('irm/certification_index', [
            'campaigns'            => $pagedCampaigns['items'],
            'pagination'           => $pagedCampaigns['pagination'],
            'cis'                  => $cis,
            'users'                => $users,
            'snapshots'            => $snapshots,
            'canReview'            => $canCreateCampaign,
            'canViewActualImports' => Session::hasPermission('irm.target_systems.import') || Session::hasPermission('irm.audit.view'),
            'canViewEntitlements'  => Session::hasPermission('irm.ci.manage_entitlements') || Session::hasPermission('irm.audit.view'),
            'canViewPositions'     => Session::hasPermission('irm.positions.manage') || Session::hasPermission('irm.audit.view') || Session::hasPermission('system.settings'),
            'pageTitle'            => Translator::trans('irm.page_titles.certification_index'),
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            Session::flash('error', Translator::trans('irm.messages.campaign_not_found', ['id' => $campaignId]));
            Response::redirect('/irm/certification');
            return;
        }

        $items = $this->irmRepository->findCertificationItems($campaignId);
        $currentUserId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRevisor = Session::isReadOnlyRevisor();
        $canViewAny = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.audit.view');
        $reviewerAuth = $this->irmService->resolveCertificationReviewerAuthorization($campaign, $currentUserId);

        if ($currentUserId <= 0 || (!$canViewAny && !$reviewerAuth['authorized'])) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $canReviewCampaign = !$isRevisor
            && $reviewerAuth['authorized']
            && $campaign->status === \App\Enums\IrmCampaignStatus::ACTIVE;
        $canExportCsv = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.reports.export')
            || Session::hasPermission('irm.audit.view');

        View::render('irm/certification_show', [
            'campaign'           => $campaign,
            'items'              => $items,
            'currentUserId'      => $currentUserId,
            'canReviewCampaign'  => $canReviewCampaign,
            'isOverrideReviewer' => $reviewerAuth['is_override'],
            'canExportCsv'       => $canExportCsv,
            'pageTitle'          => Translator::trans('irm.page_titles.certification_show', [
                'name' => $campaign->name,
                'ci'   => (string) ($campaign->ciName ?? ''),
            ]),
        ]);
    }

    /**
     * Revisionssicherer CSV-Export einer IRM-Rezertifizierungskampagne (F-094).
     */
    public function exportCsv(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            Response::abort($request, 404, Translator::trans('irm.messages.campaign_not_found', ['id' => $campaignId]));
            return;
        }

        $currentUserId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRevisor = Session::isReadOnlyRevisor();
        $canViewAny = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.reports.export');
        $reviewerAuth = $this->irmService->resolveCertificationReviewerAuthorization($campaign, $currentUserId);

        if ($currentUserId <= 0 || (!$canViewAny && !$reviewerAuth['authorized'])) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $items = $this->irmRepository->findCertificationItems($campaignId);
        $filename = 'irm_certification_' . $campaign->id . '_' . gmdate('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            return;
        }
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, CsvSafetyHelper::sanitizeRow([
            Translator::trans('irm.certification_show.csv_col_campaign'),
            Translator::trans('irm.certification_show.csv_col_ci'),
            Translator::trans('irm.certification_show.col_employee_account'),
            Translator::trans('irm.certification_show.csv_col_email'),
            Translator::trans('irm.certification_show.col_target_entitlement'),
            Translator::trans('irm.certification_show.csv_col_identifier'),
            Translator::trans('irm.common.col_status'),
            Translator::trans('irm.certification_show.col_decision'),
            Translator::trans('irm.certification_show.csv_col_override'),
            Translator::trans('irm.certification_show.csv_col_comment'),
            Translator::trans('irm.certification_show.csv_col_decided_at'),
        ]), ';', '"', '');

        foreach ($items as $item) {
            fputcsv($out, CsvSafetyHelper::sanitizeRow([
                $campaign->name,
                (string) ($campaign->ciName ?? ''),
                (string) ($item->userName ?? $item->targetAccountName ?? $item->targetUserIdentifier ?? ''),
                (string) ($item->userEmail ?? ''),
                (string) ($item->entitlementName ?? $item->targetEntitlementIdentifier ?? ''),
                (string) ($item->entitlementIdentifier ?? $item->targetEntitlementIdentifier ?? ''),
                $item->deltaStatus->label(),
                $item->decision->label(),
                $item->isOverride ? '1' : '0',
                (string) ($item->comment ?? ''),
                $item->decidedAt !== null ? $item->decidedAt->format('Y-m-d H:i:s') . ' UTC' : '',
            ]), ';', '"', '');
        }

        fclose($out);
        exit;
    }

    /**
     * Gebündelte Prüfung mehrerer ausstehender Rezertifizierungseinträge (F-094).
     * Delegiert jeden einzelnen Eintrag an IrmService::decideCertificationItem() (inkl. 4AP-Selbstsperre & Audit-Log).
     */
    public function bulkDecide(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $campaignId = (int) $id;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $decisionRaw = trim((string) $request->input('decision', ''));
        $decision = IrmDecision::tryFrom($decisionRaw);
        if ($decision === null || !in_array($decision, [IrmDecision::CONFIRMED, IrmDecision::REVOKED], true)) {
            Session::flash('error', Translator::trans('irm.messages.invalid_decision'));
            Response::redirect('/irm/certification/' . $campaignId);
            return;
        }

        $rawIds = $request->input('item_ids', []);
        $itemIds = [];
        if (is_array($rawIds)) {
            $itemIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn(int $v): bool => $v > 0)));
        }
        if ($itemIds === []) {
            Session::flash('error', Translator::trans('irm.messages.bulk_select_required'));
            Response::redirect('/irm/certification/' . $campaignId);
            return;
        }

        $commentRaw = trim((string) $request->input('comment', ''));
        $comment = $commentRaw !== '' ? $commentRaw : null;

        $processed = 0;
        $skipped = 0;
        foreach ($itemIds as $itemId) {
            try {
                $this->irmService->decideCertificationItem(new DecideCertificationItemDto(
                    campaignId: $campaignId,
                    itemId:     $itemId,
                    reviewerId: $currentUserId,
                    decision:   $decision,
                    comment:    $comment,
                    ipAddress:  $request->ip(),
                    userAgent:  $request->userAgent(),
                ));
                $processed++;
            } catch (Throwable) {
                $skipped++;
            }
        }

        if ($processed > 0) {
            Session::flash('success', Translator::trans('irm.messages.bulk_decided', [
                'processed' => $processed,
                'skipped'   => $skipped,
            ]));
        } else {
            Session::flash('error', Translator::trans('irm.messages.bulk_none_processed'));
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    public function store(Request $request): void
    {
        $ciId = (int) $request->input('ci_id', 0);
        $reviewerId = (int) $request->input('reviewer_id', 0);
        $name = (string) $request->input('name', '');
        $deadline = (string) $request->input('deadline', '');

        $typeRaw = (string) $request->input('campaign_type', 'soll_soll');
        $campaignType = IrmCampaignType::tryFrom($typeRaw) ?? IrmCampaignType::SOLL_SOLL;

        $snapshotIdRaw = $request->input('target_snapshot_id');
        $targetSnapshotId = ($snapshotIdRaw !== null && $snapshotIdRaw !== '' && (int) $snapshotIdRaw > 0)
            ? (int) $snapshotIdRaw
            : null;

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $dto = new CreateCertificationCampaignDto(
            name:             $name,
            ciId:             $ciId,
            reviewerId:       $reviewerId,
            deadline:         $deadline,
            campaignType:     $campaignType,
            targetSnapshotId: $targetSnapshotId,
        );

        try {
            $campaign = $this->irmService->createCampaign(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.campaign_started', ['name' => $campaign->name]));
            Response::redirect('/irm/certification/' . $campaign->id);
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification');
    }

    public function decide(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $itemId = (int) $request->input('item_id', 0);
        $decisionRaw = (string) $request->input('decision', '');
        $comment = $request->input('comment') ? (string) $request->input('comment') : null;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $decision = IrmDecision::tryFrom($decisionRaw);
        if ($decision === null) {
            Session::flash('error', Translator::trans('irm.messages.invalid_decision'));
            Response::redirect('/irm/certification/' . $campaignId);
            return;
        }

        $dto = new DecideCertificationItemDto(
            campaignId: $campaignId,
            itemId:     $itemId,
            reviewerId: $currentUserId,
            decision:   $decision,
            comment:    $comment,
            ipAddress:  $request->ip(),
            userAgent:  $request->userAgent(),
        );

        try {
            $this->irmService->decideCertificationItem($dto);
            if ($decision === IrmDecision::PENDING) {
                Session::flash('success', Translator::trans('irm.messages.decision_reset'));
            } else {
                Session::flash('success', Translator::trans('irm.messages.decision_recorded', ['decision' => $decision->label()]));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    public function regularize(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $itemId = (int) $request->input('item_id', 0);
        $validUntil = $request->input('valid_until') ? trim((string) $request->input('valid_until')) : null;
        if ($validUntil === '') {
            $validUntil = null;
        }
        $justification = trim((string) $request->input('justification', ''));
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $dto = new RegularizeCertificationItemDto(
            campaignId:    $campaignId,
            itemId:        $itemId,
            reviewerId:    $currentUserId,
            validUntil:    $validUntil,
            justification: $justification,
            ipAddress:     $request->ip(),
            userAgent:     $request->userAgent(),
        );

        try {
            $this->irmService->regularizeCertificationItem($dto);
            Session::flash('success', Translator::trans('irm.messages.entitlement_regularized'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }
}
