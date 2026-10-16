<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class AuthMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): mixed
    {
        if (!Session::has('user_id')) {
            if ($request->wantsJson()) {
                Response::abort($request, 401, 'Sitzung abgelaufen. Bitte neu anmelden.');
            }
            Response::redirect('/login');
        }

        return $next($request);
    }
}