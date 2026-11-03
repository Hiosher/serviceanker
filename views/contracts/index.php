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
<div class="mb-4 flex-between">
    <div>
        <h1 class="h2 mb-1">IT-Vertragsmanagement</h1>
        <p class="text-muted mb-0">Verwaltung von Wartungs-, Leasing-, SaaS- und Dienstleistungsverträgen inklusive Kündigungsfristen-Monitor.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="/licenses" class="btn btn-outline btn-sm">
            <?= svg_icon('award') ?> Lizenz-Compliance (SAM)
        </a>
        <?php if (\App\Core\Session::hasPermission('contract.create')): ?>
            <a href="/contracts/create" class="btn btn-primary btn-sm">
                + Neuer Vertrag
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Filterleiste -->
<div class="card mb-4">
    <div class="card-body">
        <form method="get" action="/contracts" class="filter-form d-flex gap-3 align-items-end flex-wrap">
            <div class="form-group mb-0">
                <label for="filter-status" class="form-label-sm">Status</label>
                <select id="filter-status" name="status" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="">-- Alle Status --</option>
                    <?php foreach ($contractStatuses as $st): ?>
                        <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>>
                            <?= e($st->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="filter-type" class="form-label-sm">Vertragstyp</label>
                <select id="filter-type" name="type" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="">-- Alle Typen --</option>
                    <?php foreach ($contractTypes as $tp): ?>
                        <option value="<?= e($tp->value) ?>" <?= $selectedType === $tp->value ? 'selected' : '' ?>>
                            <?= e($tp->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0 flex-grow-1">
                <label for="filter-q" class="form-label-sm">Suche</label>
                <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="Vertragsnummer, Titel, Lieferant..." value="<?= e($searchQuery) ?>">
            </div>

            <button type="submit" class="btn btn-secondary btn-sm">Filtern</button>
            <?php if ($selectedStatus !== '' || $selectedType !== '' || $searchQuery !== ''): ?>
                <a href="/contracts" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Vertragsliste -->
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
                    <th>Assets / Lizenzen</th>
                    <th>Status</th>
                    <th class="text-end">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($contracts)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">
                            Keine Verträge gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($contracts as $contract): ?>
                        <?php
                        $daysLeft = $contract->getDaysUntilCancellationDeadline();
                        $light = $contract->getTrafficLightStatus();
                        ?>
                        <tr>
                            <td>
                                <a href="/contracts/<?= e($contract->id) ?>" class="font-monospace fw-bold">
                                    <?= e($contract->contractNumber) ?>
                                </a>
                            </td>
                            <td>
                                <a href="/contracts/<?= e($contract->id) ?>" class="fw-semibold text-decoration-none">
                                    <?= e($contract->title) ?>
                                </a>
                                <div class="text-muted small">
                                    Lieferant: <?= e($contract->vendorName) ?>
                                    <?php if ($contract->costCenter): ?>
                                        &bull; KST: <?= e($contract->costCenter) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($contract->contractType->badgeClass()) ?>">
                                    <?= e($contract->contractType->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($contract->costAmount !== null): ?>
                                    <strong><?= number_format($contract->costAmount, 2, ',', '.') ?> &euro;</strong>
                                    <span class="text-muted small">/ <?= e($contract->costInterval === 'monthly' ? 'Monat' : ($contract->costInterval === 'yearly' ? 'Jahr' : 'einmalig')) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($contract->endDate): ?>
                                    <?= e(\App\Core\View::formatLocal($contract->endDate, 'd.m.Y')) ?>
                                    <?php if ($contract->autoRenewalMonths > 0): ?>
                                        <div class="text-muted small">+<?= e($contract->autoRenewalMonths) ?>M Auto-Verläng.</div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Unbefristet</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($contract->endDate): ?>
                                    <?php if ($light === 'red'): ?>
                                        <span class="badge badge-danger">
                                            <?= $daysLeft <= 0 ? 'Frist abgelaufen' : 'Noch ' . $daysLeft . ' Tage' ?>
                                        </span>
                                    <?php elseif ($light === 'yellow'): ?>
                                        <span class="badge badge-warning">
                                            Noch <?= $daysLeft ?> Tage
                                        </span>
                                    <?php elseif ($light === 'green'): ?>
                                        <span class="badge badge-success">
                                            <?= $daysLeft ?> Tage Frist
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">—</span>
                                    <?php endif; ?>
                                    <div class="text-muted small">Stichtag: <?= e($contract->getCancellationDeadline()?->format('d.m.Y')) ?></div>
                                <?php else: ?>
                                    <span class="text-muted small">Keine Frist</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-neutral" title="Verknüpfte CMDB-Assets">
                                    <?= svg_icon('database') ?> <?= $contract->linkedAssetCount ?>
                                </span>
                                <span class="badge badge-neutral" title="Zugeordnete Software-Lizenzen">
                                    <?= svg_icon('award') ?> <?= $contract->linkedLicenseCount ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($contract->status->badgeClass()) ?>">
                                    <?= e($contract->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="/contracts/<?= e($contract->id) ?>" class="btn btn-outline btn-xs">Details</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

