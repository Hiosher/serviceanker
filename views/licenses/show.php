<?php
/**
 * @var \App\Models\SoftwareLicense $license
 * @var list<\App\Models\LicenseAssignment> $assignments
 * @var array{
 *     totalQuantity: int,
 *     assignedQuantity: int,
 *     availableQuantity: int,
 *     quotient: float,
 *     status: string
 * } $compliance
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\ConfigurationItem> $cis
 */
?>
<div class="mb-3 flex-between">
    <a href="/licenses" class="btn btn-outline btn-sm">&larr; Zurück zur SAM-Übersicht</a>
    <div class="d-flex gap-2">
        <?php if (\App\Core\Session::hasPermission('license.manage')): ?>
            <a href="/licenses/<?= e($license->id) ?>/edit" class="btn btn-primary btn-sm">
                <?= svg_icon('edit') ?> Bearbeiten
            </a>
            <form method="post" action="/licenses/<?= e($license->id) ?>/delete" data-confirm="Möchtest du diesen Lizenzpool wirklich löschen? Alle Zuweisungen werden aufgehoben." data-confirm-title="Lizenzpool löschen" style="display:inline;">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-outline text-danger btn-sm">
                    <?= svg_icon('trash') ?> Löschen
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid-two-col mb-4">
    <!-- Stammdaten Lizenzpool -->
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <h2 class="h4 mb-0"><?= e($license->name) ?></h2>
                <div class="text-muted"><?= e($license->publisher) ?></div>
            </div>
            <span class="badge badge-neutral">
                <?= e($license->licenseModel->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4 text-muted">Lizenzmodell:</dt>
                <dd class="col-sm-8"><?= e($license->licenseModel->label()) ?></dd>

                <dt class="col-sm-4 text-muted">Vertrag:</dt>
                <dd class="col-sm-8">
                    <?php if ($license->contractId): ?>
                        <a href="/contracts/<?= e($license->contractId) ?>" class="fw-bold">
                            <?= e($license->contractNumber ?? ('Vertrag #' . $license->contractId)) ?> – <?= e($license->contractTitle ?? '') ?>
                        </a>
                    <?php else: ?>
                        <span class="text-muted">Kein Vertrag verknüpft</span>
                    <?php endif; ?>
                </dd>

                <dt class="col-sm-4 text-muted">Laufzeit / Ablauf:</dt>
                <dd class="col-sm-8">
                    <?= $license->expiryDate ? e(\App\Core\View::formatLocal($license->expiryDate, 'd.m.Y')) : '<span class="text-muted">Unbefristet</span>' ?>
                </dd>

                <dt class="col-sm-4 text-muted">Erfasst am:</dt>
                <dd class="col-sm-8"><?= e(\App\Core\View::formatLocal($license->createdAt, 'd.m.Y H:i')) ?></dd>
            </dl>
        </div>
    </div>

    <!-- Soll-Ist Compliance Quotient -->
    <div class="card">
        <div class="card-header flex-between">
            <h3 class="h5 mb-0">Compliance-Quotient (Soll vs. Ist)</h3>
            <?php if ($license->isOverbooked()): ?>
                <span class="badge badge-danger">Unterlizenzierung</span>
            <?php elseif ($compliance['assignedQuantity'] === $compliance['totalQuantity']): ?>
                <span class="badge badge-warning">Voll ausgelastet</span>
            <?php else: ?>
                <span class="badge badge-success">Konform</span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="mb-3">
                <div class="d-flex justify-content-between mb-1">
                    <span class="fw-bold">Auslastung: <?= $compliance['assignedQuantity'] ?> von <?= $compliance['totalQuantity'] ?> Seats</span>
                    <span class="font-monospace fw-bold"><?= $license->getUtilizationPercentage() ?>%</span>
                </div>
                <div class="progress" style="height: 12px; background: #e2e8f0; border-radius: 6px; overflow: hidden;">
                    <div style="width: <?= min(100, $license->getUtilizationPercentage()) ?>%; height: 100%; background: <?= $license->isOverbooked() ? '#ef4444' : ($license->getUtilizationPercentage() >= 90 ? '#f59e0b' : '#10b981') ?>;"></div>
                </div>
            </div>

            <div class="grid-three-col text-center pt-2">
                <div class="p-2 border rounded">
                    <div class="text-muted small">Erworben (Soll)</div>
                    <div class="h4 mb-0"><?= $compliance['totalQuantity'] ?></div>
                </div>
                <div class="p-2 border rounded">
                    <div class="text-muted small">Zugewiesen (Ist)</div>
                    <div class="h4 mb-0"><?= $compliance['assignedQuantity'] ?></div>
                </div>
                <div class="p-2 border rounded">
                    <div class="text-muted small">Freie Seats</div>
                    <div class="h4 mb-0 <?= $compliance['availableQuantity'] < 0 ? 'text-danger' : 'text-success' ?>">
                        <?= $compliance['availableQuantity'] ?>
                    </div>
                </div>
            </div>

            <?php if ($license->isOverbooked()): ?>
                <div class="alert alert-danger mt-3 mb-0 p-2 small">
                    <strong>Warnung:</strong> Dieser Pool ist um <?= abs($compliance['availableQuantity']) ?> Lizenzen überbucht. Bei einem Hersteller-Audit drohen Nachlizenzierungsgebühren.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Zuweisungen -->
<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <h3 class="h5 mb-0">Aktive Zuweisungen (<?= count($assignments) ?>)</h3>
            <small class="text-muted">Benutzer oder Configuration Items mit zugewiesener Lizenz.</small>
        </div>
        <?php if (\App\Core\Session::hasPermission('license.assign')): ?>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modal-assign-license').style.display='block'">
                + Lizenz zuweisen
            </button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Typ</th>
                    <th>Zugewiesen an</th>
                    <th>Details</th>
                    <th>Zugewiesen am</th>
                    <?php if (\App\Core\Session::hasPermission('license.assign')): ?>
                        <th class="text-end">Aktion</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-3">
                            Noch keine Zuweisungen vorgenommen.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($assignments as $a): ?>
                        <tr>
                            <td>
                                <span class="badge <?= $a->isUserAssignment() ? 'badge-primary' : 'badge-neutral' ?>">
                                    <?= $a->isUserAssignment() ? 'Benutzer' : 'Endgerät (CI)' ?>
                                </span>
                            </td>
                            <td>
                                <strong><?= e($a->getTargetLabel()) ?></strong>
                            </td>
                            <td>
                                <?php if ($a->isUserAssignment()): ?>
                                    <span class="text-muted small"><?= e($a->userEmail ?? '—') ?></span>
                                <?php else: ?>
                                    <a href="/cmdb/<?= e($a->ciItemId) ?>" class="small font-monospace">
                                        <?= e($a->ciNumber ?? ('CI #' . $a->ciItemId)) ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td><?= e(\App\Core\View::formatLocal($a->assignedAt, 'd.m.Y H:i')) ?></td>
                            <?php if (\App\Core\Session::hasPermission('license.assign')): ?>
                                <td class="text-end">
                                    <form method="post" action="/licenses/<?= e($license->id) ?>/unassign" style="display:inline;" data-confirm="Möchtest du diese Lizenzzuweisung wirklich aufheben?" data-confirm-title="Lizenzzuweisung aufheben">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="assignment_id" value="<?= e($a->id) ?>">
                                        <button type="submit" class="btn btn-link text-danger btn-xs p-0">Entziehen</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Lizenz zuweisen -->
<div id="modal-assign-license" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:550px; margin:80px auto; background:var(--bg-surface); border:1px solid var(--border-color); padding:24px; border-radius:var(--radius);">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3 class="h5 mb-0">Lizenz zuweisen</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-assign-license').style.display='none'"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/licenses/<?= e($license->id) ?>/assign" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label>Zuweisungstyp *</label>
                <div class="d-flex gap-4">
                    <label class="form-check-label">
                        <input type="radio" name="target_type" value="user" checked onchange="toggleTargetType('user')">
                        Benutzer (Named User)
                    </label>
                    <label class="form-check-label">
                        <input type="radio" name="target_type" value="ci" onchange="toggleTargetType('ci')">
                        Endgerät / CI (Device)
                    </label>
                </div>
            </div>

            <div class="form-group" id="group-user">
                <label for="assign_user_id">Benutzer auswählen</label>
                <select id="assign_user_id" name="user_id" class="form-control" data-searchable="true">
                    <option value="">-- Benutzer auswählen --</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= e($u->id) ?>">
                            <?= e($u->fullName()) ?> (<?= e($u->email) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" id="group-ci" style="display:none;">
                <label for="assign_ci_item_id">Configuration Item auswählen</label>
                <select id="assign_ci_item_id" name="ci_item_id" class="form-control" data-searchable="true">
                    <option value="">-- CI auswählen --</option>
                    <?php foreach ($cis as $c): ?>
                        <option value="<?= e($c->id) ?>">
                            <?= e($c->ciNumber) ?> – <?= e($c->name) ?> (<?= e($c->type->label()) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-assign-license').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Zuweisen</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleTargetType(type) {
    var userGroup = document.getElementById('group-user');
    var ciGroup = document.getElementById('group-ci');
    if (type === 'user') {
        userGroup.style.display = 'block';
        ciGroup.style.display = 'none';
        document.getElementById('assign_ci_item_id').value = '';
    } else {
        userGroup.style.display = 'none';
        ciGroup.style.display = 'block';
        document.getElementById('assign_user_id').value = '';
    }
}
</script>

