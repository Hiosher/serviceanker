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
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= (int) count($licenses) ?> Lizenzpools</span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/contracts" class="btn btn-outline btn-sm">
            <?= svg_icon('file-text') ?> IT-Verträge
        </a>
        <?php if (\App\Core\Session::hasPermission('license.manage')): ?>
            <a href="/licenses/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> Neuer Lizenzpool
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="sam-kpi-grid">
    <div class="card stat-card">
        <div class="stat-label">Erfasste Lizenzpools</div>
        <div class="stat-value"><?= (int) $overview['totalLicenses'] ?></div>
        <div class="stat-meta"><?= (int) $overview['totalAllocatedSeats'] ?> Lizenzen gesamt</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Zugewiesene Lizenzen (Seats)</div>
        <div class="stat-value"><?= (int) $overview['totalAssignedSeats'] ?></div>
        <div class="stat-meta">An Benutzer &amp; Endgeräte</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Konformitätsquote</div>
        <div class="stat-value <?= $overview['complianceRate'] < 100 ? 'text-warning' : 'text-success' ?>">
            <?= e((string) $overview['complianceRate']) ?>%
        </div>
        <div class="stat-meta">Soll-Ist-Abgleich</div>
    </div>

    <div class="card stat-card <?= $overview['totalOverbookedLicenses'] > 0 ? 'kpi-accent-danger' : '' ?>">
        <div class="stat-label">Unterdeckte Pools</div>
        <div class="stat-value <?= $overview['totalOverbookedLicenses'] > 0 ? 'text-danger' : 'text-success' ?>">
            <?= (int) $overview['totalOverbookedLicenses'] ?>
        </div>
        <div class="stat-meta">
            <?= $overview['totalOverbookedLicenses'] > 0 ? 'Prüfrisiko erkannt' : 'Keine Unterlizenzierung' ?>
        </div>
    </div>
</div>

<?php if (!empty($overview['underlicensedPools'])): ?>
    <div class="alert alert-error mb-lg" role="alert">
        <strong>Unterlizenzierung festgestellt:</strong>
        In folgenden Lizenzpools übersteigt die Anzahl der Zuweisungen die vertraglich vereinbarte Lizenzmenge:
        <strong>
            <?= implode(', ', array_map(static fn($p) => e($p->name) . ' (' . (int) $p->assignedCount . '/' . (int) $p->totalQuantity . ')', $overview['underlicensedPools'])) ?>
        </strong>.
        Bitte weise zusätzliche Lizenzen zu oder entziehe ungenutzte Zuweisungen.
    </div>
<?php endif; ?>

<div class="card filter-card mb-lg">
    <form method="get" action="/licenses" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="filter-q">Suche</label>
            <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="Softwarename, Hersteller…" value="<?= e($searchQuery) ?>">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($searchQuery !== ''): ?>
                <a href="/licenses" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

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
                    <th>Lizenzen (Gesamt / Belegt / Frei)</th>
                    <th>Auslastung</th>
                    <th>Konformität</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($licenses)): ?>
                    <tr>
                        <td colspan="9" class="empty-cell">Keine Lizenzpools erfasst.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($licenses as $license): ?>
                        <?php
                        $pct = (int) min(100, $license->getUtilizationPercentage());
                        $fillClass = $license->isOverbooked()
                            ? 'utilization-fill-danger'
                            : ($license->getUtilizationPercentage() >= 90 ? 'utilization-fill-warning' : '');
                        ?>
                        <tr>
                            <td>
                                <a href="/licenses/<?= (int) $license->id ?>" class="fw-bold">
                                    <?= e($license->name) ?>
                                </a>
                            </td>
                            <td><?= e($license->publisher) ?></td>
                            <td><?= e($license->licenseModel->label()) ?></td>
                            <td>
                                <?php if ($license->contractId): ?>
                                    <a href="/contracts/<?= (int) $license->contractId ?>" class="text-mono">
                                        <?= e($license->contractNumber ?? ('CTR #' . (int) $license->contractId)) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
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
                                <strong><?= (int) $license->totalQuantity ?></strong> /
                                <span><?= (int) $license->assignedCount ?></span> /
                                <span class="<?= $license->getAvailableQuantity() < 0 ? 'text-danger fw-bold' : '' ?>">
                                    <?= (int) $license->getAvailableQuantity() ?>
                                </span>
                            </td>
                            <td>
                                <div class="utilization-wrap">
                                    <div class="utilization-bar">
                                        <div class="utilization-fill <?= $fillClass ?>" style="width: <?= $pct ?>%;"></div>
                                    </div>
                                    <span class="text-mono"><?= (int) $license->getUtilizationPercentage() ?>%</span>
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
                            <td class="text-right">
                                <a href="/licenses/<?= (int) $license->id ?>" class="btn btn-outline btn-xs">Details</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
