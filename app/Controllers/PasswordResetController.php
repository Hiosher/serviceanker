<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Exceptions\ValidationException;
use App\Services\PasswordResetService;

final readonly class PasswordResetController
{
    public function __construct(
        private PasswordResetService $passwordResetService,
    ) {}

    public function showForgotPassword(Request $request): void
    {
        if (Session::has('user_id')) {
            Response::redirect('/');
        }

        View::render('auth/forgot_password', [
            'pageTitle' => 'Kennwort vergessen – ServiceAnker ITSM',
        ], 'layouts/guest');
    }

    public function sendForgotPassword(Request $request): void
    {
        $identifier = (string) $request->input('identifier', '');

        $this->passwordResetService->requestSelfServiceReset(
            identifier: $identifier,
            ipAddress:  $request->ip(),
            userAgent:  $request->userAgent(),
        );

        Session::flash(
            'info',
            'Falls ein passendes lokales Benutzerkonto existiert, wurde eine E-Mail mit einem Link zum Zurücksetzen des Kennworts versendet.'
        );
        Response::redirect('/login');
    }

    public function showResetPassword(Request $request, string $token): void
    {
        if (Session::has('user_id')) {
            Response::redirect('/');
        }

        try {
            $verified = $this->passwordResetService->verifyToken($token);
            View::render('auth/reset_password', [
                'pageTitle' => 'Neues Kennwort festlegen – ServiceAnker ITSM',
                'token'     => $token,
                'user'      => $verified['user'],
            ], 'layouts/guest');
        } catch (ValidationException $e) {
            View::render('auth/reset_invalid', [
                'pageTitle' => 'Kennwort-Reset ungültig – ServiceAnker ITSM',
                'title'     => 'Kennwort-Reset nicht möglich',
                'message'   => $e->getMessage(),
            ], 'layouts/guest');
        }
    }

    public function submitResetPassword(Request $request, string $token): void
    {
        $password = (string) $request->input('password', '');
        $passwordConfirmation = (string) $request->input('password_confirmation', '');

        try {
            $this->passwordResetService->resetPassword(
                rawToken:             $token,
                newPassword:          $password,
                passwordConfirmation: $passwordConfirmation,
                ipAddress:            $request->ip(),
                userAgent:            $request->userAgent(),
            );

            Session::flash(
                'success',
                'Dein Kennwort wurde erfolgreich aktualisiert. Du kannst dich jetzt mit deinem neuen Kennwort anmelden.'
            );
            Response::redirect('/login');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/password-reset/' . urlencode($token));
        }
    }
}
