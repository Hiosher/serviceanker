<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Exceptions\ValidationException;
use App\Repositories\OidcConfigRepository;
use App\Repositories\UserRepository;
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
            Session::flash('error', 'Benutzerkonto konnte nicht gefunden werden.');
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
            $secret = $this->totpService->generateSecret();
            Session::set('temp_mfa_secret', $secret);

            $otpUri = $this->totpService->generateOtpAuthUri($user->username, $secret);
            $qrSvg  = $this->totpService->generateQrCodeSvg($otpUri, 4, 2);
        }

        View::render('profile/mfa', [
            'pageTitle'           => 'Multi-Faktor-Authentifizierung (TOTP) – ServiceAnker',
            'user'                => $user,
            'isTotpEnabled'       => $user->totpEnabled,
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
            Session::flash('error', 'Die Einrichtungssitzung ist abgelaufen. Bitte erneut versuchen.');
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
            Session::flash('success', 'Zwei-Faktor-Authentifizierung (TOTP) wurde erfolgreich aktiviert!');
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
            Session::flash('error', 'Dein Konto ist wegen zu vieler Fehlversuche vorübergehend gesperrt.');
            Response::redirect('/profile/mfa');
        }

        // Rollenbasierte MFA-Pflicht darf nicht durch den Benutzer deaktiviert werden
        $oidcConfig = $this->oidcConfigRepository?->get();
        if ($oidcConfig !== null && in_array($user->role->value, $oidcConfig->enforceMfaRoles, true)) {
            Session::flash('error', 'Für deine Rolle ist die Zwei-Faktor-Authentifizierung verpflichtend vorgeschrieben und kann nicht deaktiviert werden.');
            Response::redirect('/profile/mfa');
        }

        $password = (string) $request->input('password', '');
        if ($user->authSource === 'local' && !password_verify($password, $user->passwordHash)) {
            $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            Session::flash('error', 'Das eingegebene Kennwort ist ungültig.');
            Response::redirect('/profile/mfa');
        }

        $code = trim((string) $request->input('code', ''));
        if ($code === '' || !$this->totpService->verifyLoginTotp($user, $code, $request->ip(), $request->userAgent())) {
            $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            if ($locked) {
                Session::destroy();
                Session::start();
                Session::flash('error', 'Zu viele ungültige MFA-Versuche. Das Konto wurde vorübergehend gesperrt.');
                Response::redirect('/login');
            }
            Session::flash('error', 'Ungültiger Authenticator- oder Notfall-Code zur Bestätigung.');
            Response::redirect('/profile/mfa');
        }

        $this->totpService->disableTotp(
            userId:      $userId,
            actorUserId: $userId,
            ipAddress:   $request->ip(),
            userAgent:   $request->userAgent(),
        );

        Session::flash('info', 'Die Zwei-Faktor-Authentifizierung wurde deaktiviert.');
        Response::redirect('/profile/mfa');
    }

    public function regenerateRecoveryCodes(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $user = $this->userRepository->findById($userId);

        if ($user === null || !$user->totpEnabled || empty($user->totpSecretEncrypted)) {
            Session::flash('error', 'TOTP ist nicht aktiv.');
            Response::redirect('/profile/mfa');
        }

        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($user->isLocked($nowUtc)) {
            Session::flash('error', 'Dein Konto ist wegen zu vieler Fehlversuche vorübergehend gesperrt.');
            Response::redirect('/profile/mfa');
        }

        $password = (string) $request->input('password', '');
        if ($user->authSource === 'local' && !password_verify($password, $user->passwordHash)) {
            $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            Session::flash('error', 'Das eingegebene Kennwort ist ungültig.');
            Response::redirect('/profile/mfa');
        }

        $code = trim((string) $request->input('code', ''));
        if ($code === '' || !$this->totpService->verifyLoginTotp($user, $code, $request->ip(), $request->userAgent())) {
            $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            if ($locked) {
                Session::destroy();
                Session::start();
                Session::flash('error', 'Zu viele ungültige MFA-Versuche. Das Konto wurde vorübergehend gesperrt.');
                Response::redirect('/login');
            }
            Session::flash('error', 'Ungültiger 6-stelliger Bestätigungscode.');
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
            Session::flash('success', 'Neue Notfall-Wiederherstellungscodes wurden generiert. Bitte sicher aufbewahren.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/profile/mfa');
    }
}

