<?php
/**
 * @var \App\Models\Contract $contract
 * @var list<array<string, mixed>> $linkedAssets
 * @var list<\App\Models\SoftwareLicense> $linkedLicenses
 * @var list<\App\Models\ConfigurationItem> $allCis
 */
$daysLeft = $contract->getDaysUntilCancellationDeadline();
$light = $contract->getTrafficLightStatus();
$deadline = $contract->getCancellationDeadline();
?>
<div class="mb-3 flex-between">
    <a href="/contracts" class="btn btn-outline btn-sm">&larr; Zurück zur Übersicht</a>
    <div class="d-flex gap-2">
        <?php if (\App\Core\Session::hasPermission('contract.edit')): ?>
            <a href="/contracts/<?= e($contract->id) ?>/edit" class="btn btn-primary btn-sm">
                <?= svg_icon('edit') ?> Bearbeiten
            </a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('contract.delete')): ?>
            <form method="post" action="/contracts/<?= e($contract->id) ?>/delete" data-confirm="Möchtest du diesen Vertrag wirklich unwiderruflich löschen?" data-confirm-title="Vertrag löschen" style="display:inline;">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-outline text-danger btn-sm">
                    <?= svg_icon('trash') ?> Löschen
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid-two-col mb-4">
    <!-- Stammdaten Vertrag -->
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <h2 class="h4 mb-0"><?= e($contract->title) ?></h2>
                <div class="text-muted font-monospace"><?= e($contract->contractNumber) ?></div>
            </div>
            <span class="badge <?= e($contract->status->badgeClass()) ?> fs-6">
                <?= e($contract->status->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4 text-muted">Vertragstyp:</dt>
                <dd class="col-sm-8">
                    <span class="badge <?= e($contract->contractType->badgeClass()) ?>">
                        <?= e($contract->contractType->label()) ?>
                    </span>
                </dd>

                <dt class="col-sm-4 text-muted">Lieferant / Partner:</dt>
                <dd class="col-sm-8 fw-bold"><?= e($contract->vendorName) ?></dd>

                <dt class="col-sm-4 text-muted">Kosten &amp; Intervall:</dt>
                <dd class="col-sm-8">
                    <?php if ($contract->costAmount !== null): ?>
                        <strong><?= number_format($contract->costAmount, 2, ',', '.') ?> &euro;</strong>
                        <span class="text-muted small">/ <?= e($contract->costInterval === 'monthly' ? 'Monat' : ($contract->costInterval === 'yearly' ? 'Jahr' : 'einmalig')) ?></span>
                    <?php else: ?>
                        <span class="text-muted">—</span>
                    <?php endif; ?>
                </dd>

                <dt class="col-sm-4 text-muted">Kostenstelle:</dt>
                <dd class="col-sm-8 font-monospace"><?= e($contract->costCenter ?? '—') ?></dd>

                <dt class="col-sm-4 text-muted">Verantwortlicher:</dt>
                <dd class="col-sm-8"><?= e($contract->responsibleUserName ?? 'Unbekannt') ?></dd>

                <dt class="col-sm-4 text-muted">Vertragsbeginn:</dt>
                <dd class="col-sm-8"><?= e(\App\Core\View::formatLocal($contract->startDate, 'd.m.Y')) ?></dd>

                <dt class="col-sm-4 text-muted">Vertragsende:</dt>
                <dd class="col-sm-8">
                    <?= $contract->endDate ? e(\App\Core\View::formatLocal($contract->endDate, 'd.m.Y')) : '<span class="text-muted">Unbefristet</span>' ?>
                </dd>

                <dt class="col-sm-4 text-muted">Kündigungsfrist:</dt>
                <dd class="col-sm-8"><?= e($contract->cancellationPeriodDays) ?> Tage</dd>

                <dt class="col-sm-4 text-muted">Auto-Verlängerung:</dt>
                <dd class="col-sm-8">
                    <?= $contract->autoRenewalMonths > 0 ? e($contract->autoRenewalMonths) . ' Monate' : 'Keine' ?>
                </dd>

                <dt class="col-sm-4 text-muted">Erfasst am:</dt>
                <dd class="col-sm-8"><?= e(\App\Core\View::formatLocal($contract->createdAt, 'd.m.Y H:i')) ?></dd>
            </dl>

            <?php if (!empty($contract->notes)): ?>
                <hr>
                <h5 class="mb-1">Notizen &amp; Vertragsdetails</h5>
                <p class="text-muted mb-0" style="white-space:pre-wrap;"><?= e($contract->notes) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Fristen-Ampel & Status-Monitor -->
    <div class="card">
        <div class="card-header">
            <h3 class="h5 mb-0">Fristen-Monitor &amp; Kündigungs-Ampel</h3>
        </div>
        <div class="card-body">
            <?php if ($contract->endDate): ?>
                <div class="p-3 mb-3 rounded" style="background: var(--bg-subtle); border: 1px solid <?= $light === 'red' ? 'var(--danger)' : ($light === 'yellow' ? 'var(--warning)' : 'var(--success)') ?>;">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span>
                            <?php if ($light === 'red'): ?>
                                <?= svg_icon('alert-octagon', ['class' => 'icon', 'style' => 'width:24px;height:24px;color:var(--danger);']) ?>
                            <?php elseif ($light === 'yellow'): ?>
                                <?= svg_icon('alert-triangle', ['class' => 'icon', 'style' => 'width:24px;height:24px;color:var(--warning);']) ?>
                            <?php else: ?>
                                <?= svg_icon('check-circle', ['class' => 'icon', 'style' => 'width:24px;height:24px;color:var(--success);']) ?>
                            <?php endif; ?>
                        </span>
                        <h4 class="mb-0" style="color: <?= $light === 'red' ? 'var(--danger)' : ($light === 'yellow' ? 'var(--warning)' : 'var(--success)') ?>;">
                            <?php if ($light === 'red'): ?>
                                <?= $daysLeft <= 0 ? 'Kündigungsstichtag überschritten!' : 'Achtung: Kündigungsfrist endet in ' . $daysLeft . ' Tagen!' ?>
                            <?php elseif ($light === 'yellow'): ?>
                                Vorwarnstufe aktiv: Noch <?= $daysLeft ?> Tage bis zum Kündigungsstichtag.
                            <?php else: ?>
                                Vertrag fristgerecht im grünen Bereich (Noch <?= $daysLeft ?> Tage).
                            <?php endif; ?>
                        </h4>
                    </div>
                    <p class="mb-0 small" style="color: var(--text-muted);">
                        Kündigungsstichtag ist der <strong><?= e($deadline?->format('d.m.Y')) ?></strong> (Laufzeitende: <?= e($contract->endDate->format('d.m.Y')) ?>, Frist: <?= e($contract->cancellationPeriodDays) ?> Tage).
                    </p>
                </div>

                <div class="timeline-summary p-2">
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2">
                            <strong>90-Tage Vorwarnung:</strong>
                            <span class="badge <?= $daysLeft !== null && $daysLeft <= 90 ? 'badge-warning' : 'badge-neutral' ?>">
                                <?= $daysLeft !== null && $daysLeft <= 90 ? 'Aktiv / Ausgelöst' : 'Ausstehend' ?>
                            </span>
                        </li>
                        <li class="mb-2">
                            <strong>60-Tage Vorwarnung:</strong>
                            <span class="badge <?= $daysLeft !== null && $daysLeft <= 60 ? 'badge-warning' : 'badge-neutral' ?>">
                                <?= $daysLeft !== null && $daysLeft <= 60 ? 'Aktiv / Ausgelöst' : 'Ausstehend' ?>
                            </span>
                        </li>
                        <li class="mb-0">
                            <strong>30-Tage Dringlichkeits-Alert:</strong>
                            <span class="badge <?= $daysLeft !== null && $daysLeft <= 30 ? 'badge-danger' : 'badge-neutral' ?>">
                                <?= $daysLeft !== null && $daysLeft <= 30 ? 'Kritisch / Alert aktiv' : 'Ausstehend' ?>
                            </span>
                        </li>
                    </ul>
                </div>
            <?php else: ?>
                <div class="text-center text-muted py-4">
                    <?= svg_icon('check-circle', ['style' => 'width:32px;height:32px;color:#10b981;']) ?>
                    <p class="mt-2 mb-0">Unbefristeter Vertrag ohne festes Ablaufdatum.<br>Kein automatischer Fristenalarm erforderlich.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Verknüpfte CMDB-Assets -->
<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <h3 class="h5 mb-0">Verknüpfte CMDB-Assets (<?= count($linkedAssets) ?>)</h3>
            <small class="text-muted">Configuration Items, die durch diesen Vertrag abgedeckt oder gewartet werden.</small>
        </div>
        <?php if (\App\Core\Session::hasPermission('contract.edit')): ?>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modal-link-asset').style.display='block'">
                + Asset verknüpfen
            </button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>CI-Nummer</th>
                    <th>Name</th>
                    <th>Gerätetyp</th>
                    <th>Status</th>
                    <th>Standort</th>
                    <th>Verknüpft am</th>
                    <?php if (\App\Core\Session::hasPermission('contract.edit')): ?>
                        <th class="text-end">Aktion</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($linkedAssets)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-3">
                            Keine CMDB-Assets mit diesem Vertrag verknüpft.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($linkedAssets as $asset): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= e($asset['id']) ?>" class="font-monospace fw-bold">
                                    <?= e($asset['ci_number']) ?>
                                </a>
                            </td>
                            <td>
                                <a href="/cmdb/<?= e($asset['id']) ?>" class="fw-semibold">
                                    <?= e($asset['name']) ?>
                                </a>
                            </td>
                            <td><?= e($asset['type']) ?></td>
                            <td>
                                <span class="badge badge-neutral"><?= e($asset['status']) ?></span>
                            </td>
                            <td><?= e($asset['location'] ?? '—') ?></td>
                            <td><?= e(\App\Core\View::formatLocal(new DateTimeImmutable((string) $asset['linked_at']), 'd.m.Y H:i')) ?></td>
                            <?php if (\App\Core\Session::hasPermission('contract.edit')): ?>
                                <td class="text-end">
                                    <form method="post" action="/contracts/<?= e($contract->id) ?>/unlink-ci" style="display:inline;" data-confirm="Verknüpfung zu diesem CI entfernen?" data-confirm-title="Verknüpfung lösen">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="ci_item_id" value="<?= e($asset['id']) ?>">
                                        <button type="submit" class="btn btn-link text-danger btn-xs p-0">Verknüpfung lösen</button>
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

<!-- Verknüpfte Software-Lizenzen -->
<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <h3 class="h5 mb-0">Zugeordnete Software-Lizenzen (<?= count($linkedLicenses) ?>)</h3>
            <small class="text-muted">Software-Lizenzpools (SAM), die auf diesem Vertrag basieren.</small>
        </div>
        <?php if (\App\Core\Session::hasPermission('license.manage')): ?>
            <a href="/licenses/create" class="btn btn-outline btn-sm">
                + Neuer Lizenzpool
            </a>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Software-Name</th>
                    <th>Hersteller</th>
                    <th>Lizenzmodell</th>
                    <th>Gesamt-Lizenzen</th>
                    <th>Zugewiesen</th>
                    <th>Auslastung</th>
                    <th>Status</th>
                    <th class="text-end">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($linkedLicenses)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-3">
                            Keine Software-Lizenzen diesem Vertrag zugewiesen.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($linkedLicenses as $lic): ?>
                        <tr>
                            <td>
                                <a href="/licenses/<?= e($lic->id) ?>" class="fw-bold">
                                    <?= e($lic->name) ?>
                                </a>
                            </td>
                            <td><?= e($lic->publisher) ?></td>
                            <td><?= e($lic->licenseModel->label()) ?></td>
                            <td><?= e($lic->totalQuantity) ?></td>
                            <td><?= e($lic->assignedCount) ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 8px; background: #e2e8f0; border-radius: 4px; overflow: hidden; min-width: 60px;">
                                        <div style="width: <?= min(100, $lic->getUtilizationPercentage()) ?>%; height: 100%; background: <?= $lic->isOverbooked() ? '#ef4444' : '#10b981' ?>;"></div>
                                    </div>
                                    <span class="small font-monospace"><?= $lic->getUtilizationPercentage() ?>%</span>
                                </div>
                            </td>
                            <td>
                                <?php if ($lic->isOverbooked()): ?>
                                    <span class="badge badge-danger">Unterdeckt</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Konform</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="/licenses/<?= e($lic->id) ?>" class="btn btn-outline btn-xs">Cockpit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Asset verknüpfen -->
<div id="modal-link-asset" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:550px; margin:80px auto; background:#fff; padding:24px; border-radius:8px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3 class="h5 mb-0">Asset mit Vertrag verknüpfen</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-link-asset').style.display='none'"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/contracts/<?= e($contract->id) ?>/link-ci" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="ci_item_id">Configuration Item auswählen *</label>
                <select id="ci_item_id" name="ci_item_id" class="form-control" required>
                    <option value="">-- CI auswählen --</option>
                    <?php foreach ($allCis as $c): ?>
                        <option value="<?= e($c->id) ?>">
                            <?= e($c->ciNumber) ?> – <?= e($c->name) ?> (<?= e($c->type->label()) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-link-asset').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Verknüpfen</button>
            </div>
        </form>
    </div>
</div>

