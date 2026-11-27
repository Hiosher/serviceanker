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
$pct = (int) min(100, $license->getUtilizationPercentage());
$fillClass = $license->isOverbooked()
    ? 'utilization-fill-danger'
    : ($license->getUtilizationPercentage() >= 90 ? 'utilization-fill-warning' : '');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/licenses" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zur Lizenzverwaltung (SAM)</a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('license.manage')): ?>
            <form method="post" action="/licenses/<?= (int) $license->id ?>/delete" data-confirm="Möchtest du diesen Lizenzpool wirklich löschen? Alle Zuweisungen werden aufgehoben." data-confirm-title="Lizenzpool löschen" class="inline-form">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-outline text-danger btn-sm">
                    <?= svg_icon('trash') ?> Löschen
                </button>
            </form>
            <a href="/licenses/<?= (int) $license->id ?>/edit" class="btn btn-primary btn-sm">
                <?= svg_icon('edit') ?> Bearbeiten
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <div class="text-muted"><?= e($license->publisher) ?></div>
            </div>
            <span class="badge badge-neutral">
                <?= e($license->licenseModel->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt>Lizenzmodell:</dt>
                <dd><?= e($license->licenseModel->label()) ?></dd>

                <dt>Vertrag:</dt>
                <dd>
                    <?php if ($license->contractId): ?>
                        <a href="/contracts/<?= (int) $license->contractId ?>" class="fw-bold">
                            <?= e($license->contractNumber ?? ('Vertrag #' . (int) $license->contractId)) ?> – <?= e($license->contractTitle ?? '') ?>
                        </a>
                    <?php else: ?>
                        <span class="text-muted">Kein Vertrag verknüpft</span>
                    <?php endif; ?>
                </dd>

                <dt>Laufzeit / Ablauf:</dt>
                <dd>
                    <?= $license->expiryDate ? e(\App\Core\View::formatLocal($license->expiryDate, 'd.m.Y')) : '<span class="text-muted">Unbefristet</span>' ?>
                </dd>

                <dt>Erfasst am:</dt>
                <dd><?= e(\App\Core\View::formatLocal($license->createdAt, 'd.m.Y H:i')) ?></dd>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <h3>Konformitätsstatus (Soll vs. Ist)</h3>
            <?php if ($license->isOverbooked()): ?>
                <span class="badge badge-danger">Unterlizenzierung</span>
            <?php elseif ($compliance['assignedQuantity'] === $compliance['totalQuantity']): ?>
                <span class="badge badge-warning">Voll ausgelastet</span>
            <?php else: ?>
                <span class="badge badge-success">Konform</span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div>
                <div class="flex-between">
                    <span class="fw-bold">Auslastung: <?= (int) $compliance['assignedQuantity'] ?> von <?= (int) $compliance['totalQuantity'] ?> Lizenzen</span>
                    <span class="text-mono fw-bold"><?= (int) $license->getUtilizationPercentage() ?>%</span>
                </div>
                <div class="utilization-bar utilization-bar-lg mt-lg">
                    <div class="utilization-fill <?= $fillClass ?>" style="width: <?= $pct ?>%;"></div>
                </div>
            </div>

            <div class="sam-compliance-grid">
                <div class="sam-compliance-stat">
                    <small class="text-muted">Erworben (Soll)</small>
                    <div class="sam-stat-value"><?= (int) $compliance['totalQuantity'] ?></div>
                </div>
                <div class="sam-compliance-stat">
                    <small class="text-muted">Zugewiesen (Ist)</small>
                    <div class="sam-stat-value"><?= (int) $compliance['assignedQuantity'] ?></div>
                </div>
                <div class="sam-compliance-stat">
                    <small class="text-muted">Frei verfügbar</small>
                    <div class="sam-stat-value <?= $compliance['availableQuantity'] < 0 ? 'text-danger' : 'text-success' ?>">
                        <?= (int) $compliance['availableQuantity'] ?>
                    </div>
                </div>
            </div>

            <?php if ($license->isOverbooked()): ?>
                <div class="alert alert-error mt-lg mb-0">
                    <strong>Warnung:</strong> Dieser Lizenzpool ist um <?= (int) abs($compliance['availableQuantity']) ?> Lizenzen überbucht. Bei einer Herstellerprüfung drohen Nachlizenzierungsgebühren.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3>Aktive Zuweisungen (<?= (int) count($assignments) ?>)</h3>
        <?php if (\App\Core\Session::hasPermission('license.assign')): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-assign-license">
                <?= svg_icon('plus') ?> Lizenz zuweisen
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
                        <th class="text-right">Aktion</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr>
                        <td colspan="5" class="empty-cell">Noch keine Zuweisungen vorgenommen.</td>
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
                                    <small class="text-muted"><?= e($a->userEmail ?? '–') ?></small>
                                <?php else: ?>
                                    <a href="/cmdb/<?= (int) $a->ciItemId ?>" class="text-mono">
                                        <?= e($a->ciNumber ?? ('CI #' . (int) $a->ciItemId)) ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td><?= e(\App\Core\View::formatLocal($a->assignedAt, 'd.m.Y H:i')) ?></td>
                            <?php if (\App\Core\Session::hasPermission('license.assign')): ?>
                                <td class="text-right">
                                    <form method="post" action="/licenses/<?= (int) $license->id ?>/unassign" class="inline-form" data-confirm="Möchtest du diese Lizenzzuweisung wirklich aufheben?" data-confirm-title="Lizenzzuweisung aufheben">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="assignment_id" value="<?= (int) $a->id ?>">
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

<div id="modal-assign-license" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-0 mb-0">Lizenz zuweisen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-assign-license" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/licenses/<?= (int) $license->id ?>/assign" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label>Zuweisungstyp *</label>
                <div class="radio-inline-group">
                    <label class="radio-inline-label">
                        <input type="radio" name="target_type" value="user" checked>
                        Benutzer (Personengebunden)
                    </label>
                    <label class="radio-inline-label">
                        <input type="radio" name="target_type" value="ci">
                        Endgerät / System (CI)
                    </label>
                </div>
            </div>

            <div class="form-group mb-0" id="group-user">
                <label for="assign_user_id">Benutzer auswählen</label>
                <select id="assign_user_id" name="user_id" class="form-control" data-searchable="true">
                    <option value="">– Benutzer auswählen –</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u->id ?>">
                            <?= e($u->fullName()) ?> (<?= e($u->email) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0" id="group-ci" style="display:none;">
                <label for="assign_ci_item_id">Inventarobjekt (CI) auswählen</label>
                <select id="assign_ci_item_id" name="ci_item_id" class="form-control" data-searchable="true">
                    <option value="">– Inventarobjekt wählen –</option>
                    <?php foreach ($cis as $c): ?>
                        <option value="<?= (int) $c->id ?>">
                            <?= e($c->ciNumber) ?> – <?= e($c->name) ?> (<?= e($c->type->label()) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-assign-license">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Zuweisen</button>
            </div>
        </form>
    </div>
</div>
