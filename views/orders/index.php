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

$canFulfill = \App\Core\Session::get('role_slug') === 'admin'
    || \App\Core\Session::hasPermission('irm.fulfillment.process');
$canReview = \App\Core\Session::get('role_slug') === 'admin'
    || \App\Core\Session::hasPermission('irm.certification.review');
?>

<div class="container-fluid" style="padding: 1.5rem 0;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.5rem; font-weight: 600;">Aufträge &amp; Anträge</h2>
            <div style="color: var(--text-muted, #64748b); font-size: 0.875rem; margin-top: 0.25rem;">
                Übersicht Ihrer Berechtigungs- und Bereitstellungsaufträge
            </div>
        </div>
        <div style="display: flex; gap: 8px;">
            <?php if ($isIrmEnabled && (\App\Core\Session::hasPermission('irm.catalog.request') || \App\Core\Session::get('role_slug') === 'admin')): ?>
                <a href="/irm/request" class="btn btn-primary">
                    <?= svg_icon('plus') ?> Neuer Antrag / Berechtigung anfordern
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$isTicketingEnabled): ?>
        <div style="background: var(--bg-surface, #ffffff); border: 1px solid var(--border-color, #e2e8f0); border-left: 4px solid var(--primary, #0284c7); border-radius: var(--radius, 6px); padding: 0.875rem 1.25rem; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.75rem;">
            <span style="font-size: 1.25rem;">ℹ️</span>
            <div style="font-size: 0.875rem; color: var(--text-secondary, #475569);">
                <strong>Schlanke Auftragsansicht aktiv:</strong> Das Incident- &amp; Request-Ticketing ist in dieser Instanz deaktiviert. Deine Anforderungen und Berechtigungen werden direkt über diese Auftragszentrale gesteuert.
            </div>
        </div>
    <?php endif; ?>

    <!-- Tab-Navigation -->
    <div class="tabs-nav" style="display: flex; gap: 0.5rem; border-bottom: 1px solid var(--border-color, #e2e8f0); margin-bottom: 1.5rem;">
        <a href="/orders?tab=my-orders" class="tab-link <?= $activeTab === 'my-orders' ? 'active' : '' ?>" style="padding: 0.75rem 1rem; text-decoration: none; font-weight: 500; border-bottom: 2px solid <?= $activeTab === 'my-orders' ? 'var(--primary, #0284c7)' : 'transparent' ?>; color: <?= $activeTab === 'my-orders' ? 'var(--primary, #0284c7)' : 'var(--text-muted, #64748b)' ?>;">
            Meine Aufträge &amp; Rechte (<?= count($userEntitlements) ?>)
        </a>
        <?php if ($canReview): ?>
            <a href="/orders?tab=approvals" class="tab-link <?= $activeTab === 'approvals' ? 'active' : '' ?>" style="padding: 0.75rem 1rem; text-decoration: none; font-weight: 500; border-bottom: 2px solid <?= $activeTab === 'approvals' ? 'var(--primary, #0284c7)' : 'transparent' ?>; color: <?= $activeTab === 'approvals' ? 'var(--primary, #0284c7)' : 'var(--text-muted, #64748b)' ?>;">
                Genehmigungen &amp; Prüfungen (<?= count($campaigns) ?>)
            </a>
        <?php endif; ?>
        <?php if ($canFulfill): ?>
            <a href="/orders?tab=queue" class="tab-link <?= $activeTab === 'queue' ? 'active' : '' ?>" style="padding: 0.75rem 1rem; text-decoration: none; font-weight: 500; border-bottom: 2px solid <?= $activeTab === 'queue' ? 'var(--primary, #0284c7)' : 'transparent' ?>; color: <?= $activeTab === 'queue' ? 'var(--primary, #0284c7)' : 'var(--text-muted, #64748b)' ?>;">
                Bereitstellung / Queue (<?= count($pendingQueueItems) ?>)
            </a>
        <?php endif; ?>
    </div>

    <!-- Tab Inhalt: Meine Aufträge & Rechte -->
    <?php if ($activeTab === 'my-orders'): ?>
        <div class="card">
            <?php if (empty($userEntitlements)): ?>
                <div style="text-align: center; padding: 3rem 1.5rem; color: var(--text-muted, #64748b);">
                    <div style="color:var(--text-muted);margin-bottom:0.5rem;"><?= svg_icon('clipboard', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <div style="font-size: 1.1rem; font-weight: 600; color: var(--text-main, #0f172a); margin-bottom: 0.25rem;">
                        Keine aktiven Aufträge oder Berechtigungen
                    </div>
                    <p style="margin: 0; max-width: 460px; margin: 0 auto;">
                        Du hast aktuell keine zugewiesenen Berechtigungen oder offenen Anträge vorliegen.
                    </p>
                    <?php if ($isIrmEnabled): ?>
                        <div style="margin-top: 1.25rem;">
                            <a href="/irm/request" class="btn btn-secondary btn-sm">
                                Berechtigung beantragen
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0); text-align: left;">
                                <th style="padding: 0.75rem 1rem;">Anwendung / System</th>
                                <th style="padding: 0.75rem 1rem;">Berechtigung</th>
                                <th style="padding: 0.75rem 1rem;">Herkunft</th>
                                <th style="padding: 0.75rem 1rem;">Status</th>
                                <th style="padding: 0.75rem 1rem;">Gültig bis</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userEntitlements as $ue): ?>
                                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                                    <td style="padding: 0.75rem 1rem; font-weight: 600;">
                                        <?= e($ue->ciName ?? 'Allgemeines System') ?>
                                    </td>
                                    <td style="padding: 0.75rem 1rem;">
                                        <?= e($ue->entitlementName ?? 'Standard-Recht') ?>
                                        <?php if (!empty($ue->entitlementIdentifier)): ?>
                                            <div style="font-size: 0.75rem; color: var(--text-muted, #64748b); font-family: monospace;">
                                                <?= e($ue->entitlementIdentifier) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 0.75rem 1rem; font-size: 0.875rem;">
                                        <?php if ($ue->assignmentType->value === 'position'): ?>
                                            <span class="badge badge-neutral">Stelle: <?= e($ue->sourcePositionName ?? 'Sollkonzept') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-primary">Direktantrag</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 0.75rem 1rem;">
                                        <span class="badge <?= e($ue->status->badgeClass()) ?>">
                                            <?= e($ue->status->label()) ?>
                                        </span>
                                    </td>
                                    <td style="padding: 0.75rem 1rem; font-size: 0.875rem; color: var(--text-muted, #64748b);">
                                        <?= $ue->validUntil ? e($ue->validUntil->format('d.m.Y')) : 'Unbefristet' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Tab Inhalt: Genehmigungen & Prüfungen -->
    <?php if ($activeTab === 'approvals' && $canReview): ?>
        <div class="card">
            <?php if (empty($campaigns)): ?>
                <div style="text-align: center; padding: 3rem 1.5rem; color: var(--text-muted, #64748b);">
                    <div style="color:var(--success);margin-bottom:0.5rem;"><?= svg_icon('check-circle', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <div style="font-size: 1.1rem; font-weight: 600; color: var(--text-main, #0f172a); margin-bottom: 0.25rem;">
                        Alles erledigt
                    </div>
                    <p style="margin: 0;">Aktuell liegen keine offenen Genehmigungs- oder Rezertifizierungsprüfungen für dich vor.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0); text-align: left;">
                                <th style="padding: 0.75rem 1rem;">Kampagne / Prüfung</th>
                                <th style="padding: 0.75rem 1rem;">Frist</th>
                                <th style="padding: 0.75rem 1rem;">Status</th>
                                <th style="padding: 0.75rem 1rem; text-align: right;">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($campaigns as $camp): ?>
                                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                                    <td style="padding: 0.75rem 1rem; font-weight: 600;">
                                        <?= e($camp->name) ?>
                                    </td>
                                    <td style="padding: 0.75rem 1rem; font-size: 0.875rem;">
                                        <?= e($camp->deadlineDate->format('d.m.Y')) ?>
                                    </td>
                                    <td style="padding: 0.75rem 1rem;">
                                        <span class="badge badge-warning"><?= e($camp->status->label()) ?></span>
                                    </td>
                                    <td style="padding: 0.75rem 1rem; text-align: right;">
                                        <a href="/irm/certification/<?= (int) $camp->id ?>" class="btn btn-secondary btn-sm">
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
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; padding: 1rem 1.25rem; border-bottom: 1px solid var(--border-color, #e2e8f0);">
                <div style="font-weight: 600;">Offene Bereitstellungsaufgaben (<?= count($pendingQueueItems) ?>)</div>
                <a href="/irm/queue" class="btn btn-secondary btn-sm">Vollständige Queue öffnen</a>
            </div>
            <?php if (empty($pendingQueueItems)): ?>
                <div style="text-align: center; padding: 3rem 1.5rem; color: var(--text-muted, #64748b);">
                    <div style="color:var(--primary);margin-bottom:0.5rem;"><?= svg_icon('zap', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <div style="font-size: 1.1rem; font-weight: 600; color: var(--text-main, #0f172a); margin-bottom: 0.25rem;">
                        Keine offenen Aufgaben
                    </div>
                    <p style="margin: 0;">Die Provisionierungs-Warteschlange ist vollständig abgearbeitet.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0); text-align: left;">
                                <th style="padding: 0.75rem 1rem;">ID</th>
                                <th style="padding: 0.75rem 1rem;">Zielsystem</th>
                                <th style="padding: 0.75rem 1rem;">Aktion</th>
                                <th style="padding: 0.75rem 1rem;">Erstellt am</th>
                                <th style="padding: 0.75rem 1rem; text-align: right;">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingQueueItems as $item): ?>
                                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                                    <td style="padding: 0.75rem 1rem; font-family: monospace;">#<?= (int) $item->id ?></td>
                                    <td style="padding: 0.75rem 1rem; font-weight: 600;">
                                        <?= e($item->targetSystemName ?? 'System') ?>
                                    </td>
                                    <td style="padding: 0.75rem 1rem;">
                                        <span class="badge badge-warning"><?= e($item->action->value) ?></span>
                                    </td>
                                    <td style="padding: 0.75rem 1rem; font-size: 0.875rem; color: var(--text-muted, #64748b);">
                                        <?= e($item->createdAt->format('d.m.Y H:i')) ?>
                                    </td>
                                    <td style="padding: 0.75rem 1rem; text-align: right;">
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
