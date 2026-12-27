<?php
declare(strict_types=1);

/**
 * @var string|null $pageTitle
 * @var list<\App\Models\CmdbApiKey> $keys
 * @var list<\App\Enums\CiType|\App\Models\CustomCiType> $ciTypes
 * @var array<string, string>|null $ciTypeLabels
 */
use App\Core\Session;
use App\Models\CustomCiType;

$ciTypeLabels = $ciTypeLabels ?? [];

$newApiKey = Session::getFlash('new_api_key');
$csrfToken = Session::getCsrfToken();
$canManageApiKeys = !is_revisor() && Session::hasPermission('cmdb.manage');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/cmdb" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('admin.cmdb_api_keys.btn_back_to_cmdb') ?>
        </a>
    </div>
</div>

<?php if ($newApiKey): ?>
    <div class="alert alert-warning mb-lg">
        <div class="adm-int-secret-title">
            <?= svg_icon('warning') ?>
            <strong><?= _e('admin.cmdb_api_keys.new_key_title') ?></strong>
        </div>
        <p class="adm-int-secret-desc">
            <?= _e('admin.cmdb_api_keys.new_key_desc') ?>
        </p>
        <div class="adm-int-copy-line">
            <input type="text" id="new_key_field" class="form-control text-mono text-bold adm-int-secret-input" value="<?= e((string) $newApiKey) ?>" readonly>
            <button type="button" class="btn btn-secondary" data-copy-target="new_key_field">
                <?= svg_icon('copy') ?> <?= _e('admin.cmdb_api_keys.btn_copy') ?>
            </button>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= _e('admin.cmdb_api_keys.count_badge', ['count' => count($keys)]) ?></span>
        <?php if ($canManageApiKeys): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-api-key">
                <?= svg_icon('plus') ?> <?= _e('admin.cmdb_api_keys.btn_new_key') ?>
            </button>
        <?php endif; ?>
    </div>
        <div class="card-body p-none">
            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('admin.cmdb_api_keys.th_name_system') ?></th>
                            <th><?= _e('admin.common.status') ?></th>
                            <th><?= _e('admin.cmdb_api_keys.th_allowed_types') ?></th>
                            <th><?= _e('admin.cmdb_api_keys.th_last_used') ?></th>
                            <th class="text-right"><?= _e('admin.common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($keys)): ?>
                            <tr>
                                <td colspan="5" class="empty-cell">
                                    <?= _e('admin.cmdb_api_keys.empty') ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($keys as $k): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($k->name) ?></strong>
                                    </td>
                                    <td>
                                        <?php if ($k->isActive): ?>
                                            <span class="badge badge-success"><?= _e('admin.common.active') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-danger"><?= _e('admin.common.disabled') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($k->allowedCiTypes)): ?>
                                            <span class="badge badge-neutral"><?= _e('admin.cmdb_api_keys.badge_all_types') ?></span>
                                        <?php else: ?>
                                            <div class="adm-int-badge-wrap">
                                                <?php foreach ($k->allowedCiTypes as $t): ?>
                                                    <?php $ciTypeLabel = $ciTypeLabels[(string) $t] ?? CustomCiType::resolveOptional((string) $t)?->label() ?? (string) $t; ?>
                                                    <span class="badge badge-info"><?= e($ciTypeLabel) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-muted text-mono">
                                        <?= $k->lastUsedAt ? e(format_datetime($k->lastUsedAt)) : _e('admin.cmdb_api_keys.last_used_never') ?>
                                    </td>
                                    <td class="text-right">
                                        <?php if ($canManageApiKeys): ?>
                                            <div class="action-group">
                                                <form method="post" action="/admin/cmdb/api-keys/<?= (int) $k->id ?>/toggle" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm" title="<?= $k->isActive ? _e('admin.common.deactivate') : _e('admin.common.activate') ?>">
                                                        <?= $k->isActive ? svg_icon('pause') : svg_icon('play') ?>
                                                    </button>
                                                </form>
                                                <form method="post" action="/admin/cmdb/api-keys/<?= (int) $k->id ?>/delete" class="inline-form" data-confirm="<?= _e('admin.cmdb_api_keys.confirm_delete') ?>" data-confirm-title="<?= _e('admin.cmdb_api_keys.confirm_delete_title') ?>">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm text-danger" title="<?= _e('admin.common.delete') ?>">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted"><?= _e('admin.common.read_only') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
        </div>
    </div>
    <div class="card-footer">
        <div class="adm-int-endpoint-meta text-muted mt-none">
            <strong><?= _e('admin.cmdb_api_keys.footer_endpoint') ?></strong> <code class="adm-int-code-chip text-mono">POST /api/v1/cmdb/ingest</code>
            &middot; <?= _e('admin.cmdb_api_keys.footer_header') ?> <code class="adm-int-code-chip text-mono">X-API-Key: sa_disc_...</code> &middot; <?= _e('admin.cmdb_api_keys.footer_format') ?>
        </div>
    </div>
</div>

<?php if ($canManageApiKeys): ?>
<div id="modal-create-api-key" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createApiKeyModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createApiKeyModalTitle" class="mt-none mb-none"><?= _e('admin.cmdb_api_keys.create_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-api-key" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form method="post" action="/admin/cmdb/api-keys" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-none">
                <label for="name"><?= _e('admin.cmdb_api_keys.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" required placeholder="<?= _e('admin.cmdb_api_keys.field_name_ph') ?>">
            </div>

            <div class="form-group mb-none">
                <label><?= _e('admin.cmdb_api_keys.field_allowed_types') ?></label>
                <div class="adm-int-check-pills">
                    <?php foreach ($ciTypes as $ct): ?>
                        <label class="adm-int-check-pill">
                            <input type="checkbox" name="allowed_ci_types[]" value="<?= e($ct->value) ?>">
                            <span><?= e($ct->label()) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-api-key"><?= _e('admin.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('key') ?> <?= _e('admin.cmdb_api_keys.btn_create_submit') ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
