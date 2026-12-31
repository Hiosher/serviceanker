<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Crypto;
use App\Core\DemoMode;
use App\Core\Env;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\DemoLoginRequestDto;
use App\DTOs\LoginRequestDto;
use App\DTOs\OidcCallbackDto;
use App\Exceptions\ValidationException;
use App\Middleware\AuthMiddleware;
use App\Models\User;
use App\Repositories\OidcConfigRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\DemoModeService;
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
        private ?DemoModeService $demoModeService = null,
    ) {}

    public function showLogin(Request $request): void
    {
        if (Session::has('user_id')) {
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/'));
        }

        $returnTo = (string) ($request->query('return_to') ?? $request->query('redirect') ?? '');
        if ($returnTo !== '' && !Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY) && AuthMiddleware::isSafeRedirectUrl($returnTo)) {
            AuthMiddleware::rememberIntendedTarget($returnTo);
        }

        $demoModeEnabled = DemoMode::isEnabled();
        $oidcConfig = $this->oidcConfigRepository?->get();
        $oidcEnabled = !$demoModeEnabled && $oidcConfig !== null && $oidcConfig->isEnabled;
        $oidcProviderName = $oidcConfig?->providerName ?? 'Enterprise SSO';

        View::render('auth/login', [
            'pageTitle'         => Translator::trans('auth.controller.login_page_title'),
            'oidcEnabled'       => $oidcEnabled,
            'oidcProviderName'  => $oidcProviderName,
            'demoModeEnabled'   => $demoModeEnabled,
            'demoRoles'         => $demoModeEnabled ? DemoMode::demoRoleAccounts() : [],
            'demoResetSchedule' => DemoMode::resetScheduleLabel(),
            'showLocalDevHint'  => !$demoModeEnabled && DemoMode::isLocalDevEnvironment(),
        ], 'layouts/guest');
    }

    public function login(Request $request): void
    {
        $this->clearMfaPendingState();
        $limit = RateLimiter::attempt('auth_login', $request->ip(), maxAttempts: 20, windowSeconds: 300, failClosed: true);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Session::flash('error', Translator::trans('auth.controller.rate_limited'));
            Response::redirect('/login');
        }

        $identifier = (string) $request->input('identifier', '');
        $normalizedIdentifier = strtolower(trim($identifier));
        $pairKey = $normalizedIdentifier !== ''
            ? hash('sha256', $request->ip() . '|' . $normalizedIdentifier)
            : null;
        if ($pairKey !== null) {
            $pairLimit = RateLimiter::attempt('auth_login_pair', $pairKey, maxAttempts: 5, windowSeconds: 300, failClosed: true);
            if (!$pairLimit['allowed']) {
                if (!headers_sent()) {
                    header('Retry-After: ' . $pairLimit['retry_after']);
                }
                Session::flash('error', Translator::trans('auth.controller.rate_limited'));
                Response::redirect('/login');
            }
        }

        $dto = new LoginRequestDto(
            identifier: $identifier,
            password:   (string) $request->input('password', ''),
            ipAddress:  $request->ip(),
            userAgent:  $request->userAgent(),
        );

        try {
            $result = $this->authService->authenticate($dto);
            if ($pairKey !== null) {
                RateLimiter::clear('auth_login_pair', $pairKey);
            }
            $user   = $result['user'];

            if (!empty($result['mfa_required'])) {
                $this->startMfaPendingState($user);
                Response::redirect('/auth/mfa');
            }

            $this->establishAuthenticatedSession($user, $result['permissions']);

            if ($user->mustChangePassword) {
                Session::flash('warning', Translator::trans('auth.controller.must_change_password', ['name' => $user->fullName()]));
                Response::redirect('/profile');
            }

            Session::flash('success', Translator::trans('auth.controller.welcome_back', ['name' => $user->fullName()]));
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/login');
        }
    }

    private const OIDC_TX_COOKIE = 'SERVICEANKER_OIDC_TX';
    private const MFA_PENDING_TTL_SECONDS = 300;

    public function showMfaChallenge(Request $request): void
    {
        // Bereits angemeldete Sitzungen dürfen niemals eine fremde/alte MFA-Pending-Session fortsetzen (SA-H03)
        if (Session::has('user_id')) {
            $this->clearMfaPendingState();
            Response::redirect('/');
        }

        $userId = (int) Session::get('mfa_pending_user_id', 0);
        if ($userId <= 0 || $this->userRepository === null) {
            $this->clearMfaPendingState();
            Response::redirect('/login');
        }

        $user = $this->userRepository->findById($userId);
        $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if (
            $user === null
            || !$user->isActive
            || $user->isAnonymized
            || $user->isLocked($nowUtc)
            || !$this->isMfaPendingStateValid($user)
        ) {
            $this->clearMfaPendingState();
            if ($user !== null && $user->isLocked($nowUtc)) {
                Session::flash('error', Translator::trans('auth.controller.account_locked'));
            }
            Response::redirect('/login');
        }

        if ($user->totpEnabled) {
            View::render('auth/mfa', [
                'pageTitle' => Translator::trans('auth.controller.mfa_page_title'),
                'isSetup'   => false,
                'user'      => $user,
            ], 'layouts/guest');
            return;
        }

        // Benutzer hat MFA-Zwang durch Rolle, aber noch kein TOTP eingerichtet
        if ($this->totpService === null) {
            throw new \RuntimeException('TotpService nicht initialisiert.');
        }

        // Bestehendes Setup-Secret in derselben MFA-Setup-Session wiederverwenden (kein stiller QR-Reset bei Tippfehler, F-092)
        $existingSecret = trim((string) Session::get('temp_mfa_secret', ''));
        $secret = $existingSecret !== '' ? $existingSecret : $this->totpService->generateSecret();
        Session::set('temp_mfa_secret', $secret);

        $otpUri = $this->totpService->generateOtpAuthUri($user->username, $secret);
        $qrSvg  = $this->totpService->generateQrCodeSvg($otpUri, 4, 2);

        View::render('auth/mfa', [
            'pageTitle' => Translator::trans('auth.controller.mfa_setup_page_title'),
            'isSetup'   => true,
            'user'      => $user,
            'secret'    => $secret,
            'qrSvg'     => $qrSvg,
        ], 'layouts/guest');
    }

    public function verifyMfaChallenge(Request $request): void
    {
        if (Session::has('user_id')) {
            $this->clearMfaPendingState();
            Response::redirect('/');
        }

        $limit = RateLimiter::attempt('auth_mfa', $request->ip(), maxAttempts: 15, windowSeconds: 300, failClosed: true);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Session::flash('error', Translator::trans('auth.controller.rate_limited'));
            Response::redirect('/auth/mfa');
        }

        $userId = (int) Session::get('mfa_pending_user_id', 0);
        if ($userId <= 0 || $this->userRepository === null || $this->totpService === null) {
            $this->clearMfaPendingState();
            Response::redirect('/login');
        }

        $user = $this->userRepository->findById($userId);
        $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if (
            $user === null
            || !$user->isActive
            || $user->isAnonymized
            || $user->isLocked($nowUtc)
            || !$this->isMfaPendingStateValid($user)
        ) {
            $this->clearMfaPendingState();
            if ($user !== null && $user->isLocked($nowUtc)) {
                Session::flash('error', Translator::trans('auth.controller.account_locked_retry'));
            }
            Response::redirect('/login');
        }

        $code = (string) $request->input('code', '');

        if ($user->totpEnabled) {
            $valid = $this->totpService->verifyLoginTotp($user, $code, $request->ip(), $request->userAgent());
            if (!$valid) {
                $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
                if ($locked) {
                    $this->clearMfaPendingState();
                    Session::flash('error', Translator::trans('auth.controller.mfa_too_many_attempts'));
                    Response::redirect('/login');
                }
                Session::flash('error', Translator::trans('auth.controller.mfa_invalid_code'));
                Response::redirect('/auth/mfa');
            }

            $this->userRepository->recordSuccessfulLogin($user->id, $nowUtc);
            $this->clearMfaPendingState();
            $permissions = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
            $this->establishAuthenticatedSession($user, $permissions);

            if ($user->mustChangePassword) {
                Session::flash('warning', Translator::trans('auth.controller.must_change_password', ['name' => $user->fullName()]));
                Response::redirect('/profile');
            }

            Session::flash('success', Translator::trans('auth.controller.welcome_back', ['name' => $user->fullName()]));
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
            $this->clearMfaPendingState();
            $permissions = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
            $this->establishAuthenticatedSession($user, $permissions);
            Session::set('new_recovery_codes', $recoveryCodes);
            Session::flash('success', Translator::trans('auth.controller.mfa_enabled_success'));
            Response::redirect('/profile/mfa');
        } catch (ValidationException $e) {
            $locked = $this->totpService->recordFailedMfaAttempt($user, $request->ip(), $request->userAgent());
            if ($locked) {
                $this->clearMfaPendingState();
                Session::flash('error', Translator::trans('auth.controller.mfa_too_many_attempts'));
                Response::redirect('/login');
            }
            Session::flash('error', $e->getMessage());
            Response::redirect('/auth/mfa');
        }
    }

    public function oidcRedirect(Request $request): void
    {
        $this->clearMfaPendingState();
        $limit = RateLimiter::attempt('auth_oidc_redirect', $request->ip(), maxAttempts: 20, windowSeconds: 300, failClosed: true);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Session::flash('error', Translator::trans('auth.controller.rate_limited'));
            Response::redirect('/login');
        }

        $config = $this->oidcConfigRepository?->get();
        if ($config === null || !$config->isEnabled || $this->oidcAuthService === null) {
            Session::flash('error', Translator::trans('auth.controller.oidc_disabled'));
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
            Session::flash('error', Translator::trans('auth.controller.oidc_init_failed', ['message' => $e->getMessage()]));
            Response::redirect('/login');
        }
    }

    public function oidcCallback(Request $request): void
    {
        $this->clearMfaPendingState();
        $limit = RateLimiter::attempt('auth_oidc_callback', $request->ip(), maxAttempts: 20, windowSeconds: 300, failClosed: true);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Session::flash('error', Translator::trans('auth.controller.rate_limited'));
            Response::redirect('/login');
        }

        $config = $this->oidcConfigRepository?->get();
        if ($config === null || !$config->isEnabled || $this->oidcAuthService === null) {
            Session::flash('error', Translator::trans('auth.controller.oidc_disabled'));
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
            Session::flash('error', Translator::trans('auth.controller.oidc_idp_rejected', ['error' => $errorDesc]));
            Response::redirect('/login');
        }

        if ($expectedState === '' || $codeVerifier === '' || $expectedNonce === '') {
            Session::flash('error', Translator::trans('auth.controller.oidc_invalid_state'));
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
                || in_array($user->roleSlug, $config->enforceMfaRoles, true);

            if ($mfaRequired) {
                $this->startMfaPendingState($user);
                Response::redirect('/auth/mfa');
            }

            $this->establishAuthenticatedSession($user, $result['permissions']);

            if ($user->mustChangePassword) {
                Session::flash('warning', Translator::trans('auth.controller.must_change_password', ['name' => $user->fullName()]));
                Response::redirect('/profile');
            }

            Session::flash('success', Translator::trans('auth.controller.oidc_welcome', [
                'name'     => $user->fullName(),
                'provider' => $config->providerName,
            ]));
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/login');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('auth.controller.oidc_auth_failed', ['message' => $e->getMessage()]));
            Response::redirect('/login');
        }
    }

    private function setOidcTransactionCookie(Request $request, string $state, string $verifier, string $nonce): void
    {
        if (headers_sent()) {
            return;
        }
        // AES-256-GCM authentifizierte Verschlüsselung schützt PKCE code_verifier, state und nonce im Cookie
        $plaintext = json_encode([
            'state'    => $state,
            'verifier' => $verifier,
            'nonce'    => $nonce,
            'exp'      => time() + 300,
        ], JSON_THROW_ON_ERROR);
        $encrypted = Crypto::encrypt($plaintext, Crypto::derivePurposeKey('oidc_tx'));
        if ($encrypted === null || $encrypted === '') {
            throw new \RuntimeException('OIDC-Transaktions-Cookie konnte nicht verschlüsselt werden.');
        }

        setcookie(self::OIDC_TX_COOKIE, $encrypted, [
            'expires'  => time() + 300,
            'path'     => '/',
            'secure'   => $this->isCookieSecure($request),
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
        if ($raw === '') {
            return null;
        }

        $json = Crypto::decrypt($raw, Crypto::derivePurposeKey('oidc_tx'));
        if ($json === null || $json === '') {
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
                'secure'   => $this->isCookieSecure($request),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE[self::OIDC_TX_COOKIE]);
    }

    private function isCookieSecure(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }
        $appUrl = strtolower(trim((string) \App\Core\Env::get('APP_URL', '')));
        return str_starts_with($appUrl, 'https://');
    }

    public function logout(Request $request): void
    {
        $userId = Session::get('user_id');
        if (is_int($userId)) {
            $this->authService->recordLogout($userId, $request->ip(), $request->userAgent());
        }

        Session::destroy();
        Session::start();
        Session::flash('info', Translator::trans('auth.controller.logged_out'));
        Response::redirect('/login');
    }

    /**
     * 1-Klick-Demo-Anmeldung für vordefinierte ITIL-Rollen (nur aktiv bei APP_DEMO_MODE=true).
     */
    public function demoLogin(Request $request): void
    {
        $this->clearMfaPendingState();
        if (!DemoMode::isEnabled() || $this->demoModeService === null) {
            Response::abort($request, 404, Translator::trans('auth.controller.demo_disabled'));
        }

        // SA-AUD-M07: Rate-Limiting auch für den 1-Klick-Demo-Login erzwingen
        $demoLimit = RateLimiter::attempt('auth_demo_login', $request->ip(), maxAttempts: 20, windowSeconds: 300, failClosed: true);
        if (!$demoLimit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $demoLimit['retry_after']);
            }
            Session::flash('error', Translator::trans('auth.controller.rate_limited'));
            Response::redirect('/login');
            return;
        }

        $role = trim((string) $request->input('role', ''));

        try {
            $result = $this->demoModeService->authenticateDemoRole(new DemoLoginRequestDto(
                roleUsername: $role,
                actorUserId:  null,
                ipAddress:    $request->ip(),
                userAgent:    $request->userAgent(),
                isRoleSwitch: false,
            ));

            $user = $result['user'];
            $this->establishAuthenticatedSession($user, $result['permissions']);
            Session::flash('success', Translator::trans('auth.controller.demo_login_active', ['role' => $user->role->label()]));
            Response::redirect(AuthMiddleware::consumeIntendedUrl('/'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/login');
        }
    }

    /**
     * Schneller Rollenwechsel im Demo-Banner ohne Abmeldung (nur aktiv bei APP_DEMO_MODE=true).
     */
    public function switchDemoRole(Request $request): void
    {
        $this->clearMfaPendingState();
        if (!DemoMode::isEnabled() || $this->demoModeService === null) {
            Response::abort($request, 404, Translator::trans('auth.controller.demo_disabled'));
        }

        $role = trim((string) $request->input('role', ''));
        $currentUserId = Session::get('user_id');
        $returnTo = trim((string) $request->input('return_to', '/'));
        $redirectTarget = AuthMiddleware::isSafeRedirectUrl($returnTo) ? $returnTo : '/';

        try {
            $result = $this->demoModeService->authenticateDemoRole(new DemoLoginRequestDto(
                roleUsername: $role,
                actorUserId:  is_int($currentUserId) ? $currentUserId : null,
                ipAddress:    $request->ip(),
                userAgent:    $request->userAgent(),
                isRoleSwitch: true,
            ));

            $user = $result['user'];
            $this->establishAuthenticatedSession($user, $result['permissions']);
            Session::flash('info', Translator::trans('auth.controller.demo_role_switched', ['role' => $user->role->label()]));
            Response::redirect($redirectTarget);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($redirectTarget);
        }
    }

    private function startMfaPendingState(User $user): void
    {
        $this->clearMfaPendingState();
        Session::regenerate();
        Session::set('mfa_pending_user_id', $user->id);
        Session::set('mfa_pending_created_at', time());
        Session::set('mfa_pending_password_sig', hash('sha256', $user->passwordHash));
    }

    private function clearMfaPendingState(): void
    {
        Session::remove('mfa_pending_user_id');
        Session::remove('mfa_pending_created_at');
        Session::remove('mfa_pending_password_sig');
        Session::remove('temp_mfa_secret');
    }

    private function isMfaPendingStateValid(User $user): bool
    {
        $createdAt = Session::get('mfa_pending_created_at');
        if (!is_int($createdAt) || $createdAt <= 0) {
            return false;
        }
        $age = time() - $createdAt;
        if ($age < -5 || $age > self::MFA_PENDING_TTL_SECONDS) {
            return false;
        }

        $storedSig = Session::get('mfa_pending_password_sig');
        if (!is_string($storedSig) || $storedSig === '') {
            return false;
        }

        return hash_equals($storedSig, hash('sha256', $user->passwordHash));
    }

    private function establishAuthenticatedSession(User $user, array $permissions): void
    {
        $effectivePermissions = DemoMode::filterRuntimePermissions($permissions);

        $this->clearMfaPendingState();
        Session::regenerate();
        Session::markAuthenticated();
        Session::set('user_id', $user->id);
        Session::set('role_id', $user->roleId);
        Session::set('role_slug', $user->roleSlug);
        Session::set('role_name', $user->roleName);
        Session::set('base_role', $user->role->value);
        Session::set('permissions', $effectivePermissions);
        Session::set('must_change_password', $user->mustChangePassword);
        Session::set('auth_password_sig', hash('sha256', $user->passwordHash));
        Session::set('user', [
            'id'         => $user->id,
            'username'   => $user->username,
            'email'      => $user->email,
            'full_name'  => $user->fullName(),
            'role_slug'  => $user->roleSlug,
            'role_label' => $user->roleName !== '' ? $user->roleName : $user->role->label(),
            'department' => $user->department,
            'locale'     => $user->locale,
        ]);
    }

    private function resolveRedirectUri(Request $request): string
    {
        $appUrl = rtrim((string) Env::get('APP_URL', ''), '/');
        if ($appUrl !== '' && preg_match('#^https?://#i', $appUrl) === 1) {
            return $appUrl . '/auth/oidc/callback';
        }

        $scheme = $request->scheme();
        $host   = $request->host();
        return "{$scheme}://{$host}/auth/oidc/callback";
    }
}
