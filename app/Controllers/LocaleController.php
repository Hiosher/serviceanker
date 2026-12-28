<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DemoMode;
use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\UpdateUserLocaleDto;
use App\Exceptions\ValidationException;
use App\Middleware\AuthMiddleware;
use App\Services\LocaleService;

/**
 * Controller für Sprachwechsel (`POST /locale`) und CSP-konforme Auslieferung
 * des Frontend-Sprachkatalogs (`GET /i18n/{locale}.js`) (F-074).
 */
final class LocaleController
{
    private const JS_CACHE_MAX_AGE_SECONDS = 31536000;

    private ?LocaleService $localeService;

    public function __construct(?LocaleService $localeService = null)
    {
        $this->localeService = $localeService;
    }

    private function localeService(): LocaleService
    {
        return $this->localeService ??= new LocaleService();
    }

    /**
     * Wechselt die aktive Sprache (Benutzer-DB + Cookie/Session; im Demo-Modus & für Revisoren rein Cookie/Session).
     */
    public function switchLocale(Request $request): void
    {
        $limit = RateLimiter::attempt('locale_switch', $request->ip(), maxAttempts: 60, windowSeconds: 300);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            if ($request->wantsJson()) {
                Response::jsonError(Translator::trans('auth.controller.rate_limited'), 429);
            }
            Session::flash('error', Translator::trans('auth.controller.rate_limited'));
            Response::redirect($this->resolveReturnUrl($request));
        }

        $rawLocale = trim((string) $request->post('locale', ''));
        $settings  = $this->localeService()->getSettings();

        // Leerer Wert bzw. 'default' setzt Benutzerpräferenz zurück auf Instanz-Standard
        $resetToDefault = ($rawLocale === '' || $rawLocale === 'default');
        $effectiveLocale = $resetToDefault ? $settings->defaultLocale : $rawLocale;

        if (!$resetToDefault && (!LocaleRegistry::isValidCode($rawLocale) || !in_array($rawLocale, $settings->enabledLocales, true))) {
            if ($request->wantsJson()) {
                Response::jsonError(Translator::trans('validation.locale.not_enabled'), 422);
            }
            Session::flash('error', Translator::trans('validation.locale.not_enabled'));
            Response::redirect($this->resolveReturnUrl($request));
        }

        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', '');

        if ($userId > 0) {
            try {
                $this->localeService()->updateUserLocale(
                    new UpdateUserLocaleDto(
                        userId:      $userId,
                        locale:      $resetToDefault ? null : $rawLocale,
                        actorUserId: $userId,
                        ipAddress:   $request->ip(),
                        userAgent:   $request->userAgent(),
                    ),
                    $roleSlug,
                );
            } catch (ValidationException $e) {
                if ($request->wantsJson()) {
                    Response::jsonError($e->getMessage(), 422);
                }
                Session::flash('error', $e->getMessage());
                Response::redirect($this->resolveReturnUrl($request));
            }

            // Session-Benutzerkontext synchron halten (sofort wirksam ohne Neuanmeldung)
            if (!DemoMode::isEnabled() && !Session::isReadOnlyRevisor()) {
                $sessionUser = Session::get('user');
                if (is_array($sessionUser)) {
                    $sessionUser['locale'] = $resetToDefault ? null : $rawLocale;
                    Session::set('user', $sessionUser);
                }
            }
        }

        $hasSessionToUpdate = ($userId > 0 || session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli');
        if ($resetToDefault) {
            if ($hasSessionToUpdate) {
                Session::remove(LocaleService::SESSION_KEY);
            }
            $this->setLocaleCookie($request, '', time() - 3600);
        } else {
            if ($hasSessionToUpdate) {
                Session::set(LocaleService::SESSION_KEY, $effectiveLocale);
            }
            $this->setLocaleCookie($request, $effectiveLocale, time() + 31536000);
        }

        LocaleContext::set($effectiveLocale);

        if ($request->wantsJson()) {
            Response::jsonSuccess([
                'locale'    => $effectiveLocale,
                'direction' => LocaleContext::direction($effectiveLocale),
            ]);
        }

        $returnUrl = $this->resolveReturnUrl($request);
        Response::redirect($returnUrl);
    }

    /**
     * Liefert `lang/{locale}/js.php` (inkl. Fallback-Kette) als gecachtes ES6-Modul aus (CSP-konform, Read-Only-fähig).
     */
    public function serveJsCatalog(Request $request, string $locale = ''): void
    {
        $resolvedParam = trim($locale !== '' ? $locale : (string) $request->routeParam('locale', ''));
        if (!str_ends_with($request->path(), '.js') || !LocaleRegistry::isValidCode($resolvedParam) || !LocaleRegistry::has($resolvedParam)) {
            Response::javascript('export default {};', 404, 0);
        }

        $payload  = Translator::resolveDomainPayload('js', $resolvedParam);
        $manifest = LocaleContext::manifest($resolvedParam);
        $export   = [
            'locale'    => $manifest->code,
            'direction' => $manifest->direction,
            'messages'  => $payload,
        ];

        $json = json_encode(
            $export,
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
        );

        $maxAge = $request->query('v') !== null ? self::JS_CACHE_MAX_AGE_SECONDS : 300;
        Response::javascript('export default ' . $json . ";\n", 200, $maxAge);
    }

    private function resolveReturnUrl(Request $request): string
    {
        $rawReturn = trim((string) $request->post('return_to', ''));
        if ($rawReturn !== '' && AuthMiddleware::isSafeRedirectUrl($rawReturn)) {
            return $rawReturn;
        }

        $safeReferer = Response::resolveSafeInternalReferer($request);
        if ($safeReferer !== null) {
            return $safeReferer;
        }

        return Session::has('user_id') ? '/' : '/login';
    }

    private function setLocaleCookie(Request $request, string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }

        setcookie(LocaleService::COOKIE_NAME, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => $this->isCookieSecure($request),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }

    private function isCookieSecure(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        $appUrl = strtolower(trim((string) Env::get('APP_URL', '')));
        return str_starts_with($appUrl, 'https://');
    }
}
