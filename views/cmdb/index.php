<?php
/**
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var string $selectedType
 * @var string $selectedStatus
 * @var string $search
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Configuration Management Database (CMDB)</h2>
            <p class="text-muted">Erfassung und Steuerung aller Configuration Items (CIs), Hardware-, Software- und Cloud-Assets nach ITIL v4.</p>
        </div>
        <div class="d-flex gap-2">
            <?php if (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('system.settings')): ?>
                <a href="/admin/cmdb/api-keys" class="btn btn-outline btn-sm">
                    🔑 Discovery API-Keys
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('system.settings') || \App\Core\Session::hasPermission('ticket.work') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
                <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('modal-create-ci').style.display='block'">
                    + Neues CI anlegen
                </button>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="/cmdb" class="filter-bar">
        <div class="form-group">
            <label for="filter-type">CI-Typ</label>
            <select id="filter-type" name="type" class="form-control">
                <option value="">Alle Typen</option>
                <?php foreach ($ciTypes as $t): ?>
                    <option value="<?= e($t->value) ?>" <?= $selectedType === $t->value ? 'selected' : '' ?>>
                        <?= e($t->icon() . ' ' . $t->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="filter-status">Betriebsstatus</label>
            <select id="filter-status" name="status" class="form-control">
                <option value="">Alle Status</option>
                <?php foreach ($ciStatuses as $s): ?>
                    <option value="<?= e($s->value) ?>" <?= $selectedStatus === $s->value ? 'selected' : '' ?>>
                        <?= e($s->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="flex:2;">
            <label for="filter-q">Suche (Name, CI-Nummer, IP, Standort)</label>
            <input type="text" id="filter-q" name="q" value="<?= e($search) ?>" class="form-control" placeholder="z.B. SRV-DB-01 oder 192.168.10...">
        </div>

        <div class="form-group align-self-end">
            <button type="submit" class="btn btn-secondary">Filtern</button>
            <a href="/cmdb" class="btn btn-outline">Zurücksetzen</a>
        </div>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>CI-Nummer</th>
                    <th>Asset-Tag</th>
                    <th>Name / Hostname</th>
                    <th>Typ</th>
                    <th>Status</th>
                    <th>Verantwortlicher</th>
                    <th>IP-Adresse</th>
                    <th>Standort</th>
                    <th>Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($cis)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">
                            Keine Configuration Items für die gewählten Filterkriterien gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($cis as $ci): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= e($ci->id) ?>" class="fw-bold font-monospace">
                                    <?= e($ci->ciNumber) ?>
                                </a>
                            </td>
                            <td>
                                <?php if ($ci->assetTag): ?>
                                    <span class="badge bg-secondary font-monospace"><?= e($ci->assetTag) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ci->name) ?></td>
                            <td>
                                <span><?= e($ci->type->icon()) ?></span>
                                <small class="text-muted"><?= e($ci->type->label()) ?></small>
                            </td>
                            <td>
                                <span class="badge <?= e($ci->status->badgeClass()) ?>">
                                    <?= e($ci->status->label()) ?>
                                </span>
                            </td>
                            <td><?= e($ci->ownerName ?? '—') ?></td>
                            <td><code><?= e($ci->ipAddress ?? '—') ?></code></td>
                            <td><?= e($ci->location ?? '—') ?></td>
                            <td>
                                <div class="d-inline-flex gap-1">
                                    <a href="/cmdb/<?= e($ci->id) ?>" class="btn btn-outline btn-sm">Details &rarr;</a>
                                    <a href="/cmdb/<?= e($ci->id) ?>/label" class="btn btn-outline btn-sm" title="Asset-Label">🏷️</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Neues CI anlegen -->
<div id="modal-create-ci" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:600px; margin:60px auto; background:#fff; padding:24px; border-radius:8px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Neues Configuration Item erfassen</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-create-ci').style.display='none'">✕</button>
        </div>
        <form method="post" action="/cmdb" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="ci_number">CI-Nummer *</label>
                    <input type="text" id="ci_number" name="ci_number" class="form-control" required placeholder="z.B. CI-SRV-001">
                </div>
                <div class="form-group">
                    <label for="name">Name / Hostname *</label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="z.B. prod-db-primary">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="asset_tag">Asset-Tag / Inventarnummer</label>
                    <input type="text" id="asset_tag" name="asset_tag" class="form-control" placeholder="z.B. TAG-2026-00042">
                </div>
                <div class="form-group">
                    <label for="barcode_data">Barcode-Wert (optional)</label>
                    <input type="text" id="barcode_data" name="barcode_data" class="form-control" placeholder="z.B. 100042">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="type">CI-Typ *</label>
                    <select id="type" name="type" class="form-control" required>
                        <?php foreach ($ciTypes as $t): ?>
                            <option value="<?= e($t->value) ?>"><?= e($t->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status">Status *</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>"><?= e($s->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="ip_address">IP-Adresse</label>
                    <input type="text" id="ip_address" name="ip_address" class="form-control" placeholder="z.B. 10.0.1.50">
                </div>
                <div class="form-group">
                    <label for="location">Standort / RZ</label>
                    <input type="text" id="location" name="location" class="form-control" placeholder="z.B. RZ Frankfurt Rack 12">
                </div>
            </div>

            <div class="form-group">
                <label for="attributes">Technische Attribute (JSON)</label>
                <textarea id="attributes" name="attributes" class="form-control" rows="3" placeholder='{"os": "Ubuntu 24.04", "ram_gb": 64, "cpu_cores": 16}'></textarea>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-create-ci').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">CI speichern</button>
            </div>
        </form>
    </div>
</div>
