<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\LocaleContext;
use App\Core\Request;
use App\Core\Session;
use App\Services\LocaleService;
use Throwable;

/**
 * Initialisiert die aktive Request-Sprache (`LocaleContext`) früh in der globalen Middleware-Pipeline (F-074).
 */
final class LocaleMiddleware implements MiddlewareInterface
{
    private ?LocaleService $localeService;

    public function __construct(?LocaleService $localeService = null)
    {
        $this->localeService = $localeService;
    }

    public function handle(Request $request, callable $next): mixed
    {
        try {
            $service = $this->localeService ?? new LocaleService();
            $userId  = (int) Session::get('user_id', 0);
            $role    = (string) Session::get('role_slug', '');
            $resolved = $service->resolveRequestLocale(
                request:  $request,
                userId:   $userId > 0 ? $userId : null,
                roleSlug: $role,
            );
            LocaleContext::set($resolved);
        } catch (Throwable) {
            LocaleContext::reset();
        }

        return $next($request);
    }
}
