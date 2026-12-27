<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\Enums\SystemModule;
use App\Services\ModuleManagementService;

final readonly class ModuleEnabledMiddleware implements MiddlewareInterface
{
    private ModuleManagementService $moduleService;

    public function __construct(
        private string|SystemModule $module,
        ?ModuleManagementService $moduleService = null
    ) {
        $this->moduleService = $moduleService ?? new ModuleManagementService();
    }

    public function handle(Request $request, callable $next): mixed
    {
        $enum = $this->module instanceof SystemModule
            ? $this->module
            : SystemModule::tryFrom($this->module);

        if ($enum === null) {
            // Unbekanntes Modul nicht blockieren
            return $next($request);
        }

        if ($this->moduleService->isEnabled($enum)) {
            return $next($request);
        }

        // Modul ist inaktiv -> 403 Forbidden
        if ($request->wantsJson() || str_starts_with($request->uri(), '/api/')) {
            Response::jsonError(
                Translator::trans('common.module_disabled.api_error', ['module' => $enum->label()]),
                403,
                ['module' => $enum->value]
            );
        }

        http_response_code(403);
        Response::sendSecurityHeaders();

        $roleSlug = (string) Session::get('role_slug', 'guest');
        $isAdmin  = ($roleSlug === 'admin')
            || Session::hasPermission('system.settings')
            || Session::hasPermission('system.modules.manage');

        $layout = Session::has('user_id') ? 'layouts/app' : 'layouts/guest';

        View::render('errors/module_disabled', [
            'module'    => $enum,
            'isAdmin'   => $isAdmin,
            'pageTitle' => Translator::trans('common.module_disabled.page_title'),
        ], $layout);

        exit;
    }
}
