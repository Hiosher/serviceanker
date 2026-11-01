<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;
use App\Services\TotpService;

final readonly class ProfileMfaController
{
    public function __construct(
        private UserRepository $userRepository,
        private TotpService $totpService,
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

        $password = (string) $request->input('password', '');
        if ($user->authSource === 'local' && !password_verify($password, $user->passwordHash)) {
            Session::flash('error', 'Das eingegebene Kennwort ist ungültig.');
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

        $plainRecoveryCodes = $this->totpService->generateRecoveryCodes();
        $hashedCodes = array_map(fn(string $c): string => $this->totpService->hashRecoveryCode($c), $plainRecoveryCodes);
        $json = json_encode($hashedCodes, JSON_THROW_ON_ERROR);

        $this->userRepository->updateTotp($userId, $user->totpSecretEncrypted, true, $json);

        Session::set('new_recovery_codes', $plainRecoveryCodes);
        Session::flash('success', 'Neue Notfall-Wiederherstellungscodes wurden generiert. Bitte sicher aufbewahren.');
        Response::redirect('/profile/mfa');
    }
}

