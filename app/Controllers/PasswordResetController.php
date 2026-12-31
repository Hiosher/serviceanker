<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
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
            'pageTitle' => Translator::trans('auth.controller.forgot_page_title'),
        ], 'layouts/guest');
    }

    public function sendForgotPassword(Request $request): void
    {
        $limit = RateLimiter::attempt('auth_forgot_password', $request->ip(), maxAttempts: 5, windowSeconds: 900, failClosed: true);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Session::flash('error', Translator::trans('auth.controller.rate_limited'));
            Response::redirect('/password-reset');
        }

        $identifier = (string) $request->input('identifier', '');

        $this->passwordResetService->requestSelfServiceReset(
            identifier: $identifier,
            ipAddress:  $request->ip(),
            userAgent:  $request->userAgent(),
        );

        Session::flash(
            'info',
            Translator::trans('auth.controller.forgot_password_sent')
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
                'pageTitle' => Translator::trans('auth.controller.reset_page_title'),
                'token'     => $token,
                'user'      => $verified['user'],
            ], 'layouts/guest');
        } catch (ValidationException $e) {
            View::render('auth/reset_invalid', [
                'pageTitle' => Translator::trans('auth.controller.reset_invalid_page_title'),
                'title'     => Translator::trans('auth.controller.reset_invalid_title'),
                'message'   => $e->getMessage(),
            ], 'layouts/guest');
        }
    }

    public function submitResetPassword(Request $request, string $token): void
    {
        $limit = RateLimiter::attempt('auth_reset_password', $request->ip(), maxAttempts: 10, windowSeconds: 900, failClosed: true);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Session::flash('error', Translator::trans('auth.controller.rate_limited'));
            Response::redirect('/password-reset/' . urlencode($token));
            return;
        }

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
                Translator::trans('auth.controller.password_reset_success')
            );
            Response::redirect('/login');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/password-reset/' . urlencode($token));
        }
    }
}
