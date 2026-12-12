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
        $roleSlug = (string) Session::get('role_slug', '');
        $userPermissions = (array) Session::get('permissions', []);

        $hasPermission = static function (string $perm) use ($roleSlug, $userPermissions): bool {
            // Im Demo-Modus gesperrte Berechtigungen strikt identisch zu Session::hasPermission() abweisen (LOW-02)
            if (\App\Core\DemoMode::isPermissionForbiddenInDemo($perm)) {
                return false;
            }
            if (in_array($perm, $userPermissions, true)) {
                return true;
            }
            // Admin besitzt Vollzugriff – außer bei strikten 4-Augen-Berechtigungen (STRICT_PERMISSIONS)
            if ($roleSlug === 'admin' && !in_array($perm, Session::STRICT_PERMISSIONS, true)) {
                return true;
            }
            return false;
        };

        // Erlaube kommagetrennte oder Pipe-getrennte Permissions (ODER-Verknüpfung)
        $delimiter = str_contains($this->requiredPermission, ',') ? ',' : (str_contains($this->requiredPermission, '|') ? '|' : null);
        if ($delimiter !== null) {
            $requiredPermissions = array_filter(array_map('trim', explode($delimiter, $this->requiredPermission)));
            $hasAnyPermission = false;
            foreach ($requiredPermissions as $perm) {
                if ($hasPermission($perm)) {
                    $hasAnyPermission = true;
                    break;
                }
            }
            if (!$hasAnyPermission) {
                Response::abort(
                    $request,
                    403,
                    "Zugriff verweigert: Fehlende Berechtigung ({$this->requiredPermission})."
                );
            }
        } elseif (!$hasPermission($this->requiredPermission)) {
            Response::abort(
                $request,
                403,
                "Zugriff verweigert: Fehlende Berechtigung ({$this->requiredPermission})."
            );
        }

        return $next($request);
    }
}