<?php
declare(strict_types=1);

use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Models\ImportExportTemplate;

/**
 * @var ImportExportTemplate|null $template
 * @var ImportExportType $type
 * @var ImportExportDomain $domain
 * @var list<ImportExportDomain> $domains
 * @var array<string, string> $entities
 * @var string $selectedEntity
 * @var array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}> $fields
 * @var list<ExportFormat> $formats
 * @var string $activeTab
 */

$isEdit = $template !== null;
$pageTitle = $isEdit
    ? __('admin_templates.page_titles.data_edit_template', ['name' => $template->name])
    : ($type === ImportExportType::IMPORT
        ? __('admin_templates.page_titles.data_create_import_template')
        : __('admin_templates.page_titles.data_create_export_template'));

$existingMappings = $template?->fieldMappings ?? [];
if (empty($existingMappings)) {
    foreach ($fields as $fKey => $fMeta) {
        if (!empty($fMeta['required']) || !empty($fMeta['is_identifier'])) {
            $existingMappings[] = new \App\DTOs\FieldMappingItemDto(
                sourceColumn: $fMeta['label'],
                targetField: $fKey,
                defaultValue: null,
                isRequired: !empty($fMeta['required']),
                isIdentifier: !empty($fMeta['is_identifier'])
            );
        }
    }
}

$fieldOptionsData = [];
foreach ($fields as $fKey => $fMeta) {
    $fieldOptionsData[] = [
        'key' => (string) $fKey,
        'label' => (string) $fMeta['label'],
        'required' => !empty($fMeta['required']),
    ];
}
$fieldOptionsJson = json_encode($fieldOptionsData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div data-data-mgmt-root="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <?php require __DIR__ . '/partials/tabs.php'; ?>
        </div>
        <div class="page-toolbar-right action-group">
            <?php if ($type === ImportExportType::IMPORT): ?>
                <a href="<?= safe_href($isEdit ? ('/data/sample?template_id=' . (int) $template->id) : ('/data/sample?domain=' . rawurlencode($domain->value) . '&entity_type=' . rawurlencode($selectedEntity))) ?>"
                   class="btn btn-outline btn-sm">
                    <?= svg_icon('download') ?> <?= _e('admin_templates.data.quick.btn_download_sample') ?>
                </a>
            <?php endif; ?>
            <a href="<?= $type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export' ?>" class="btn btn-outline btn-sm">
                <?= svg_icon('arrow-left') ?> <?= _e('admin_templates.common.back_to_overview') ?>
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">

        <form method="post" action="/data/templates" class="form-stack" id="template-form">
            <?= \App\Core\Csrf::fields() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= (int) $template->id ?>">
            <?php endif; ?>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="name"><?= _e('admin_templates.data.template_form.field_name') ?></label>
                    <input type="text" id="name" name="name" class="form-control" value="<?= e($template?->name ?? '') ?>" required placeholder="<?= _e('admin_templates.data.template_form.field_name_ph') ?>">
                </div>

                <div class="form-group mb-none">
                    <label for="type"><?= _e('admin_templates.data.template_form.field_type') ?></label>
                    <select id="type" name="type" class="form-control" <?= $isEdit ? 'disabled' : '' ?>>
                        <option value="import" <?= ($type === ImportExportType::IMPORT) ? 'selected' : '' ?>><?= _e('admin_templates.data.template_form.type_import') ?></option>
                        <option value="export" <?= ($type === ImportExportType::EXPORT) ? 'selected' : '' ?>><?= _e('admin_templates.data.template_form.type_export') ?></option>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="type" value="<?= e($type->value) ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="domain"><?= _e('admin_templates.data.template_form.field_domain') ?></label>
                    <select id="domain"
                            name="domain"
                            class="form-control"
                            data-create-domain-url="/data/templates/create?type=<?= e($type->value) ?>&amp;domain="
                            <?= $isEdit ? 'disabled' : '' ?>>
                        <?php foreach ($domains as $d): ?>
                            <option value="<?= e($d->value) ?>" <?= ($domain === $d) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="domain" value="<?= e($domain->value) ?>">
                    <?php endif; ?>
                </div>

                <div class="form-group mb-none">
                    <label for="entity_type"><?= _e('admin_templates.data.template_form.field_entity_type') ?></label>
                    <select id="entity_type" name="entity_type" class="form-control" required <?= $isEdit ? 'disabled' : '' ?>>
                        <?php foreach ($entities as $entKey => $entLabel): ?>
                            <option value="<?= e($entKey) ?>" <?= ($selectedEntity === $entKey) ? 'selected' : '' ?>><?= e($entLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="entity_type" value="<?= e($template->entityType) ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="format"><?= _e('admin_templates.data.template_form.field_format') ?></label>
                    <select id="format" name="format" class="form-control">
                        <?php foreach ($formats as $fmt): ?>
                            <option value="<?= e($fmt->value) ?>" <?= (($template?->format ?? ExportFormat::CSV) === $fmt) ? 'selected' : '' ?>>
                                <?= e($fmt->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none">
                    <label for="matching_key"><?= _e('admin_templates.data.template_form.field_matching_key') ?></label>
                    <select id="matching_key" name="matching_key" class="form-control">
                        <option value=""><?= _e('admin_templates.data.template_form.matching_key_none') ?></option>
                        <?php foreach ($fields as $fKey => $fMeta): ?>
                            <?php if (!empty($fMeta['is_identifier'])): ?>
                                <option value="<?= e($fKey) ?>" <?= (($template?->matchingKey ?? '') === $fKey) ? 'selected' : '' ?>>
                                    <?= e($fMeta['label']) ?> (<?= e($fKey) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="description"><?= _e('admin_templates.common.description') ?></label>
                <input type="text" id="description" name="description" class="form-control" value="<?= e($template?->description ?? '') ?>" placeholder="<?= _e('admin_templates.data.template_form.field_description_ph') ?>">
            </div>

            <?php $exportFilters = $exportFilters ?? []; ?>
            <?php if ($type === ImportExportType::EXPORT && $exportFilters !== []): ?>
                <hr class="section-divider">
                <div class="data-subpanel">
                    <h3 class="mt-none mb-sm"><?= _e('admin_templates.data.template_form.heading_export_filters') ?></h3>
                    <div class="grid-two-col">
                        <?php $savedFilters = $template?->filterCriteria ?? []; ?>
                        <?php foreach ($exportFilters as $filterKey => $filterDef): ?>
                            <?php $curVal = isset($savedFilters[$filterKey]) ? (string) $savedFilters[$filterKey] : ''; ?>
                            <div class="form-group mb-none">
                                <label for="tpl_filter_<?= e($filterKey) ?>"><?= e($filterDef['label']) ?></label>
                                <?php if (($filterDef['type'] ?? 'text') === 'select' && !empty($filterDef['options'])): ?>
                                    <select id="tpl_filter_<?= e($filterKey) ?>" name="filters[<?= e($filterKey) ?>]" class="form-control form-control-sm">
                                        <option value=""><?= _e('admin_templates.data.export_index.filter_all') ?></option>
                                        <?php foreach ($filterDef['options'] as $optVal => $optLabel): ?>
                                            <option value="<?= e((string) $optVal) ?>" <?= ($curVal === (string) $optVal) ? 'selected' : '' ?>>
                                                <?= e((string) $optLabel) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="text"
                                           id="tpl_filter_<?= e($filterKey) ?>"
                                           name="filters[<?= e($filterKey) ?>]"
                                           class="form-control form-control-sm"
                                           value="<?= e($curVal) ?>"
                                           placeholder="<?= e((string) ($filterDef['placeholder'] ?? '')) ?>">
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <hr class="section-divider">

            <div class="flex-between">
                <h3 class="mt-none mb-none"><?= _e('admin_templates.data.template_form.heading_mappings') ?></h3>
                <button type="button" class="btn btn-outline btn-sm" id="btn-add-mapping">
                    <?= svg_icon('plus') ?> <?= _e('admin_templates.data.template_form.btn_add_row') ?>
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mapping-table mb-none"
                       id="mapping-table"
                       data-field-options="<?= e((string) $fieldOptionsJson) ?>"
                       data-next-index="<?= (int) count($existingMappings) ?>">
                    <thead>
                        <tr>
                            <th><?= _e('admin_templates.data.template_form.th_source_column') ?></th>
                            <th><?= _e('admin_templates.data.template_form.th_target_field') ?></th>
                            <th><?= _e('admin_templates.data.template_form.th_default_value') ?></th>
                            <th class="text-center"><?= _e('admin_templates.data.template_form.th_required') ?></th>
                            <th class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody id="mapping-tbody">
                        <?php foreach ($existingMappings as $index => $mapping): ?>
                            <tr class="mapping-row">
                                <td>
                                    <input type="text" name="mappings[<?= (int) $index ?>][source_column]" class="form-control form-control-sm" value="<?= e($mapping->sourceColumn) ?>" required placeholder="<?= _e('admin_templates.data.template_form.source_column_ph') ?>">
                                </td>
                                <td>
                                    <select name="mappings[<?= (int) $index ?>][target_field]" class="form-control form-control-sm" required>
                                        <?php foreach ($fields as $fKey => $fMeta): ?>
                                            <option value="<?= e($fKey) ?>" <?= ($mapping->targetField === $fKey) ? 'selected' : '' ?>>
                                                <?= e($fMeta['label']) ?> (<?= e($fKey) ?>)<?= !empty($fMeta['required']) ? ' *' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="mappings[<?= (int) $index ?>][default_value]" class="form-control form-control-sm" value="<?= e($mapping->defaultValue ?? '') ?>" placeholder="<?= _e('admin_templates.common.optional') ?>">
                                </td>
                                <td class="text-center">
                                    <input type="checkbox" name="mappings[<?= (int) $index ?>][is_required]" value="1" <?= $mapping->isRequired ? 'checked' : '' ?>>
                                </td>
                                <td class="text-right">
                                    <button type="button" class="btn btn-sm btn-ghost text-danger btn-remove-mapping" title="<?= _e('admin_templates.common.remove') ?>">
                                        <?= svg_icon('x') ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="form-actions-end">
                <a href="<?= $type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export' ?>" class="btn btn-outline">
                    <?= _e('admin_templates.common.cancel') ?>
                </a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= _e('admin_templates.data.template_form.btn_save_template') ?>
                </button>
            </div>
        </form>
        </div>
    </div>
</div>
