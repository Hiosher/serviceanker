<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final readonly class RbacMiddleware implements MiddlewareInterface
{
    public function __construct(
        private string $requiredPermission
    ) {}

    public function handle(Request $request, callable $next): mixed
    {
        // Admin hat laut Seeder-Matrix Vollzugriff
        if (Session::get('role_slug') === 'admin') {
            return $next($request);
        }

        $userPermissions = (array) Session::get('permissions', []);

        if (!in_array($this->requiredPermission, $userPermissions, true)) {
            Response::abort(
                $request,
                403,
                "Zugriff verweigert: Fehlende Berechtigung ({$this->requiredPermission})."
            );
        }

        return $next($request);
    }
}