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
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/contracts" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zur Übersicht</a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('contract.delete')): ?>
            <form method="post" action="/contracts/<?= (int) $contract->id ?>/delete" data-confirm="Möchtest du diesen Vertrag wirklich unwiderruflich löschen?" data-confirm-title="Vertrag löschen" class="inline-form">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-outline text-danger btn-sm">
                    <?= svg_icon('trash') ?> Löschen
                </button>
            </form>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('contract.edit')): ?>
            <a href="/contracts/<?= (int) $contract->id ?>/edit" class="btn btn-primary btn-sm">
                <?= svg_icon('edit') ?> Bearbeiten
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <div class="text-muted text-mono"><?= e($contract->contractNumber) ?></div>
            </div>
            <span class="badge <?= e($contract->status->badgeClass()) ?>">
                <?= e($contract->status->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt>Vertragstyp:</dt>
                <dd>
                    <span class="badge <?= e($contract->contractType->badgeClass()) ?>">
                        <?= e($contract->contractType->label()) ?>
                    </span>
                </dd>

                <dt>Lieferant / Partner:</dt>
                <dd class="fw-bold"><?= e($contract->vendorName) ?></dd>

                <dt>Kosten &amp; Intervall:</dt>
                <dd>
                    <?php if ($contract->costAmount !== null): ?>
                        <strong><?= e(number_format($contract->costAmount, 2, ',', '.')) ?> &euro;</strong>
                        <small class="text-muted">/ <?= e($contract->costInterval === 'monthly' ? 'Monat' : ($contract->costInterval === 'yearly' ? 'Jahr' : 'einmalig')) ?></small>
                    <?php else: ?>
                        <span class="text-muted">–</span>
                    <?php endif; ?>
                </dd>

                <dt>Kostenstelle:</dt>
                <dd class="text-mono"><?= e($contract->costCenter ?? '–') ?></dd>

                <dt>Verantwortlicher:</dt>
                <dd><?= e($contract->responsibleUserName ?? 'Unbekannt') ?></dd>

                <dt>Vertragsbeginn:</dt>
                <dd><?= e(\App\Core\View::formatLocal($contract->startDate, 'd.m.Y')) ?></dd>

                <dt>Vertragsende:</dt>
                <dd>
                    <?= $contract->endDate ? e(\App\Core\View::formatLocal($contract->endDate, 'd.m.Y')) : '<span class="text-muted">Unbefristet</span>' ?>
                </dd>

                <dt>Kündigungsfrist:</dt>
                <dd><?= (int) $contract->cancellationPeriodDays ?> Tage</dd>

                <dt>Auto-Verlängerung:</dt>
                <dd>
                    <?= $contract->autoRenewalMonths > 0 ? (int) $contract->autoRenewalMonths . ' Monate' : 'Keine' ?>
                </dd>

                <dt>Erfasst am:</dt>
                <dd><?= e(\App\Core\View::formatLocal($contract->createdAt, 'd.m.Y H:i')) ?></dd>
            </dl>

            <?php if (!empty($contract->notes)): ?>
                <hr class="section-divider">
                <h4>Notizen &amp; Vertragsdetails</h4>
                <p class="text-muted mb-0"><?= nl2br(e($contract->notes)) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Fristen-Monitor &amp; Kündigungs-Ampel</h3>
        </div>
        <div class="card-body">
            <?php if ($contract->endDate): ?>
                <?php
                $trafficClass = $light === 'red' ? 'contract-traffic-red' : ($light === 'yellow' ? 'contract-traffic-yellow' : 'contract-traffic-green');
                $textColorClass = $light === 'red' ? 'text-danger' : ($light === 'yellow' ? 'text-warning' : 'text-success');
                ?>
                <div class="contract-traffic-box <?= $trafficClass ?>">
                    <div class="contract-traffic-header <?= $textColorClass ?>">
                        <?php if ($light === 'red'): ?>
                            <?= svg_icon('alert-octagon') ?>
                        <?php elseif ($light === 'yellow'): ?>
                            <?= svg_icon('alert-triangle') ?>
                        <?php else: ?>
                            <?= svg_icon('check-circle') ?>
                        <?php endif; ?>
                        <h4>
                            <?php if ($light === 'red'): ?>
                                <?= $daysLeft <= 0 ? 'Kündigungsstichtag überschritten' : 'Kündigungsfrist endet in ' . (int) $daysLeft . ' Tagen' ?>
                            <?php elseif ($light === 'yellow'): ?>
                                Vorwarnstufe aktiv: Noch <?= (int) $daysLeft ?> Tage bis zum Kündigungsstichtag.
                            <?php else: ?>
                                Vertrag fristgerecht im grünen Bereich (noch <?= (int) $daysLeft ?> Tage).
                            <?php endif; ?>
                        </h4>
                    </div>
                    <p class="mb-0">
                        <small class="text-muted">
                            Kündigungsstichtag ist der <strong><?= e($deadline?->format('d.m.Y') ?? '') ?></strong> (Laufzeitende: <?= e($contract->endDate->format('d.m.Y')) ?>, Frist: <?= (int) $contract->cancellationPeriodDays ?> Tage).
                        </small>
                    </p>
                </div>

                <ul class="contract-timeline-list">
                    <li>
                        <strong>90-Tage-Vorwarnung:</strong>
                        <span class="badge <?= $daysLeft !== null && $daysLeft <= 90 ? 'badge-warning' : 'badge-neutral' ?>">
                            <?= $daysLeft !== null && $daysLeft <= 90 ? 'Aktiv / Ausgelöst' : 'Ausstehend' ?>
                        </span>
                    </li>
                    <li>
                        <strong>60-Tage-Vorwarnung:</strong>
                        <span class="badge <?= $daysLeft !== null && $daysLeft <= 60 ? 'badge-warning' : 'badge-neutral' ?>">
                            <?= $daysLeft !== null && $daysLeft <= 60 ? 'Aktiv / Ausgelöst' : 'Ausstehend' ?>
                        </span>
                    </li>
                    <li>
                        <strong>30-Tage-Dringlichkeitswarnung:</strong>
                        <span class="badge <?= $daysLeft !== null && $daysLeft <= 30 ? 'badge-danger' : 'badge-neutral' ?>">
                            <?= $daysLeft !== null && $daysLeft <= 30 ? 'Kritisch / Warnung aktiv' : 'Ausstehend' ?>
                        </span>
                    </li>
                </ul>
            <?php else: ?>
                <div class="text-center text-muted">
                    <span class="text-success"><?= svg_icon('check-circle') ?></span>
                    <p class="mb-0">Unbefristeter Vertrag ohne festes Ablaufdatum.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3>Verknüpfte Inventarobjekte (CIs) (<?= (int) count($linkedAssets) ?>)</h3>
        <?php if (\App\Core\Session::hasPermission('contract.edit')): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-link-asset">
                <?= svg_icon('plus') ?> Inventarobjekt verknüpfen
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
                        <th class="text-right">Aktion</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($linkedAssets)): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">Keine Inventarobjekte (CIs) mit diesem Vertrag verknüpft.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($linkedAssets as $asset): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $asset['id'] ?>" class="text-mono fw-bold">
                                    <?= e($asset['ci_number']) ?>
                                </a>
                            </td>
                            <td>
                                <a href="/cmdb/<?= (int) $asset['id'] ?>" class="fw-bold">
                                    <?= e($asset['name']) ?>
                                </a>
                            </td>
                            <td><?= e($asset['type']) ?></td>
                            <td>
                                <span class="badge badge-neutral"><?= e($asset['status']) ?></span>
                            </td>
                            <td><?= e($asset['location'] ?? '–') ?></td>
                            <td><?= e(\App\Core\View::formatLocal(new DateTimeImmutable((string) $asset['linked_at']), 'd.m.Y H:i')) ?></td>
                            <?php if (\App\Core\Session::hasPermission('contract.edit')): ?>
                                <td class="text-right">
                                    <form method="post" action="/contracts/<?= (int) $contract->id ?>/unlink-ci" class="inline-form" data-confirm="Verknüpfung zu diesem Inventarobjekt (CI) entfernen?" data-confirm-title="Verknüpfung lösen">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="ci_item_id" value="<?= (int) $asset['id'] ?>">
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

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3>Zugeordnete Software-Lizenzen (<?= (int) count($linkedLicenses) ?>)</h3>
        <?php if (\App\Core\Session::hasPermission('license.manage')): ?>
            <a href="/licenses/create" class="btn btn-outline btn-sm">
                <?= svg_icon('plus') ?> Neuer Lizenzpool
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
                    <th class="text-right">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($linkedLicenses)): ?>
                    <tr>
                        <td colspan="8" class="empty-cell">Keine Software-Lizenzen diesem Vertrag zugewiesen.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($linkedLicenses as $lic): ?>
                        <?php $pct = (int) min(100, $lic->getUtilizationPercentage()); ?>
                        <tr>
                            <td>
                                <a href="/licenses/<?= (int) $lic->id ?>" class="fw-bold">
                                    <?= e($lic->name) ?>
                                </a>
                            </td>
                            <td><?= e($lic->publisher) ?></td>
                            <td><?= e($lic->licenseModel->label()) ?></td>
                            <td><?= (int) $lic->totalQuantity ?></td>
                            <td><?= (int) $lic->assignedCount ?></td>
                            <td>
                                <div class="utilization-wrap">
                                    <div class="utilization-bar">
                                        <div class="utilization-fill <?= $lic->isOverbooked() ? 'utilization-fill-danger' : '' ?>" style="width: <?= $pct ?>%;"></div>
                                    </div>
                                    <span class="text-mono"><?= (int) $lic->getUtilizationPercentage() ?>%</span>
                                </div>
                            </td>
                            <td>
                                <?php if ($lic->isOverbooked()): ?>
                                    <span class="badge badge-danger">Unterdeckt</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Konform</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="/licenses/<?= (int) $lic->id ?>" class="btn btn-outline btn-xs">Details</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-link-asset" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-0 mb-0">Inventarobjekt (CI) mit Vertrag verknüpfen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-link-asset" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/contracts/<?= (int) $contract->id ?>/link-ci" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label for="ci_item_id">Inventarobjekt (CI) auswählen *</label>
                <select id="ci_item_id" name="ci_item_id" class="form-control" required>
                    <option value="">– Inventarobjekt wählen –</option>
                    <?php foreach ($allCis as $c): ?>
                        <option value="<?= (int) $c->id ?>">
                            <?= e($c->ciNumber) ?> – <?= e($c->name) ?> (<?= e($c->type->label()) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-link-asset">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Verknüpfen</button>
            </div>
        </form>
    </div>
</div>
