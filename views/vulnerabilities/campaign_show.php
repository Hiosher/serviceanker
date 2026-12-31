<?php
declare(strict_types=1);
/**
 * @var \App\Models\VulnerabilityCampaign $campaign
 * @var list<\App\Models\VulnerabilityFinding> $findings
 * @var bool $canCreateChange
 * @var bool|null $isChangeEnabled
 */
$isChangeEnabled = $isChangeEnabled ?? true;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities/campaigns" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.nav.campaigns') ?></a>
        <span class="badge <?= e($campaign->status->badgeClass()) ?>"><?= e($campaign->status->label()) ?></span>
        <span class="badge badge-info"><?= (int) $campaign->resolvedFindings ?> / <?= (int) $campaign->totalFindings ?> (<?= e(format_number($campaign->progressPercent(), 0)) ?>%)</span>
    </div>
    <?php if ($canCreateChange && !empty($findings)): ?>
        <div class="page-toolbar-right action-group">
            <form method="post" action="/vulnerabilities/campaigns/<?= (int) $campaign->id ?>/create-change" class="inline-form">
                <?= \App\Core\Csrf::tokenField() ?>
                <input type="hidden" name="is_emergency" value="0">
                <button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.campaigns.btn_create_bulk_change') ?></button>
            </form>
            <form method="post" action="/vulnerabilities/campaigns/<?= (int) $campaign->id ?>/create-change" class="inline-form">
                <?= \App\Core\Csrf::tokenField() ?>
                <input type="hidden" name="is_emergency" value="1">
                <button type="submit" class="btn btn-danger btn-sm"><?= _e('vulnerabilities.campaigns.btn_create_emergency_change') ?></button>
            </form>
        </div>
    <?php endif; ?>
</div>

<div class="card mb-lg">
    <div class="card-header">
        <h2><?= e($campaign->campaignNumber) ?> – <?= e($campaign->title) ?></h2>
    </div>
    <div class="card-body">
        <dl class="meta-list">
            <dt><?= _e('vulnerabilities.col.service_center') ?></dt>
            <dd><?= e($campaign->serviceCenterName ?? ('SC #' . $campaign->serviceCenterId)) ?></dd>
            <dt><?= _e('vulnerabilities.campaigns.col_due') ?></dt>
            <dd><?= $campaign->targetDueAt !== null ? e(format_date($campaign->targetDueAt)) : '–' ?></dd>
            <?php if ($campaign->linkedChangeId !== null): ?>
                <dt><?= _e('vulnerabilities.campaigns.linked_change') ?></dt>
                <dd>
                    <?php if ($isChangeEnabled): ?>
                        <a href="/changes/<?= (int) $campaign->linkedChangeId ?>" class="text-bold">CHG #<?= (int) $campaign->linkedChangeId ?></a>
                    <?php else: ?>
                        <span class="text-bold">CHG #<?= (int) $campaign->linkedChangeId ?></span>
                        <span class="badge badge-neutral"><?= _e('vulnerabilities.common.module_disabled_badge') ?></span>
                    <?php endif; ?>
                </dd>
            <?php endif; ?>
        </dl>
        <?php if ($campaign->description !== null): ?>
            <hr class="section-divider">
            <div><?= nl2br(e($campaign->description)) ?></div>
        <?php endif; ?>
    </div>
</div>

<div class="card" data-table-fullscreen-card="true" data-fs-key="<?= e(isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->fullscreenKey() : 'vuln_campaign_findings') ?>">
    <div class="card-header">
        <h3><?= _e('vulnerabilities.campaigns.findings_heading', ['count' => isset($totalFindings) ? (int) $totalFindings : count($findings)]) ?></h3>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.col.number') ?></th>
                    <th><?= _e('vulnerabilities.col.title') ?></th>
                    <th><?= _e('vulnerabilities.col.asset_host') ?></th>
                    <th><?= _e('vulnerabilities.col.risk') ?></th>
                    <th><?= _e('vulnerabilities.col.status') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($findings)): ?>
                    <tr><td colspan="5" class="empty-cell"><?= _e('vulnerabilities.index.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($findings as $f): ?>
                        <tr>
                            <td class="text-mono text-bold"><a href="/vulnerabilities/findings/<?= (int) $f->id ?>"><?= e($f->findingNumber) ?></a></td>
                            <td><a href="/vulnerabilities/findings/<?= (int) $f->id ?>"><?= e($f->title) ?></a></td>
                            <td><?= e($f->ciName ?? $f->hostIdentifier ?? '–') ?></td>
                            <td><span class="badge <?= e($f->effectiveRisk->badgeClass()) ?>"><?= e($f->effectiveRisk->label()) ?></span></td>
                            <td><span class="badge <?= e($f->status->badgeClass()) ?>"><?= e($f->status->label()) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($findings);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>
