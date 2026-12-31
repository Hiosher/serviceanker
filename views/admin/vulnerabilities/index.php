<?php
declare(strict_types=1);
/**
 * @var string $activeTab
 * @var array<string, \App\Models\VulnerabilitySlaPolicy> $slaPolicies
 * @var list<\App\Models\VulnerabilityFeedSource> $feedSources
 * @var list<\App\Models\VulnerabilityFeedSyncRun> $feedRuns
 * @var list<\App\Models\VulnerabilityWatchlist> $watchlists
 * @var list<\App\DTOs\Vulnerability\WatchlistSuggestionDto> $watchlistSuggestions
 * @var list<\App\Models\VulnerabilityScannerConnector> $scannerConnectors
 * @var list<\App\Models\VulnerabilityScanRun> $scanRuns
 * @var list<\App\Models\VulnerabilityAutomationRule> $automationRules
 * @var list<\App\Models\VulnerabilityMitigationTemplate> $mitigationTemplates
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Enums\VulnerabilityFeedProvider> $feedProviders
 * @var list<\App\Enums\ScannerProviderType> $scannerProviders
 * @var list<\App\Enums\ScannerIntegrationMode> $integrationModes
 * @var list<\App\Enums\VulnerabilitySeverity> $severities
 * @var list<\App\Enums\VulnerabilityAutomationAction> $automationActions
 * @var list<\App\Enums\VulnerabilityExceptionType> $exceptionTypes
 * @var string|null $flashApiKey
 * @var \App\Models\VulnerabilityFeedSource|null $editFeed
 * @var \App\Models\VulnerabilityWatchlist|null $editWatchlist
 * @var \App\Models\VulnerabilityScannerConnector|null $editScanner
 * @var \App\Models\VulnerabilityAutomationRule|null $editAutomationRule
 * @var \App\Models\VulnerabilityMitigationTemplate|null $editMitigation
 */
$editFeed = $editFeed ?? null;
$editWatchlist = $editWatchlist ?? null;
$editScanner = $editScanner ?? null;
$editAutomationRule = $editAutomationRule ?? null;
$editMitigation = $editMitigation ?? null;
$watchlistSuggestions = $watchlistSuggestions ?? [];
$mitigationTemplates = $mitigationTemplates ?? [];
$exceptionTypes = $exceptionTypes ?? \App\Enums\VulnerabilityExceptionType::cases();
?>
<div class="page-toolbar" id="vuln-admin-root">
    <div class="page-toolbar-left action-group">
        <a href="/admin/vulnerabilities?tab=sla" class="btn <?= $activeTab === 'sla' ? 'btn-secondary' : 'btn-outline' ?> btn-sm"><?= _e('vulnerabilities.admin.tab_sla') ?></a>
        <a href="/admin/vulnerabilities?tab=feeds" class="btn <?= $activeTab === 'feeds' ? 'btn-secondary' : 'btn-outline' ?> btn-sm"><?= _e('vulnerabilities.admin.tab_feeds') ?></a>
        <a href="/admin/vulnerabilities?tab=watchlists" class="btn <?= $activeTab === 'watchlists' ? 'btn-secondary' : 'btn-outline' ?> btn-sm"><?= _e('vulnerabilities.admin.tab_watchlists') ?></a>
        <a href="/admin/vulnerabilities?tab=scanners" class="btn <?= $activeTab === 'scanners' ? 'btn-secondary' : 'btn-outline' ?> btn-sm"><?= _e('vulnerabilities.admin.tab_scanners') ?></a>
        <a href="/admin/vulnerabilities?tab=automation" class="btn <?= $activeTab === 'automation' ? 'btn-secondary' : 'btn-outline' ?> btn-sm"><?= _e('vulnerabilities.admin.tab_automation') ?></a>
        <a href="/admin/vulnerabilities?tab=mitigations" class="btn <?= $activeTab === 'mitigations' ? 'btn-secondary' : 'btn-outline' ?> btn-sm"><?= _e('vulnerabilities.admin.tab_mitigations') ?></a>
    </div>
    <div class="page-toolbar-right">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('shield-check') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
    </div>
</div>

<?php if (!empty($flashApiKey)): ?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3><?= svg_icon('key') ?> <?= _e('vulnerabilities.admin.api_key_once_title') ?></h3>
        <span class="badge badge-warning"><?= _e('vulnerabilities.admin.api_key_once_badge') ?></span>
    </div>
    <div class="card-body">
        <code class="text-mono"><?= e($flashApiKey) ?></code>
    </div>
</div>
<?php endif; ?>

<?php if ($activeTab === 'sla'): ?>
<div class="card" data-table-fullscreen-card="true" data-fs-key="admin_vuln_sla">
    <div class="card-header">
        <h2><?= _e('vulnerabilities.admin.sla_title') ?></h2>
    </div>
    <div class="card-body">
        <form method="post" action="/admin/vulnerabilities/sla" class="form-stack">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('vulnerabilities.admin.sla_col_level') ?></th>
                            <th><?= _e('vulnerabilities.admin.sla_col_hours') ?></th>
                            <th><?= _e('vulnerabilities.admin.sla_col_warn_pct') ?></th>
                            <th><?= _e('vulnerabilities.admin.sla_col_max_days') ?></th>
                            <th><?= _e('vulnerabilities.admin.sla_col_dual_control') ?></th>
                            <th><?= _e('vulnerabilities.admin.sla_col_enabled') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (['kev_emergency', 'critical', 'high', 'medium', 'low', 'info'] as $lvl): ?>
                            <?php $pol = $slaPolicies[$lvl] ?? null; ?>
                            <tr>
                                <td class="text-bold text-mono"><?= e($lvl) ?></td>
                                <td><input type="number" name="hours_<?= e($lvl) ?>" class="form-control form-control-sm" min="0" max="87600" value="<?= (int) ($pol?->remediationHours ?? 168) ?>"></td>
                                <td><input type="number" name="warn_<?= e($lvl) ?>" class="form-control form-control-sm" min="0" max="99" value="<?= (int) ($pol?->warningBeforePercent ?? 75) ?>"></td>
                                <td><input type="number" name="maxdays_<?= e($lvl) ?>" class="form-control form-control-sm" min="1" max="1095" value="<?= (int) ($pol?->maxRiskAcceptanceDays ?? 90) ?>"></td>
                                <td><input type="checkbox" name="dc_<?= e($lvl) ?>" value="1" <?= ($pol === null || $pol->requireDualControlException) ? 'checked' : '' ?>></td>
                                <td><input type="checkbox" name="enabled_<?= e($lvl) ?>" value="1" <?= ($pol === null || $pol->isSlaEnabled) ? 'checked' : '' ?>></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div><button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.common.save') ?></button></div>
        </form>
    </div>
    <?php
    $tableFooterTotal = 6;
    $tableFooterKey = 'admin_vuln_sla';
    require __DIR__ . '/../../partials/table_footer.php';
    ?>
</div>

<?php elseif ($activeTab === 'feeds'): ?>
<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_vuln_feeds">
    <div class="card-header flex-between">
        <h2><?= _e('vulnerabilities.admin.feeds_list_title') ?></h2>
        <a href="/vulnerabilities/triage?view=exclusions" class="btn btn-outline btn-xs"><?= svg_icon('ban') ?> <?= _e('vulnerabilities.exclusions.btn_manage_link') ?></a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.admin.col_name') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_provider') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_status') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_last_sync') ?></th>
                    <th><?= _e('vulnerabilities.common.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($feedSources as $src): ?>
                    <tr>
                        <td>
                            <div class="text-bold"><?= e($src->name) ?></div>
                            <div class="text-muted text-sm text-mono"><?= e($src->feedUrl) ?></div>
                        </td>
                        <td><span class="badge badge-info"><?= e($src->providerType->label()) ?></span></td>
                        <td><span class="badge <?= $src->isEnabled ? 'badge-success' : 'badge-neutral' ?>"><?= $src->isEnabled ? _e('vulnerabilities.admin.enabled') : _e('vulnerabilities.admin.disabled') ?></span></td>
                        <td>
                            <?= $src->lastSyncAt !== null ? e(format_datetime($src->lastSyncAt)) : '–' ?>
                            <?php if ($src->lastSyncStatus !== null): ?>
                                <span class="badge <?= $src->lastSyncStatus === 'success' ? 'badge-success' : 'badge-danger' ?>"><?= e($src->lastSyncStatus) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="action-group">
                            <a href="/admin/vulnerabilities?tab=feeds&amp;edit_id=<?= (int) $src->id ?>#admin-feed-form" class="btn btn-outline btn-xs"><?= svg_icon('edit') ?> <?= _e('vulnerabilities.common.edit') ?></a>
                            <form method="post" action="/admin/vulnerabilities/feeds/<?= (int) $src->id ?>/sync" class="inline-form">
                                <?= \App\Core\Csrf::tokenField() ?>
                                <button type="submit" class="btn btn-secondary btn-xs" data-submit-loading="true" data-loading-label="<?= _e('vulnerabilities.admin.btn_sync_now_loading') ?>"><?= svg_icon('refresh') ?> <?= _e('vulnerabilities.admin.btn_sync_now') ?></button>
                            </form>
                            <form method="post" action="/admin/vulnerabilities/feeds/<?= (int) $src->id ?>/delete" class="inline-form">
                                <?= \App\Core\Csrf::tokenField() ?>
                                <button type="submit" class="btn btn-outline btn-xs" data-confirm="<?= _e('vulnerabilities.admin.confirm_delete') ?>"><?= svg_icon('trash') ?></button>
                            </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($feedSources);
    $tableFooterKey = 'admin_vuln_feeds';
    require __DIR__ . '/../../partials/table_footer.php';
    ?>
</div>

<div class="grid-two-col">
    <div class="card" id="admin-feed-form">
        <div class="card-header flex-between">
            <h3><?= $editFeed !== null ? _e('vulnerabilities.admin.feed_edit_title', ['name' => $editFeed->name]) : _e('vulnerabilities.admin.feed_form_title') ?></h3>
            <?php if ($editFeed !== null): ?>
                <a href="/admin/vulnerabilities?tab=feeds" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.common.cancel') ?></a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/vulnerabilities/feeds" class="form-stack">
                <?= \App\Core\Csrf::tokenField() ?>
                <?php if ($editFeed !== null): ?>
                    <input type="hidden" name="id" value="<?= (int) $editFeed->id ?>">
                <?php endif; ?>
                <div class="form-group mb-none">
                    <label for="fd_name"><?= _e('vulnerabilities.admin.col_name') ?> *</label>
                    <input type="text" id="fd_name" name="name" class="form-control" required value="<?= e($editFeed?->name ?? '') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="fd_prov"><?= _e('vulnerabilities.admin.col_provider') ?> *</label>
                    <select id="fd_prov" name="provider_type" class="form-control" required>
                        <?php foreach ($feedProviders as $fp): ?>
                            <option value="<?= e($fp->value) ?>" <?= ($editFeed !== null && $editFeed->providerType === $fp) ? 'selected' : '' ?>><?= e($fp->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="fd_url"><?= _e('vulnerabilities.admin.feed_url_label') ?> *</label>
                    <input type="url" id="fd_url" name="feed_url" class="form-control text-mono" required placeholder="https://wid.cert-bund.de/..." value="<?= e($editFeed?->feedUrl ?? '') ?>">
                </div>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="fd_key">
                            <?= _e('vulnerabilities.admin.api_key_token_label') ?>
                            <?php if ($editFeed !== null && $editFeed->hasStoredCredentials()): ?>
                                <span class="badge badge-success"><?= _e('vulnerabilities.admin.credentials_stored') ?></span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="fd_key" name="api_key" class="form-control" autocomplete="new-password" placeholder="<?= ($editFeed !== null && $editFeed->hasStoredCredentials()) ? _e('vulnerabilities.admin.credentials_keep_ph') : '' ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="fd_int"><?= _e('vulnerabilities.admin.sync_interval_min') ?></label>
                        <input type="number" id="fd_int" name="sync_interval_minutes" class="form-control" min="15" value="<?= (int) ($editFeed?->syncIntervalMinutes ?? 360) ?>">
                    </div>
                </div>
                <div class="form-group mb-none">
                    <label for="fd_ca"><?= _e('vulnerabilities.admin.ca_cert_path') ?></label>
                    <input type="text" id="fd_ca" name="ca_cert_path" class="form-control text-mono" placeholder="/etc/ssl/certs/corp-ca.pem" value="<?= e($editFeed?->caCertPath ?? '') ?>">
                </div>
                <div class="action-group">
                    <input type="hidden" name="is_enabled" value="0">
                    <label class="checkbox-label"><input type="checkbox" name="is_enabled" value="1" <?= ($editFeed === null || $editFeed->isEnabled) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.enabled') ?></label>
                    <input type="hidden" name="use_corporate_proxy" value="0">
                    <label class="checkbox-label"><input type="checkbox" name="use_corporate_proxy" value="1" <?= ($editFeed !== null && $editFeed->useCorporateProxy) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.use_proxy') ?></label>
                </div>
                <div class="action-group">
                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.common.save') ?></button>
                    <?php if ($editFeed !== null): ?>
                        <a href="/admin/vulnerabilities?tab=feeds" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.common.cancel') ?></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= svg_icon('upload') ?> <?= _e('vulnerabilities.admin.offline_import_title') ?></h3></div>
        <div class="card-body">
            <form method="post" action="/admin/vulnerabilities/feeds/offline-import" enctype="multipart/form-data" class="form-stack">
                <?= \App\Core\Csrf::tokenField() ?>
                <div class="form-group mb-none">
                    <label for="off_prov"><?= _e('vulnerabilities.admin.col_provider') ?> *</label>
                    <select id="off_prov" name="provider_type" class="form-control" required>
                        <?php foreach ($feedProviders as $fp): ?>
                            <option value="<?= e($fp->value) ?>"><?= e($fp->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="off_file"><?= _e('vulnerabilities.admin.offline_file_label') ?> *</label>
                    <input type="file" id="off_file" name="offline_feed_file" class="form-control" accept=".json,.xml,.rss,.csv,.zip" required>
                </div>
                <div><button type="submit" class="btn btn-secondary btn-sm"><?= _e('vulnerabilities.admin.btn_import_offline') ?></button></div>
            </form>
        </div>
    </div>
</div>

<?php elseif ($activeTab === 'watchlists'): ?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2><?= _e('vulnerabilities.recorrelate.admin_card_title') ?></h2>
        <?php if (!empty($latestCorrelationRun)): ?>
            <span class="badge badge-neutral">
                <?= _e('vulnerabilities.recorrelate.last_run_badge', ['date' => format_datetime($latestCorrelationRun->finishedAt ?? $latestCorrelationRun->startedAt)]) ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="/admin/vulnerabilities/recorrelate" class="filter-bar">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="form-group filter-field">
                <label for="adm_rec_window"><?= _e('vulnerabilities.recorrelate.window_label') ?></label>
                <select id="adm_rec_window" name="window_days" class="form-control form-control-sm">
                    <option value="0"><?= _e('vulnerabilities.recorrelate.window_all') ?></option>
                    <option value="365"><?= _e('vulnerabilities.recorrelate.window_365') ?></option>
                    <option value="90"><?= _e('vulnerabilities.recorrelate.window_90') ?></option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('refresh') ?> <?= _e('vulnerabilities.recorrelate.btn_start') ?></button>
            </div>
        </form>
        <?php if (!empty($latestCorrelationRun)): ?>
            <div class="text-muted text-sm mt-sm">
                <?= _e('vulnerabilities.recorrelate.last_run_summary', [
                    'date'     => format_datetime($latestCorrelationRun->finishedAt ?? $latestCorrelationRun->startedAt),
                    'scope'    => $latestCorrelationRun->scopeType->label(),
                    'scanned'  => $latestCorrelationRun->advisoriesScanned,
                    'matches'  => $latestCorrelationRun->matchesCreated,
                    'reopened' => $latestCorrelationRun->advisoriesReopened,
                ]) ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid-two-col">
    <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_vuln_watchlists">
        <div class="card-header"><h2><?= _e('vulnerabilities.admin.watchlists_title') ?></h2></div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.admin.col_name') ?></th>
                        <th><?= _e('vulnerabilities.admin.col_pattern') ?></th>
                        <th><?= _e('vulnerabilities.admin.col_status') ?></th>
                        <th><?= _e('vulnerabilities.common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($watchlists)): ?>
                        <tr><td colspan="4" class="empty-cell"><?= _e('vulnerabilities.admin.empty_list') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($watchlists as $wl): ?>
                            <tr>
                                <td class="text-bold"><?= e($wl->name) ?></td>
                                <td class="text-mono text-sm"><?= e(implode(' / ', array_filter([$wl->vendorPattern, $wl->productPattern, $wl->cpePrefix, $wl->purlPrefix]))) ?></td>
                                <td><span class="badge <?= $wl->isActive ? 'badge-success' : 'badge-neutral' ?>"><?= $wl->isActive ? _e('vulnerabilities.admin.enabled') : _e('vulnerabilities.admin.disabled') ?></span></td>
                                <td>
                                    <div class="action-group">
                                    <form method="post" action="/admin/vulnerabilities/watchlists/<?= (int) $wl->id ?>/apply" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-outline btn-xs"><?= svg_icon('refresh') ?> <?= _e('vulnerabilities.recorrelate.btn_apply_watchlist') ?></button>
                                    </form>
                                    <a href="/admin/vulnerabilities?tab=watchlists&amp;edit_id=<?= (int) $wl->id ?>#admin-watchlist-form" class="btn btn-outline btn-xs"><?= svg_icon('edit') ?> <?= _e('vulnerabilities.common.edit') ?></a>
                                    <form method="post" action="/admin/vulnerabilities/watchlists/<?= (int) $wl->id ?>/delete" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-outline btn-xs" data-confirm="<?= _e('vulnerabilities.admin.confirm_delete') ?>"><?= svg_icon('trash') ?></button>
                                    </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($watchlists);
        $tableFooterKey = 'admin_vuln_watchlists';
        require __DIR__ . '/../../partials/table_footer.php';
        ?>
    </div>

    <div class="card" id="admin-watchlist-form">
        <div class="card-header flex-between">
            <h3><?= $editWatchlist !== null ? _e('vulnerabilities.admin.watchlist_edit_title', ['name' => $editWatchlist->name]) : _e('vulnerabilities.admin.watchlist_form_title') ?></h3>
            <?php if ($editWatchlist !== null): ?>
                <a href="/admin/vulnerabilities?tab=watchlists" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.common.cancel') ?></a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/vulnerabilities/watchlists" class="form-stack" data-vuln-watchlist-form="true">
                <?= \App\Core\Csrf::tokenField() ?>
                <?php if ($editWatchlist !== null): ?>
                    <input type="hidden" name="id" value="<?= (int) $editWatchlist->id ?>">
                <?php endif; ?>
                <div class="form-group mb-none">
                    <label for="wl_name"><?= _e('vulnerabilities.admin.col_name') ?> *</label>
                    <input type="text" id="wl_name" name="name" class="form-control" required value="<?= e($editWatchlist?->name ?? '') ?>">
                </div>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="wl_vendor"><?= _e('vulnerabilities.admin.vendor_pattern') ?></label>
                        <input type="text" id="wl_vendor" name="vendor_pattern" class="form-control" placeholder="openssl" value="<?= e($editWatchlist?->vendorPattern ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="wl_product"><?= _e('vulnerabilities.admin.product_pattern') ?></label>
                        <input type="text" id="wl_product" name="product_pattern" class="form-control" placeholder="nginx" value="<?= e($editWatchlist?->productPattern ?? '') ?>">
                    </div>
                </div>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="wl_cpe"><?= _e('vulnerabilities.admin.cpe_prefix_label') ?></label>
                        <input type="text" id="wl_cpe" name="cpe_prefix" class="form-control text-mono" value="<?= e($editWatchlist?->cpePrefix ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="wl_purl"><?= _e('vulnerabilities.admin.purl_prefix_label') ?></label>
                        <input type="text" id="wl_purl" name="purl_prefix" class="form-control text-mono" placeholder="pkg:maven/org.apache" value="<?= e($editWatchlist?->purlPrefix ?? '') ?>">
                    </div>
                </div>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="wl_sc"><?= _e('vulnerabilities.filter.service_center') ?></label>
                        <select id="wl_sc" name="default_service_center_id" class="form-control">
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($editWatchlist !== null && $editWatchlist->defaultServiceCenterId === $sc->id) ? 'selected' : '' ?>><?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="wl_sev"><?= _e('vulnerabilities.admin.min_risk') ?></label>
                        <select id="wl_sev" name="min_severity" class="form-control">
                            <?php foreach ($severities as $sev): ?>
                                <?php $selectedSev = $editWatchlist !== null ? $editWatchlist->minSeverity : \App\Enums\VulnerabilitySeverity::MEDIUM; ?>
                                <option value="<?= e($sev->value) ?>" <?= $selectedSev === $sev ? 'selected' : '' ?>><?= e($sev->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group mb-none">
                    <label for="wl_kw"><?= _e('vulnerabilities.admin.keywords_label') ?></label>
                    <input type="text" id="wl_kw" name="keywords" class="form-control" placeholder="FortiOS, Exchange, Log4j" value="<?= e($editWatchlist !== null ? implode(', ', $editWatchlist->keywords) : '') ?>">
                </div>
                <div class="action-group">
                    <input type="hidden" name="is_active" value="0">
                    <label class="checkbox-label"><input type="checkbox" name="is_active" value="1" <?= ($editWatchlist === null || $editWatchlist->isActive) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.enabled') ?></label>
                </div>
                <div class="action-group">
                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.common.save') ?></button>
                    <button type="button" class="btn btn-secondary btn-sm" data-watchlist-preview-btn="true"><?= svg_icon('search') ?> <?= _e('vulnerabilities.watchlists.btn_preview') ?></button>
                    <?php if ($editWatchlist !== null): ?>
                        <a href="/admin/vulnerabilities?tab=watchlists" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.common.cancel') ?></a>
                    <?php endif; ?>
                </div>
                <div id="watchlist-preview-result" class="card is-hidden">
                    <div class="card-body form-stack" id="watchlist-preview-body"></div>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($watchlistSuggestions)): ?>
<details class="card mt-lg">
    <summary class="card-header flex-between">
        <h3><?= svg_icon('sparkles') ?> <?= _e('vulnerabilities.watchlists.suggestions_title', ['count' => count($watchlistSuggestions)]) ?></h3>
        <span class="badge badge-info"><?= _e('vulnerabilities.watchlists.suggestions_badge') ?></span>
    </summary>
    <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="admin_vuln_watchlist_suggestions" data-fs-title="<?= _e('vulnerabilities.watchlists.suggestions_title', ['count' => count($watchlistSuggestions)]) ?>">
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.watchlists.col_source') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_name') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_pattern') ?></th>
                    <th><?= _e('vulnerabilities.watchlists.col_assets') ?></th>
                    <th><?= _e('vulnerabilities.common.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($watchlistSuggestions as $sug): ?>
                    <tr>
                        <td><span class="badge badge-neutral"><?= e(strtoupper($sug->source)) ?></span></td>
                        <td class="text-bold"><?= e($sug->suggestedName) ?></td>
                        <td class="text-mono text-sm"><?= e(implode(' / ', array_filter([$sug->vendorPattern, $sug->productPattern, $sug->cpePrefix, $sug->purlPrefix]))) ?></td>
                        <td><span class="badge badge-info"><?= (int) $sug->assetCount ?></span></td>
                        <td>
                            <button type="button"
                                    class="btn btn-outline btn-xs"
                                    data-watchlist-apply-suggestion="true"
                                    data-name="<?= e($sug->suggestedName) ?>"
                                    data-vendor="<?= e($sug->vendorPattern ?? '') ?>"
                                    data-product="<?= e($sug->productPattern ?? '') ?>"
                                    data-cpe="<?= e($sug->cpePrefix ?? '') ?>"
                                    data-purl="<?= e($sug->purlPrefix ?? '') ?>">
                                <?= svg_icon('plus') ?> <?= _e('vulnerabilities.watchlists.btn_adopt_suggestion') ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($watchlistSuggestions);
    $tableFooterKey = 'admin_vuln_watchlist_suggestions';
    require __DIR__ . '/../../partials/table_footer.php';
    ?>
    </div>
</details>
<?php endif; ?>

<?php elseif ($activeTab === 'scanners'): ?>
<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_vuln_scanners">
    <div class="card-header"><h2><?= _e('vulnerabilities.admin.scanners_title') ?></h2></div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.admin.col_name') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_provider') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_mode') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_status') ?></th>
                    <th><?= _e('vulnerabilities.admin.col_last_sync') ?></th>
                    <th><?= _e('vulnerabilities.common.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($scannerConnectors)): ?>
                    <tr><td colspan="6" class="empty-cell"><?= _e('vulnerabilities.admin.empty_list') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($scannerConnectors as $conn): ?>
                        <tr>
                            <td>
                                <div class="text-bold"><?= e($conn->name) ?></div>
                                <?php if ($conn->baseUrl !== null): ?>
                                    <div class="text-muted text-sm text-mono"><?= e($conn->baseUrl) ?></div>
                                <?php endif; ?>
                                <?php if ($conn->apiKeyPrefix !== null): ?>
                                    <div class="text-muted text-sm text-mono"><?= _e('vulnerabilities.admin.key_prefix_label') ?>: <?= e($conn->apiKeyPrefix) ?>...</div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-info"><?= e($conn->providerType->label()) ?></span></td>
                            <td><span class="badge badge-neutral"><?= e($conn->integrationMode->label()) ?></span></td>
                            <td><span class="badge <?= $conn->isActive ? 'badge-success' : 'badge-neutral' ?>"><?= $conn->isActive ? _e('vulnerabilities.admin.enabled') : _e('vulnerabilities.admin.disabled') ?></span></td>
                            <td>
                                <?= $conn->lastSyncAt !== null ? e(format_datetime($conn->lastSyncAt)) : '–' ?>
                                <?php if ($conn->lastSyncStatus !== null): ?>
                                    <span class="badge <?= $conn->lastSyncStatus === 'success' ? 'badge-success' : 'badge-danger' ?>"><?= e($conn->lastSyncStatus) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-group">
                                <a href="/admin/vulnerabilities?tab=scanners&amp;edit_id=<?= (int) $conn->id ?>#admin-scanner-form" class="btn btn-outline btn-xs"><?= svg_icon('edit') ?> <?= _e('vulnerabilities.common.edit') ?></a>
                                <?php if ($conn->integrationMode === \App\Enums\ScannerIntegrationMode::PULL): ?>
                                    <form method="post" action="/admin/vulnerabilities/scanners/<?= (int) $conn->id ?>/test" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.admin.btn_test') ?></button>
                                    </form>
                                    <form method="post" action="/admin/vulnerabilities/scanners/<?= (int) $conn->id ?>/sync" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-secondary btn-xs"><?= svg_icon('refresh') ?> <?= _e('vulnerabilities.admin.btn_pull') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($conn->integrationMode === \App\Enums\ScannerIntegrationMode::PUSH): ?>
                                    <form method="post" action="/admin/vulnerabilities/scanners/<?= (int) $conn->id ?>/rotate-key" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-outline btn-xs" data-confirm="<?= _e('vulnerabilities.admin.confirm_rotate') ?>"><?= svg_icon('key') ?> <?= _e('vulnerabilities.admin.btn_rotate_key') ?></button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="/admin/vulnerabilities/scanners/<?= (int) $conn->id ?>/delete" class="inline-form">
                                    <?= \App\Core\Csrf::tokenField() ?>
                                    <button type="submit" class="btn btn-outline btn-xs" data-confirm="<?= _e('vulnerabilities.admin.confirm_delete') ?>"><?= svg_icon('trash') ?></button>
                                </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($scannerConnectors);
    $tableFooterKey = 'admin_vuln_scanners';
    require __DIR__ . '/../../partials/table_footer.php';
    ?>
</div>

<?php $csvMap = $editScanner?->csvMapping ?? []; ?>
<div class="card" id="admin-scanner-form">
    <div class="card-header flex-between">
        <h3><?= $editScanner !== null ? _e('vulnerabilities.admin.scanner_edit_title', ['name' => $editScanner->name]) : _e('vulnerabilities.admin.scanner_form_title') ?></h3>
        <?php if ($editScanner !== null): ?>
            <a href="/admin/vulnerabilities?tab=scanners" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.common.cancel') ?></a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="/admin/vulnerabilities/scanners" class="form-stack" data-vuln-scanner-form="true">
            <?= \App\Core\Csrf::tokenField() ?>
            <?php if ($editScanner !== null): ?>
                <input type="hidden" name="id" value="<?= (int) $editScanner->id ?>">
            <?php endif; ?>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="sc_name"><?= _e('vulnerabilities.admin.col_name') ?> *</label>
                    <input type="text" id="sc_name" name="name" class="form-control" required value="<?= e($editScanner?->name ?? '') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="sc_center"><?= _e('vulnerabilities.filter.service_center') ?> *</label>
                    <select id="sc_center" name="default_service_center_id" class="form-control" required>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= (int) $sc->id ?>" <?= ($editScanner !== null && $editScanner->defaultServiceCenterId === $sc->id) ? 'selected' : '' ?>><?= e($sc->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="sc_prov"><?= _e('vulnerabilities.admin.col_provider') ?> *</label>
                    <select id="sc_prov" name="provider_type" class="form-control" required data-scanner-provider-select="true">
                        <?php foreach ($scannerProviders as $sp): ?>
                            <option value="<?= e($sp->value) ?>" <?= ($editScanner !== null && $editScanner->providerType === $sp) ? 'selected' : '' ?>><?= e($sp->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="sc_mode"><?= _e('vulnerabilities.admin.col_mode') ?> *</label>
                    <select id="sc_mode" name="integration_mode" class="form-control" required data-scanner-mode-select="true">
                        <?php foreach ($integrationModes as $im): ?>
                            <option value="<?= e($im->value) ?>" <?= ($editScanner !== null && $editScanner->integrationMode === $im) ? 'selected' : '' ?>><?= e($im->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-stack" data-scanner-section="pull">
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="sc_url"><?= _e('vulnerabilities.admin.base_url_label') ?></label>
                        <input type="url" id="sc_url" name="base_url" class="form-control text-mono" placeholder="https://scanner.corp.local" value="<?= e($editScanner?->baseUrl ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="sc_int"><?= _e('vulnerabilities.admin.sync_interval_min') ?></label>
                        <input type="number" id="sc_int" name="sync_interval_minutes" class="form-control" min="15" value="<?= (int) ($editScanner?->syncIntervalMinutes ?? 360) ?>">
                    </div>
                </div>
                <div class="form-group mb-none">
                    <label for="sc_ca"><?= _e('vulnerabilities.admin.ca_cert_path') ?></label>
                    <input type="text" id="sc_ca" name="ca_cert_path" class="form-control text-mono" placeholder="/etc/ssl/certs/corp-ca.pem" value="<?= e($editScanner?->caCertPath ?? '') ?>">
                </div>

                <?php if ($editScanner !== null && $editScanner->hasStoredCredentials()): ?>
                    <div><span class="badge badge-success"><?= _e('vulnerabilities.admin.credentials_stored') ?></span> <span class="text-muted text-sm"><?= _e('vulnerabilities.admin.credentials_keep_hint') ?></span></div>
                <?php endif; ?>

                <?php $keepCredPh = ($editScanner !== null && $editScanner->hasStoredCredentials()) ? _e('vulnerabilities.admin.credentials_keep_ph') : ''; ?>
                <div class="form-group mb-none" data-scanner-auth="bearer">
                    <label for="sc_token"><?= _e('vulnerabilities.admin.auth_bearer_token') ?></label>
                    <input type="password" id="sc_token" name="auth_bearer_token" class="form-control" autocomplete="new-password" placeholder="<?= $keepCredPh ?>">
                </div>

                <div class="grid-two-col" data-scanner-auth="basic">
                    <div class="form-group mb-none">
                        <label for="sc_user"><?= _e('vulnerabilities.admin.auth_username') ?></label>
                        <input type="text" id="sc_user" name="auth_username" class="form-control" autocomplete="off" placeholder="<?= $keepCredPh ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="sc_pass"><?= _e('vulnerabilities.admin.auth_password') ?></label>
                        <input type="password" id="sc_pass" name="auth_password" class="form-control" autocomplete="new-password" placeholder="<?= $keepCredPh ?>">
                    </div>
                </div>

                <div class="grid-two-col" data-scanner-auth="tenable">
                    <div class="form-group mb-none">
                        <label for="sc_ak"><?= _e('vulnerabilities.admin.auth_tenable_access') ?></label>
                        <input type="password" id="sc_ak" name="auth_access_key" class="form-control" autocomplete="new-password" placeholder="<?= $keepCredPh ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="sc_sk"><?= _e('vulnerabilities.admin.auth_tenable_secret') ?></label>
                        <input type="password" id="sc_sk" name="auth_secret_key" class="form-control" autocomplete="new-password" placeholder="<?= $keepCredPh ?>">
                    </div>
                </div>

                <div class="grid-two-col" data-scanner-auth="defender">
                    <div class="form-group mb-none">
                        <label for="sc_tid"><?= _e('vulnerabilities.admin.auth_ms_tenant_id') ?></label>
                        <input type="text" id="sc_tid" name="auth_tenant_id" class="form-control text-mono" autocomplete="off" placeholder="<?= $keepCredPh ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="sc_cid"><?= _e('vulnerabilities.admin.auth_ms_client_id') ?></label>
                        <input type="text" id="sc_cid" name="auth_client_id" class="form-control text-mono" autocomplete="off" placeholder="<?= $keepCredPh ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="sc_csec"><?= _e('vulnerabilities.admin.auth_ms_client_secret') ?></label>
                        <input type="password" id="sc_csec" name="auth_client_secret" class="form-control" autocomplete="new-password" placeholder="<?= $keepCredPh ?>">
                    </div>
                </div>
            </div>

            <div class="form-stack" data-scanner-section="csv">
                <h4 class="mb-none"><?= _e('vulnerabilities.admin.csv_mapping_title') ?></h4>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="csv_title"><?= _e('vulnerabilities.admin.csv_col_title') ?></label>
                        <input type="text" id="csv_title" name="csv_map_title" class="form-control text-mono" placeholder="Title" value="<?= e($csvMap['title'] ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="csv_host"><?= _e('vulnerabilities.admin.csv_col_hostname') ?></label>
                        <input type="text" id="csv_host" name="csv_map_hostname" class="form-control text-mono" placeholder="Hostname" value="<?= e($csvMap['hostname'] ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="csv_ip"><?= _e('vulnerabilities.admin.csv_col_ip') ?></label>
                        <input type="text" id="csv_ip" name="csv_map_ip_address" class="form-control text-mono" placeholder="IP" value="<?= e($csvMap['ip_address'] ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="csv_cve"><?= _e('vulnerabilities.admin.csv_col_cve') ?></label>
                        <input type="text" id="csv_cve" name="csv_map_cve_id" class="form-control text-mono" placeholder="CVE" value="<?= e($csvMap['cve_id'] ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="csv_sev"><?= _e('vulnerabilities.admin.csv_col_severity') ?></label>
                        <input type="text" id="csv_sev" name="csv_map_severity" class="form-control text-mono" placeholder="Severity" value="<?= e($csvMap['severity'] ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="csv_cvss"><?= _e('vulnerabilities.admin.csv_col_cvss') ?></label>
                        <input type="text" id="csv_cvss" name="csv_map_cvss_score" class="form-control text-mono" placeholder="CVSS" value="<?= e($csvMap['cvss_score'] ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="csv_port"><?= _e('vulnerabilities.admin.csv_col_port') ?></label>
                        <input type="text" id="csv_port" name="csv_map_port" class="form-control text-mono" placeholder="Port" value="<?= e($csvMap['port'] ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="csv_pkg"><?= _e('vulnerabilities.admin.csv_col_package') ?></label>
                        <input type="text" id="csv_pkg" name="csv_map_package_name" class="form-control text-mono" placeholder="Package" value="<?= e($csvMap['package_name'] ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="csv_fix"><?= _e('vulnerabilities.admin.csv_col_fixed') ?></label>
                        <input type="text" id="csv_fix" name="csv_map_fixed_version" class="form-control text-mono" placeholder="FixedVersion" value="<?= e($csvMap['fixed_version'] ?? '') ?>">
                    </div>
                </div>
            </div>

            <div class="action-group">
                <input type="hidden" name="auto_close_enabled" value="0">
                <label class="checkbox-label"><input type="checkbox" name="auto_close_enabled" value="1" <?= ($editScanner === null || $editScanner->autoCloseEnabled) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.auto_close') ?></label>
                <input type="hidden" name="full_scan_required_close" value="0">
                <label class="checkbox-label"><input type="checkbox" name="full_scan_required_close" value="1" <?= ($editScanner === null || $editScanner->fullScanRequiredClose) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.full_scan_close') ?></label>
                <input type="hidden" name="auto_create_ci" value="0">
                <label class="checkbox-label"><input type="checkbox" name="auto_create_ci" value="1" <?= ($editScanner !== null && $editScanner->autoCreateCi) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.auto_create_ci') ?></label>
                <input type="hidden" name="use_corporate_proxy" value="0">
                <label class="checkbox-label"><input type="checkbox" name="use_corporate_proxy" value="1" <?= ($editScanner !== null && $editScanner->useCorporateProxy) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.use_proxy') ?></label>
                <input type="hidden" name="is_active" value="0">
                <label class="checkbox-label"><input type="checkbox" name="is_active" value="1" <?= ($editScanner === null || $editScanner->isActive) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.enabled') ?></label>
            </div>
            <div class="action-group">
                <button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.common.save') ?></button>
                <?php if ($editScanner !== null): ?>
                    <a href="/admin/vulnerabilities?tab=scanners" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.common.cancel') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php elseif ($activeTab === 'automation'): ?>
<div class="grid-two-col">
    <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_vuln_automation">
        <div class="card-header"><h2><?= _e('vulnerabilities.admin.automation_title') ?></h2></div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.admin.col_name') ?></th>
                        <th><?= _e('vulnerabilities.admin.col_condition') ?></th>
                        <th><?= _e('vulnerabilities.admin.col_action') ?></th>
                        <th><?= _e('vulnerabilities.admin.col_status') ?></th>
                        <th><?= _e('vulnerabilities.common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($automationRules)): ?>
                        <tr><td colspan="5" class="empty-cell"><?= _e('vulnerabilities.admin.empty_list') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($automationRules as $r): ?>
                            <tr>
                                <td class="text-bold"><?= e($r->name) ?></td>
                                <td class="text-sm">
                                    >= <?= e($r->minEffectiveRisk->label()) ?>
                                    <?= $r->requireKev ? ' + KEV' : '' ?>
                                    <?= $r->requireInternetExposed ? ' + Internet' : '' ?>
                                </td>
                                <td><span class="badge badge-info"><?= e($r->actionType->label()) ?></span></td>
                                <td><span class="badge <?= $r->isActive ? 'badge-success' : 'badge-neutral' ?>"><?= $r->isActive ? _e('vulnerabilities.admin.enabled') : _e('vulnerabilities.admin.disabled') ?></span></td>
                                <td>
                                    <div class="action-group">
                                    <a href="/admin/vulnerabilities?tab=automation&amp;edit_id=<?= (int) $r->id ?>#admin-automation-form" class="btn btn-outline btn-xs"><?= svg_icon('edit') ?> <?= _e('vulnerabilities.common.edit') ?></a>
                                    <form method="post" action="/admin/vulnerabilities/automation/<?= (int) $r->id ?>/delete" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-outline btn-xs" data-confirm="<?= _e('vulnerabilities.admin.confirm_delete') ?>"><?= svg_icon('trash') ?></button>
                                    </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($automationRules);
        $tableFooterKey = 'admin_vuln_automation';
        require __DIR__ . '/../../partials/table_footer.php';
        ?>
    </div>

    <div class="card" id="admin-automation-form">
        <div class="card-header flex-between">
            <h3><?= $editAutomationRule !== null ? _e('vulnerabilities.admin.automation_edit_title', ['name' => $editAutomationRule->name]) : _e('vulnerabilities.admin.automation_form_title') ?></h3>
            <?php if ($editAutomationRule !== null): ?>
                <a href="/admin/vulnerabilities?tab=automation" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.common.cancel') ?></a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/vulnerabilities/automation" class="form-stack">
                <?= \App\Core\Csrf::tokenField() ?>
                <?php if ($editAutomationRule !== null): ?>
                    <input type="hidden" name="id" value="<?= (int) $editAutomationRule->id ?>">
                <?php endif; ?>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="ar_name"><?= _e('vulnerabilities.admin.col_name') ?> *</label>
                        <input type="text" id="ar_name" name="name" class="form-control" required value="<?= e($editAutomationRule?->name ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="ar_prio"><?= _e('vulnerabilities.admin.priority_order') ?></label>
                        <input type="number" id="ar_prio" name="priority_order" class="form-control" min="1" max="9999" value="<?= (int) ($editAutomationRule?->priorityOrder ?? 100) ?>">
                    </div>
                </div>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="ar_risk"><?= _e('vulnerabilities.admin.min_risk') ?></label>
                        <select id="ar_risk" name="min_effective_risk" class="form-control">
                            <?php foreach ($severities as $sev): ?>
                                <?php $selectedRisk = $editAutomationRule !== null ? $editAutomationRule->minEffectiveRisk : \App\Enums\VulnerabilitySeverity::CRITICAL; ?>
                                <option value="<?= e($sev->value) ?>" <?= $selectedRisk === $sev ? 'selected' : '' ?>><?= e($sev->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="ar_action"><?= _e('vulnerabilities.admin.col_action') ?></label>
                        <select id="ar_action" name="action_type" class="form-control">
                            <?php foreach ($automationActions as $aa): ?>
                                <option value="<?= e($aa->value) ?>" <?= ($editAutomationRule !== null && $editAutomationRule->actionType === $aa) ? 'selected' : '' ?>><?= e($aa->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="ar_src_sc"><?= _e('vulnerabilities.admin.source_sc') ?></label>
                        <select id="ar_src_sc" name="source_service_center_id" class="form-control">
                            <option value=""><?= _e('vulnerabilities.filter.all') ?></option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($editAutomationRule !== null && $editAutomationRule->sourceServiceCenterId === $sc->id) ? 'selected' : '' ?>><?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="ar_tgt_sc"><?= _e('vulnerabilities.admin.target_sc') ?></label>
                        <select id="ar_tgt_sc" name="target_service_center_id" class="form-control">
                            <option value=""><?= _e('vulnerabilities.admin.target_sc_same') ?></option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($editAutomationRule !== null && $editAutomationRule->targetServiceCenterId === $sc->id) ? 'selected' : '' ?>><?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="action-group">
                    <input type="hidden" name="require_kev" value="0">
                    <label class="checkbox-label"><input type="checkbox" name="require_kev" value="1" <?= ($editAutomationRule !== null && $editAutomationRule->requireKev) ? 'checked' : '' ?>> CISA KEV</label>
                    <input type="hidden" name="require_internet_exposed" value="0">
                    <label class="checkbox-label"><input type="checkbox" name="require_internet_exposed" value="1" <?= ($editAutomationRule !== null && $editAutomationRule->requireInternetExposed) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.require_internet') ?></label>
                    <input type="hidden" name="is_active" value="0">
                    <label class="checkbox-label"><input type="checkbox" name="is_active" value="1" <?= ($editAutomationRule === null || $editAutomationRule->isActive) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.enabled') ?></label>
                </div>
                <div class="action-group">
                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.common.save') ?></button>
                    <?php if ($editAutomationRule !== null): ?>
                        <a href="/admin/vulnerabilities?tab=automation" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.common.cancel') ?></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<?php elseif ($activeTab === 'mitigations'): ?>
<div class="grid-two-col">
    <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_vuln_mitigations">
        <div class="card-header"><h2><?= _e('vulnerabilities.mitigations.list_title') ?></h2></div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.admin.col_name') ?></th>
                        <th><?= _e('vulnerabilities.exceptions.col_type') ?></th>
                        <th><?= _e('vulnerabilities.mitigations.col_duration') ?></th>
                        <th><?= _e('vulnerabilities.admin.col_status') ?></th>
                        <th><?= _e('vulnerabilities.common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($mitigationTemplates)): ?>
                        <tr><td colspan="5" class="empty-cell"><?= _e('vulnerabilities.admin.empty_list') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($mitigationTemplates as $mt): ?>
                            <tr>
                                <td>
                                    <div class="text-bold"><?= e($mt->name) ?></div>
                                    <div class="text-muted text-sm"><?= e($mt->compensatingControls) ?></div>
                                </td>
                                <td>
                                    <?php if ($mt->exceptionType !== null): ?>
                                        <span class="badge badge-info"><?= e($mt->exceptionType->label()) ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('vulnerabilities.filter.all') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-mono text-sm">
                                    <?= $mt->defaultDurationDays !== null ? _e('vulnerabilities.mitigations.days_value', ['days' => $mt->defaultDurationDays]) : '–' ?>
                                </td>
                                <td><span class="badge <?= $mt->isActive ? 'badge-success' : 'badge-neutral' ?>"><?= $mt->isActive ? _e('vulnerabilities.admin.enabled') : _e('vulnerabilities.admin.disabled') ?></span></td>
                                <td>
                                    <div class="action-group">
                                    <a href="/admin/vulnerabilities?tab=mitigations&amp;edit_id=<?= (int) $mt->id ?>#admin-mitigation-form" class="btn btn-outline btn-xs"><?= svg_icon('edit') ?> <?= _e('vulnerabilities.common.edit') ?></a>
                                    <form method="post" action="/admin/vulnerabilities/mitigations/<?= (int) $mt->id ?>/delete" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-outline btn-xs" data-confirm="<?= _e('vulnerabilities.admin.confirm_delete') ?>"><?= svg_icon('trash') ?></button>
                                    </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($mitigationTemplates);
        $tableFooterKey = 'admin_vuln_mitigations';
        require __DIR__ . '/../../partials/table_footer.php';
        ?>
    </div>

    <div class="card" id="admin-mitigation-form">
        <div class="card-header flex-between">
            <h3><?= $editMitigation !== null ? _e('vulnerabilities.mitigations.edit_title', ['name' => $editMitigation->name]) : _e('vulnerabilities.mitigations.form_title') ?></h3>
            <?php if ($editMitigation !== null): ?>
                <a href="/admin/vulnerabilities?tab=mitigations" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.common.cancel') ?></a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/vulnerabilities/mitigations" class="form-stack">
                <?= \App\Core\Csrf::tokenField() ?>
                <?php if ($editMitigation !== null): ?>
                    <input type="hidden" name="id" value="<?= (int) $editMitigation->id ?>">
                <?php endif; ?>
                <div class="form-group mb-none">
                    <label for="mt_name"><?= _e('vulnerabilities.admin.col_name') ?> *</label>
                    <input type="text" id="mt_name" name="name" class="form-control" required value="<?= e($editMitigation?->name ?? '') ?>">
                </div>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="mt_type"><?= _e('vulnerabilities.exceptions.col_type') ?></label>
                        <select id="mt_type" name="exception_type" class="form-control">
                            <option value=""><?= _e('vulnerabilities.mitigations.all_types_option') ?></option>
                            <?php foreach ($exceptionTypes as $et): ?>
                                <option value="<?= e($et->value) ?>" <?= ($editMitigation !== null && $editMitigation->exceptionType === $et) ? 'selected' : '' ?>><?= e($et->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="mt_days"><?= _e('vulnerabilities.mitigations.col_duration') ?></label>
                        <input type="number" id="mt_days" name="default_duration_days" class="form-control" min="1" max="1095" placeholder="30" value="<?= $editMitigation?->defaultDurationDays !== null ? (int) $editMitigation->defaultDurationDays : '' ?>">
                    </div>
                </div>
                <div class="form-group mb-none">
                    <label for="mt_controls"><?= _e('vulnerabilities.exceptions.controls_label') ?> *</label>
                    <textarea id="mt_controls" name="compensating_controls" class="form-control" rows="3" required><?= e($editMitigation?->compensatingControls ?? '') ?></textarea>
                </div>
                <div class="form-group mb-none">
                    <label for="mt_just"><?= _e('vulnerabilities.mitigations.justification_template_label') ?></label>
                    <textarea id="mt_just" name="justification_template" class="form-control" rows="2"><?= e($editMitigation?->justificationTemplate ?? '') ?></textarea>
                </div>
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="mt_sort"><?= _e('vulnerabilities.admin.priority_order') ?></label>
                        <input type="number" id="mt_sort" name="sort_order" class="form-control" min="0" max="9999" value="<?= (int) ($editMitigation?->sortOrder ?? 100) ?>">
                    </div>
                    <div class="form-group mb-none">
                        <input type="hidden" name="is_active" value="0">
                        <label class="checkbox-label"><input type="checkbox" name="is_active" value="1" <?= ($editMitigation === null || $editMitigation->isActive) ? 'checked' : '' ?>> <?= _e('vulnerabilities.admin.enabled') ?></label>
                    </div>
                </div>
                <div class="action-group">
                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.common.save') ?></button>
                    <?php if ($editMitigation !== null): ?>
                        <a href="/admin/vulnerabilities?tab=mitigations" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.common.cancel') ?></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
