<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\Exceptions\ValidationException;
use App\Repositories\OidcConfigRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\TotpService;

final readonly class ProfileMfaController
{
    public function __construct(
        private UserRepository $userRepository,
        private TotpService $totpService,
        private ?OidcConfigRepository $oidcConfigRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            Session::flash('error', Translator::trans('portal.messages.profile_account_not_found'));
            Response::redirect('/profile');
        }

        $newRecoveryCodes = Session::get('new_recovery_codes');
        if (is_array($newRecoveryCodes)) {
            Session::remove('new_recovery_codes');
        } else {
            $newRecoveryCodes = null;
        }

        $remainingCodesCount = 0;
        if ($user->totpEnabled && !empty($user->totpRecoveryCodesHash)) {
            $decoded = json_decode($user->totpRecoveryCodesHash, true);
            if (is_array($decoded)) {
                $remainingCodesCount = count($decoded);
            }
        }

        $secret = null;
        $qrSvg = null;

        if (!$user->totpEnabled) {
            // Bestehendes Setup-Secret der laufenden Session beibehalten, damit Tippfehler die gescannte App nicht entwerten (F-092)
            $existingSecret = trim((string) Session::get('temp_mfa_secret', ''));
            $secret = $existingSecret !== '' ? $existingSecret : $this->totpService->generateSecret();
            Session::set('temp_mfa_secret', $secret);

            $otpUri = $this->totpService->generateOtpAuthUri($user->username, $secret);
            $qrSvg  = $this->totpService->generateQrCodeSvg($otpUri, 4, 2);
        }

        $oidcConfig = $this->oidcConfigRepository?->get();
        $isMfaEnforced = $oidcConfig !== null && in_array($user->roleSlug, $oidcConfig->enforceMfaRoles, true);

        View::render('profile/mfa', [
            'pageTitle'           => Translator::trans('portal.page_titles.profile_mfa'),
            'user'                => $user,
            'isTotpEnabled'       => $user->totpEnabled,
            'isMfaEnforced'       => $isMfaEnforced,
            'secret'              => $secret,
            'qrSvg'               => $qrSvg,
            'newRecoveryCodes'    => $newRecoveryCodes,
            'remainingCodesCount' => $remainingCodesCount,
        ]);
    }

    public function enable(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $tempSecret = (string) Session::get('temp_mfa_secret', '');
        $code = (string) $request->input('code', '');

        if ($tempSecret === '') {
            Session::flash('error', Translator::trans('portal.messages.mfa_session_expired'));
            Response::redirect('/profile/mfa');
        }

        try {
            $recoveryCodes = $this->totpService->enableTotp(
                userId:           $userId,
                secret:           $tempSecret,
                confirmationCode: $code,
                actorUserId:      $userId,
                ipAddress:        $request->ip(),
                userAgent:        $request->userAgent(),
            );

            Session::remove('temp_mfa_secret');
            Session::set('new_recovery_codes', $recoveryCodes);
            Session::flash('success', Translator::trans('portal.messages.mfa_enabled'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/profile/mfa');
    }

    public function disable(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $user = $this->userRepository->findById($userId);

        if ($user === null || !$user->totpEnabled) {
            Response::redirect('/profile/mfa');
        }

        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($user->isLocked($nowUtc)) {
            Session::flash('error', Translator::trans('portal.messages.mfa_account_locked'));
            Response::redirect('/profile/mfa');
        }

        // Rollenbasierte MFA-Pflicht (auf Basis des echten Rollen-Slugs) darf nicht durch den Benutzer deaktiviert werden
        $oidcConfig = $this->oidcConfigRepository?->get();
        if ($oidcConfig !== null && in_array($user->roleSlug, $oidcConfig->enforceMfaRoles, true)) {
            Session::flash('error', Translator::trans('portal.messages.mfa_role_enforced'));
            Response::redirect('/profile/mfa');
        }

        $password = (string) $request->input('password', '');
        if ($user->authSource === 'local' && (strlen($password) > AuthService::MAX_PASSWORD_BYTES || !password_verify($password, $user->passwordHash))) {
            $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            if ($locked) {
                Session::destroy();
                Session::start();
                Session::flash('error', Translator::trans('portal.messages.mfa_too_many_attempts'));
                Response::redirect('/login');
            }
            Session::flash('error', Translator::trans('portal.messages.mfa_invalid_password'));
            Response::redirect('/profile/mfa');
        }

        $code = trim((string) $request->input('code', ''));
        if ($code === '' || !$this->totpService->verifyLoginTotp($user, $code, $request->ip(), $request->userAgent())) {
            $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            if ($locked) {
                Session::destroy();
                Session::start();
                Session::flash('error', Translator::trans('portal.messages.mfa_too_many_attempts'));
                Response::redirect('/login');
            }
            Session::flash('error', Translator::trans('portal.messages.mfa_invalid_code_confirm'));
            Response::redirect('/profile/mfa');
        }

        $this->totpService->disableTotp(
            userId:      $userId,
            actorUserId: $userId,
            ipAddress:   $request->ip(),
            userAgent:   $request->userAgent(),
        );

        Session::flash('info', Translator::trans('portal.messages.mfa_disabled'));
        Response::redirect('/profile/mfa');
    }

    public function regenerateRecoveryCodes(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $user = $this->userRepository->findById($userId);

        if ($user === null || !$user->totpEnabled || empty($user->totpSecretEncrypted)) {
            Session::flash('error', Translator::trans('portal.messages.mfa_not_active'));
            Response::redirect('/profile/mfa');
        }

        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($user->isLocked($nowUtc)) {
            Session::flash('error', Translator::trans('portal.messages.mfa_account_locked'));
            Response::redirect('/profile/mfa');
        }

        $password = (string) $request->input('password', '');
        if ($user->authSource === 'local' && (strlen($password) > AuthService::MAX_PASSWORD_BYTES || !password_verify($password, $user->passwordHash))) {
            $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            if ($locked) {
                Session::destroy();
                Session::start();
                Session::flash('error', Translator::trans('portal.messages.mfa_too_many_attempts'));
                Response::redirect('/login');
            }
            Session::flash('error', Translator::trans('portal.messages.mfa_invalid_password'));
            Response::redirect('/profile/mfa');
        }

        $code = trim((string) $request->input('code', ''));
        if ($code === '' || !$this->totpService->verifyLoginTotp($user, $code, $request->ip(), $request->userAgent())) {
            $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            if ($locked) {
                Session::destroy();
                Session::start();
                Session::flash('error', Translator::trans('portal.messages.mfa_too_many_attempts'));
                Response::redirect('/login');
            }
            Session::flash('error', Translator::trans('portal.messages.mfa_invalid_6digit'));
            Response::redirect('/profile/mfa');
        }

        try {
            $plainRecoveryCodes = $this->totpService->regenerateRecoveryCodes(
                userId:      $userId,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::set('new_recovery_codes', $plainRecoveryCodes);
            Session::flash('success', Translator::trans('portal.messages.mfa_recovery_regenerated'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/profile/mfa');
    }
}

