<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateCiRelationshipDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\LinkTicketAssetDto;
use App\DTOs\UpdateConfigurationItemStatusDto;
use App\Enums\CiRelationType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\CmdbService;

final readonly class CmdbController
{
    public function __construct(
        private CmdbService $cmdbService,
    ) {}

    public function index(Request $request): void
    {
        $typeRaw   = trim((string) $request->input('type', ''));
        $statusRaw = trim((string) $request->input('status', ''));
        $search    = trim((string) $request->input('q', ''));

        $type   = $typeRaw !== '' ? CiType::tryFrom($typeRaw) : null;
        $status = $statusRaw !== '' ? CiStatus::tryFrom($statusRaw) : null;

        $cis = $this->cmdbService->getAllCis($type, $status, $search !== '' ? $search : null);

        View::render('cmdb/index', [
            'cis'          => $cis,
            'selectedType' => $typeRaw,
            'selectedStatus'=> $statusRaw,
            'search'       => $search,
            'ciTypes'      => CiType::cases(),
            'ciStatuses'   => CiStatus::cases(),
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        $ci = $this->cmdbService->getCiById($id);

        if ($ci === null) {
            Session::flash('error', 'Configuration Item nicht gefunden.');
            Response::redirect('/cmdb');
            return;
        }

        $relationships = $this->cmdbService->getCiRelationships($id);
        $allCis        = $this->cmdbService->getAllCis();

        View::render('cmdb/show', [
            'ci'            => $ci,
            'relationships' => $relationships,
            'allCis'        => $allCis,
            'relationTypes' => CiRelationType::cases(),
            'ciStatuses'    => CiStatus::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $typeStr = (string) $request->input('type', '');
            $type = CiType::tryFrom($typeStr) ?? CiType::SERVER;

            $statusStr = (string) $request->input('status', 'operational');
            $status = CiStatus::tryFrom($statusStr) ?? CiStatus::OPERATIONAL;

            $attrsRaw = trim((string) $request->input('attributes', ''));
            $attrs = null;
            if ($attrsRaw !== '') {
                $decoded = json_decode($attrsRaw, true);
                if (is_array($decoded)) {
                    $attrs = $decoded;
                }
            }

            $dto = new CreateConfigurationItemDto(
                ciNumber:   trim((string) $request->input('ci_number', '')),
                name:       trim((string) $request->input('name', '')),
                type:       $type,
                status:     $status,
                ownerId:    $request->input('owner_id') ? (int) $request->input('owner_id') : null,
                location:   trim((string) $request->input('location', '')) ?: null,
                ipAddress:  trim((string) $request->input('ip_address', '')) ?: null,
                attributes: $attrs,
            );

            $ci = $this->cmdbService->createCi($dto, $userId);
            Session::flash('success', "Configuration Item {$ci->ciNumber} erfolgreich angelegt.");
            Response::redirect("/cmdb/{$ci->id}");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/cmdb');
        }
    }

    public function updateStatus(Request $request, array $params): void
    {
        $ciId   = (int) ($params['id'] ?? 0);
        $userId = (int) Session::get('user_id', 0);

        $statusStr = (string) $request->input('status', '');
        $status    = CiStatus::tryFrom($statusStr);
        $reason    = trim((string) $request->input('reason', ''));

        if ($status === null) {
            Session::flash('error', 'Ungültiger CI-Status übergeben.');
            Response::redirect("/cmdb/{$ciId}");
            return;
        }

        try {
            $this->cmdbService->updateCiStatus(new UpdateConfigurationItemStatusDto(
                ciId:   $ciId,
                status: $status,
                reason: $reason !== '' ? $reason : null,
                userId: $userId,
            ));
            Session::flash('success', 'CI-Status erfolgreich aktualisiert.');
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect("/cmdb/{$ciId}");
    }

    public function addRelationship(Request $request, array $params): void
    {
        $parentCiId = (int) ($params['id'] ?? 0);
        $userId     = (int) Session::get('user_id', 0);

        $childCiId  = (int) $request->input('child_ci_id', 0);
        $relTypeStr = (string) $request->input('relation_type', '');
        $relType    = CiRelationType::tryFrom($relTypeStr);

        if ($relType === null || $childCiId <= 0) {
            Session::flash('error', 'Ungültige Beziehungsdaten angegeben.');
            Response::redirect("/cmdb/{parentCiId}");
            return;
        }

        try {
            $this->cmdbService->createRelationship(new CreateCiRelationshipDto(
                parentCiId:   $parentCiId,
                childCiId:    $childCiId,
                relationType: $relType,
                userId:       $userId,
            ));
            Session::flash('success', 'CI-Abhängigkeit erfolgreich verknüpft.');
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect("/cmdb/{$parentCiId}");
    }
}
