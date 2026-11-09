<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\LoginRequestDto;
use App\DTOs\OidcCallbackDto;
use App\Exceptions\ValidationException;
use App\Middleware\AuthMiddleware;
use App\Repositories\OidcConfigRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\OidcAuthService;
use App\Services\TotpService;
use Throwable;

final readonly class AuthController
{
    public function __construct(
        private AuthService $authService,
        private ?UserRepository $userRepository = null,
        private ?TotpService $totpService = null,
        private ?OidcAuthService $oidcAuthService = null,
        private ?OidcConfigRepository $oidcConfigRepository = null,
    ) {}

    public function showLogin(Request $request): void
    {
        if (Session::has('user_id')) {
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/'));
        }

        $returnTo = (string) ($request->query('return_to') ?? $request->query('redirect') ?? '');
        if ($returnTo !== '' && !Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY) && AuthMiddleware::isSafeRedirectUrl($returnTo)) {
            Session::set(AuthMiddleware::INTENDED_URL_SESSION_KEY, $returnTo);
        }

        $oidcConfig = $this->oidcConfigRepository?->get();
        $oidcEnabled = $oidcConfig !== null && $oidcConfig->isEnabled;
        $oidcProviderName = $oidcConfig?->providerName ?? 'Enterprise SSO';

        View::render('auth/login', [
            'pageTitle'        => 'Anmeldung – ServiceAnker ITSM',
            'oidcEnabled'      => $oidcEnabled,
            'oidcProviderName' => $oidcProviderName,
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

            if (!empty($result['mfa_required'])) {
                Session::set('mfa_pending_user_id', $user->id);
                Response::redirect('/auth/mfa');
            }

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
                Session::flash('warning', "Willkommen, {$user->fullName()}! Für dein Benutzerkonto ist eine Kennwortänderung erforderlich. Bitte vergib ein neues Kennwort.");
                Response::redirect('/profile');
            }

            Session::flash('success', "Willkommen zurück, {$user->fullName()} ({$user->role->label()})!");
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/login');
        }
    }

    public function showMfaChallenge(Request $request): void
    {
        $userId = (int) Session::get('mfa_pending_user_id', 0);
        if ($userId <= 0 || $this->userRepository === null) {
            Response::redirect('/login');
        }

        $user = $this->userRepository->findById($userId);
        if ($user === null || !$user->isActive) {
            Session::remove('mfa_pending_user_id');
            Response::redirect('/login');
        }

        if ($user->totpEnabled) {
            View::render('auth/mfa', [
                'pageTitle' => 'Zwei-Faktor-Authentifizierung – ServiceAnker',
                'isSetup'   => false,
                'user'      => $user,
            ], 'layouts/guest');
            return;
        }

        // Benutzer hat MFA-Zwang durch Rolle, aber noch kein TOTP eingerichtet
        if ($this->totpService === null) {
            throw new \RuntimeException('TotpService nicht initialisiert.');
        }

        $secret = $this->totpService->generateSecret();
        Session::set('temp_mfa_secret', $secret);

        $otpUri = $this->totpService->generateOtpAuthUri($user->username, $secret);
        $qrSvg  = $this->totpService->generateQrCodeSvg($otpUri, 4, 2);

        View::render('auth/mfa', [
            'pageTitle' => 'Zwei-Faktor-Authentifizierung einrichten – ServiceAnker',
            'isSetup'   => true,
            'user'      => $user,
            'secret'    => $secret,
            'qrSvg'     => $qrSvg,
        ], 'layouts/guest');
    }

    public function verifyMfaChallenge(Request $request): void
    {
        $userId = (int) Session::get('mfa_pending_user_id', 0);
        if ($userId <= 0 || $this->userRepository === null || $this->totpService === null) {
            Response::redirect('/login');
        }

        $user = $this->userRepository->findById($userId);
        if ($user === null || !$user->isActive) {
            Session::remove('mfa_pending_user_id');
            Response::redirect('/login');
        }

        $code = (string) $request->input('code', '');

        if ($user->totpEnabled) {
            $valid = $this->totpService->verifyLoginTotp($user, $code, $request->ip(), $request->userAgent());
            if (!$valid) {
                Session::flash('error', 'Ungültiger Einmalkennwort- oder Wiederherstellungscode.');
                Response::redirect('/auth/mfa');
            }

            Session::regenerate();
            Session::remove('mfa_pending_user_id');
            Session::set('user_id', $user->id);
            Session::set('role_slug', $user->role->value);
            Session::set('permissions', $this->userRepository->findPermissionSlugsByRoleId($user->roleId));
            Session::set('user', [
                'id'         => $user->id,
                'username'   => $user->username,
                'email'      => $user->email,
                'full_name'  => $user->fullName(),
                'role_slug'  => $user->role->value,
                'role_label' => $user->role->label(),
                'department' => $user->department,
            ]);

            Session::flash('success', "Willkommen zurück, {$user->fullName()}!");
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/'));
        }

        // Setup abschließen für erzwungene Rolle
        $tempSecret = (string) Session::get('temp_mfa_secret', '');
        if ($tempSecret === '') {
            Response::redirect('/auth/mfa');
        }

        try {
            $recoveryCodes = $this->totpService->enableTotp(
                $user->id,
                $tempSecret,
                $code,
                $user->id,
                $request->ip(),
                $request->userAgent()
            );

            Session::regenerate();
            Session::remove('mfa_pending_user_id');
            Session::remove('temp_mfa_secret');
            Session::set('user_id', $user->id);
            Session::set('role_slug', $user->role->value);
            Session::set('permissions', $this->userRepository->findPermissionSlugsByRoleId($user->roleId));
            Session::set('user', [
                'id'         => $user->id,
                'username'   => $user->username,
                'email'      => $user->email,
                'full_name'  => $user->fullName(),
                'role_slug'  => $user->role->value,
                'role_label' => $user->role->label(),
                'department' => $user->department,
            ]);
            Session::set('new_recovery_codes', $recoveryCodes);
            Session::flash('success', 'Zwei-Faktor-Authentifizierung wurde erfolgreich aktiviert!');
            Response::redirect('/profile/mfa');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/auth/mfa');
        }
    }

    public function oidcRedirect(Request $request): void
    {
        $config = $this->oidcConfigRepository?->get();
        if ($config === null || !$config->isEnabled || $this->oidcAuthService === null) {
            Session::flash('error', 'OpenID Connect Single Sign-On ist derzeit nicht aktiviert.');
            Response::redirect('/login');
        }

        try {
            $pkce = $this->oidcAuthService->generatePkce();
            Session::set('oidc_state', $pkce['state']);
            Session::set('oidc_verifier', $pkce['code_verifier']);
            Session::set('oidc_nonce', $pkce['nonce']);

            $redirectUri = $this->resolveRedirectUri($request);
            $authUrl = $this->oidcAuthService->buildAuthorizationUrl(
                $config,
                $redirectUri,
                $pkce['state'],
                $pkce['code_challenge'],
                $pkce['nonce']
            );

            Response::redirect($authUrl);
        } catch (Throwable $e) {
            Session::flash('error', 'OIDC-Initialisierung fehlgeschlagen: ' . $e->getMessage());
            Response::redirect('/login');
        }
    }

    public function oidcCallback(Request $request): void
    {
        $config = $this->oidcConfigRepository?->get();
        if ($config === null || !$config->isEnabled || $this->oidcAuthService === null) {
            Session::flash('error', 'OpenID Connect Single Sign-On ist derzeit nicht aktiviert.');
            Response::redirect('/login');
        }

        $expectedState = (string) Session::get('oidc_state', '');
        $codeVerifier  = (string) Session::get('oidc_verifier', '');

        Session::remove('oidc_state');
        Session::remove('oidc_verifier');
        Session::remove('oidc_nonce');

        $error = $request->input('error');
        if ($error !== null) {
            $errorDesc = (string) $request->input('error_description', $error);
            Session::flash('error', "SSO-Anmeldung vom Identity-Provider abgelehnt: {$errorDesc}");
            Response::redirect('/login');
        }

        $code = (string) $request->input('code', '');
        $state = (string) $request->input('state', '');

        $dto = new OidcCallbackDto(
            code:         $code,
            state:        $state,
            sessionState: $request->input('session_state') ? (string) $request->input('session_state') : null,
            ipAddress:    $request->ip(),
            userAgent:    $request->userAgent(),
        );

        $redirectUri = $this->resolveRedirectUri($request);

        try {
            $result = $this->oidcAuthService->handleCallback(
                $config,
                $dto,
                $expectedState,
                $codeVerifier,
                $redirectUri
            );

            $user = $result['user'];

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

            Session::flash('success', "Willkommen, {$user->fullName()}! Erfolgreich angemeldet über {$config->providerName}.");
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/login');
        } catch (Throwable $e) {
            Session::flash('error', 'SSO-Authentifizierung fehlgeschlagen: ' . $e->getMessage());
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
        Session::flash('info', 'Du wurdest erfolgreich abgemeldet.');
        Response::redirect('/login');
    }

    private function resolveRedirectUri(Request $request): string
    {
        $scheme = $request->scheme();
        $host   = $request->host();
        return "{$scheme}://{$host}/auth/oidc/callback";
    }
}
