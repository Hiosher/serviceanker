<?php
/**
 * @var list<\App\Models\Contract> $contracts
 * @var string $selectedStatus
 * @var string $selectedType
 * @var string $searchQuery
 * @var list<\App\Enums\ContractStatus> $contractStatuses
 * @var list<\App\Enums\ContractType> $contractTypes
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>IT-Vertragsmanagement</h2>
        <div class="action-group">
            <a href="/licenses" class="btn btn-outline btn-sm">
                <?= svg_icon('shield') ?> Lizenzverwaltung (SAM)
            </a>
            <?php if (\App\Core\Session::hasPermission('contract.create')): ?>
                <a href="/contracts/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> Neuer Vertrag
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <form method="get" action="/contracts" class="filter-bar">
            <div class="form-group">
                <label for="filter-status">Status</label>
                <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">– Alle Status –</option>
                    <?php foreach ($contractStatuses as $st): ?>
                        <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>>
                            <?= e($st->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="filter-type">Vertragstyp</label>
                <select id="filter-type" name="type" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">– Alle Typen –</option>
                    <?php foreach ($contractTypes as $tp): ?>
                        <option value="<?= e($tp->value) ?>" <?= $selectedType === $tp->value ? 'selected' : '' ?>>
                            <?= e($tp->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="filter-q">Suche</label>
                <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="Vertragsnummer, Titel, Lieferant…" value="<?= e($searchQuery) ?>">
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm">Filtern</button>
                <?php if ($selectedStatus !== '' || $selectedType !== '' || $searchQuery !== ''): ?>
                    <a href="/contracts" class="btn btn-outline btn-sm">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Vertrags-Nr.</th>
                    <th>Titel &amp; Partner</th>
                    <th>Typ</th>
                    <th>Kosten</th>
                    <th>Laufzeit bis</th>
                    <th>Fristen-Monitor</th>
                    <th>Inventar / Lizenzen</th>
                    <th>Status</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($contracts)): ?>
                    <tr>
                        <td colspan="9" class="empty-cell">Keine Verträge gefunden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($contracts as $contract): ?>
                        <?php
                        $daysLeft = $contract->getDaysUntilCancellationDeadline();
                        $light = $contract->getTrafficLightStatus();
                        ?>
                        <tr>
                            <td>
                                <a href="/contracts/<?= (int) $contract->id ?>" class="text-mono fw-bold">
                                    <?= e($contract->contractNumber) ?>
                                </a>
                            </td>
                            <td>
                                <a href="/contracts/<?= (int) $contract->id ?>" class="fw-bold">
                                    <?= e($contract->title) ?>
                                </a>
                                <div>
                                    <small class="text-muted">
                                        Lieferant: <?= e($contract->vendorName) ?>
                                        <?php if ($contract->costCenter): ?>
                                            &bull; KST: <?= e($contract->costCenter) ?>
                                        <?php endif; ?>
                                    </small>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($contract->contractType->badgeClass()) ?>">
                                    <?= e($contract->contractType->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($contract->costAmount !== null): ?>
                                    <strong><?= e(number_format($contract->costAmount, 2, ',', '.')) ?> &euro;</strong>
                                    <small class="text-muted">/ <?= e($contract->costInterval === 'monthly' ? 'Monat' : ($contract->costInterval === 'yearly' ? 'Jahr' : 'einmalig')) ?></small>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($contract->endDate): ?>
                                    <?= e(\App\Core\View::formatLocal($contract->endDate, 'd.m.Y')) ?>
                                    <?php if ($contract->autoRenewalMonths > 0): ?>
                                        <div><small class="text-muted">+<?= (int) $contract->autoRenewalMonths ?>M Verlängerung</small></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Unbefristet</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($contract->endDate): ?>
                                    <?php if ($light === 'red'): ?>
                                        <span class="badge badge-danger">
                                            <?= $daysLeft <= 0 ? 'Frist abgelaufen' : 'Noch ' . (int) $daysLeft . ' Tage' ?>
                                        </span>
                                    <?php elseif ($light === 'yellow'): ?>
                                        <span class="badge badge-warning">
                                            Noch <?= (int) $daysLeft ?> Tage
                                        </span>
                                    <?php elseif ($light === 'green'): ?>
                                        <span class="badge badge-success">
                                            <?= (int) $daysLeft ?> Tage Frist
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">–</span>
                                    <?php endif; ?>
                                    <div><small class="text-muted">Stichtag: <?= e($contract->getCancellationDeadline()?->format('d.m.Y') ?? '') ?></small></div>
                                <?php else: ?>
                                    <small class="text-muted">Keine Frist</small>
                                <?php endif; ?>
                            </td>
                            <td class="cell-nowrap">
                                <span class="badge badge-neutral" title="Verknüpfte Inventarobjekte (CIs)">
                                    <?= svg_icon('database') ?> <?= (int) $contract->linkedAssetCount ?>
                                </span>
                                <span class="badge badge-neutral" title="Zugeordnete Software-Lizenzen">
                                    <?= svg_icon('shield') ?> <?= (int) $contract->linkedLicenseCount ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($contract->status->badgeClass()) ?>">
                                    <?= e($contract->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <a href="/contracts/<?= (int) $contract->id ?>" class="btn btn-outline btn-xs">Details</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
