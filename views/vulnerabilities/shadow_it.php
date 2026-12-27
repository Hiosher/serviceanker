<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\VulnerabilityUnmatchedHost> $unmatchedHosts
 * @var string $selectedStatus
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Enums\CiType> $ciTypes
 * @var bool $canTriage
 * @var bool|null $isCmdbEnabled
 */
$isCmdbEnabled = $isCmdbEnabled ?? true;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
        <span class="badge badge-warning"><?= _e('vulnerabilities.shadow_it.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($unmatchedHosts)]) ?></span>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/vulnerabilities/shadow-it" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field">
            <label for="sh-status"><?= _e('vulnerabilities.col.status') ?></label>
            <select id="sh-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="pending" <?= $selectedStatus === 'pending' ? 'selected' : '' ?>><?= _e('enums.unmatched_host_status.label.pending') ?></option>
                <option value="linked" <?= $selectedStatus === 'linked' ? 'selected' : '' ?>><?= _e('enums.unmatched_host_status.label.linked') ?></option>
                <option value="ci_created" <?= $selectedStatus === 'ci_created' ? 'selected' : '' ?>><?= _e('enums.unmatched_host_status.label.ci_created') ?></option>
                <option value="ignored" <?= $selectedStatus === 'ignored' ? 'selected' : '' ?>><?= _e('enums.unmatched_host_status.label.ignored') ?></option>
                <option value="all" <?= ($selectedStatus === '' || $selectedStatus === 'all') ? 'selected' : '' ?>><?= _e('vulnerabilities.filter.all') ?></option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= _e('vulnerabilities.filter.btn_apply') ?></button>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-header">
        <h2><?= _e('vulnerabilities.shadow_it.table_heading') ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.shadow_it.col_host') ?></th>
                    <th><?= _e('vulnerabilities.shadow_it.col_network') ?></th>
                    <th><?= _e('vulnerabilities.shadow_it.col_findings') ?></th>
                    <th><?= _e('vulnerabilities.col.status') ?></th>
                    <th><?= _e('vulnerabilities.common.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($unmatchedHosts)): ?>
                    <tr><td colspan="5" class="empty-cell"><?= _e('vulnerabilities.shadow_it.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($unmatchedHosts as $h): ?>
                        <tr>
                            <td>
                                <div class="text-bold text-mono"><?= e($h->hostname ?? $h->fqdn ?? $h->externalHostId ?? ('Host #' . $h->id)) ?></div>
                                <div class="text-muted text-sm"><?= e($h->connectorName ?? ('Connector #' . $h->connectorId)) ?></div>
                            </td>
                            <td class="text-mono text-sm">
                                <?= e($h->ipAddress ?? '–') ?>
                                <?php if ($h->macAddress !== null): ?>
                                    <div><?= e($h->macAddress) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-warning"><?= (int) $h->openFindingsCount ?></span></td>
                            <td><span class="badge <?= e($h->resolutionStatus->badgeClass()) ?>"><?= e($h->resolutionStatus->label()) ?></span></td>
                            <td>
                                <?php if ($canTriage && $h->resolutionStatus->value === 'pending'): ?>
                                    <form method="post" action="/vulnerabilities/shadow-it/<?= (int) $h->id ?>/resolve" class="action-group">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <?php if ($isCmdbEnabled): ?>
                                            <select name="ci_id" class="form-control form-control-sm">
                                                <option value=""><?= _e('vulnerabilities.shadow_it.select_ci_ph') ?></option>
                                                <?php foreach ($cis as $c): ?>
                                                    <option value="<?= (int) $c->id ?>"><?= e($c->ciNumber) ?> – <?= e($c->name) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" name="action" value="link" class="btn btn-secondary btn-xs"><?= _e('vulnerabilities.shadow_it.btn_link') ?></button>
                                            <button type="submit" name="action" value="create_ci" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.shadow_it.btn_create_ci') ?></button>
                                        <?php else: ?>
                                            <span class="text-muted text-sm"><?= _e('vulnerabilities.shadow_it.cmdb_disabled_hint') ?></span>
                                        <?php endif; ?>
                                        <button type="submit" name="action" value="ignore" class="btn btn-ghost btn-xs"><?= _e('vulnerabilities.shadow_it.btn_ignore') ?></button>
                                    </form>
                                <?php elseif ($h->resolvedCiId !== null): ?>
                                    <?php if ($isCmdbEnabled): ?>
                                        <a href="/cmdb/<?= (int) $h->resolvedCiId ?>" class="btn btn-outline btn-xs">CI #<?= (int) $h->resolvedCiId ?></a>
                                    <?php else: ?>
                                        <span class="text-mono text-sm">CI #<?= (int) $h->resolvedCiId ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted text-sm">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($unmatchedHosts); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
