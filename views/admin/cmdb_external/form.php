<?php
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
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<div class="card" style="max-width:800px;margin:0 auto;">
    <div class="card-header flex-between">
        <h2><?= $isEdit ? 'Connector bearbeiten: ' . e($connector->name) : 'Neuen CMDB-Connector einbinden' ?></h2>
        <a href="/admin/cmdb/external" class="btn btn-secondary btn-sm">Zurück zur Übersicht</a>
    </div>

    <form method="post" action="<?= $isEdit ? '/admin/cmdb/external/' . e($connector->id) : '/admin/cmdb/external' ?>" class="form" style="padding:1.5rem;">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <div class="form-group mb-md">
            <label for="name" class="form-label" style="font-weight:600;">Bezeichnung des Systems *</label>
            <input type="text" id="name" name="name" class="form-control" required
                   placeholder="z. B. i-doit Rechenzentrum"
                   value="<?= e($connector->name ?? '') ?>">
            <small class="text-muted">Eindeutiger Name zur Identifikation im Service Desk.</small>
        </div>

        <div class="grid grid-2 mb-md" style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
            <div class="form-group mb-0">
                <label for="provider" class="form-label" style="font-weight:600;">System-Typ *</label>
                <select id="provider" name="provider" class="form-control" required>
                    <?php foreach ($providers as $p): ?>
                        <option value="<?= e($p->value) ?>" <?= ($connector && $connector->provider === $p) ? 'selected' : '' ?>>
                            <?= e($p->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="sync_mode" class="form-label" style="font-weight:600;">Synchronisations-Modus *</label>
                <select id="sync_mode" name="sync_mode" class="form-control" required>
                    <?php foreach ($syncModes as $m): ?>
                        <option value="<?= e($m->value) ?>" <?= ($connector && $connector->syncMode === $m) ? 'selected' : '' ?>>
                            <?= e($m->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group mb-md">
            <label for="api_url" class="form-label" style="font-weight:600;">API-URL *</label>
            <input type="url" id="api_url" name="api_url" class="form-control" required
                   placeholder="https://cmdb.firma.local/src/jsonrpc.php"
                   value="<?= e($connector->apiUrl ?? '') ?>">
            <small class="text-muted">Vollständiger HTTP/HTTPS-Endpunkt des Quellsystems.</small>
        </div>

        <div class="form-group mb-md">
            <label for="api_key" class="form-label" style="font-weight:600;">API-Token / Key <?= $isEdit ? '(Leer lassen, um bestehenden beizubehalten)' : '*' ?></label>
            <input type="password" id="api_key" name="api_key" class="form-control"
                   autocomplete="new-password"
                   placeholder="<?= $isEdit ? '••••••••••••••••' : 'Geheimer API-Key' ?>"
                   <?= $isEdit ? '' : 'required' ?>>
        </div>

        <div class="grid grid-2 mb-lg" style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
            <div class="form-group mb-0">
                <label for="sync_interval_minutes" class="form-label" style="font-weight:600;">Sync-Intervall (Minuten)</label>
                <input type="number" id="sync_interval_minutes" name="sync_interval_minutes" class="form-control"
                       min="5" max="1440" step="5"
                       value="<?= e($connector->syncIntervalMinutes ?? 30) ?>">
            </div>

            <div class="form-group mb-0" style="display:flex;align-items:center;padding-top:1.8rem;">
                <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;">
                    <input type="checkbox" name="is_active" value="1" <?= (!$connector || $connector->isActive) ? 'checked' : '' ?>>
                    Connector aktiv & periodisch abfragen
                </label>
            </div>
        </div>

        <div class="card-footer flex-between" style="padding-top:1.5rem;border-top:1px solid var(--border-color,#e2e8f0);display:flex;justify-content:space-between;">
            <a href="/admin/cmdb/external" class="btn btn-secondary">Abbrechen</a>
            <div style="display:flex;gap:0.5rem;">
                <button type="submit" class="btn btn-primary">
                    <?= $isEdit ? 'Änderungen speichern' : 'Connector anlegen' ?>
                </button>
            </div>
        </div>
    </form>
</div>

