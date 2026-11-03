<?php
/**
 * @var list<\App\Models\UserPosition> $userPositions
 * @var list<\App\Models\IrmUserEntitlement> $userEntitlements
 * @var array{
 *     business_owner: list<array{ci: \App\Models\ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
 *     technical_owner: list<array{ci: \App\Models\ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
 *     access_manager: list<array{ci: \App\Models\ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
 *     total_count: int,
 *     unique_ci_count: int
 * }|null $responsibleCis
 */
$responsibleCis = $responsibleCis ?? [
    'business_owner'  => [],
    'technical_owner' => [],
    'access_manager'  => [],
    'total_count'     => 0,
    'unique_ci_count' => 0,
];

$boList = $responsibleCis['business_owner'] ?? [];
$toList = $responsibleCis['technical_owner'] ?? [];
$amList = $responsibleCis['access_manager'] ?? [];
$uniqueCount = (int) ($responsibleCis['unique_ci_count'] ?? 0);
?>
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
    <div>
        <h2>Meine Stellen, Berechtigungen &amp; CI-Verantwortungen</h2>
    </div>
    <div>
        <a href="/irm/request" class="btn btn-primary">+ Neue Berechtigung anfordern</a>
    </div>
</div>

<div class="grid-two-col" style="display: grid; grid-template-columns: 1fr 2fr; gap: 1.5rem; margin-bottom: 1.5rem;">
    <!-- Meine Stellen -->
    <div class="card">
        <div class="card-header">
            <h2>Zugeordnete Stellen (<?= count($userPositions) ?>)</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Stelle</th>
                        <th>Abteilung</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($userPositions)): ?>
                        <tr>
                            <td colspan="3" class="text-center text-muted" style="padding: 1.5rem;">Keine organisatorischen Stellen zugeordnet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userPositions as $up): ?>
                            <tr>
                                <td>
                                    <strong><?= e($up->positionName) ?></strong>
                                    <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($up->positionCode) ?></code></div>
                                </td>
                                <td><?= e($up->department ?? '–') ?></td>
                                <td>
                                    <?php $isActive = ($up->validUntil === null || $up->validUntil >= date('Y-m-d')); ?>
                                    <span class="badge <?= $isActive ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $isActive ? 'Aktiv' : 'Beendet' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Meine Berechtigungen -->
    <div class="card">
        <div class="card-header">
            <h2>Aktive &amp; beantragte Berechtigungen (<?= count($userEntitlements) ?>)</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Anwendung / CI</th>
                        <th>Berechtigung</th>
                        <th>Zuweisungstyp</th>
                        <th>Gültig bis</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($userEntitlements)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted" style="padding: 2rem;">Noch keine Berechtigungen vergeben.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userEntitlements as $ue): ?>
                            <tr>
                                <td><strong><?= e($ue->ciName ?? '–') ?></strong></td>
                                <td>
                                    <strong><?= e($ue->entitlementName) ?></strong>
                                    <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($ue->entitlementIdentifier) ?></code></div>
                                </td>
                                <td>
                                    <span class="badge <?= $ue->assignmentType->badgeClass() ?>">
                                        <?= $ue->assignmentType->label() ?>
                                    </span>
                                    <?php if ($ue->sourcePositionName): ?>
                                        <div class="text-muted" style="font-size: 0.75rem;">aus: <?= e($ue->sourcePositionName) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($ue->validUntil ?? 'Dauerhaft') ?></td>
                                <td>
                                    <span class="badge <?= $ue->status->badgeClass() ?>">
                                        <?= $ue->status->label() ?>
                                    </span>
                                    <?php if ($ue->lastCertifiedAt): ?>
                                        <div class="text-muted" style="font-size: 0.72rem;">Rezertifiziert: <?= e(\App\Core\View::formatLocal($ue->lastCertifiedAt, 'd.m.Y')) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- CI-Verantwortlichkeiten -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
        <div>
            <h2 style="margin: 0;">Meine CI-Verantwortlichkeiten (<?= $uniqueCount ?> <?= $uniqueCount === 1 ? 'Configuration Item' : 'Configuration Items' ?>)</h2>
            <p class="text-muted" style="margin: 0.25rem 0 0; font-size: 0.85rem;">
                Übersicht aller Systeme &amp; Anwendungen, für die Sie direkt oder über Ihre Stellen Verantwortung tragen.
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <a href="/cmdb" class="btn btn-outline btn-sm">CMDB Gesamtübersicht</a>
            <a href="/irm/certification" class="btn btn-outline btn-sm">Rezertifizierungen</a>
        </div>
    </div>

    <?php if ($uniqueCount === 0): ?>
        <div style="padding: 2.5rem 1rem; text-align: center;" class="text-muted">
            <div style="font-size: 1.1rem; font-weight: 500; margin-bottom: 0.5rem; color: var(--text-color, #1e293b);">Keine CI-Verantwortlichkeiten gefunden</div>
            <p style="margin: 0; max-width: 560px; margin-inline: auto; font-size: 0.9rem;">
                Ihnen sind aktuell weder persönlich noch über Ihre zugewiesenen Organisationsstellen Configuration Items (CIs) in fachlicher, technischer oder Berechtigungsmanager-Verantwortung zugeordnet.
            </p>
        </div>
    <?php else: ?>
        <?php
        $activeTab = 'business_owner';
        if (empty($boList) && !empty($toList)) {
            $activeTab = 'technical_owner';
        } elseif (empty($boList) && empty($toList) && !empty($amList)) {
            $activeTab = 'access_manager';
        }
        ?>
        <!-- Tab Leiste -->
        <div style="border-bottom: 1px solid var(--border-color, #e5e7eb); padding: 0.5rem 1rem 0; display: flex; gap: 0.5rem; overflow-x: auto;">
            <button type="button" class="ci-tab-btn <?= $activeTab === 'business_owner' ? 'active' : '' ?>" data-ci-tab="tab-business-owner">
                Fachliche Verantwortung
                <span class="badge badge-neutral" style="margin-left: 0.35rem;"><?= count($boList) ?></span>
            </button>
            <button type="button" class="ci-tab-btn <?= $activeTab === 'technical_owner' ? 'active' : '' ?>" data-ci-tab="tab-technical-owner">
                Technische Verantwortung
                <span class="badge badge-neutral" style="margin-left: 0.35rem;"><?= count($toList) ?></span>
            </button>
            <button type="button" class="ci-tab-btn <?= $activeTab === 'access_manager' ? 'active' : '' ?>" data-ci-tab="tab-access-manager">
                Berechtigungsmanager
                <span class="badge badge-neutral" style="margin-left: 0.35rem;"><?= count($amList) ?></span>
            </button>
        </div>

        <?php
        $renderCiTable = function(array $items, string $roleKey, string $emptyMessage): void {
        ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th style="min-width: 220px;">CI-Kennung &amp; Name</th>
                            <th>Typ</th>
                            <th>Status</th>
                            <th style="min-width: 200px;">Zuweisungsart / Herkunft</th>
                            <th style="text-align: right; min-width: 180px;">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted" style="padding: 2.5rem 1rem;">
                                    <?= e($emptyMessage) ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($items as $entry): ?>
                                <?php 
                                /** @var \App\Models\ConfigurationItem $ci */
                                $ci = $entry['ci']; 
                                $assignment = $entry['assignment'];
                                $isDirect = $entry['is_direct'];
                                $isPos = $entry['is_position'];
                                ?>
                                <tr>
                                    <td>
                                        <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($ci->ciNumber) ?></code></div>
                                        <a href="/cmdb/<?= $ci->id ?>" style="font-weight: 600; text-decoration: none; color: inherit;">
                                            <?= e($ci->name) ?>
                                        </a>
                                        <?php if (!empty($ci->location)): ?>
                                            <div class="text-muted" style="font-size: 0.75rem;">Standort: <?= e($ci->location) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral">
                                            <?= e($ci->type->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= $ci->status->badgeClass() ?>">
                                            <?= e($ci->status->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($isDirect && $isPos): ?>
                                            <span class="badge badge-primary" style="margin-bottom: 0.25rem;">Direkt &amp; über Stelle</span>
                                        <?php elseif ($isDirect): ?>
                                            <span class="badge badge-info" style="margin-bottom: 0.25rem;">Direkt zugewiesen</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary" style="margin-bottom: 0.25rem;">Über Stelle</span>
                                        <?php endif; ?>
                                        <div class="text-muted" style="font-size: 0.75rem; line-height: 1.3;">
                                            <?= e($assignment) ?>
                                        </div>
                                    </td>
                                    <td style="text-align: right; vertical-align: middle;">
                                        <div style="display: inline-flex; gap: 0.4rem; justify-content: flex-end; flex-wrap: wrap;">
                                            <a href="/cmdb/<?= $ci->id ?>" class="btn btn-outline btn-sm">Details</a>
                                            <?php if ($roleKey === 'business_owner'): ?>
                                                <a href="/irm/certification" class="btn btn-outline btn-sm" title="Rezertifizierung für Anwendungen öffnen">Rezertifizierung</a>
                                                <?php if (in_array($ci->type->value, ['software', 'cloud_service'], true)): ?>
                                                    <a href="/irm/actual-entitlements?ci_id=<?= $ci->id ?>" class="btn btn-outline btn-sm" title="Ist-Berechtigungen einsehen">Ist-Importe</a>
                                                <?php endif; ?>
                                            <?php elseif ($roleKey === 'access_manager'): ?>
                                                <a href="/irm/queue" class="btn btn-outline btn-sm" title="Provisioning Queue öffnen">Bereitstellung</a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php }; ?>

        <!-- Tab 1: Fachliche Verantwortung -->
        <div id="tab-business-owner" class="ci-tab-content <?= $activeTab === 'business_owner' ? 'active' : '' ?>">
            <?php $renderCiTable($boList, 'business_owner', 'Keine Configuration Items in fachlicher Verantwortung zugeordnet.'); ?>
        </div>

        <!-- Tab 2: Technische Verantwortung -->
        <div id="tab-technical-owner" class="ci-tab-content <?= $activeTab === 'technical_owner' ? 'active' : '' ?>">
            <?php $renderCiTable($toList, 'technical_owner', 'Keine Configuration Items in technischer Verantwortung zugeordnet.'); ?>
        </div>

        <!-- Tab 3: Berechtigungsmanager -->
        <div id="tab-access-manager" class="ci-tab-content <?= $activeTab === 'access_manager' ? 'active' : '' ?>">
            <?php $renderCiTable($amList, 'access_manager', 'Keine Configuration Items als Berechtigungsmanager zugeordnet.'); ?>
        </div>
    <?php endif; ?>
</div>

<style>
.ci-tab-btn {
    border: none;
    border-bottom: 2px solid transparent;
    border-radius: 0;
    background: transparent;
    color: var(--text-muted, #64748b);
    padding: 0.65rem 1rem;
    font-size: 0.875rem;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    transition: all 0.15s ease-in-out;
}
.ci-tab-btn:hover {
    color: var(--text-color, #1e293b);
}
.ci-tab-btn.active {
    color: var(--primary, #2563eb);
    border-bottom-color: var(--primary, #2563eb);
    font-weight: 600;
}
.ci-tab-content {
    display: none;
}
.ci-tab-content.active {
    display: block;
}
</style>

<script>
document.querySelectorAll('.ci-tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const target = this.getAttribute('data-ci-tab');
        document.querySelectorAll('.ci-tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.ci-tab-content').forEach(c => c.classList.remove('active'));
        this.classList.add('active');
        const content = document.getElementById(target);
        if (content) {
            content.classList.add('active');
        }
    });
});
</script>

