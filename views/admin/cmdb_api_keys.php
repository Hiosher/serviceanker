<?php
/**
 * @var string|null $pageTitle
 * @var list<\App\Models\CmdbApiKey> $keys
 * @var list<\App\Enums\CiType> $ciTypes
 */
use App\Core\Session;

$newApiKey = Session::getFlash('new_api_key');
?>
<div class="mb-4 flex-between">
    <div>
        <h2>API-Schlüssel (Inventar)</h2>
    </div>
    <a href="/cmdb" class="btn btn-outline btn-sm">&larr; Zurück zum Inventar</a>
</div>

<?php if ($newApiKey): ?>
    <div class="alert alert-warning mb-4" style="border-left: 5px solid #f59e0b; background: #fffbeb; padding: 1.25rem;">
        <h4 style="color: #b45309; margin-top:0; display:flex; align-items:center; gap:0.4rem;"><?= svg_icon('warning') ?> Neuer API-Schlüssel</h4>
        <p class="mb-2">
            Kopieren Sie diesen Schlüssel jetzt. Er wird danach nicht mehr angezeigt.
        </p>
        <div class="d-flex align-items-center gap-2">
            <input type="text" id="new_key_field" class="form-control font-monospace" style="font-weight:700; background:#ffffff; color:#0f172a;" value="<?= e($newApiKey) ?>" readonly>
            <button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('new_key_field').value); window.ServiceAnker ? window.ServiceAnker.toast.success('API-Schlüssel in Zwischenablage kopiert!') : null;">
                <?= svg_icon('copy') ?> Kopieren
            </button>
        </div>
    </div>
<?php endif; ?>

<div class="grid-two-col mb-4">
    <!-- Liste bestehender API-Schlüssel -->
    <div class="card">
        <div class="card-header flex-between">
            <h3>API-Schlüssel</h3>
            <span class="badge bg-secondary"><?= count($keys) ?> Schlüssel</span>
        </div>
        <div class="card-body p-0">
            <?php if (empty($keys)): ?>
                <div class="p-4 text-center text-muted">
                    Es wurden noch keine API-Schlüssel angelegt.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Name / System</th>
                                <th>Status</th>
                                <th>Erlaubte Typen</th>
                                <th>Letzte Nutzung</th>
                                <th class="text-end">Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($keys as $k): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($k->name) ?></strong>
                                    </td>
                                    <td>
                                        <?php if ($k->isActive): ?>
                                            <span class="badge bg-success">Aktiv</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Deaktiviert</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($k->allowedCiTypes)): ?>
                                            <span class="badge bg-light text-dark border">Alle Typen</span>
                                        <?php else: ?>
                                            <?php foreach ($k->allowedCiTypes as $t): ?>
                                                <span class="badge bg-secondary small"><?= e($t) ?></span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-muted">
                                        <?= $k->lastUsedAt ? e(\App\Core\View::formatLocal($k->lastUsedAt, 'd.m.Y H:i')) : 'Noch nie' ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <form method="post" action="/admin/cmdb/api-keys/<?= e($k->id) ?>/toggle" class="d-inline">
                                                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm" title="<?= $k->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                    <?= $k->isActive ? svg_icon('pause') : svg_icon('play') ?>
                                                </button>
                                            </form>
                                            <form method="post" action="/admin/cmdb/api-keys/<?= e($k->id) ?>/delete" class="d-inline" data-confirm="API-Schlüssel wirklich löschen?" data-confirm-title="API-Schlüssel löschen">
                                                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm text-danger" title="Löschen">
                                                    <?= svg_icon('trash') ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Neuen API-Schlüssel erstellen -->
    <div class="card">
        <div class="card-header">
            <h3>Neuen Schlüssel erstellen</h3>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/cmdb/api-keys" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">

                <div class="form-group mb-3">
                    <label for="name">Bezeichnung *</label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="z.B. Intune Sync Agent, Lansweeper DC1">
                </div>

                <div class="form-group mb-3">
                    <label class="d-block mb-1">Erlaubte Gerätetypen (optional)</label>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($ciTypes as $ct): ?>
                            <label class="form-check-label d-inline-flex align-items-center gap-1 border p-1 px-2 rounded small" style="background:#f8fafc; cursor:pointer;">
                                <input type="checkbox" name="allowed_ci_types[]" value="<?= e($ct->value) ?>">
                                <?= e($ct->label()) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100">
                    <?= svg_icon('key') ?> Schlüssel erstellen
                </button>
            </form>

            <hr class="my-3">
            <div class="small text-muted">
                <strong>Schnittstelle:</strong> <code>POST /api/v1/cmdb/ingest</code><br>
                Header: <code>X-API-Key: sa_disc_...</code> &bull; Format: JSON
            </div>
        </div>
    </div>
</div>
