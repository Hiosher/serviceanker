<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\SaveUserDeputyDto;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;
use App\Services\UserDeputyService;

/**
 * Web-Controller zur Verwaltung von Genehmigungs-Stellvertretern im Benutzerprofil (F-039).
 */
final readonly class ProfileDeputyController
{
    public function __construct(
        private UserRepository $userRepository,
        private UserDeputyService $deputyService,
    ) {}

    public function index(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            Session::flash('error', Translator::trans('portal.messages.profile_load_failed'));
            Response::redirect('/');
            return;
        }

        $myDeputies = $this->deputyService->getDeputiesForUser($userId);
        $representedByMe = $this->deputyService->getPrincipalsForDeputy($userId);
        $allActiveUsers = $this->userRepository->findAllActive();

        // Eigenen Benutzer aus der Auswahl möglicher Stellvertreter filtern
        $assignableUsers = array_values(array_filter(
            $allActiveUsers,
            static fn($u) => $u->id !== $userId
        ));

        View::render('profile/deputies', [
            'pageTitle'       => Translator::trans('portal.page_titles.profile_deputies'),
            'user'            => $user,
            'myDeputies'      => $myDeputies,
            'representedByMe' => $representedByMe,
            'assignableUsers' => $assignableUsers,
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $deputyUserId = (int) $request->input('deputy_user_id', 0);
        $validFrom = trim((string) $request->input('valid_from', ''));
        $validUntil = trim((string) $request->input('valid_until', ''));

        if ($deputyUserId <= 0) {
            Session::flash('error', Translator::trans('portal.messages.deputy_select_valid'));
            Response::redirect('/profile/deputies');
            return;
        }

        try {
            $dto = new SaveUserDeputyDto(
                userId:       $userId,
                deputyUserId: $deputyUserId,
                validFrom:    $validFrom !== '' ? $validFrom : null,
                validUntil:   $validUntil !== '' ? $validUntil : null,
                isActive:     true,
            );

            $this->deputyService->addDeputy(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', Translator::trans('portal.messages.deputy_added'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/profile/deputies');
    }

    public function toggle(Request $request, string $id): void
    {
        $userId = (int) Session::get('user_id', 0);
        $deputyId = (int) $id;

        try {
            $this->deputyService->toggleDeputy(
                id:          $deputyId,
                userId:      $userId,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );
            Session::flash('success', Translator::trans('portal.messages.deputy_toggled'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/profile/deputies');
    }

    public function delete(Request $request, string $id): void
    {
        $userId = (int) Session::get('user_id', 0);
        $deputyId = (int) $id;

        try {
            $this->deputyService->deleteDeputy(
                id:          $deputyId,
                userId:      $userId,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );
            Session::flash('success', Translator::trans('portal.messages.deputy_deleted'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/profile/deputies');
    }
}

