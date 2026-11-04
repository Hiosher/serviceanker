<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CustomFieldDefinitionDto;
use App\Enums\CiType;
use App\Enums\CustomFieldType;
use App\Exceptions\ValidationException;
use App\Models\CmdbTypeTemplate;
use App\Services\CmdbService;

final readonly class CmdbTemplateController
{
    public function __construct(
        private CmdbService $cmdbService,
    ) {}

    public function index(Request $request): void
    {
        $templates = $this->cmdbService->getAllTypeTemplates();

        View::render('admin/cmdb_templates/index', [
            'pageTitle' => 'CMDB-Vorlagen – ServiceAnker',
            'templates' => $templates,
            'ciTypes'   => CiType::cases(),
        ]);
    }

    public function edit(Request $request, string $type): void
    {
        $ciType = CiType::tryFrom($type);
        if ($ciType === null) {
            Session::flash('error', "Ungültiger CI-Typ: {$type}");
            Response::redirect('/admin/cmdb/templates');
            return;
        }

        $template = $this->cmdbService->getTypeTemplate($ciType) ?? new CmdbTypeTemplate(
            id: 0,
            ciType: $ciType,
            fields: [],
        );

        View::render('admin/cmdb_templates/form', [
            'pageTitle'        => 'CMDB-Vorlage: ' . $ciType->label() . ' – ServiceAnker',
            'ciType'           => $ciType,
            'template'         => $template,
            'customFieldTypes' => [
                CustomFieldType::TEXT,
                CustomFieldType::TEXTAREA,
                CustomFieldType::NUMBER,
                CustomFieldType::SELECT,
                CustomFieldType::DATE,
                CustomFieldType::CHECKBOX,
            ],
        ]);
    }

    public function update(Request $request, string $type): void
    {
        $ciType = CiType::tryFrom($type);
        if ($ciType === null) {
            Session::flash('error', "Ungültiger CI-Typ: {$type}");
            Response::redirect('/admin/cmdb/templates');
            return;
        }

        $userId = (int) Session::get('user_id', 0);
        $rawFieldsJson = (string) $request->input('form_schema_json', '[]');

        try {
            $fieldsArray = json_decode($rawFieldsJson, true);
            if (!is_array($fieldsArray)) {
                $fieldsArray = [];
            }

            $this->cmdbService->saveTypeTemplate($ciType, $fieldsArray, $userId);
            Session::flash('success', "Attribut-Vorlage für '{$ciType->label()}' erfolgreich gespeichert.");
            Response::redirect('/admin/cmdb/templates');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/cmdb/templates/{$ciType->value}");
        } catch (\Throwable $e) {
            Session::flash('error', "Fehler beim Speichern der Vorlage: " . $e->getMessage());
            Response::redirect("/admin/cmdb/templates/{$ciType->value}");
        }
    }
}
