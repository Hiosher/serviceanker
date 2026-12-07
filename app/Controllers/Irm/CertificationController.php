<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\DecideCertificationItemDto;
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
        $campaigns = $this->irmRepository->findAllCampaigns();
        $cis = $this->cmdbRepository->findAll();
        $users = $this->userRepository->findAll();

        $snapshots = [];
        if ($this->targetSystemRepository !== null) {
            $snapshots = $this->targetSystemRepository->findSnapshots();
        }

        View::render('irm/certification_index', [
            'campaigns' => $campaigns,
            'cis'       => $cis,
            'users'     => $users,
            'snapshots' => $snapshots,
            'pageTitle' => Translator::trans('irm.page_titles.certification_index'),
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
        $baseRole = (string) Session::get('base_role', Session::get('role_slug', 'requester'));
        $canViewAny = in_array($baseRole, ['admin', 'revisor'], true)
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.audit.manage');
        if ($currentUserId <= 0 || (!$canViewAny && $campaign->reviewerId !== $currentUserId)) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        View::render('irm/certification_show', [
            'campaign'      => $campaign,
            'items'         => $items,
            'currentUserId' => $currentUserId,
            'pageTitle'     => Translator::trans('irm.page_titles.certification_show', [
                'name' => $campaign->name,
                'ci'   => (string) ($campaign->ciName ?? ''),
            ]),
        ]);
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
