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
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= (int) count($userPositions) ?> Stellen</span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/irm/request" class="btn btn-primary btn-sm"><?= svg_icon('plus') ?> Neue Berechtigung anfordern</a>
    </div>
</div>

<div class="irm-my-access-grid">
    <div class="card">
        <div class="card-header">
            <h2>Zugeordnete Stellen (<?= (int) count($userPositions) ?>)</h2>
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
                            <td colspan="3" class="empty-cell">Keine organisatorischen Stellen zugeordnet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userPositions as $up): ?>
                            <tr>
                                <td>
                                    <strong><?= e($up->positionName) ?></strong>
                                    <div><code class="text-mono irm-code-sm"><?= e($up->positionCode) ?></code></div>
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

    <div class="card">
        <div class="card-header">
            <h2>Aktive &amp; beantragte Berechtigungen (<?= (int) count($userEntitlements) ?>)</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Anwendung / System (CI)</th>
                        <th>Berechtigung</th>
                        <th>Zuweisungstyp</th>
                        <th>Gültig bis</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($userEntitlements)): ?>
                        <tr>
                            <td colspan="5" class="empty-cell">Noch keine Berechtigungen vergeben.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userEntitlements as $ue): ?>
                            <tr>
                                <td><strong><?= e($ue->ciName ?? '–') ?></strong></td>
                                <td>
                                    <strong><?= e($ue->entitlementName) ?></strong>
                                    <div><code class="text-mono irm-code-sm"><?= e($ue->entitlementIdentifier) ?></code></div>
                                </td>
                                <td>
                                    <span class="badge <?= e($ue->assignmentType->badgeClass()) ?>">
                                        <?= e($ue->assignmentType->label()) ?>
                                    </span>
                                    <?php if ($ue->sourcePositionName): ?>
                                        <div class="text-muted irm-subtext">aus: <?= e($ue->sourcePositionName) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($ue->validUntil ?? 'Dauerhaft') ?></td>
                                <td>
                                    <span class="badge <?= e($ue->status->badgeClass()) ?>">
                                        <?= e($ue->status->label()) ?>
                                    </span>
                                    <?php if ($ue->lastCertifiedAt): ?>
                                        <div class="text-muted irm-subtext-xs">Rezertifiziert: <?= e(\App\Core\View::formatLocal($ue->lastCertifiedAt, 'd.m.Y')) ?></div>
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

<div class="card">
    <div class="card-header flex-between">
        <h2>Meine Systemverantwortlichkeiten (<?= (int) $uniqueCount ?> <?= $uniqueCount === 1 ? 'Inventarobjekt (CI)' : 'Inventarobjekte (CIs)' ?>)</h2>
        <div class="action-group">
            <a href="/cmdb" class="btn btn-outline btn-sm">Inventar (CMDB)</a>
            <a href="/irm/certification" class="btn btn-outline btn-sm">Rezertifizierungen</a>
        </div>
    </div>

    <?php if ($uniqueCount === 0): ?>
        <div class="irm-empty-box">
            <div class="irm-empty-title">Keine Systemverantwortlichkeiten gefunden</div>
            <p class="irm-empty-desc">
                Dir sind aktuell weder persönlich noch über deine zugewiesenen Organisationsstellen Inventarobjekte (CIs) in fachlicher, technischer oder Berechtigungsmanager-Verantwortung zugeordnet.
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
        <div class="ci-tab-bar">
            <button type="button" class="ci-tab-btn <?= $activeTab === 'business_owner' ? 'active' : '' ?>" data-ci-tab="tab-business-owner">
                Fachliche Verantwortung
                <span class="badge badge-neutral"><?= (int) count($boList) ?></span>
            </button>
            <button type="button" class="ci-tab-btn <?= $activeTab === 'technical_owner' ? 'active' : '' ?>" data-ci-tab="tab-technical-owner">
                Technische Verantwortung
                <span class="badge badge-neutral"><?= (int) count($toList) ?></span>
            </button>
            <button type="button" class="ci-tab-btn <?= $activeTab === 'access_manager' ? 'active' : '' ?>" data-ci-tab="tab-access-manager">
                Berechtigungsmanager
                <span class="badge badge-neutral"><?= (int) count($amList) ?></span>
            </button>
        </div>

        <?php
        $renderCiTable = static function (array $items, string $roleKey, string $emptyMessage): void {
        ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Kennung &amp; Name</th>
                            <th>Typ</th>
                            <th>Status</th>
                            <th>Zuweisungsart / Herkunft</th>
                            <th class="irm-col-actions">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr>
                                <td colspan="5" class="empty-cell">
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
                                        <div><code class="text-mono irm-code-sm"><?= e($ci->ciNumber) ?></code></div>
                                        <a href="/cmdb/<?= (int) $ci->id ?>" class="irm-link-strong">
                                            <?= e($ci->name) ?>
                                        </a>
                                        <?php if (!empty($ci->location)): ?>
                                            <div class="text-muted irm-subtext">Standort: <?= e($ci->location) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral">
                                            <?= e($ci->type->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($ci->status->badgeClass()) ?>">
                                            <?= e($ci->status->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($isDirect && $isPos): ?>
                                            <span class="badge badge-primary">Direkt &amp; über Stelle</span>
                                        <?php elseif ($isDirect): ?>
                                            <span class="badge badge-info">Direkt zugewiesen</span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral">Über Stelle</span>
                                        <?php endif; ?>
                                        <div class="text-muted irm-subtext">
                                            <?= e($assignment) ?>
                                        </div>
                                    </td>
                                    <td class="text-right">
                                        <div class="action-group">
                                            <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm">Details</a>
                                            <?php if ($roleKey === 'business_owner'): ?>
                                                <a href="/irm/certification" class="btn btn-outline btn-sm" title="Rezertifizierung für Anwendungen öffnen">Rezertifizierung</a>
                                                <?php if (in_array($ci->type->value, ['software', 'cloud_service'], true)): ?>
                                                    <a href="/irm/actual-entitlements?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-sm" title="Ist-Berechtigungen einsehen">Ist-Importe</a>
                                                <?php endif; ?>
                                            <?php elseif ($roleKey === 'access_manager'): ?>
                                                <a href="/irm/queue" class="btn btn-outline btn-sm" title="Bereitstellungs-Warteschlange öffnen">Bereitstellung</a>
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

        <div id="tab-business-owner" class="ci-tab-content <?= $activeTab === 'business_owner' ? 'active' : '' ?>">
            <?php $renderCiTable($boList, 'business_owner', 'Keine Inventarobjekte (CIs) in fachlicher Verantwortung zugeordnet.'); ?>
        </div>

        <div id="tab-technical-owner" class="ci-tab-content <?= $activeTab === 'technical_owner' ? 'active' : '' ?>">
            <?php $renderCiTable($toList, 'technical_owner', 'Keine Inventarobjekte (CIs) in technischer Verantwortung zugeordnet.'); ?>
        </div>

        <div id="tab-access-manager" class="ci-tab-content <?= $activeTab === 'access_manager' ? 'active' : '' ?>">
            <?php $renderCiTable($amList, 'access_manager', 'Keine Inventarobjekte (CIs) als Berechtigungsmanager zugeordnet.'); ?>
        </div>
    <?php endif; ?>
</div>
