<?php
/**
 * @var string $pageTitle
 * @var string $activeTab
 * @var bool $isTicketingEnabled
 * @var bool $isIrmEnabled
 * @var list<\App\Models\IrmUserEntitlement> $userEntitlements
 * @var list<\App\Models\IrmProvisioningQueueItem> $pendingQueueItems
 * @var list<\App\Models\IrmCertificationCampaign> $campaigns
 * @var int $userId
 */

$isChangeEnabled = $isChangeEnabled ?? false;
$myChanges = $myChanges ?? [];
$pendingChangeApprovals = $pendingChangeApprovals ?? [];

$canFulfill = \App\Core\Session::get('role_slug') === 'admin'
    || \App\Core\Session::hasPermission('irm.fulfillment.process');
$canReview = \App\Core\Session::get('role_slug') === 'admin'
    || \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('change.approve');
?>

<div>
    <div class="flex-between justify-content-end mb-lg">
        <div class="action-group">
            <?php if ($isIrmEnabled && (\App\Core\Session::hasPermission('irm.catalog.request') || \App\Core\Session::get('role_slug') === 'admin')): ?>
                <a href="/irm/request" class="btn btn-primary">
                    <?= svg_icon('plus') ?> Neuer Antrag / Berechtigung anfordern
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$isTicketingEnabled): ?>
        <div class="orders-info-banner">
            <span class="text-primary"><?= svg_icon('info') ?></span>
            <div class="small text-muted">
                <strong>Schlanke Auftragsansicht aktiv:</strong> Das Störungs- &amp; Anfrage-Ticketing ist in dieser Instanz deaktiviert. Deine Anforderungen und Berechtigungen werden direkt über diese Auftragszentrale gesteuert.
            </div>
        </div>
    <?php endif; ?>

    <!-- Tab-Navigation -->
    <div class="orders-tabs-nav">
        <a href="/orders?tab=my-orders" class="orders-tab-link <?= $activeTab === 'my-orders' ? 'active' : '' ?>">
            Meine Aufträge &amp; Rechte (<?= e(count($userEntitlements)) ?>)
        </a>
        <?php if ($canReview): ?>
            <a href="/orders?tab=approvals" class="orders-tab-link <?= $activeTab === 'approvals' ? 'active' : '' ?>">
                Genehmigungen &amp; Prüfungen (<?= e(count($campaigns) + count($pendingChangeApprovals)) ?>)
            </a>
        <?php endif; ?>
        <?php if ($canFulfill): ?>
            <a href="/orders?tab=queue" class="orders-tab-link <?= $activeTab === 'queue' ? 'active' : '' ?>">
                Bereitstellung (Warteschlange) (<?= e(count($pendingQueueItems)) ?>)
            </a>
        <?php endif; ?>
    </div>

    <!-- Tab Inhalt: Meine Aufträge & Rechte -->
    <?php if ($activeTab === 'my-orders'): ?>
        <div class="card">
            <?php if (empty($userEntitlements)): ?>
                <div class="orders-empty-state">
                    <div class="text-muted mb-xs"><?= svg_icon('clipboard', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <h3 class="mb-xs">Keine aktiven Aufträge oder Berechtigungen</h3>
                    <p class="mb-0">
                        Du hast aktuell keine zugewiesenen Berechtigungen oder offenen Anträge vorliegen.
                    </p>
                    <?php if ($isIrmEnabled): ?>
                        <div class="mt-md">
                            <a href="/irm/request" class="btn btn-secondary btn-sm">
                                Berechtigung beantragen
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Anwendung / System</th>
                                <th>Berechtigung</th>
                                <th>Herkunft</th>
                                <th class="text-center">Status</th>
                                <th>Gültig bis</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userEntitlements as $ue): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($ue->ciName ?? 'Allgemeines System') ?></strong>
                                    </td>
                                    <td>
                                        <?= e($ue->entitlementName ?? 'Standard-Recht') ?>
                                        <?php if (!empty($ue->entitlementIdentifier)): ?>
                                            <div class="small text-muted text-mono">
                                                <?= e($ue->entitlementIdentifier) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ue->assignmentType->value === 'position'): ?>
                                            <span class="badge badge-neutral">Stelle: <?= e($ue->sourcePositionName ?? 'Sollkonzept') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-primary">Direktantrag</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= e($ue->status->badgeClass()) ?>">
                                            <?= e($ue->status->label()) ?>
                                        </span>
                                    </td>
                                    <td class="text-muted">
                                        <?= $ue->validUntil ? e($ue->validUntil->format('d.m.Y')) : 'Unbefristet' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($isChangeEnabled && !empty($myChanges)): ?>
            <div class="card mt-lg">
                <div class="card-header">
                    <h3>Meine Änderungsanforderungen (Changes) (<?= e(count($myChanges)) ?>)</h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Nummer</th>
                                    <th>Titel</th>
                                    <th>Phase</th>
                                    <th>Geplanter Beginn (UTC)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myChanges as $chg): ?>
                                    <tr>
                                        <td><a href="/changes/<?= e($chg->id) ?>"><strong><?= e($chg->changeNumber) ?></strong></a></td>
                                        <td><a href="/changes/<?= e($chg->id) ?>"><?= e($chg->title) ?></a></td>
                                        <td><span class="badge <?= e($chg->changePhase->badgeClass()) ?>"><?= e($chg->changePhase->label()) ?></span></td>
                                        <td><?= e($chg->plannedStartAt->format('d.m.Y H:i')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Tab Inhalt: Genehmigungen & Prüfungen -->
    <?php if ($activeTab === 'approvals' && $canReview): ?>
        <?php if ($isChangeEnabled && !empty($pendingChangeApprovals)): ?>
            <div class="card mb-lg">
                <div class="card-header">
                    <h3>Offene Change-Freigaben (CAB) (<?= e(count($pendingChangeApprovals)) ?>)</h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Nummer</th>
                                    <th>Titel</th>
                                    <th>Freigabestufe</th>
                                    <th class="text-right">Aktion</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingChangeApprovals as $item): ?>
                                    <?php $appr = $item['approval']; ?>
                                    <tr>
                                        <td><strong><?= e($item['change_number']) ?></strong></td>
                                        <td><?= e($item['change_title']) ?></td>
                                        <td><?= e($appr->stepName) ?></td>
                                        <td class="text-right">
                                            <a href="/changes/<?= e($appr->changeId) ?>" class="btn btn-secondary btn-sm">Prüfen &amp; Freigeben</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <div class="card">
            <?php if (empty($campaigns)): ?>
                <div class="orders-empty-state">
                    <div class="text-success mb-xs"><?= svg_icon('check-circle', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <h3 class="mb-xs">Alles erledigt</h3>
                    <p class="mb-0">Aktuell liegen keine offenen Genehmigungs- oder Rezertifizierungsprüfungen für dich vor.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Kampagne / Prüfung</th>
                                <th>Frist</th>
                                <th class="text-center">Status</th>
                                <th class="text-right">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($campaigns as $camp): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($camp->name) ?></strong>
                                    </td>
                                    <td>
                                        <?= e($camp->deadlineDate->format('d.m.Y')) ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-warning"><?= e($camp->status->label()) ?></span>
                                    </td>
                                    <td class="text-right">
                                        <a href="/irm/certification/<?= e((int) $camp->id) ?>" class="btn btn-secondary btn-sm">
                                            Prüfen &amp; Freigeben
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Tab Inhalt: Provisionierungs-Queue -->
    <?php if ($activeTab === 'queue' && $canFulfill): ?>
        <div class="card">
            <div class="card-header flex-between">
                <h3>Offene Bereitstellungsaufgaben (<?= e(count($pendingQueueItems)) ?>)</h3>
                <a href="/irm/queue" class="btn btn-secondary btn-sm">Vollständige Warteschlange öffnen</a>
            </div>
            <?php if (empty($pendingQueueItems)): ?>
                <div class="orders-empty-state">
                    <div class="text-primary mb-xs"><?= svg_icon('zap', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <h3 class="mb-xs">Keine offenen Aufgaben</h3>
                    <p class="mb-0">Die Bereitstellungs-Warteschlange ist vollständig abgearbeitet.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Zielsystem</th>
                                <th class="text-center">Aktion</th>
                                <th>Erstellt am</th>
                                <th class="text-right">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingQueueItems as $item): ?>
                                <tr>
                                    <td class="text-mono">#<?= e((int) $item->id) ?></td>
                                    <td>
                                        <strong><?= e($item->targetSystemName ?? 'System') ?></strong>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-warning"><?= e($item->action->value) ?></span>
                                    </td>
                                    <td class="text-muted text-mono">
                                        <?= e($item->createdAt->format('d.m.Y H:i')) ?>
                                    </td>
                                    <td class="text-right">
                                        <a href="/irm/queue" class="btn btn-secondary btn-sm">Bearbeiten</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
