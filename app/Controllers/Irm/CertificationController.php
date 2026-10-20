<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\DecideCertificationItemDto;
use App\Enums\IrmDecision;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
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
    ) {}

    public function index(Request $request): void
    {
        $campaigns = $this->irmRepository->findAllCampaigns();
        $cis = $this->cmdbRepository->findAll();
        $users = $this->userRepository->findAll();

        View::render('irm/certification_index', [
            'campaigns' => $campaigns,
            'cis'       => $cis,
            'users'     => $users,
            'pageTitle' => 'Rezertifizierungskampagnen (Access Reviews) – IRM',
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            Session::flash('error', "Kampagne #{$campaignId} nicht gefunden.");
            Response::redirect('/irm/certification');
            return;
        }

        $items = $this->irmRepository->findCertificationItems($campaignId);
        $currentUserId = (int) Session::get('user_id', 1);

        View::render('irm/certification_show', [
            'campaign'      => $campaign,
            'items'         => $items,
            'currentUserId' => $currentUserId,
            'pageTitle'     => "Access Review: {$campaign->name} ({$campaign->ciName})",
        ]);
    }

    public function store(Request $request): void
    {
        $ciId = (int) $request->input('ci_id', 0);
        $reviewerId = (int) $request->input('reviewer_id', 0);
        $name = (string) $request->input('name', '');
        $deadline = (string) $request->input('deadline', '');

        $actorUserId = (int) Session::get('user_id', 1);

        $dto = new CreateCertificationCampaignDto(
            name:       $name,
            ciId:       $ciId,
            reviewerId: $reviewerId,
            deadline:   $deadline,
        );

        try {
            $campaign = $this->irmService->createCampaign(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', "Rezertifizierungskampagne '{$campaign->name}' erfolgreich gestartet.");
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
        $currentUserId = (int) Session::get('user_id', 1);

        $decision = IrmDecision::tryFrom($decisionRaw);
        if ($decision === null) {
            Session::flash('error', 'Ungültige Entscheidung.');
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
            Session::flash('success', 'Entscheidung erfolgreich gespeichert.');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }
}
