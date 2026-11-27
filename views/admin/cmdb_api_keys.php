<?php
declare(strict_types=1);

/**
 * @var string|null $pageTitle
 * @var list<\App\Models\CmdbApiKey> $keys
 * @var list<\App\Enums\CiType> $ciTypes
 */
use App\Core\Session;

$newApiKey = Session::getFlash('new_api_key');
$csrfToken = Session::getCsrfToken();
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/cmdb" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zum Inventar
        </a>
    </div>
</div>

<?php if ($newApiKey): ?>
    <div class="alert alert-warning mb-lg">
        <div class="adm-int-secret-title">
            <?= svg_icon('warning') ?>
            <strong>Neuer API-Schlüssel</strong>
        </div>
        <p class="adm-int-secret-desc">
            Kopiere diesen Schlüssel jetzt. Er wird danach nicht mehr angezeigt.
        </p>
        <div class="adm-int-copy-line">
            <input type="text" id="new_key_field" class="form-control text-mono fw-bold adm-int-secret-input" value="<?= e((string) $newApiKey) ?>" readonly>
            <button type="button" class="btn btn-secondary" data-copy-target="new_key_field">
                <?= svg_icon('copy') ?> Kopieren
            </button>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= (int) count($keys) ?> Schlüssel</span>
        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-api-key">
            <?= svg_icon('plus') ?> Neuer Schlüssel
        </button>
    </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Name / System</th>
                            <th>Status</th>
                            <th>Erlaubte Typen</th>
                            <th>Letzte Nutzung</th>
                            <th class="text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($keys)): ?>
                            <tr>
                                <td colspan="5" class="empty-cell">
                                    Es wurden noch keine API-Schlüssel angelegt.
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
                                            <span class="badge badge-success">Aktiv</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Deaktiviert</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($k->allowedCiTypes)): ?>
                                            <span class="badge badge-neutral">Alle Typen</span>
                                        <?php else: ?>
                                            <div class="adm-int-badge-wrap">
                                                <?php foreach ($k->allowedCiTypes as $t): ?>
                                                    <span class="badge badge-info"><?= e((string) $t) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-muted text-mono">
                                        <?= $k->lastUsedAt ? e(\App\Core\View::formatLocal($k->lastUsedAt, 'd.m.Y H:i')) : 'Noch nie' ?>
                                    </td>
                                    <td class="text-right">
                                        <div class="action-group">
                                            <form method="post" action="/admin/cmdb/api-keys/<?= (int) $k->id ?>/toggle" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm" title="<?= $k->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                    <?= $k->isActive ? svg_icon('pause') : svg_icon('play') ?>
                                                </button>
                                            </form>
                                            <form method="post" action="/admin/cmdb/api-keys/<?= (int) $k->id ?>/delete" class="inline-form" data-confirm="Möchtest du diesen API-Schlüssel wirklich löschen?" data-confirm-title="API-Schlüssel löschen">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm text-danger" title="Löschen">
                                                    <?= svg_icon('trash') ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
        </div>
    </div>
    <div class="card-footer">
        <div class="adm-int-endpoint-meta text-muted mt-0">
            <strong>Schnittstelle:</strong> <code class="adm-int-code-chip text-mono">POST /api/v1/cmdb/ingest</code>
            &middot; Header: <code class="adm-int-code-chip text-mono">X-API-Key: sa_disc_...</code> &middot; Format: JSON
        </div>
    </div>
</div>

<div id="modal-create-api-key" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createApiKeyModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createApiKeyModalTitle" class="mt-0 mb-0">Neuen Schlüssel erstellen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-api-key" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>

        <form method="post" action="/admin/cmdb/api-keys" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-0">
                <label for="name">Bezeichnung *</label>
                <input type="text" id="name" name="name" class="form-control" required placeholder="z. B. Intune Sync Agent, Lansweeper DC1">
            </div>

            <div class="form-group mb-0">
                <label>Erlaubte Gerätetypen (optional)</label>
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
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-api-key">Abbrechen</button>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('key') ?> Schlüssel erstellen
                </button>
            </div>
        </form>
    </div>
</div>
