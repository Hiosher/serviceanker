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
    <div class="card-header flex-between">
        <h2><?= $isEdit ? 'Connector bearbeiten: ' . e($connector->name) : 'Neuen Inventar-Connector (CMDB) anlegen' ?></h2>
        <a href="/admin/cmdb/external" class="btn btn-secondary btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
        </a>
    </div>

    <div class="card-body">
        <form method="post" action="<?= $isEdit ? '/admin/cmdb/external/' . (int) $connector->id : '/admin/cmdb/external' ?>" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-0">
                <label for="name">Bezeichnung des Systems *</label>
                <input type="text" id="name" name="name" class="form-control" required
                       placeholder="z. B. i-doit Rechenzentrum"
                       value="<?= e($connector->name ?? '') ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="provider">System-Typ *</label>
                    <select id="provider" name="provider" class="form-control" required>
                        <?php foreach ($providers as $p): ?>
                            <option value="<?= e($p->value) ?>" <?= ($connector && $connector->provider === $p) ? 'selected' : '' ?>>
                                <?= e($p->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="sync_mode">Synchronisations-Modus *</label>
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
                <label for="api_url">API-URL *</label>
                <input type="url" id="api_url" name="api_url" class="form-control text-mono" required
                       placeholder="https://cmdb.firma.local/src/jsonrpc.php"
                       value="<?= e($connector->apiUrl ?? '') ?>">
            </div>

            <div class="form-group mb-0">
                <label for="api_key">API-Token / Schlüssel <?= $isEdit ? '(leer lassen, um bestehenden beizubehalten)' : '*' ?></label>
                <input type="password" id="api_key" name="api_key" class="form-control"
                       autocomplete="new-password"
                       placeholder="<?= $isEdit ? '••••••••••••••••' : 'Geheimer API-Schlüssel' ?>"
                       <?= $isEdit ? '' : 'required' ?>>
            </div>

            <div class="form-group mb-0">
                <label for="webhook_secret">Webhook-Secret (HMAC-SHA256 / Bearer) <?= ($isEdit && $connector->hasWebhookSecret()) ? '(hinterlegt – leer lassen, um beizubehalten)' : '(optional)' ?></label>
                <input type="password" id="webhook_secret" name="webhook_secret" class="form-control"
                       autocomplete="new-password"
                       placeholder="<?= ($isEdit && $connector->hasWebhookSecret()) ? '••••••••••••••••' : 'Geheimes Secret für POST /api/cmdb/external/webhook' ?>">
                <small class="form-hint text-muted">Ermöglicht authentifizierte Push-Webhooks über <code>X-Webhook-Signature</code> (HMAC-SHA256) oder <code>Authorization: Bearer</code>.</small>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="sync_interval_minutes">Abgleich-Intervall (Minuten)</label>
                    <input type="number" id="sync_interval_minutes" name="sync_interval_minutes" class="form-control"
                           min="5" max="1440" step="5"
                           value="<?= (int) ($connector->syncIntervalMinutes ?? 30) ?>">
                    <small class="form-hint text-muted">Zulässiger Bereich: 5 bis 1440 Minuten</small>
                </div>

                <div class="form-group mb-0 adm-cmdb-checkbox-align">
                    <label class="radio-inline-label">
                        <input type="checkbox" name="is_active" value="1" <?= (!$connector || $connector->isActive) ? 'checked' : '' ?>>
                        <span>Connector aktivieren und periodisch abfragen</span>
                    </label>
                </div>
            </div>

            <div class="flex-between adm-int-form-footer">
                <a href="/admin/cmdb/external" class="btn btn-secondary">Abbrechen</a>
                <button type="submit" class="btn btn-primary">
                    <?= $isEdit ? 'Änderungen speichern' : 'Connector anlegen' ?>
                </button>
            </div>
        </form>
    </div>
</div>
