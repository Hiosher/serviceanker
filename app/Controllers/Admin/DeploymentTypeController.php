<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\SaveDeploymentTypeDto;
use App\Enums\ChangeRiskLevel;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\ChangeManagementService;

/**
 * Web-Controller zur Verwaltung von Ausbringungstypen (Deployment Types) für das Change Management (F-018).
 */
final readonly class DeploymentTypeController
{
    public function __construct(
        private ChangeManagementService $changeService,
    ) {}

    public function index(Request $request): void
    {
        $editId = (int) $request->input('edit', 0);
        $target = '/admin/change-templates?tab=deployment-types' . ($editId > 0 ? ('&edit=' . $editId) : '');
        Response::redirect($target);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $dto = $this->parseDto($request);
            $created = $this->changeService->createDeploymentType(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin_templates.deployment_types.messages.created', ['name' => $created->name]));
        } catch (ValidationException | ConflictException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/change-templates?tab=deployment-types');
    }

    public function update(Request $request, string|int $id): void
    {
        $typeId = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $dto = $this->parseDto($request);
            $updated = $this->changeService->updateDeploymentType(
                id:          $typeId,
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin_templates.deployment_types.messages.updated', ['name' => $updated->name]));
        } catch (NotFoundException | ValidationException | ConflictException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/change-templates?tab=deployment-types');
    }

    public function toggle(Request $request, string|int $id): void
    {
        $typeId = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $updated = $this->changeService->toggleDeploymentType(
                id:          $typeId,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans(
                $updated->isActive
                    ? 'admin_templates.deployment_types.messages.activated'
                    : 'admin_templates.deployment_types.messages.deactivated',
                ['name' => $updated->name]
            ));
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/change-templates?tab=deployment-types');
    }

    private function parseDto(Request $request): SaveDeploymentTypeDto
    {
        $rawRisk = (string) $request->input('default_risk_level', ChangeRiskLevel::MEDIUM->value);
        $risk = ChangeRiskLevel::tryFrom($rawRisk) ?? ChangeRiskLevel::MEDIUM;

        return new SaveDeploymentTypeDto(
            name:                 (string) $request->input('name', ''),
            slug:                 (string) $request->input('slug', ''),
            description:          $request->input('description') !== null ? (string) $request->input('description') : null,
            icon:                 (string) $request->input('icon', 'layers'),
            defaultRiskLevel:     $risk,
            requiresCabByDefault: !empty($request->input('requires_cab_by_default')),
            sortOrder:            (int) $request->input('sort_order', 100),
            isActive:             $request->input('is_active') !== null ? !empty($request->input('is_active')) : true,
        );
    }
}
