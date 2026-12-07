<?php
declare(strict_types=1);

use App\Core\Session;
use App\Enums\CmdbProviderType;
use App\Enums\CmdbSyncMode;
use App\Models\CmdbExternalConnector;

/**
 * @var CmdbExternalConnector|null $connector
 * @var list<CmdbProviderType> $providers
 * @var list<CmdbSyncMode> $syncModes
 * @var string|null $flashError
 */

$isEdit = $connector !== null;
$csrfToken = Session::getCsrfToken();
?>

<div class="card adm-cmdb-form-card">
    <div class="card-header flex-between justify-content-end">
        <a href="/admin/cmdb/external" class="btn btn-secondary btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('cmdb.external.form.btn_back') ?>
        </a>
    </div>

    <div class="card-body">
        <form method="post" action="<?= $isEdit ? '/admin/cmdb/external/' . (int) $connector->id : '/admin/cmdb/external' ?>" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-0">
                <label for="name"><?= _e('cmdb.external.form.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" required
                       placeholder="<?= _e('cmdb.external.form.field_name_ph') ?>"
                       value="<?= e($connector->name ?? '') ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="provider"><?= _e('cmdb.external.form.field_provider') ?></label>
                    <select id="provider" name="provider" class="form-control" required>
                        <?php foreach ($providers as $p): ?>
                            <option value="<?= e($p->value) ?>" <?= ($connector && $connector->provider === $p) ? 'selected' : '' ?>>
                                <?= e($p->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="sync_mode"><?= _e('cmdb.external.form.field_sync_mode') ?></label>
                    <select id="sync_mode" name="sync_mode" class="form-control" required>
                        <?php foreach ($syncModes as $m): ?>
                            <option value="<?= e($m->value) ?>" <?= ($connector && $connector->syncMode === $m) ? 'selected' : '' ?>>
                                <?= e($m->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="api_url"><?= _e('cmdb.external.form.field_api_url') ?></label>
                <input type="url" id="api_url" name="api_url" class="form-control text-mono" required
                       placeholder="<?= _e('cmdb.external.form.field_api_url_ph') ?>"
                       value="<?= e($connector->apiUrl ?? '') ?>">
            </div>

            <div class="form-group mb-0">
                <label for="api_key"><?= $isEdit ? _e('cmdb.external.form.field_api_key_edit') : _e('cmdb.external.form.field_api_key_create') ?></label>
                <input type="password" id="api_key" name="api_key" class="form-control"
                       autocomplete="new-password"
                       placeholder="<?= $isEdit ? '••••••••••••••••' : _e('cmdb.external.form.field_api_key_ph') ?>"
                       <?= $isEdit ? '' : 'required' ?>>
            </div>

            <div class="form-group mb-0">
                <label for="webhook_secret"><?= ($isEdit && $connector->hasWebhookSecret()) ? _e('cmdb.external.form.field_webhook_set') : _e('cmdb.external.form.field_webhook_optional') ?></label>
                <input type="password" id="webhook_secret" name="webhook_secret" class="form-control"
                       autocomplete="new-password"
                       placeholder="<?= ($isEdit && $connector->hasWebhookSecret()) ? '••••••••••••••••' : _e('cmdb.external.form.field_webhook_ph') ?>">
                <small class="form-hint text-muted"><?= _e('cmdb.external.form.field_webhook_hint_pre') ?> <code>X-Webhook-Signature</code> <?= _e('cmdb.external.form.field_webhook_hint_mid') ?> <code>Authorization: Bearer</code><?= _e('cmdb.external.form.field_webhook_hint_end') ?></small>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="sync_interval_minutes"><?= _e('cmdb.external.form.field_interval') ?></label>
                    <input type="number" id="sync_interval_minutes" name="sync_interval_minutes" class="form-control"
                           min="5" max="1440" step="5"
                           value="<?= (int) ($connector->syncIntervalMinutes ?? 30) ?>">
                    <small class="form-hint text-muted"><?= _e('cmdb.external.form.field_interval_hint') ?></small>
                </div>

                <div class="form-group mb-0 adm-cmdb-checkbox-align">
                    <label class="radio-inline-label">
                        <input type="checkbox" name="is_active" value="1" <?= (!$connector || $connector->isActive) ? 'checked' : '' ?>>
                        <span><?= _e('cmdb.external.form.field_is_active') ?></span>
                    </label>
                </div>
            </div>

            <div class="flex-between adm-int-form-footer">
                <a href="/admin/cmdb/external" class="btn btn-secondary"><?= _e('cmdb.common.btn_cancel') ?></a>
                <button type="submit" class="btn btn-primary">
                    <?= $isEdit ? _e('cmdb.common.btn_save_changes') : _e('cmdb.external.form.btn_submit_create') ?>
                </button>
            </div>
        </form>
    </div>
</div>
