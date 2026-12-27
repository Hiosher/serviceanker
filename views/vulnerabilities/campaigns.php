<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\VulnerabilityCampaign> $campaigns
 * @var list<\App\Models\VulnerabilityFinding> $openFindings
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var bool $canManage
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
        <span class="badge badge-neutral"><?= _e('vulnerabilities.campaigns.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($campaigns)]) ?></span>
    </div>
    <?php if ($canManage): ?>
        <div class="page-toolbar-right">
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-campaign">
                <?= svg_icon('plus') ?> <?= _e('vulnerabilities.campaigns.btn_create') ?>
            </button>
        </div>
    <?php endif; ?>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-header">
        <h2><?= _e('vulnerabilities.campaigns.table_heading') ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.col.number') ?></th>
                    <th><?= _e('vulnerabilities.col.title') ?></th>
                    <th><?= _e('vulnerabilities.col.service_center') ?></th>
                    <th><?= _e('vulnerabilities.campaigns.col_progress') ?></th>
                    <th><?= _e('vulnerabilities.col.status') ?></th>
                    <th><?= _e('vulnerabilities.campaigns.col_due') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($campaigns)): ?>
                    <tr><td colspan="6" class="empty-cell"><?= _e('vulnerabilities.campaigns.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($campaigns as $camp): ?>
                        <tr>
                            <td class="text-mono text-bold"><a href="/vulnerabilities/campaigns/<?= (int) $camp->id ?>"><?= e($camp->campaignNumber) ?></a></td>
                            <td><a href="/vulnerabilities/campaigns/<?= (int) $camp->id ?>" class="text-bold"><?= e($camp->title) ?></a></td>
                            <td><?= e($camp->serviceCenterName ?? ('SC #' . $camp->serviceCenterId)) ?></td>
                            <td>
                                <span class="text-mono text-sm"><?= (int) $camp->resolvedFindings ?> / <?= (int) $camp->totalFindings ?> (<?= e(format_number($camp->progressPercent(), 0)) ?>%)</span>
                            </td>
                            <td><span class="badge <?= e($camp->status->badgeClass()) ?>"><?= e($camp->status->label()) ?></span></td>
                            <td><?= $camp->targetDueAt !== null ? e(format_date($camp->targetDueAt)) : '–' ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($campaigns); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>

<?php if ($canManage): ?>
<div id="modal-create-campaign" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('vulnerabilities.campaigns.modal_create_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-campaign" aria-label="<?= _e('vulnerabilities.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/vulnerabilities/campaigns" class="form-stack">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="camp_title"><?= _e('vulnerabilities.form.title') ?> *</label>
                    <input type="text" id="camp_title" name="title" class="form-control" required>
                </div>
                <div class="form-group mb-none">
                    <label for="camp_sc"><?= _e('vulnerabilities.filter.service_center') ?> *</label>
                    <select id="camp_sc" name="service_center_id" class="form-control" required>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group mb-none">
                <label for="camp_due"><?= _e('vulnerabilities.campaigns.col_due') ?></label>
                <input type="date" id="camp_due" name="target_due_at" class="form-control">
            </div>
            <div class="form-group mb-none">
                <label for="camp_desc"><?= _e('vulnerabilities.form.description') ?></label>
                <textarea id="camp_desc" name="description" class="form-control" rows="2"></textarea>
            </div>
            <div class="form-group mb-none">
                <label for="camp_findings"><?= _e('vulnerabilities.campaigns.select_findings') ?></label>
                <select id="camp_findings" name="finding_ids[]" class="form-control" multiple size="6">
                    <?php foreach ($openFindings as $f): ?>
                        <option value="<?= (int) $f->id ?>"><?= e($f->findingNumber) ?> – <?= e($f->title) ?> (<?= e($f->effectiveRisk->label()) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-campaign"><?= _e('vulnerabilities.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('vulnerabilities.common.save') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
