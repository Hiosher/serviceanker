<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\LoginRequestDto;
use App\Exceptions\ValidationException;
use App\Services\AuthService;

final readonly class AuthController
{
    public function __construct(
        private AuthService $authService,
    ) {}

    public function showLogin(Request $request): void
    {
        if (Session::has('user_id')) {
            Response::redirect('/');
        }

        View::render('auth/login', [
            'pageTitle' => 'Anmeldung – ServiceAnker ITSM',
        ], 'layouts/guest');
    }

    public function login(Request $request): void
    {
        $dto = new LoginRequestDto(
            identifier: (string) $request->input('identifier', ''),
            password:   (string) $request->input('password', ''),
            ipAddress:  $request->ip(),
            userAgent:  $request->userAgent(),
        );

        try {
            $result = $this->authService->authenticate($dto);
            $user   = $result['user'];

            Session::regenerate();
            Session::set('user_id', $user->id);
            Session::set('role_slug', $user->role->value);
            Session::set('permissions', $result['permissions']);
            Session::set('user', [
                'id'         => $user->id,
                'username'   => $user->username,
                'email'      => $user->email,
                'full_name'  => $user->fullName(),
                'role_slug'  => $user->role->value,
                'role_label' => $user->role->label(),
                'department' => $user->department,
            ]);

            if ($user->mustChangePassword) {
                Session::flash('warning', "Willkommen, {$user->fullName()}! Für Ihr Benutzerkonto ist eine Kennwortänderung erforderlich. Bitte vergeben Sie ein neues Kennwort.");
                Response::redirect('/profile');
            }

            Session::flash('success', "Willkommen zurück, {$user->fullName()} ({$user->role->label()})!");
            Response::redirect('/');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/login');
        }
    }

    public function logout(Request $request): void
    {
        $userId = Session::get('user_id');
        if (is_int($userId)) {
            $this->authService->recordLogout($userId, $request->ip(), $request->userAgent());
        }

        Session::destroy();
        Session::start();
        Session::flash('info', 'Sie wurden erfolgreich abgemeldet.');
        Response::redirect('/login');
    }
}
