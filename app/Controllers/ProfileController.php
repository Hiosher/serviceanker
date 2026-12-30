<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\ChangePasswordDto;
use App\DTOs\UpdateUserLocationDto;
use App\Enums\SystemModule;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Middleware\AuthMiddleware;
use App\Repositories\UserRepository;
use App\Services\CiAssignmentService;
use App\Services\LocationService;
use App\Services\ModuleManagementService;
use App\Services\UserService;

final readonly class ProfileController
{
    public function __construct(
        private UserRepository $userRepository,
        private UserService $userService,
    ) {}

    public function show(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            Session::flash('error', Translator::trans('portal.messages.profile_load_failed'));
            Response::redirect('/');
        }

        $activeLocations = [];
        $assignedCis = [];
        $isCmdbEnabled = false;
        $isTicketingEnabled = false;
        try {
            $pdo = Database::getConnection();
            $activeLocations = (new LocationService($pdo))->listTree(onlyActive: true, includeUsageCounts: false);
            $modService = new ModuleManagementService();
            $isCmdbEnabled = $modService->isEnabled(SystemModule::CMDB);
            $isTicketingEnabled = $modService->isEnabled(SystemModule::TICKETING);
            if ($isCmdbEnabled) {
                $assignedCis = (new CiAssignmentService($pdo))->getActiveAssignedCisForUser($user->id);
            }
        } catch (\Throwable) {
            // Tolerant bei Minimal-Testumgebungen
        }

        View::render('profile/index', [
            'pageTitle'          => Translator::trans('portal.page_titles.profile'),
            'user'               => $user,
            'activeLocations'    => $activeLocations,
            'assignedCis'        => $assignedCis,
            'isCmdbEnabled'      => $isCmdbEnabled,
            'isTicketingEnabled' => $isTicketingEnabled,
            'isRevisor'          => Session::isReadOnlyRevisor(),
        ]);
    }

    public function updateLocation(Request $request): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        $userId = (int) Session::get('user_id', 0);
        $locRaw = $request->input('location_id');
        $locationId = ($locRaw !== null && $locRaw !== '' && is_numeric($locRaw) && (int) $locRaw > 0)
            ? (int) $locRaw
            : null;

        try {
            $this->userService->updateSelfLocation(new UpdateUserLocationDto(
                userId:      $userId,
                locationId:  $locationId,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            ));
            Session::flash('success', Translator::trans(
                $locationId !== null ? 'portal.messages.profile_location_updated' : 'portal.messages.profile_location_cleared'
            ));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/profile');
    }

    public function updatePassword(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $dto = new ChangePasswordDto(
            userId:                  $userId,
            currentPassword:         (string) $request->input('current_password', ''),
            newPassword:             (string) $request->input('new_password', ''),
            newPasswordConfirmation: (string) $request->input('new_password_confirmation', ''),
            actorUserId:             $userId,
            ipAddress:               $request->ip(),
            userAgent:               $request->userAgent(),
        );

        try {
            $this->userService->changePassword($dto);
            Session::regenerate();
            Session::set('must_change_password', false);
            $reloaded = $this->userRepository->findById($userId);
            if ($reloaded !== null) {
                Session::set('auth_password_sig', hash('sha256', $reloaded->passwordHash));
            }
            Session::flash('success', Translator::trans('portal.messages.profile_password_updated'));
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/profile'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/profile');
        }
    }
}
