<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ScimApiToken> $tokens
 * @var list<\App\Models\ScimGroupMapping> $mappings
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\ServiceCenter> $centers
 * @var \App\DTOs\Module\ModuleStatusInfoDto $status
 * @var string $scimBaseUrl
 */
use App\Core\Session;
use App\Middleware\CsrfMiddleware;

$newScimToken = Session::getFlash('new_scim_token');
$canManageScim = !is_revisor() && Session::hasPermission('scim.manage');
$canViewSettings = Session::hasPermission('system.settings');
?>
<?php if ($canViewSettings): ?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/admin/settings/platform" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('admin_settings.common.back_to_settings') ?></a>
    </div>
</div>
<?php endif; ?>

<?php if ($newScimToken): ?>
    <div class="adm-scim-token-reveal">
        <h3 class="adm-scim-token-title">
            <?= svg_icon('shield') ?> <?= _e('admin_settings.scim.new_token_heading') ?>
        </h3>
        <p class="adm-scim-token-desc">
            <strong><?= _e('admin_settings.scim.new_token_important') ?></strong> <?= _e('admin_settings.scim.new_token_desc_before') ?> <strong><?= _e('admin_settings.scim.new_token_desc_strong') ?></strong>.
        </p>
        <div class="adm-scim-copy-row">
            <input type="text" id="new_scim_token_field" class="form-control text-mono adm-scim-copy-input" value="<?= e((string) $newScimToken) ?>" readonly>
            <button type="button" class="btn btn-secondary" data-copy-target="new_scim_token_field">
                <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
            </button>
        </div>
    </div>
<?php endif; ?>

<!-- Modulstatus & Endpunkt-Informationen -->
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2><?= _e('admin_settings.scim.status_card_heading') ?></h2>
        <div>
            <?php if ($status->isEnabled): ?>
                <span class="badge badge-success"><?= svg_icon('check-circle') ?> <?= _e('admin_settings.scim.badge_active') ?></span>
            <?php else: ?>
                <span class="badge badge-warning"><?= svg_icon('alert-octagon') ?> <?= _e('admin_settings.scim.badge_inactive') ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <div class="grid-two-col">
            <div class="form-group">
                <label for="scim_base_url_field"><?= _e('admin_settings.scim.base_url_label') ?></label>
                <div class="adm-scim-copy-row">
                    <input type="text" class="form-control text-mono adm-scim-copy-input" value="<?= e((string) $scimBaseUrl) ?>" readonly id="scim_base_url_field">
                    <button type="button" class="btn btn-outline btn-sm" data-copy-target="scim_base_url_field" title="<?= _e('admin_settings.scim.copy_base_url_title') ?>">
                        <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
                    </button>
                </div>
            </div>
            <div class="form-group">
                <label><?= _e('admin_settings.scim.supported_resources_label') ?></label>
                <div class="adm-scim-endpoint-tags">
                    <code>/Users</code>
                    <code>/Groups</code>
                    <code>/ServiceProviderConfig</code>
                    <code>/Schemas</code>
                </div>
            </div>
        </div>

        <?php if (!$status->isEnabled): ?>
            <div class="alert alert-warning adm-scim-disabled-alert">
                <?= _e('admin_settings.scim.disabled_alert_before_code') ?> <code>/api/scim/v2/*</code> <?= _e('admin_settings.scim.disabled_alert_after_code') ?>
                <?php if ($canViewSettings): ?>
                    <a href="/admin/settings/platform?tab=modules"><?= _e('admin_settings.scim.disabled_alert_link_left') ?> <?= svg_icon('arrow-right') ?> <?= _e('admin_settings.scim.disabled_alert_link_right') ?></a> <?= _e('admin_settings.scim.disabled_alert_suffix') ?>
                <?php else: ?>
                    <strong><?= _e('admin_settings.scim.disabled_alert_link_left') ?> / <?= _e('admin_settings.scim.disabled_alert_link_right') ?></strong> <?= _e('admin_settings.scim.disabled_alert_suffix') ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Tokens -->
<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_scim_tokens">
    <div class="card-header flex-between">
        <h2><?= _e('admin_settings.scim.tokens_heading') ?></h2>
        <div class="action-group">
            <span class="badge badge-neutral"><?= _e('admin_settings.scim.tokens_count_badge', ['count' => count($tokens)]) ?></span>
            <?php if ($canManageScim): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-scim-token">
                    <?= svg_icon('plus') ?> <?= _e('admin_settings.scim.new_token_btn') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('admin_settings.common.name') ?></th>
                        <th><?= _e('admin_settings.scim.col_prefix') ?></th>
                        <th><?= _e('admin_settings.common.status') ?></th>
                        <th><?= _e('admin_settings.scim.col_valid_until') ?></th>
                        <th><?= _e('admin_settings.scim.col_last_used') ?></th>
                        <?php if ($canManageScim): ?>
                            <th class="text-right"><?= _e('admin_settings.common.action') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tokens)): ?>
                        <tr>
                            <td colspan="<?= $canManageScim ? 6 : 5 ?>" class="empty-cell">
                                <?= _e('admin_settings.scim.tokens_empty') ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tokens as $t): ?>
                            <tr>
                                <td>
                                    <strong><?= e((string) $t->name) ?></strong>
                                    <?php if ($t->createdByName): ?>
                                        <div class="adm-usr-subtext"><?= _e('admin_settings.scim.created_by', ['name' => (string) $t->createdByName]) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= e((string) $t->tokenPrefix) ?></code></td>
                                <td>
                                    <?php if (!$t->isActive): ?>
                                        <span class="badge badge-danger"><?= _e('admin_settings.scim.status_revoked') ?></span>
                                    <?php elseif ($t->isExpired(new DateTimeImmutable())): ?>
                                        <span class="badge badge-warning"><?= _e('admin_settings.scim.status_expired') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-mono">
                                    <?= $t->expiresAt ? e(format_datetime($t->expiresAt)) : '<span class="text-muted">' . _e('admin_settings.scim.unlimited') . '</span>' ?>
                                </td>
                                <td class="text-mono text-muted">
                                    <?= $t->lastUsedAt ? e(format_datetime($t->lastUsedAt)) : _e('admin_settings.common.never') ?>
                                </td>
                                <?php if ($canManageScim): ?>
                                    <td class="text-right">
                                        <?php if ($t->isActive): ?>
                                            <form action="/admin/scim/tokens/<?= (int) $t->id ?>/revoke" method="POST" class="inline-form" data-confirm="<?= _e('admin_settings.scim.revoke_confirm') ?>" data-confirm-title="<?= _e('admin_settings.scim.revoke_confirm_title') ?>">
                                                <?= CsrfMiddleware::field() ?>
                                                <button type="submit" class="btn btn-sm btn-outline text-danger" title="<?= _e('admin_settings.scim.revoke_btn_title') ?>">
                                                    <?= _e('admin_settings.scim.revoke_btn') ?>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted">–</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($tokens);
        $tableFooterKey = 'admin_scim_tokens';
        require __DIR__ . '/../../partials/table_footer.php';
        ?>
    </div>

<!-- Mappings Liste -->
<div class="card" data-table-fullscreen-card="true" data-fs-key="admin_scim_mappings">
    <div class="card-header flex-between">
        <h2><?= _e('admin_settings.scim.mappings_heading') ?></h2>
        <div class="action-group">
            <span class="badge badge-neutral"><?= _e('admin_settings.scim.mappings_count_badge', ['count' => count($mappings)]) ?></span>
            <?php if ($canManageScim): ?>
                <button type="button" class="btn btn-secondary btn-sm" data-modal-open="modal-create-scim-mapping">
                    <?= svg_icon('plus') ?> <?= _e('admin_settings.scim.new_mapping_btn') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('admin_settings.scim.col_idp_group') ?></th>
                        <th><?= _e('admin_settings.scim.col_target_role') ?></th>
                        <th><?= _e('admin_settings.scim.col_target_center') ?></th>
                        <?php if ($canManageScim): ?>
                            <th class="text-right"><?= _e('admin_settings.common.action') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($mappings)): ?>
                        <tr>
                            <td colspan="<?= $canManageScim ? 4 : 3 ?>" class="empty-cell">
                                <?= _e('admin_settings.scim.mappings_empty_before') ?> <em><?= _e('admin_settings.scim.mappings_empty_role') ?></em>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($mappings as $m): ?>
                            <tr>
                                <td><strong><?= e((string) $m->scimGroupName) ?></strong></td>
                                <td>
                                    <span class="badge badge-primary"><?= e((string) ($m->roleName ?? $m->roleSlug ?? __('admin_settings.common.unknown'))) ?></span>
                                </td>
                                <td>
                                    <?= $m->serviceCenterName ? e((string) $m->serviceCenterName) : '<span class="text-muted">–</span>' ?>
                                </td>
                                <?php if ($canManageScim): ?>
                                    <td class="text-right">
                                        <form action="/admin/scim/mappings/<?= (int) $m->id ?>/delete" method="POST" class="inline-form" data-confirm="<?= _e('admin_settings.scim.delete_mapping_confirm') ?>" data-confirm-title="<?= _e('admin_settings.scim.delete_mapping_title') ?>">
                                            <?= CsrfMiddleware::field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                <?= svg_icon('trash') ?> <?= _e('admin_settings.common.delete') ?>
                                            </button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
    </div>
    <?php
    $tableFooterTotal = count($mappings);
    $tableFooterKey = 'admin_scim_mappings';
    require __DIR__ . '/../../partials/table_footer.php';
    ?>
</div>

<?php if ($canManageScim): ?>
<!-- Modal: Neues SCIM-Token erzeugen -->
<div id="modal-create-scim-token" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createScimTokenModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createScimTokenModalTitle" class="mt-none mb-none"><?= _e('admin_settings.scim.modal_token_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-scim-token" aria-label="<?= _e('admin_settings.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form action="/admin/scim/tokens" method="POST" class="form-stack">
            <?= CsrfMiddleware::field() ?>
            <div class="form-group mb-none">
                <label for="token_name"><?= _e('admin_settings.scim.token_name_label') ?></label>
                <input type="text" id="token_name" name="name" class="form-control" required placeholder="<?= _e('admin_settings.scim.token_name_placeholder') ?>" maxlength="100">
            </div>
            <div class="form-group mb-none">
                <label for="expires_days"><?= _e('admin_settings.scim.expires_days_label') ?></label>
                <select id="expires_days" name="expires_days" class="form-control">
                    <option value="30"><?= _e('admin_settings.scim.expires_30') ?></option>
                    <option value="90" selected><?= _e('admin_settings.scim.expires_90') ?></option>
                    <option value="180"><?= _e('admin_settings.scim.expires_180') ?></option>
                    <option value="365"><?= _e('admin_settings.scim.expires_365') ?></option>
                    <option value="0"><?= _e('admin_settings.scim.expires_never') ?></option>
                </select>
            </div>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-scim-token"><?= _e('admin_settings.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('key') ?> <?= _e('admin_settings.scim.generate_token_btn') ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Neues Mapping anlegen -->
<div id="modal-create-scim-mapping" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createScimMappingModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createScimMappingModalTitle" class="mt-none mb-none"><?= _e('admin_settings.scim.modal_mapping_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-scim-mapping" aria-label="<?= _e('admin_settings.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form action="/admin/scim/mappings" method="POST" class="form-stack">
            <?= CsrfMiddleware::field() ?>
            <div class="form-group mb-none">
                <label for="scim_group_name"><?= _e('admin_settings.scim.idp_group_label') ?></label>
                <input type="text" id="scim_group_name" name="scim_group_name" class="form-control" required placeholder="<?= _e('admin_settings.scim.idp_group_placeholder') ?>" maxlength="150">
                <small class="text-muted"><?= _e('admin_settings.scim.idp_group_hint') ?></small>
            </div>
            <div class="form-group mb-none">
                <label for="target_role_id"><?= _e('admin_settings.scim.target_role_label') ?></label>
                <select id="target_role_id" name="target_role_id" class="form-control" required>
                    <option value=""><?= _e('admin_settings.scim.select_role_placeholder') ?></option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= (int) $r->id ?>"><?= e((string) $r->name) ?> (<?= e((string) $r->slug) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-none">
                <label for="target_service_center_id"><?= _e('admin_settings.scim.target_center_label') ?></label>
                <select id="target_service_center_id" name="target_service_center_id" class="form-control">
                    <option value=""><?= _e('admin_settings.scim.no_center_option') ?></option>
                    <?php foreach ($centers as $c): ?>
                        <option value="<?= (int) $c->id ?>"><?= e((string) $c->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-scim-mapping"><?= _e('admin_settings.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('plus') ?> <?= _e('admin_settings.scim.save_mapping_btn') ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
