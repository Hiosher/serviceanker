<?php
/**
 * @var list<\App\Models\CmdbApiKey> $keys
 * @var list<\App\Enums\CiType> $ciTypes
 */
use App\Core\Session;

$newApiKey = Session::getFlash('new_api_key');
?>
<div class="mb-4 flex-between">
    <div>
        <h2>CMDB Discovery API-Schlüssel</h2>
        <p class="text-muted">
            Verwaltung von REST-API-Schlüsseln für automatisierte Netzwerk- und Endpoint-Scanner (Lansweeper, Microsoft Intune, OCS Inventory).
        </p>
    </div>
    <a href="/cmdb" class="btn btn-outline btn-sm">&larr; Zurück zur CMDB</a>
</div>

<?php if ($newApiKey): ?>
    <div class="alert alert-warning mb-4" style="border-left: 5px solid #f59e0b; background: #fffbeb; padding: 1.25rem;">
        <h4 style="color: #b45309; margin-top:0;">⚠️ Neuer API-Schlüssel erstellt!</h4>
        <p class="mb-2">
            Kopieren Sie diesen Schlüssel <strong>jetzt</strong>. Er wird aus Sicherheitsgründen im Klartext niemals wieder angezeigt!
        </p>
        <div class="d-flex align-items-center gap-2">
            <input type="text" id="new_key_field" class="form-control font-monospace" style="font-weight:700; background:#ffffff; color:#0f172a;" value="<?= e($newApiKey) ?>" readonly>
            <button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('new_key_field').value); alert('API-Schlüssel in Zwischenablage kopiert!');">
                📋 Kopieren
            </button>
        </div>
        <small class="text-muted mt-2 d-block">
            Verwendung im Scanner-Header: <code>X-API-Key: <?= e($newApiKey) ?></code> oder <code>Authorization: Bearer <?= e($newApiKey) ?></code>
        </small>
    </div>
<?php endif; ?>

<div class="grid-two-col mb-4">
    <!-- Liste bestehender API-Schlüssel -->
    <div class="card">
        <div class="card-header flex-between">
            <h3>Registrierte Scanner-Schlüssel</h3>
            <span class="badge bg-secondary"><?= count($keys) ?> Schlüssel</span>
        </div>
        <div class="card-body p-0">
            <?php if (empty($keys)): ?>
                <div class="p-4 text-center text-muted">
                    Es wurden noch keine API-Schlüssel für Discovery-Scanner angelegt.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>Name / System</th>
                                <th>Status</th>
                                <th>Zulässige Typen</th>
                                <th>Letzte Nutzung</th>
                                <th class="text-end">Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($keys as $k): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($k->name) ?></strong>
                                        <div class="font-monospace text-muted small">Hash: <?= e(substr($k->apiKeyHash, 0, 12)) ?>...</div>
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
                                        <?= $k->lastUsedAt ? e($k->lastUsedAt->format('d.m.Y H:i')) . ' UTC' : 'Noch nie' ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <form method="post" action="/admin/cmdb/api-keys/<?= e($k->id) ?>/toggle" class="d-inline">
                                                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm" title="<?= $k->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                    <?= $k->isActive ? '⏸️' : '▶️' ?>
                                                </button>
                                            </form>
                                            <form method="post" action="/admin/cmdb/api-keys/<?= e($k->id) ?>/delete" class="d-inline" onsubmit="return confirm('API-Schlüssel wirklich löschen?');">
                                                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm text-danger" title="Löschen">
                                                    🗑️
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
            <h3>Neuen Discovery-Schlüssel erzeugen</h3>
            <p class="text-muted small">Erzeugt ein kryptografisches Token zur automatischen Übergabe von Hardwaredaten.</p>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/cmdb/api-keys" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">

                <div class="form-group mb-3">
                    <label for="name">Bezeichnung / Scanner-Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="z.B. Intune Sync Agent, Lansweeper DC1">
                </div>

                <div class="form-group mb-3">
                    <label class="d-block mb-1">Erlaubte CI-Typen (optional einschränken)</label>
                    <small class="text-muted d-block mb-2">Wenn nichts ausgewählt ist, darf der Scanner alle CI-Typen importieren.</small>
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
                    🔑 Schlüssel generieren
                </button>
            </form>

            <hr class="my-3">
            <div class="small text-muted">
                <strong>API Endpunkt Dokumentation:</strong><br>
                <code>POST /api/v1/cmdb/ingest</code><br>
                Header: <code>X-API-Key: sa_disc_...</code><br>
                Content-Type: <code>application/json</code><br>
                Payload: JSON-Objekt oder Array mit Feldern: <code>name</code>, <code>asset_tag</code>, <code>ci_type</code>, <code>ip_address</code>, <code>serial_number</code>, <code>mac_address</code>, <code>os</code>, <code>ram_gb</code>, <code>cpu</code>.
            </div>
        </div>
    </div>
</div>
