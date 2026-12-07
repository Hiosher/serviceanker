<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\ChangePasswordDto;
use App\Exceptions\ValidationException;
use App\Middleware\AuthMiddleware;
use App\Repositories\UserRepository;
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

        View::render('profile/index', [
            'pageTitle' => Translator::trans('portal.page_titles.profile'),
            'user'      => $user,
        ]);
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
