<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Crypto;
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
use DateTimeImmutable;
use DateTimeZone;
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
            'pageTitle'        => 'Anmeldung – ServiceAnker',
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
            Session::set('base_role', $user->role->value);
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

    private const OIDC_TX_COOKIE = 'SERVICEANKER_OIDC_TX';

    public function showMfaChallenge(Request $request): void
    {
        $userId = (int) Session::get('mfa_pending_user_id', 0);
        if ($userId <= 0 || $this->userRepository === null) {
            Response::redirect('/login');
        }

        $user = $this->userRepository->findById($userId);
        $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($user === null || !$user->isActive || $user->isAnonymized || $user->isLocked($nowUtc)) {
            Session::remove('mfa_pending_user_id');
            Session::remove('temp_mfa_secret');
            if ($user !== null && $user->isLocked($nowUtc)) {
                Session::flash('error', 'Das Konto ist wegen zu vieler Fehlversuche vorübergehend gesperrt.');
            }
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
        $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($user === null || !$user->isActive || $user->isAnonymized || $user->isLocked($nowUtc)) {
            Session::remove('mfa_pending_user_id');
            Session::remove('temp_mfa_secret');
            if ($user !== null && $user->isLocked($nowUtc)) {
                Session::flash('error', 'Das Konto ist wegen zu vieler Fehlversuche vorübergehend gesperrt. Bitte später erneut versuchen.');
            }
            Response::redirect('/login');
        }

        $code = (string) $request->input('code', '');

        if ($user->totpEnabled) {
            $valid = $this->totpService->verifyLoginTotp($user, $code, $request->ip(), $request->userAgent());
            if (!$valid) {
                $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
                if ($locked) {
                    Session::remove('mfa_pending_user_id');
                    Session::flash('error', 'Zu viele ungültige MFA-Versuche. Das Konto wurde vorübergehend gesperrt.');
                    Response::redirect('/login');
                }
                Session::flash('error', 'Ungültiger Einmalkennwort- oder Wiederherstellungscode.');
                Response::redirect('/auth/mfa');
            }

            $this->userRepository->recordSuccessfulLogin($user->id, $nowUtc);
            Session::regenerate();
            Session::remove('mfa_pending_user_id');
            Session::set('user_id', $user->id);
            Session::set('role_slug', $user->role->value);
            Session::set('base_role', $user->role->value);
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

            if ($user->mustChangePassword) {
                Session::flash('warning', "Willkommen, {$user->fullName()}! Für dein Benutzerkonto ist eine Kennwortänderung erforderlich. Bitte vergib ein neues Kennwort.");
                Response::redirect('/profile');
            }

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

            $this->userRepository->recordSuccessfulLogin($user->id, $nowUtc);
            Session::regenerate();
            Session::remove('mfa_pending_user_id');
            Session::remove('temp_mfa_secret');
            Session::set('user_id', $user->id);
            Session::set('role_slug', $user->role->value);
            Session::set('base_role', $user->role->value);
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
            $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            if ($locked) {
                Session::remove('mfa_pending_user_id');
                Session::remove('temp_mfa_secret');
                Session::flash('error', 'Zu viele ungültige MFA-Versuche. Das Konto wurde vorübergehend gesperrt.');
                Response::redirect('/login');
            }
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

            // Signiertes, kurzlebiges SameSite=Lax-Transaktionscookie setzen, da SERVICEANKER_SID SameSite=Strict nutzt
            $this->setOidcTransactionCookie($request, $pkce['state'], $pkce['code_verifier'], $pkce['nonce']);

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
        $expectedNonce = (string) Session::get('oidc_nonce', '');

        if ($expectedState === '' || $codeVerifier === '' || $expectedNonce === '') {
            $txData = $this->readAndVerifyOidcTransactionCookie();
            if ($txData !== null) {
                $expectedState = $txData['state'];
                $codeVerifier  = $txData['verifier'];
                $expectedNonce = $txData['nonce'];
            }
        }

        Session::remove('oidc_state');
        Session::remove('oidc_verifier');
        Session::remove('oidc_nonce');
        $this->clearOidcTransactionCookie($request);

        $error = $request->input('error');
        if ($error !== null) {
            $errorDesc = (string) $request->input('error_description', $error);
            Session::flash('error', "SSO-Anmeldung vom Identity-Provider abgelehnt: {$errorDesc}");
            Response::redirect('/login');
        }

        if ($expectedState === '' || $codeVerifier === '' || $expectedNonce === '') {
            Session::flash('error', 'Ungültiger oder abgelaufener SSO-Status. Bitte melde dich erneut an.');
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
                config:        $config,
                dto:           $dto,
                expectedState: $expectedState,
                codeVerifier:  $codeVerifier,
                redirectUri:   $redirectUri,
                discovery:     null,
                expectedNonce: $expectedNonce,
            );

            $user = $result['user'];

            // Auch bei OIDC-Logins lokale MFA-Pflicht (TOTP aktiv oder Rolle in enforceMfaRoles) durchsetzen
            $mfaRequired = $user->totpEnabled
                || in_array($user->role->value, $config->enforceMfaRoles, true);

            if ($mfaRequired) {
                Session::regenerate();
                Session::set('mfa_pending_user_id', $user->id);
                Response::redirect('/auth/mfa');
            }

            Session::regenerate();
            Session::set('user_id', $user->id);
            Session::set('role_slug', $user->role->value);
            Session::set('base_role', $user->role->value);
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

    private function setOidcTransactionCookie(Request $request, string $state, string $verifier, string $nonce): void
    {
        if (headers_sent()) {
            return;
        }
        $payload = rtrim(strtr(base64_encode(json_encode([
            'state'    => $state,
            'verifier' => $verifier,
            'nonce'    => $nonce,
            'exp'      => time() + 300,
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $sig = Crypto::signHmac($payload, 'oidc_tx');

        setcookie(self::OIDC_TX_COOKIE, $payload . '.' . $sig, [
            'expires'  => time() + 300,
            'path'     => '/',
            'secure'   => $request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * @return array{state: string, verifier: string, nonce: string}|null
     */
    private function readAndVerifyOidcTransactionCookie(): ?array
    {
        $raw = (string) ($_COOKIE[self::OIDC_TX_COOKIE] ?? '');
        if (!str_contains($raw, '.')) {
            return null;
        }

        [$payload, $sig] = explode('.', $raw, 2);
        if ($payload === '' || !Crypto::verifyHmac($payload, $sig, 'oidc_tx')) {
            return null;
        }

        $json = base64_decode(strtr($payload, '-_', '+/'), true);
        if ($json === false) {
            return null;
        }

        $data = json_decode($json, true);
        if (
            !is_array($data)
            || empty($data['state'])
            || empty($data['verifier'])
            || empty($data['nonce'])
            || (int) ($data['exp'] ?? 0) < time()
        ) {
            return null;
        }

        return [
            'state'    => (string) $data['state'],
            'verifier' => (string) $data['verifier'],
            'nonce'    => (string) $data['nonce'],
        ];
    }

    private function clearOidcTransactionCookie(Request $request): void
    {
        if (!headers_sent()) {
            setcookie(self::OIDC_TX_COOKIE, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => $request->isSecure(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE[self::OIDC_TX_COOKIE]);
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
