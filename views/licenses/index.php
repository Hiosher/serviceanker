<?php
/**
 * @var list<\App\Models\SoftwareLicense> $licenses
 * @var array{
 *     totalLicenses: int,
 *     totalAllocatedSeats: int,
 *     totalAssignedSeats: int,
 *     totalOverbookedLicenses: int,
 *     complianceRate: float,
 *     underlicensedPools: list<\App\Models\SoftwareLicense>
 * } $overview
 * @var string $searchQuery
 */
?>
<div class="mb-4 flex-between">
    <div>
        <h1 class="h2 mb-1">Software-Lizenzmanagement (SAM)</h1>
        <p class="text-muted mb-0">Auditfähiges Compliance-Cockpit für Software-Lizenzen, Zuweisungen und Soll-Ist-Abgleiche.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="/contracts" class="btn btn-outline btn-sm">
            <?= svg_icon('file-text') ?> IT-Verträge
        </a>
        <?php if (\App\Core\Session::hasPermission('license.manage')): ?>
            <a href="/licenses/create" class="btn btn-primary btn-sm">
                + Neuer Lizenzpool
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- KPI Cockpit Cards -->
<div class="grid-four-col mb-4">
    <div class="card p-3">
        <div class="text-muted small">Erfasste Lizenzpools</div>
        <div class="h3 mb-0 mt-1"><?= $overview['totalLicenses'] ?></div>
        <div class="text-muted small mt-1"><?= $overview['totalAllocatedSeats'] ?> Lizenzen gesamt</div>
    </div>

    <div class="card p-3">
        <div class="text-muted small">Zugewiesene Seats</div>
        <div class="h3 mb-0 mt-1"><?= $overview['totalAssignedSeats'] ?></div>
        <div class="text-muted small mt-1">An Benutzer &amp; Endgeräte</div>
    </div>

    <div class="card p-3">
        <div class="text-muted small">Compliance-Quote</div>
        <div class="h3 mb-0 mt-1 <?= $overview['complianceRate'] < 100 ? 'text-warning' : 'text-success' ?>">
            <?= $overview['complianceRate'] ?>%
        </div>
        <div class="text-muted small mt-1">Soll-Ist Konformität</div>
    </div>

    <div class="card p-3 <?= $overview['totalOverbookedLicenses'] > 0 ? 'border-danger' : '' ?>">
        <div class="text-muted small">Unterdeckte Pools</div>
        <div class="h3 mb-0 mt-1 <?= $overview['totalOverbookedLicenses'] > 0 ? 'text-danger' : 'text-success' ?>">
            <?= $overview['totalOverbookedLicenses'] ?>
        </div>
        <div class="text-muted small mt-1">
            <?= $overview['totalOverbookedLicenses'] > 0 ? 'Kritisches Audit-Risiko!' : 'Keine Unterlizenzierung' ?>
        </div>
    </div>
</div>

<?php if (!empty($overview['underlicensedPools'])): ?>
    <div class="alert alert-danger mb-4" role="alert" style="background:#fee2e2;border:1px solid #ef4444;color:#991b1b;padding:1rem;border-radius:6px;">
        <div class="d-flex align-items-center gap-2 mb-1">
            <?= svg_icon('alert-octagon', ['style' => 'width:20px;height:20px;color:#dc2626;flex-shrink:0;']) ?>
            <strong>Achtung: Unterlizenzierung festgestellt (Compliance-Verletzung)</strong>
        </div>
        <p class="mb-0 small">
            In folgenden Lizenzpools übersteigt die Anzahl der Zuweisungen die vertraglich vereinbarte Lizenzmenge:
            <strong>
                <?= implode(', ', array_map(static fn($p) => e($p->name) . ' (' . $p->assignedCount . '/' . $p->totalQuantity . ')', $overview['underlicensedPools'])) ?>
            </strong>.
            Bitte weisen Sie zusätzliche Lizenzen zu oder entziehen Sie ungenutzte Zuweisungen.
        </p>
    </div>
<?php endif; ?>

<!-- Such- & Filterleiste -->
<div class="card mb-4">
    <div class="card-body">
        <form method="get" action="/licenses" class="filter-form d-flex gap-3 align-items-end flex-wrap">
            <div class="form-group mb-0 flex-grow-1">
                <label for="filter-q" class="form-label-sm">Software suchen</label>
                <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="Softwarename, Hersteller..." value="<?= e($searchQuery) ?>">
            </div>
            <button type="submit" class="btn btn-secondary btn-sm">Suchen</button>
            <?php if ($searchQuery !== ''): ?>
                <a href="/licenses" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Lizenzpool Tabelle -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Software-Name</th>
                    <th>Hersteller</th>
                    <th>Lizenzmodell</th>
                    <th>Vertrag</th>
                    <th>Laufzeit</th>
                    <th>Seats (Gesamt / Belegt / Frei)</th>
                    <th>Auslastung</th>
                    <th>Compliance</th>
                    <th class="text-end">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($licenses)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">
                            Keine Lizenzpools erfasst.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($licenses as $license): ?>
                        <tr>
                            <td>
                                <a href="/licenses/<?= e($license->id) ?>" class="fw-bold">
                                    <?= e($license->name) ?>
                                </a>
                            </td>
                            <td><?= e($license->publisher) ?></td>
                            <td><?= e($license->licenseModel->label()) ?></td>
                            <td>
                                <?php if ($license->contractId): ?>
                                    <a href="/contracts/<?= e($license->contractId) ?>" class="font-monospace small">
                                        <?= e($license->contractNumber ?? ('CTR #' . $license->contractId)) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($license->expiryDate): ?>
                                    <?= e(\App\Core\View::formatLocal($license->expiryDate, 'd.m.Y')) ?>
                                <?php else: ?>
                                    <span class="text-muted">Unbefristet</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= $license->totalQuantity ?></strong> /
                                <span><?= $license->assignedCount ?></span> /
                                <span class="<?= $license->getAvailableQuantity() < 0 ? 'text-danger fw-bold' : '' ?>">
                                    <?= $license->getAvailableQuantity() ?>
                                </span>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2" style="min-width: 100px;">
                                    <div class="progress flex-grow-1" style="height: 8px; background: #e2e8f0; border-radius: 4px; overflow: hidden;">
                                        <div style="width: <?= min(100, $license->getUtilizationPercentage()) ?>%; height: 100%; background: <?= $license->isOverbooked() ? '#ef4444' : ($license->getUtilizationPercentage() >= 90 ? '#f59e0b' : '#10b981') ?>;"></div>
                                    </div>
                                    <span class="small font-monospace"><?= $license->getUtilizationPercentage() ?>%</span>
                                </div>
                            </td>
                            <td>
                                <?php if ($license->isOverbooked()): ?>
                                    <span class="badge badge-danger">Unterdeckt</span>
                                <?php elseif ($license->assignedCount === $license->totalQuantity): ?>
                                    <span class="badge badge-warning">Ausgeschöpft</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Konform</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="/licenses/<?= e($license->id) ?>" class="btn btn-outline btn-xs">Cockpit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

