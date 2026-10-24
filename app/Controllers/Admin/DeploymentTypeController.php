<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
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
        $editItem = null;
        if ($editId > 0) {
            try {
                $editItem = $this->changeService->getDeploymentTypeById($editId);
            } catch (NotFoundException) {
                $editItem = null;
            }
        }

        View::render('admin/change_deployment_types/index', [
            'pageTitle'       => 'Ausbringungstypen verwalten – ServiceAnker ITSM',
            'deploymentTypes' => $this->changeService->listDeploymentTypes(onlyActive: false),
            'editItem'        => $editItem,
            'riskLevels'      => ChangeRiskLevel::cases(),
            'availableIcons'  => [
                'package'    => 'Paket / Software',
                'sliders'    => 'Richtlinien / Konfiguration',
                'cloud'      => 'Cloud / Tenant',
                'git-branch' => 'CI/CD Pipeline',
                'network'    => 'Netzwerk / Infrastruktur',
                'server'     => 'Server / Rechenzentrum',
                'database'   => 'Datenbank',
                'shield'     => 'IT-Sicherheit',
                'tool'       => 'Vor-Ort / Wartung',
                'layers'     => 'Allgemein / Plattform',
            ],
        ]);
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

            Session::flash('success', "Ausbringungstyp „{$created->name}“ wurde erfolgreich angelegt.");
        } catch (ValidationException | ConflictException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/change-deployment-types');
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

            Session::flash('success', "Ausbringungstyp „{$updated->name}“ wurde aktualisiert.");
        } catch (NotFoundException | ValidationException | ConflictException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/change-deployment-types');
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

            $stateText = $updated->isActive ? 'aktiviert' : 'deaktiviert';
            Session::flash('success', "Ausbringungstyp „{$updated->name}“ wurde {$stateText}.");
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/change-deployment-types');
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
