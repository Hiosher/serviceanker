<?php
declare(strict_types=1);

/**
 * @var string|null $pageTitle
 * @var array<string, \App\Models\CmdbTypeTemplate> $templates
 * @var array<string, \App\DTOs\CmdbNumberPreviewDto>|null $numberPreviews
 * @var list<\App\Enums\CiType|\App\Models\CustomCiType> $ciTypes
 * @var array<string, int>|null $ciCountsByType
 */
use App\Core\Session;
use App\Enums\CiType;

$numberPreviews = $numberPreviews ?? [];
$ciCountsByType = $ciCountsByType ?? [];
$csrfToken = Session::getCsrfToken();
$canManage = !is_revisor() && Session::hasPermission('cmdb.manage');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/cmdb" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('admin_templates.cmdb_templates.index.back_to_cmdb') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canManage): ?>
            <a href="/admin/cmdb/templates/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('admin_templates.cmdb_templates.index.btn_new') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="card p-none<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('admin_templates.cmdb_templates.index.th_ci_type') ?></th>
                    <th><?= _e('admin_templates.cmdb_templates.index.th_technical_key') ?></th>
                    <th><?= _e('admin_templates.cmdb_templates.index.th_numbering') ?></th>
                    <th><?= _e('admin_templates.cmdb_templates.index.th_defined_fields') ?></th>
                    <th><?= _e('admin_templates.cmdb_templates.index.th_field_preview') ?></th>
                    <th><?= _e('admin_templates.cmdb_templates.index.th_last_modified') ?></th>
                    <th class="text-right"><?= _e('admin_templates.common.action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ciTypes as $type): ?>
                    <?php
                    $template = $templates[$type->value] ?? null;
                    $fields = $template?->fields ?? [];
                    $preview = $numberPreviews[$type->value] ?? null;
                    $isSystem = $type instanceof CiType || ($template !== null && $template->isSystemType());
                    $ciCount = (int) ($ciCountsByType[$type->value] ?? 0);
                    $displayName = $template !== null ? $template->displayLabel() : $type->label();
                    ?>
                    <tr>
                        <td>
                            <div class="adm-cmdb-type-cell">
                                <?= $template !== null ? $template->renderIcon() : $type->icon() ?>
                                <strong><?= e($displayName) ?></strong>
                                <?php if ($isSystem): ?>
                                    <span class="badge badge-neutral"><?= _e('admin_templates.cmdb_templates.index.badge_system_type') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-info"><?= _e('admin_templates.cmdb_templates.index.badge_custom_type') ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <code class="adm-int-code-chip text-mono"><?= e($type->value) ?></code>
                        </td>
                        <td>
                            <?php if ($template !== null && $template->hasAnyNumberingPattern()): ?>
                                <div class="adm-cmdb-numbering-summary">
                                    <?php if ($template->ciNumberPattern !== null): ?>
                                        <div class="adm-cmdb-numbering-summary-row">
                                            <span class="badge badge-info"><?= _e('admin_templates.cmdb_templates.index.badge_ci_short') ?></span>
                                            <code class="adm-int-code-chip text-mono"><?= e($template->ciNumberPattern) ?></code>
                                            <?php if (!$template->ciNumberAllowManual): ?>
                                                <span class="badge badge-warning" title="<?= _e('admin_templates.cmdb_templates.index.locked_manual_title') ?>"><?= svg_icon('lock') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($template->assetTagPattern !== null): ?>
                                        <div class="adm-cmdb-numbering-summary-row">
                                            <span class="badge badge-neutral"><?= _e('admin_templates.cmdb_templates.index.badge_asset_short') ?></span>
                                            <code class="adm-int-code-chip text-mono"><?= e($template->assetTagPattern) ?></code>
                                            <?php if ($template->assetTagCounterScope === \App\Enums\CmdbNumberCounterScope::SHARED): ?>
                                                <span class="badge badge-info"><?= _e('admin_templates.cmdb_templates.index.badge_shared') ?></span>
                                            <?php endif; ?>
                                            <?php if (!$template->assetTagAllowManual): ?>
                                                <span class="badge badge-warning" title="<?= _e('admin_templates.cmdb_templates.index.locked_manual_title') ?>"><?= svg_icon('lock') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($preview !== null && $preview->ciNumberNext !== null): ?>
                                        <small class="text-muted text-mono"><?= _e('admin_templates.cmdb_templates.index.next_preview', ['value' => $preview->ciNumberNext]) ?></small>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="text-muted"><?= _e('admin_templates.cmdb_templates.index.no_numbering') ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (count($fields) > 0): ?>
                                <span class="badge badge-primary"><?= _e('admin_templates.cmdb_templates.index.fields_count_badge', ['count' => count($fields)]) ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= _e('admin_templates.cmdb_templates.index.no_template') ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($fields)): ?>
                                <div class="adm-int-badge-wrap">
                                    <?php foreach (array_slice($fields, 0, 4) as $f): ?>
                                        <span class="badge badge-neutral">
                                            <?= e($f->label) ?><?= $f->required ? ' *' : '' ?>
                                        </span>
                                    <?php endforeach; ?>
                                    <?php if (count($fields) > 4): ?>
                                        <span class="badge badge-info"><?= _e('admin_templates.cmdb_templates.index.more_fields', ['count' => count($fields) - 4]) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="text-muted"><?= _e('admin_templates.cmdb_templates.index.default_free_json') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-mono">
                            <?= $template?->updatedAt ? e(format_datetime($template->updatedAt)) : '–' ?>
                        </td>
                        <td class="text-right cell-nowrap">
                            <div class="action-group">
                                <a href="/admin/cmdb/templates/<?= e($type->value) ?>" class="btn btn-outline btn-sm">
                                    <?= svg_icon('edit') ?> <?= _e('admin_templates.cmdb_templates.index.btn_edit_template') ?>
                                </a>
                                <?php if ($canManage && !$isSystem): ?>
                                    <?php if ($ciCount > 0): ?>
                                        <button type="button"
                                                class="btn btn-outline btn-sm text-muted"
                                                disabled
                                                title="<?= _e('admin_templates.cmdb_templates.index.delete_disabled_in_use', ['count' => $ciCount]) ?>">
                                            <?= svg_icon('trash') ?>
                                        </button>
                                    <?php else: ?>
                                        <form method="post"
                                              action="/admin/cmdb/templates/<?= e($type->value) ?>/delete"
                                              class="inline-form"
                                              data-confirm="<?= _e('admin_templates.cmdb_templates.index.delete_confirm', ['name' => $displayName]) ?>"
                                              data-confirm-title="<?= _e('admin_templates.cmdb_templates.index.delete_confirm_title') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <button type="submit"
                                                    class="btn btn-outline btn-sm text-danger"
                                                    title="<?= _e('admin_templates.common.delete') ?>">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($ciTypes);
    require __DIR__ . '/../../partials/pagination.php';
    ?>
</div>
