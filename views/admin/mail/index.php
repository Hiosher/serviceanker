<?php
declare(strict_types=1);

/**
 * @var string $activeTab
 * @var string $queueSubtab
 * @var \App\DTOs\MailMonitorStatsDto $stats
 * @var list<\App\Models\MailAccount> $accounts
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\MailCenterProfile> $centerProfiles
 * @var array<int, \App\Models\MailCenterProfile> $profilesByCenterId
 * @var \App\DTOs\SaveGlobalMailSettingsDto $globalSettings
 * @var list<\App\Models\MailQueueItem> $queueItems
 * @var list<\App\Models\MailIngestLog> $ingestLogs
 * @var list<\App\Models\ServiceCenter> $allowedCenters
 * @var ?int $serviceCenterId
 * @var string $rawStatus
 * @var string $actionTaken
 * @var ?string $search
 * @var int $page
 * @var int $totalPages
 * @var int $totalItems
 * @var string $userRole
 * @var bool $canManageMail
 * @var bool $canManageAccounts
 * @var bool $canViewAccounts
 * @var bool $canViewMonitor
 * @var bool $canManageQueue
 * @var bool $canViewTemplates
 * @var array<string, array{categoryKey: string, categoryLabel: string, items: list<array<string, mixed>>}> $templateGroups
 * @var int $templateCount
 * @var ?int $templateScopeCenterId
 * @var string|null $templateLocale
 * @var array<string, \App\DTOs\LocaleManifestDto>|null $availableTemplateLocales
 * @var array<string, mixed>|null $senderMailboxCheckView
 */

$templateLocale           = $templateLocale ?? \App\Core\LocaleContext::current();
$availableTemplateLocales = $availableTemplateLocales ?? \App\Core\LocaleRegistry::all();
$senderMailboxCheckView   = $senderMailboxCheckView ?? null;
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="page-toolbar">
        <div class="page-toolbar-right action-group">
            <a href="<?= safe_href('/admin/mail?tab=' . rawurlencode($activeTab)) ?>" id="adm-mail-refresh-btn" class="btn btn-outline btn-sm">
                <?= svg_icon('rotate-ccw') ?> <?= _e('emails.admin.toolbar.refresh') ?>
            </a>
            <?php if ($canManageAccounts): ?>
                <a href="/admin/mail-accounts/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> <?= _e('emails.admin.toolbar.new_account') ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card adm-mail-card-shell mb-lg">
        <div class="adm-mail-tab-nav">
            <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'overview' ? ' active' : '' ?>" data-mail-tab="tab-overview">
                <?= svg_icon('grid') ?> <?= _e('emails.admin.tabs.overview') ?>
            </button>
            <?php if ($canViewAccounts): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'accounts' ? ' active' : '' ?>" data-mail-tab="tab-accounts">
                    <?= svg_icon('mail') ?> <?= _e('emails.admin.tabs.accounts') ?>
                    <span class="badge badge-neutral"><?= (int) count($accounts) ?></span>
                </button>
            <?php endif; ?>
            <?php if ($canManageMail): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'center-profiles' ? ' active' : '' ?>" data-mail-tab="tab-center-profiles">
                    <?= svg_icon('layers') ?> <?= _e('emails.admin.tabs.center_profiles') ?>
                    <span class="badge badge-neutral"><?= (int) count($serviceCenters) ?></span>
                </button>
            <?php endif; ?>
            <?php if ($canViewTemplates): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'templates' ? ' active' : '' ?>" data-mail-tab="tab-templates">
                    <?= svg_icon('file-text') ?> <?= _e('emails.admin.tabs.templates') ?>
                    <span class="badge badge-neutral"><?= (int) $templateCount ?></span>
                </button>
            <?php endif; ?>
            <?php if ($canViewMonitor): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'queue' ? ' active' : '' ?>" data-mail-tab="tab-queue">
                    <?= svg_icon('hourglass') ?> <?= _e('emails.admin.tabs.queue') ?>
                    <?php if ($stats->failedCount > 0): ?>
                        <span class="badge badge-danger"><?= _e('emails.admin.tabs.failed_badge', ['count' => (int) $stats->failedCount]) ?></span>
                    <?php endif; ?>
                </button>
            <?php endif; ?>
            <?php if ($canManageMail): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'settings' ? ' active' : '' ?>" data-mail-tab="tab-settings">
                    <?= svg_icon('settings') ?> <?= _e('emails.admin.tabs.settings') ?>
                </button>
            <?php endif; ?>
        </div>

        <div id="tab-overview" class="adm-mail-tab-content<?= $activeTab === 'overview' ? ' active' : '' ?>">
            <?php
            $ticketingEnabled   = is_module_enabled(\App\Enums\SystemModule::TICKETING);
            $changeEnabled      = is_module_enabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT);
            $procurementEnabled = is_module_enabled(\App\Enums\SystemModule::APP_PROCUREMENT);
            $ingestEnabled      = $ticketingEnabled || $changeEnabled || $procurementEnabled;
            ?>
            <?php if (!$ingestEnabled): ?>
                <div class="alert alert-warning adm-mail-alert-banner">
                    <?= svg_icon('alert-triangle') ?>
                    <div>
                        <strong><?= _e('emails.admin.alerts.ingest_paused_title') ?></strong> <?= _e('emails.admin.alerts.ingest_paused_desc') ?>
                    </div>
                </div>
            <?php elseif (!$ticketingEnabled): ?>
                <div class="alert alert-warning adm-mail-alert-banner">
                    <?= svg_icon('alert-triangle') ?>
                    <div>
                        <strong><?= _e('emails.admin.alerts.ticketing_disabled_title') ?></strong> <?= _e('emails.admin.alerts.ticketing_disabled_desc') ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="adm-mail-kpi-grid">
                <div class="card adm-mail-kpi-card adm-mail-kpi-primary">
                    <div class="adm-mail-kpi-label"><?= _e('emails.admin.kpi.queued_label') ?></div>
                    <div class="adm-mail-kpi-value"><?= (int) $stats->queuedCount ?></div>
                    <small class="text-muted"><?= _e('emails.admin.kpi.sending_sub', ['count' => (int) $stats->sendingCount]) ?></small>
                </div>

                <div class="card adm-mail-kpi-card adm-mail-kpi-danger">
                    <div class="adm-mail-kpi-label"><?= _e('emails.admin.kpi.failed_label') ?></div>
                    <div class="adm-mail-kpi-value adm-mail-kpi-value-danger"><?= (int) $stats->failedCount ?></div>
                    <small class="text-muted"><?= $stats->failedCount > 0 ? _e('emails.admin.kpi.failed_check') : _e('emails.admin.kpi.failed_ok') ?></small>
                </div>

                <div class="card adm-mail-kpi-card adm-mail-kpi-success">
                    <div class="adm-mail-kpi-label"><?= _e('emails.admin.kpi.sent_label') ?></div>
                    <div class="adm-mail-kpi-value adm-mail-kpi-value-success"><?= (int) $stats->sentCount24h ?></div>
                    <small class="text-muted"><?= _e('emails.admin.kpi.sent_sub') ?></small>
                </div>

                <div class="card adm-mail-kpi-card adm-mail-kpi-revisor">
                    <div class="adm-mail-kpi-label"><?= _e('emails.admin.kpi.received_label') ?></div>
                    <div class="adm-mail-kpi-value adm-mail-kpi-value-revisor"><?= (int) $stats->ingestTotal24h ?></div>
                    <small class="text-muted"><?= _e('emails.admin.kpi.received_sub', ['suppressed' => (int) $stats->ingestSuppressed24h, 'created' => (int) $stats->ingestCreated24h]) ?></small>
                </div>
            </div>

            <div class="adm-mail-quick-grid">
                <div class="card adm-mail-quick-card">
                    <div>
                        <div class="adm-mail-quick-title">
                            <?= svg_icon('mail') ?>
                            <h3><?= _e('emails.admin.quick.accounts_title') ?></h3>
                        </div>
                        <p class="adm-mail-quick-desc">
                            <strong><?= _e('emails.admin.quick.accounts_count', ['count' => count($accounts)]) ?></strong> <?= _e('emails.admin.quick.accounts_desc') ?>
                        </p>
                    </div>
                    <?php if ($canViewAccounts): ?>
                        <div class="adm-mail-quick-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-switch-mail-tab="accounts">
                                <?= _e('emails.admin.quick.accounts_btn') ?> <?= svg_icon('arrow-right') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card adm-mail-quick-card">
                    <div>
                        <div class="adm-mail-quick-title">
                            <?= svg_icon('layers') ?>
                            <h3><?= _e('emails.admin.quick.centers_title') ?></h3>
                        </div>
                        <p class="adm-mail-quick-desc">
                            <strong><?= _e('emails.admin.quick.centers_count', ['profiles' => count($centerProfiles), 'total' => count($serviceCenters)]) ?></strong> <?= _e('emails.admin.quick.centers_desc') ?>
                        </p>
                    </div>
                    <?php if ($canManageMail): ?>
                        <div class="adm-mail-quick-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-switch-mail-tab="center-profiles">
                                <?= _e('emails.admin.quick.centers_btn') ?> <?= svg_icon('arrow-right') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card adm-mail-quick-card">
                    <div>
                        <div class="adm-mail-quick-title">
                            <?= svg_icon('hourglass') ?>
                            <h3><?= _e('emails.admin.quick.queue_title') ?></h3>
                        </div>
                        <p class="adm-mail-quick-desc">
                            <?= _e('emails.admin.quick.queue_status') ?> <strong><?= $stats->failedCount > 0 ? _e('emails.admin.quick.queue_failed', ['count' => (int) $stats->failedCount]) : _e('emails.admin.quick.queue_ok') ?></strong>.
                        </p>
                    </div>
                    <?php if ($canViewMonitor): ?>
                        <div class="adm-mail-quick-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-switch-mail-tab="queue">
                                <?= _e('emails.admin.quick.queue_btn') ?> <?= svg_icon('arrow-right') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card adm-mail-quick-card">
                    <div>
                        <div class="adm-mail-quick-title">
                            <?= svg_icon('settings') ?>
                            <h3><?= _e('emails.admin.quick.settings_title') ?></h3>
                        </div>
                        <p class="adm-mail-quick-desc">
                            <?= _e('emails.admin.quick.settings_desc', [
                                'maxEmails'     => (int) $globalSettings->rateLimitMaxEmails,
                                'windowMinutes' => (int) $globalSettings->rateLimitWindowMinutes,
                                'maxMb'         => (int) $globalSettings->maxAttachmentSizeMb,
                                'loopState'     => $globalSettings->loopProtectionEnabled ? __('emails.admin.quick.loop_active') : __('emails.admin.quick.loop_inactive'),
                            ]) ?>
                        </p>
                    </div>
                    <?php if ($canManageMail): ?>
                        <div class="adm-mail-quick-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-switch-mail-tab="settings">
                                <?= _e('emails.admin.quick.settings_btn') ?> <?= svg_icon('arrow-right') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($canViewAccounts): ?>
            <div id="tab-accounts" class="adm-mail-tab-content<?= $activeTab === 'accounts' ? ' active' : '' ?>">
                <div id="mail-accounts-alert" class="adm-mail-feedback is-hidden"></div>

                <div class="adm-mail-section-toolbar">
                    <h3><?= _e('emails.admin.accounts.section_title') ?></h3>
                    <?php if ($canManageAccounts): ?>
                        <a href="/admin/mail-accounts/create" class="btn btn-secondary btn-sm">
                            <?= svg_icon('plus') ?> <?= _e('emails.admin.accounts.add_btn') ?>
                        </a>
                    <?php endif; ?>
                </div>

                <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="admin_mail_accounts_tab" data-fs-title="<?= _e('emails.admin.accounts.section_title') ?>">
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('emails.admin.accounts.col_account') ?></th>
                                <th><?= _e('emails.admin.accounts.col_connection') ?></th>
                                <th><?= _e('emails.admin.accounts.col_center') ?></th>
                                <th><?= _e('emails.admin.accounts.col_category') ?></th>
                                <th><?= _e('emails.admin.accounts.col_status') ?></th>
                                <th><?= _e('emails.admin.accounts.col_last_poll') ?></th>
                                <th class="text-right"><?= _e('emails.admin.accounts.col_actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($accounts)): ?>
                                <tr>
                                    <td colspan="7" class="empty-cell"><?= _e('emails.admin.accounts.empty') ?></td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($accounts as $acc): ?>
                                    <tr>
                                        <td>
                                            <div class="adm-mail-badge-row">
                                                <strong><?= e($acc->name) ?></strong>
                                                <?php if ($acc->isDefaultOutbound): ?>
                                                    <span class="badge badge-success" title="<?= _e('emails.admin.accounts.default_title') ?>"><?= _e('emails.admin.accounts.default_badge') ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-mono adm-mail-meta"><?= e($acc->emailAddress) ?></div>
                                            <div class="adm-mail-meta-xs"><?= _e('emails.admin.accounts.sender_label', ['name' => $acc->fromName]) ?></div>
                                        </td>
                                        <td>
                                            <?php if ($acc->providerType->isMsGraph()): ?>
                                                <span class="badge badge-info"><?= _e('emails.admin.accounts.provider_ms_graph') ?></span>
                                                <div class="text-mono adm-mail-meta-xs"><?= _e('emails.admin.accounts.folder_label', ['folder' => $acc->graphFolder]) ?></div>
                                            <?php else: ?>
                                                <span class="badge badge-neutral"><?= _e('emails.admin.accounts.provider_imap_smtp') ?></span>
                                                <div class="text-mono adm-mail-meta-xs"><?= e($acc->imapHost ?? '–') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?= e($acc->serviceCenterName ?? __('emails.admin.accounts.center_fallback', ['id' => (int) $acc->targetServiceCenterId])) ?></strong>
                                        </td>
                                        <td>
                                            <span class="badge badge-neutral"><?= e($acc->defaultCategory) ?></span>
                                        </td>
                                        <td>
                                            <div class="adm-mail-badge-row">
                                                <?php if ($acc->isIngestEnabled): ?>
                                                    <span class="badge badge-success" title="<?= _e('emails.admin.accounts.inbound_active_title') ?>"><?= _e('emails.admin.accounts.inbound_active') ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger" title="<?= _e('emails.admin.accounts.inbound_inactive_title') ?>"><?= _e('emails.admin.accounts.inbound_inactive') ?></span>
                                                <?php endif; ?>

                                                <?php if ($acc->isOutboundEnabled): ?>
                                                    <span class="badge badge-success" title="<?= _e('emails.admin.accounts.outbound_active_title') ?>"><?= _e('emails.admin.accounts.outbound_active') ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger" title="<?= _e('emails.admin.accounts.outbound_inactive_title') ?>"><?= _e('emails.admin.accounts.outbound_inactive') ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($acc->importAttachments): ?>
                                                <div class="adm-mail-meta-xs"><?= _e('emails.admin.accounts.attachments_active') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($acc->lastPolledAt !== null): ?>
                                                <div class="text-mono"><?= e(format_datetime($acc->lastPolledAt, true)) ?></div>
                                                <?php if ($acc->lastPollStatus !== null): ?>
                                                    <span class="badge <?= e($acc->lastPollStatus->badgeClass()) ?>">
                                                        <?= e($acc->lastPollStatus->label()) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($acc->lastPollMessage)): ?>
                                                    <div class="adm-mail-truncate" title="<?= e($acc->lastPollMessage) ?>">
                                                        <?= e($acc->lastPollMessage) ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted"><?= _e('emails.admin.accounts.never') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="adm-mail-actions-cell">
                                            <?php if ($canManageAccounts): ?>
                                                <div class="action-group">
                                                    <button type="button" class="btn btn-sm btn-outline btn-poll-now" data-account-id="<?= (int) $acc->id ?>" title="<?= $ingestEnabled ? _e('emails.admin.accounts.poll_title_active') : _e('emails.admin.accounts.poll_title_paused') ?>"<?= !$ingestEnabled ? ' disabled' : '' ?>>
                                                        <?= _e('emails.admin.accounts.btn_poll') ?>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline btn-send-test" data-account-id="<?= (int) $acc->id ?>" data-account-name="<?= e($acc->name) ?>" title="<?= _e('emails.admin.accounts.test_title') ?>">
                                                        <?= _e('emails.admin.accounts.btn_test') ?>
                                                    </button>
                                                    <a href="/admin/mail-accounts/<?= (int) $acc->id ?>/edit" class="btn btn-sm btn-outline" title="<?= _e('emails.admin.accounts.edit_title') ?>">
                                                        <?= svg_icon('edit') ?>
                                                    </a>
                                                    <form action="/admin/mail-accounts/<?= (int) $acc->id ?>/delete" method="POST" class="inline-form"
                                                          data-confirm="<?= _e('emails.admin.accounts.delete_confirm', ['name' => $acc->name]) ?>"
                                                          data-confirm-title="<?= _e('emails.admin.accounts.delete_confirm_title') ?>"
                                                          data-confirm-type="danger"
                                                          data-confirm-btn="<?= _e('emails.admin.accounts.delete_confirm_btn') ?>">
                                                        <?= \App\Core\Csrf::tokenField() ?>
                                                        <button type="submit" class="btn btn-sm btn-outline text-danger" title="<?= _e('emails.admin.accounts.delete_title') ?>">
                                                            <?= svg_icon('trash') ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted"><?= _e('emails.admin.accounts.readonly') ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($accounts);
                $tableFooterKey = 'admin_mail_accounts_tab';
                require dirname(__DIR__, 2) . '/partials/table_footer.php';
                ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManageMail): ?>
            <div id="tab-center-profiles" class="adm-mail-tab-content<?= $activeTab === 'center-profiles' ? ' active' : '' ?>">
                <div class="adm-mail-section-toolbar">
                    <h3><?= _e('emails.admin.centers.section_title') ?></h3>
                </div>

                <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="admin_mail_center_profiles" data-fs-title="<?= _e('emails.admin.centers.section_title') ?>">
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('emails.admin.centers.col_center') ?></th>
                                <th><?= _e('emails.admin.centers.col_inbound') ?></th>
                                <th><?= _e('emails.admin.centers.col_outbound') ?></th>
                                <th><?= _e('emails.admin.centers.col_sender_name') ?></th>
                                <th><?= _e('emails.admin.centers.col_transfer_notify') ?></th>
                                <th><?= _e('emails.admin.centers.col_auto_reply') ?></th>
                                <th><?= _e('emails.admin.centers.col_signature') ?></th>
                                <th class="text-right"><?= _e('emails.admin.centers.col_actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($serviceCenters)): ?>
                                <tr>
                                    <td colspan="8" class="empty-cell"><?= _e('emails.admin.centers.empty') ?></td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <?php
                                    $profile = $profilesByCenterId[$sc->id] ?? null;
                                    $transferMode = $profile?->transferNotificationMode ?? \App\Enums\TransferNotificationMode::AGENTS;
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($sc->name) ?></strong>
                                            <div class="adm-mail-meta">
                                                <?= _e('emails.admin.centers.slug_label') ?> <code><?= e($sc->slug) ?></code> &bull; <?= _e('emails.admin.centers.prefix_label') ?> <code><?= e($sc->codePrefix) ?></code>
                                                <?php if ($sc->isConfidential): ?>
                                                    &bull; <span class="badge badge-warning"><?= _e('emails.admin.centers.confidential_badge') ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && !empty($profile->inboundAccountEmail)): ?>
                                                <div><strong><?= e($profile->inboundAccountName ?? $profile->inboundAccountEmail) ?></strong></div>
                                                <div class="adm-mail-meta text-mono"><?= e($profile->inboundAccountEmail) ?></div>
                                            <?php else: ?>
                                                <span class="badge badge-neutral"><?= _e('emails.admin.centers.default_badge') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && !empty($profile->outboundAccountEmail)): ?>
                                                <div><strong><?= e($profile->outboundAccountName ?? $profile->outboundAccountEmail) ?></strong></div>
                                                <div class="adm-mail-meta text-mono"><?= e($profile->outboundAccountEmail) ?></div>
                                            <?php else: ?>
                                                <span class="badge badge-neutral"><?= _e('emails.admin.centers.default_sender_badge') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && !empty($profile->senderDisplayName)): ?>
                                                <?= e($profile->senderDisplayName) ?>
                                            <?php else: ?>
                                                <span class="text-muted"><?= _e('emails.admin.centers.default_global') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?= e($transferMode->badgeClass()) ?>"><?= e($transferMode->label()) ?></span>
                                            <?php if ($transferMode === \App\Enums\TransferNotificationMode::DISTRIBUTION_EMAIL && !empty($profile?->transferNotificationEmail)): ?>
                                                <div class="adm-mail-meta text-mono"><?= e($profile->transferNotificationEmail) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && $profile->autoReplyEnabled): ?>
                                                <span class="badge badge-success"><?= _e('emails.admin.centers.enabled_badge') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-neutral"><?= _e('emails.admin.centers.default_badge') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && (!empty($profile->emailSignatureHtml) || !empty($profile->emailSignatureText))): ?>
                                                <span class="badge badge-info" title="<?= _e('emails.admin.centers.configured_title') ?>"><?= _e('emails.admin.centers.configured_badge') ?></span>
                                            <?php else: ?>
                                                <span class="text-muted"><?= _e('emails.admin.centers.global_label') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="adm-mail-actions-cell">
                                            <a href="/admin/mail/center-profiles/<?= (int) $sc->id ?>/edit" class="btn btn-sm btn-outline">
                                                <?= svg_icon('edit') ?> <?= _e('emails.admin.centers.btn_edit') ?>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($serviceCenters);
                $tableFooterKey = 'admin_mail_center_profiles';
                require dirname(__DIR__, 2) . '/partials/table_footer.php';
                ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canViewMonitor): ?>
            <div id="tab-queue" class="adm-mail-tab-content<?= $activeTab === 'queue' ? ' active' : '' ?>">
                <div id="monitor-alert" class="adm-mail-feedback is-hidden"></div>

                <div class="adm-mail-section-toolbar">
                    <h3><?= _e('emails.admin.queue.section_title') ?></h3>
                    <div class="action-group">
                        <?php if ($canManageQueue && $stats->failedCount > 0): ?>
                            <button type="button" class="btn btn-secondary btn-sm" id="btn-batch-retry" data-service-center-id="<?= e((string) ($serviceCenterId ?? '')) ?>">
                                <?= svg_icon('rotate-ccw') ?> <?= _e('emails.admin.queue.batch_retry_btn', ['count' => (int) $stats->failedCount]) ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php
                $hasMailFilters = !empty($search) || $serviceCenterId !== null || $rawStatus !== '' || $actionTaken !== '';
                ?>
                <div class="card filter-card mb-lg">
                    <form method="GET" action="/admin/mail" class="filter-bar">
                        <input type="hidden" name="tab" value="queue">
                        <input type="hidden" name="subtab" value="<?= e($queueSubtab) ?>">

                        <div class="form-group filter-field-search">
                            <label for="search"><?= _e('emails.admin.queue.filter_search_label') ?></label>
                            <input type="text" name="search" id="search" class="form-control form-control-sm" placeholder="<?= _e('emails.admin.queue.filter_search_ph') ?>"
                                   value="<?= e($search ?? '') ?>">
                        </div>

                        <div class="form-group filter-field">
                            <label for="service_center_id"><?= _e('emails.admin.queue.filter_center_label') ?></label>
                            <select name="service_center_id" id="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                                <option value=""><?= _e('emails.admin.queue.filter_center_all') ?></option>
                                <?php foreach ($allowedCenters as $center): ?>
                                    <option value="<?= (int) $center->id ?>" <?= ($serviceCenterId === $center->id) ? 'selected' : '' ?>>
                                        <?= e($center->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if ($queueSubtab === 'queue'): ?>
                            <div class="form-group filter-field">
                                <label for="status"><?= _e('emails.admin.queue.filter_status_label') ?></label>
                                <select name="status" id="status" class="form-control form-control-sm" data-submit-on-change="true">
                                    <option value=""><?= _e('emails.admin.queue.filter_status_all') ?></option>
                                    <?php foreach (\App\Enums\MailQueueStatus::cases() as $st): ?>
                                        <option value="<?= e($st->value) ?>" <?= ($rawStatus === $st->value) ? 'selected' : '' ?>>
                                            <?= e($st->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php else: ?>
                            <div class="form-group filter-field">
                                <label for="action"><?= _e('emails.admin.queue.filter_action_label') ?></label>
                                <select name="action" id="action" class="form-control form-control-sm" data-submit-on-change="true">
                                    <option value=""><?= _e('emails.admin.queue.filter_action_all') ?></option>
                                    <option value="ticket_created" <?= ($actionTaken === 'ticket_created') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_ticket_created') ?></option>
                                    <option value="comment_added" <?= ($actionTaken === 'comment_added') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_comment_added') ?></option>
                                    <option value="commented_change" <?= ($actionTaken === 'commented_change') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_commented_change') ?></option>
                                    <option value="commented_procurement" <?= ($actionTaken === 'commented_procurement') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_commented_procurement') ?></option>
                                    <option value="quarantine_pending" <?= ($actionTaken === 'quarantine_pending') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_quarantine_pending') ?></option>
                                    <option value="quarantined" <?= ($actionTaken === 'quarantined') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_quarantined') ?></option>
                                    <option value="suppressed_loop" <?= ($actionTaken === 'suppressed_loop') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_suppressed_loop') ?></option>
                                    <option value="suppressed_rate_limit" <?= ($actionTaken === 'suppressed_rate_limit') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_suppressed_rate_limit') ?></option>
                                    <option value="reprocessed" <?= ($actionTaken === 'reprocessed') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_reprocessed') ?></option>
                                    <option value="ignored_duplicate" <?= ($actionTaken === 'ignored_duplicate') ? 'selected' : '' ?>><?= _e('emails.admin.queue.action_ignored_duplicate') ?></option>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="filter-actions">
                            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('emails.admin.queue.btn_filter') ?></button>
                            <?php if ($hasMailFilters): ?>
                                <a href="<?= safe_href('/admin/mail?tab=queue&subtab=' . rawurlencode($queueSubtab)) ?>" class="btn btn-outline btn-sm"><?= _e('emails.admin.queue.btn_reset') ?></a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_mail">
                <div class="adm-mail-subtab-nav">
                    <a href="<?= safe_href('/admin/mail?tab=queue&subtab=queue' . ($serviceCenterId ? '&service_center_id=' . (int) $serviceCenterId : '')) ?>"
                       class="adm-mail-tab-btn<?= $queueSubtab === 'queue' ? ' active' : '' ?>">
                        <?= _e('emails.admin.queue.subtab_queue') ?>
                        <?php if ($queueSubtab === 'queue'): ?>
                            <span class="badge badge-neutral"><?= (int) $totalItems ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= safe_href('/admin/mail?tab=queue&subtab=ingest' . ($serviceCenterId ? '&service_center_id=' . (int) $serviceCenterId : '')) ?>"
                       class="adm-mail-tab-btn<?= $queueSubtab === 'ingest' ? ' active' : '' ?>">
                        <?= _e('emails.admin.queue.subtab_ingest') ?>
                        <?php if ($queueSubtab === 'ingest'): ?>
                            <span class="badge badge-neutral"><?= (int) $totalItems ?></span>
                        <?php endif; ?>
                    </a>
                </div>

                <?php if ($queueSubtab === 'queue'): ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?= _e('emails.admin.queue.col_id_center') ?></th>
                                    <th><?= _e('emails.admin.queue.col_recipient') ?></th>
                                    <th><?= _e('emails.admin.queue.col_subject') ?></th>
                                    <th><?= _e('emails.admin.queue.col_status') ?></th>
                                    <th><?= _e('emails.admin.queue.col_attempts') ?></th>
                                    <th><?= _e('emails.admin.queue.col_time_error') ?></th>
                                    <th class="text-right"><?= _e('emails.admin.queue.col_actions') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($queueItems)): ?>
                                    <tr>
                                        <td colspan="7" class="empty-cell"><?= _e('emails.admin.queue.empty_queue') ?></td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($queueItems as $item): ?>
                                        <?php
                                        $queueBadgeClass = match ($item->status) {
                                            \App\Enums\MailQueueStatus::QUEUED    => 'badge-info',
                                            \App\Enums\MailQueueStatus::SENDING   => 'badge-warning',
                                            \App\Enums\MailQueueStatus::SENT      => 'badge-success',
                                            \App\Enums\MailQueueStatus::FAILED    => 'badge-danger',
                                            \App\Enums\MailQueueStatus::CANCELLED => 'badge-neutral',
                                        };
                                        ?>
                                        <tr id="queue-row-<?= (int) $item->id ?>">
                                            <td>
                                                <strong class="text-mono">#<?= (int) $item->id ?></strong>
                                                <div class="adm-mail-meta"><?= e($item->serviceCenterName ?? __('emails.admin.queue.default_center')) ?></div>
                                            </td>
                                            <td>
                                                <strong><?= e($item->recipientEmail) ?></strong>
                                                <?php if (!empty($item->recipientName)): ?>
                                                    <div class="adm-mail-meta"><?= e($item->recipientName) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?= e($item->subject) ?></strong>
                                                <?php if ($item->ticketId): ?>
                                                    <div class="adm-mail-meta">
                                                        <?= _e('emails.admin.queue.ticket_prefix') ?> <a href="/tickets/<?= (int) $item->ticketId ?>">#<?= e((string) ($item->ticketNumber ?? $item->ticketId)) ?></a>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= $queueBadgeClass ?>"><?= e($item->status->label()) ?></span>
                                            </td>
                                            <td>
                                                <code><?= (int) $item->attempts ?> / <?= (int) $item->maxAttempts ?></code>
                                            </td>
                                            <td>
                                                <?php if ($item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                    <div class="adm-mail-meta">
                                                        <?= _e('emails.admin.queue.cancelled_at', ['time' => $item->cancelledAt !== null ? format_datetime($item->cancelledAt, true) : '–']) ?>
                                                        <?php if ($item->cancelledByUserName): ?>
                                                            <?= _e('emails.admin.queue.by_user', ['user' => $item->cancelledByUserName]) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($item->status === \App\Enums\MailQueueStatus::FAILED && !empty($item->lastError)): ?>
                                                    <div class="adm-mail-error-snippet" title="<?= e($item->lastError) ?>">
                                                        <?= e(function_exists('mb_substr') ? mb_substr($item->lastError, 0, 70) . '...' : substr($item->lastError, 0, 70) . '...') ?>
                                                    </div>
                                                <?php elseif ($item->status === \App\Enums\MailQueueStatus::SENT): ?>
                                                    <div class="adm-mail-meta">
                                                        <?= _e('emails.admin.queue.sent_at', ['time' => $item->sentAt !== null ? format_datetime($item->sentAt, true) : '–']) ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="adm-mail-meta">
                                                        <?= _e('emails.admin.queue.scheduled_at', ['time' => format_datetime($item->scheduledAt, true)]) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="adm-mail-actions-cell">
                                                <div class="action-group">
                                                    <?php if ($canManageQueue): ?>
                                                        <?php if ($item->status === \App\Enums\MailQueueStatus::FAILED || $item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                            <button type="button" class="btn btn-sm btn-secondary action-retry-queue" data-id="<?= (int) $item->id ?>">
                                                                <?= _e('emails.admin.queue.btn_retry') ?>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if ($item->status !== \App\Enums\MailQueueStatus::SENT && $item->status !== \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                            <button type="button" class="btn btn-sm btn-danger action-cancel-queue" data-id="<?= (int) $item->id ?>">
                                                                <?= _e('emails.admin.queue.btn_cancel') ?>
                                                            </button>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <button type="button" class="btn btn-sm btn-outline action-details-queue"
                                                            data-id="<?= (int) $item->id ?>"
                                                            data-subject="<?= e($item->subject) ?>"
                                                            data-error="<?= e($item->lastError ?? '') ?>"
                                                            data-header="<?= e($item->messageIdHeader) ?>"
                                                            data-body="<?= e($item->bodyText) ?>">
                                                        <?= _e('emails.admin.queue.btn_details') ?>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?= _e('emails.admin.queue.col_id_center') ?></th>
                                    <th><?= _e('emails.admin.queue.col_sender') ?></th>
                                    <th><?= _e('emails.admin.queue.col_subject') ?></th>
                                    <th><?= _e('emails.admin.queue.col_status') ?></th>
                                    <th><?= _e('emails.admin.queue.col_reason') ?></th>
                                    <th><?= _e('emails.admin.queue.col_ticket') ?></th>
                                    <th><?= _e('emails.admin.queue.col_time') ?></th>
                                    <th class="text-right"><?= _e('emails.admin.queue.col_actions') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($ingestLogs)): ?>
                                    <tr>
                                        <td colspan="8" class="empty-cell"><?= _e('emails.admin.queue.empty_ingest') ?></td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($ingestLogs as $log): ?>
                                        <tr id="ingest-row-<?= (int) $log->id ?>">
                                            <td>
                                                <strong class="text-mono">#<?= (int) $log->id ?></strong>
                                                <div class="adm-mail-meta"><?= e($log->serviceCenterName ?? __('emails.admin.queue.default_center')) ?></div>
                                            </td>
                                            <td>
                                                <strong><?= e($log->senderEmail) ?></strong>
                                            </td>
                                            <td>
                                                <strong><?= e($log->subject) ?></strong>
                                                <div class="adm-mail-meta-xs"><code><?= e($log->messageId) ?></code></div>
                                            </td>
                                            <td>
                                                <?php if ($log->actionTaken === 'ticket_created'): ?>
                                                    <span class="badge badge-success"><?= _e('emails.admin.queue.action_ticket_created') ?></span>
                                                <?php elseif ($log->actionTaken === 'comment_added'): ?>
                                                    <span class="badge badge-info"><?= _e('emails.admin.queue.action_comment_added') ?></span>
                                                <?php elseif ($log->actionTaken === 'commented_change'): ?>
                                                    <span class="badge badge-info"><?= _e('emails.admin.queue.action_commented_change') ?></span>
                                                <?php elseif ($log->actionTaken === 'commented_procurement'): ?>
                                                    <span class="badge badge-info"><?= _e('emails.admin.queue.action_commented_procurement') ?></span>
                                                <?php elseif ($log->actionTaken === 'reprocessed'): ?>
                                                    <span class="badge badge-primary"><?= _e('emails.admin.queue.action_reprocessed') ?></span>
                                                <?php elseif ($log->actionTaken === 'quarantined'): ?>
                                                    <span class="badge badge-warning"><?= _e('emails.admin.queue.badge_quarantined') ?></span>
                                                    <?php if ($log->quarantineStatus !== null): ?>
                                                        <span class="badge <?= e($log->quarantineStatus->badgeClass()) ?>"><?= e($log->quarantineStatus->label()) ?></span>
                                                    <?php endif; ?>
                                                <?php elseif (str_starts_with($log->actionTaken, 'suppressed_')): ?>
                                                    <span class="badge badge-danger"><?= _e('emails.admin.queue.badge_suppressed') ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-neutral"><?= e($log->actionTaken) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="adm-mail-reason-cell">
                                                <?= e($log->suppressionReason ?? '–') ?>
                                            </td>
                                            <td>
                                                <?php if ($log->ticketId): ?>
                                                    <a href="/tickets/<?= (int) $log->ticketId ?>" class="text-mono">
                                                        #<?= e((string) ($log->ticketNumber ?? $log->ticketId)) ?>
                                                    </a>
                                                <?php elseif ($log->matchedEntityType === 'change' && $log->matchedEntityId): ?>
                                                    <a href="/changes/<?= (int) $log->matchedEntityId ?>" class="text-mono">
                                                        CHG #<?= (int) $log->matchedEntityId ?>
                                                    </a>
                                                <?php elseif ($log->matchedEntityType === 'app_procurement' && $log->matchedEntityId): ?>
                                                    <a href="/app-procurement/<?= (int) $log->matchedEntityId ?>" class="text-mono">
                                                        APP #<?= (int) $log->matchedEntityId ?>
                                                    </a>
                                                <?php elseif ($log->matchedEntityType === 'ticket' && $log->matchedEntityId): ?>
                                                    <a href="/tickets/<?= (int) $log->matchedEntityId ?>" class="text-mono">
                                                        #<?= (int) $log->matchedEntityId ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">–</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="text-mono"><?= e(format_datetime($log->processedAt, true)) ?></div>
                                                <?php if ($log->isReprocessed()): ?>
                                                    <div class="adm-mail-meta-xs text-success">
                                                        <?= _e('emails.admin.queue.reprocessed_at', ['time' => $log->reprocessedAt !== null ? format_datetime($log->reprocessedAt, false) : '']) ?>
                                                        <?php if ($log->reprocessedByUserName): ?>
                                                            <?= _e('emails.admin.queue.by_user', ['user' => $log->reprocessedByUserName]) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="adm-mail-actions-cell">
                                                <div class="action-group">
                                                    <?php
                                                    $canReleaseRow = $canManageQueue
                                                        && $log->isSuppressed()
                                                        && !$log->isReprocessed()
                                                        && $log->quarantineStatus !== \App\Enums\MailQuarantineStatus::DISCARDED;
                                                    $hasActiveTargetModule = ($log->matchedEntityType === 'change' && $changeEnabled)
                                                        || ($log->matchedEntityType === 'app_procurement' && $procurementEnabled)
                                                        || $ticketingEnabled;
                                                    ?>
                                                    <?php if ($canReleaseRow): ?>
                                                        <button type="button" class="btn btn-sm btn-secondary action-reprocess-ingest"
                                                                data-id="<?= (int) $log->id ?>"
                                                                data-sender="<?= e($log->senderEmail) ?>"
                                                                data-subject="<?= e($log->subject) ?>"
                                                                data-sc="<?= e((string) ($log->serviceCenterId ?? '')) ?>"
                                                                data-entity-type="<?= e((string) ($log->matchedEntityType ?? '')) ?>"
                                                                data-entity-id="<?= e((string) ($log->matchedEntityId ?? $log->ticketId ?? '')) ?>"
                                                                data-body="<?= e((string) ($log->quarantineBodyText ?? '')) ?>"
                                                                title="<?= $hasActiveTargetModule ? _e('emails.admin.queue.reprocess_title_active') : _e('emails.admin.queue.reprocess_title_disabled') ?>"<?= !$hasActiveTargetModule ? ' disabled' : '' ?>>
                                                            <?= _e('emails.admin.queue.btn_reprocess') ?>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if ($canManageQueue && $log->isQuarantinePending()): ?>
                                                        <button type="button" class="btn btn-sm btn-outline action-discard-quarantine"
                                                                data-id="<?= (int) $log->id ?>">
                                                            <?= _e('emails.admin.queue.btn_discard') ?>
                                                        </button>
                                                    <?php endif; ?>
                                                    <button type="button" class="btn btn-sm btn-outline action-details-ingest"
                                                            data-id="<?= (int) $log->id ?>"
                                                            data-sender="<?= e($log->senderEmail) ?>"
                                                            data-subject="<?= e($log->subject) ?>"
                                                            data-body="<?= e((string) ($log->quarantineBodyText ?? '')) ?>"
                                                            data-headers="<?= e($log->rawHeaders ?? __('emails.admin.queue.no_raw_headers')) ?>">
                                                        <?= _e('emails.admin.queue.btn_headers') ?>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php
                $paginationItemCount = $queueSubtab === 'ingest' ? count($ingestLogs) : count($queueItems);
                require dirname(__DIR__, 2) . '/partials/pagination.php';
                ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManageMail): ?>
            <div id="tab-settings" class="adm-mail-tab-content<?= $activeTab === 'settings' ? ' active' : '' ?>">
                <div class="adm-mail-section-toolbar">
                    <h3><?= _e('emails.admin.settings.section_title') ?></h3>
                </div>

                <form method="POST" action="/admin/mail/settings">
                    <?= \App\Core\Csrf::tokenField() ?>

                    <div class="card mb-lg">
                        <div class="card-header">
                            <h2><?= _e('emails.admin.settings.card_limits') ?></h2>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="adm-mail-check-label">
                                    <input type="checkbox" name="loop_protection_enabled" value="1" <?= $globalSettings->loopProtectionEnabled ? 'checked' : '' ?>>
                                    <span><?= _e('emails.admin.settings.loop_protection_label') ?></span>
                                </label>
                            </div>

                            <div class="adm-mail-form-grid-2">
                                <div class="form-group mb-none">
                                    <label for="rate_limit_max_emails"><?= _e('emails.admin.settings.max_emails_label') ?></label>
                                    <input type="number" min="1" max="1000" name="rate_limit_max_emails" id="rate_limit_max_emails" class="form-control"
                                           value="<?= (int) $globalSettings->rateLimitMaxEmails ?>" required>
                                </div>

                                <div class="form-group mb-none">
                                    <label for="rate_limit_window_minutes"><?= _e('emails.admin.settings.window_minutes_label') ?></label>
                                    <input type="number" min="1" max="1440" name="rate_limit_window_minutes" id="rate_limit_window_minutes" class="form-control"
                                           value="<?= (int) $globalSettings->rateLimitWindowMinutes ?>" required>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-lg">
                        <div class="card-header">
                            <h2><?= _e('emails.admin.settings.card_attachments') ?></h2>
                        </div>
                        <div class="card-body">
                            <div class="adm-mail-form-grid-2">
                                <div class="form-group mb-none">
                                    <label for="max_attachment_size_mb"><?= _e('emails.admin.settings.max_attachment_label') ?></label>
                                    <input type="number" min="1" max="100" name="max_attachment_size_mb" id="max_attachment_size_mb" class="form-control adm-mail-narrow-input"
                                           value="<?= (int) $globalSettings->maxAttachmentSizeMb ?>" required>
                                    <small class="text-muted"><?= _e('emails.admin.settings.max_attachment_help') ?></small>
                                </div>
                                <div class="form-group mb-none">
                                    <label for="quarantine_retention_days"><?= _e('emails.admin.settings.quarantine_retention_label') ?></label>
                                    <input type="number" min="1" max="3650" name="quarantine_retention_days" id="quarantine_retention_days" class="form-control adm-mail-narrow-input"
                                           value="<?= (int) $globalSettings->quarantineRetentionDays ?>" required>
                                    <small class="text-muted"><?= _e('emails.admin.settings.quarantine_retention_help') ?></small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-lg">
                        <div class="card-header">
                            <h2><?= _e('emails.admin.settings.card_sender') ?></h2>
                        </div>
                        <div class="card-body">
                            <div class="adm-mail-form-grid-2">
                                <div class="form-group">
                                    <label for="fallback_sender_name"><?= _e('emails.admin.settings.fallback_name_label') ?></label>
                                    <input type="text" name="fallback_sender_name" id="fallback_sender_name" class="form-control"
                                           value="<?= e($globalSettings->fallbackSenderName) ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="fallback_sender_email"><?= _e('emails.admin.settings.fallback_email_label') ?></label>
                                    <div class="adm-mail-sender-check-row">
                                        <input type="email" name="fallback_sender_email" id="fallback_sender_email" class="form-control"
                                               value="<?= e($globalSettings->fallbackSenderEmail) ?>" required>
                                        <button type="button" id="btn-check-fallback-sender" class="btn btn-outline">
                                            <?= svg_icon('search') ?>
                                            <span data-check-btn-label><?= _e('emails.admin.settings.btn_check_mailbox') ?></span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <?php if (is_array($senderMailboxCheckView)): ?>
                                <?php
                                $senderStatus = (string) ($senderMailboxCheckView['status'] ?? 'missing');
                                $senderAlertClass = match ($senderStatus) {
                                    'active'  => 'alert-success',
                                    'invalid' => 'alert-error',
                                    default   => 'alert-warning',
                                };
                                $senderActionType  = isset($senderMailboxCheckView['action_type']) ? (string) $senderMailboxCheckView['action_type'] : null;
                                $senderActionUrl   = isset($senderMailboxCheckView['action_url']) ? (string) $senderMailboxCheckView['action_url'] : null;
                                $senderActionLabel = isset($senderMailboxCheckView['action_label']) ? (string) $senderMailboxCheckView['action_label'] : null;
                                $senderSubNote     = isset($senderMailboxCheckView['sub_note']) ? (string) $senderMailboxCheckView['sub_note'] : '';
                                $showActionLink    = $canManageAccounts && $senderActionUrl !== null && $senderActionUrl !== '' && $senderActionLabel !== null;
                                $showActionTabBtn  = !$canManageAccounts && $canViewAccounts && $senderActionType === 'switch_accounts' && $senderActionLabel !== null;
                                ?>
                                <div id="fallback-sender-mailbox-status"
                                     class="alert <?= e($senderAlertClass) ?> adm-mail-sender-status"
                                     role="status"
                                     aria-live="polite"
                                     data-check-endpoint="/api/admin/mail/settings/check-sender-mailbox">
                                    <span class="adm-mail-sender-status-icon" aria-hidden="true">
                                        <span data-sender-icon="active" class="<?= $senderStatus !== 'active' ? 'is-hidden' : '' ?>"><?= svg_icon('check-circle') ?></span>
                                        <span data-sender-icon="warning" class="<?= !in_array($senderStatus, ['inactive', 'missing'], true) ? 'is-hidden' : '' ?>"><?= svg_icon('alert-triangle') ?></span>
                                        <span data-sender-icon="invalid" class="<?= $senderStatus !== 'invalid' ? 'is-hidden' : '' ?>"><?= svg_icon('x-circle') ?></span>
                                    </span>
                                    <div class="adm-mail-sender-status-body">
                                        <strong data-sender-status-title><?= e((string) ($senderMailboxCheckView['title'] ?? '')) ?></strong>
                                        <div data-sender-status-message><?= e((string) ($senderMailboxCheckView['message'] ?? '')) ?></div>
                                        <div data-sender-status-subnote class="adm-mail-sender-status-subnote<?= $senderSubNote === '' ? ' is-hidden' : '' ?>"><?= e($senderSubNote) ?></div>
                                    </div>
                                    <div class="adm-mail-sender-status-actions<?= (!$showActionLink && !$showActionTabBtn) ? ' is-hidden' : '' ?>" data-sender-status-actions>
                                        <?php if ($canManageAccounts): ?>
                                            <a href="<?= safe_href($showActionLink ? $senderActionUrl : '/admin/mail-accounts/create') ?>"
                                               class="btn btn-outline btn-sm<?= !$showActionLink ? ' is-hidden' : '' ?>"
                                               data-sender-status-link><?= e($senderActionLabel ?? '') ?></a>
                                        <?php elseif ($canViewAccounts): ?>
                                            <button type="button"
                                                    class="btn btn-outline btn-sm<?= !$showActionTabBtn ? ' is-hidden' : '' ?>"
                                                    data-switch-mail-tab="accounts"
                                                    data-sender-status-tab-btn><?= e($senderActionLabel ?? '') ?></button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="form-group mb-none">
                                <label class="adm-mail-check-label">
                                    <input type="checkbox" name="auto_reply_enabled" value="1" <?= $globalSettings->autoReplyEnabled ? 'checked' : '' ?>>
                                    <span><?= _e('emails.admin.settings.auto_reply_default_label') ?></span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-lg">
                        <div class="card-header">
                            <h2><?= _e('emails.admin.settings.card_disclaimer') ?></h2>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="global_disclaimer_html"><?= _e('emails.admin.settings.disclaimer_html_label') ?></label>
                                <textarea name="global_disclaimer_html" id="global_disclaimer_html" class="form-control text-mono" rows="4"><?= e($globalSettings->globalDisclaimerHtml ?? '') ?></textarea>
                            </div>

                            <div class="form-group mb-none">
                                <label for="global_disclaimer_text"><?= _e('emails.admin.settings.disclaimer_text_label') ?></label>
                                <textarea name="global_disclaimer_text" id="global_disclaimer_text" class="form-control text-mono" rows="3"><?= e($globalSettings->globalDisclaimerText ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-secondary">
                            <?= svg_icon('save') ?> <?= _e('emails.admin.settings.btn_save') ?>
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($canViewTemplates): ?>
            <div id="tab-templates" class="adm-mail-tab-content<?= $activeTab === 'templates' ? ' active' : '' ?>">
                <div class="adm-mail-template-toolbar">
                    <form method="GET" action="/admin/mail" class="adm-mail-template-scope-form">
                        <input type="hidden" name="tab" value="templates">
                        <label for="tpl-scope-select" class="adm-mail-template-scope-label"><?= _e('emails.admin.templates.scope_label') ?></label>
                        <select name="tpl_sc" id="tpl-scope-select" class="form-control form-control-sm" data-template-scope-select>
                            <option value="" <?= $templateScopeCenterId === null ? 'selected' : '' ?>><?= _e('emails.admin.templates.scope_global') ?></option>
                            <?php foreach ($allowedCenters as $center): ?>
                                <option value="<?= (int) $center->id ?>" <?= $templateScopeCenterId === $center->id ? 'selected' : '' ?>>
                                    <?= _e('emails.admin.templates.scope_center', ['name' => $center->name]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <label for="tpl-locale-select" class="adm-mail-template-scope-label">
                            <?= svg_icon('globe') ?> <?= _e('emails.admin.templates.locale_label') ?>
                        </label>
                        <select name="tpl_locale" id="tpl-locale-select" class="form-control form-control-sm" data-submit-on-change="true">
                            <?php foreach ($availableTemplateLocales as $locCode => $manifest): ?>
                                <option value="<?= e($locCode) ?>" <?= $templateLocale === $locCode ? 'selected' : '' ?>>
                                    <?= e($manifest->nativeName) ?> (<?= e(strtoupper($locCode)) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="btn btn-outline btn-sm"><?= _e('emails.admin.templates.btn_show') ?></button>
                    </form>
                </div>

                <?php if ($templateGroups === []): ?>
                    <div class="card">
                        <div class="card-body">
                            <p class="text-muted mb-none"><?= _e('emails.admin.templates.empty') ?></p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($templateGroups as $groupIdx => $group): ?>
                        <?php $tplGroupFsKey = 'admin_mail_tpl_group_' . (int) $groupIdx; ?>
                        <div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="<?= e($tplGroupFsKey) ?>">
                            <div class="card-header">
                                <h2><?= e($group['categoryLabel']) ?></h2>
                                <span class="badge badge-neutral"><?= (int) count($group['items']) ?></span>
                            </div>
                            <div class="card-body p-none">
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th><?= _e('emails.admin.templates.col_template') ?></th>
                                                <th><?= _e('emails.admin.templates.col_subject') ?></th>
                                                <th><?= _e('emails.admin.templates.col_source') ?></th>
                                                <th><?= _e('emails.admin.templates.col_delivery') ?></th>
                                                <th class="text-right"><?= _e('emails.admin.templates.col_action') ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($group['items'] as $item): ?>
                                                <?php
                                                /** @var \App\Enums\SystemEmailTemplate $tplEnum */
                                                $tplEnum        = $item['template'];
                                                $tplSource      = (string) $item['source'];
                                                $tplActive      = (bool) $item['isActive'];
                                                $resolvedLocale = (string) ($item['resolvedLocale'] ?? $templateLocale);
                                                $editParams     = ['locale' => $templateLocale];
                                                if ($templateScopeCenterId !== null) {
                                                    $editParams['sc'] = $templateScopeCenterId;
                                                }
                                                $editHref   = '/admin/mail/templates/' . rawurlencode($tplEnum->value) . '/edit?' . http_build_query($editParams);
                                                $canEditRow = $canManageMail && ($userRole !== 'teamlead' || $templateScopeCenterId !== null);
                                                ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= e($tplEnum->label()) ?></strong>
                                                        <div class="adm-mail-template-meta">
                                                            <code><?= e($tplEnum->value) ?></code>
                                                            <?php if ($tplEnum->isMandatory()): ?>
                                                                <span class="badge badge-info"><?= _e('emails.admin.templates.mandatory_badge') ?></span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td class="text-mono adm-mail-template-subject-cell">
                                                        <?= e((string) $item['subjectTemplate']) ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($tplSource === 'center_override'): ?>
                                                            <span class="badge badge-info"><?= _e('emails.admin.templates.source_center') ?></span>
                                                        <?php elseif ($tplSource === 'global_custom'): ?>
                                                            <span class="badge badge-success"><?= _e('emails.admin.templates.source_global') ?></span>
                                                        <?php else: ?>
                                                            <span class="badge badge-neutral"><?= _e('emails.admin.templates.source_default') ?></span>
                                                        <?php endif; ?>
                                                        <?php if ($resolvedLocale !== $templateLocale): ?>
                                                            <span class="badge badge-warning"><?= _e('emails.admin.templates.fallback_badge', ['locale' => strtoupper($resolvedLocale)]) ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($tplActive): ?>
                                                            <span class="badge badge-success"><?= _e('emails.admin.templates.status_active') ?></span>
                                                        <?php else: ?>
                                                            <span class="badge badge-warning"><?= _e('emails.admin.templates.status_paused') ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-right">
                                                        <a href="<?= safe_href($editHref) ?>" class="btn btn-outline btn-sm">
                                                            <?= svg_icon($canEditRow ? 'edit' : 'eye') ?>
                                                            <?= $canEditRow ? _e('emails.admin.templates.btn_edit') : _e('emails.admin.templates.btn_view') ?>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <?php
                            $tableFooterTotal = count($group['items']);
                            $tableFooterKey = $tplGroupFsKey;
                            require dirname(__DIR__, 2) . '/partials/table_footer.php';
                            ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div id="modal-test-mail" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-test-title">
        <div class="adm-mail-modal-card">
            <div class="adm-mail-modal-header">
                <h3 id="modal-test-title"><?= _e('emails.admin.modals.test_title') ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" id="btn-close-test-modal" data-adm-mail-modal-close aria-label="<?= _e('emails.admin.modals.close_aria') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <form id="form-test-mail">
                <div class="adm-mail-modal-body">
                    <input type="hidden" id="modal-test-account-id" value="">
                    <div class="form-group mb-none">
                        <label for="modal-test-recipient"><?= _e('emails.admin.modals.test_recipient_label') ?></label>
                        <input type="email" id="modal-test-recipient" class="form-control" placeholder="<?= _e('emails.admin.modals.test_recipient_ph') ?>" required>
                    </div>
                    <div id="modal-test-feedback" class="adm-mail-feedback is-hidden"></div>
                </div>
                <div class="adm-mail-modal-footer">
                    <button type="button" id="btn-cancel-test" class="btn btn-outline btn-sm" data-adm-mail-modal-close><?= _e('emails.admin.modals.btn_cancel') ?></button>
                    <button type="submit" id="btn-submit-test-mail" class="btn btn-secondary btn-sm">
                        <?= svg_icon('send') ?> <?= _e('emails.admin.modals.btn_send') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="modal-details" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-details-title">
        <div class="adm-mail-modal-card adm-mail-modal-card-lg">
            <div class="adm-mail-modal-header">
                <h3 id="modal-details-title"><?= _e('emails.admin.modals.details_title') ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" id="modal-details-close" data-adm-mail-modal-close aria-label="<?= _e('emails.admin.modals.close_aria') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <div class="adm-mail-modal-body">
                <pre id="modal-details-content" class="adm-mail-pre"></pre>
            </div>
            <div class="adm-mail-modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" id="modal-details-close-btn" data-adm-mail-modal-close><?= _e('emails.admin.modals.btn_close') ?></button>
            </div>
        </div>
    </div>

    <div id="modal-reprocess" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-reprocess-title">
        <div class="adm-mail-modal-card">
            <div class="adm-mail-modal-header">
                <h3 id="modal-reprocess-title"><?= _e('emails.admin.modals.reprocess_title') ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" id="modal-reprocess-close" data-adm-mail-modal-close aria-label="<?= _e('emails.admin.modals.close_aria') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <form id="form-reprocess">
                <div class="adm-mail-modal-body">
                    <input type="hidden" id="reprocess-log-id" value="">
                    <div class="form-group">
                        <label><?= _e('emails.admin.modals.reprocess_sender_subject') ?></label>
                        <div id="reprocess-info" class="adm-mail-info-pill"></div>
                    </div>
                    <div class="form-group is-hidden" id="reprocess-body-group">
                        <label><?= _e('emails.admin.modals.reprocess_body_label') ?></label>
                        <div id="reprocess-body-preview" class="adm-mail-info-pill text-pre-wrap"></div>
                    </div>
                    <div class="form-group is-hidden" id="reprocess-release-mode-group">
                        <label for="reprocess-release-mode"><?= _e('emails.admin.modals.reprocess_mode_label') ?></label>
                        <select id="reprocess-release-mode" class="form-control">
                            <option value="auto_target"><?= _e('emails.admin.modals.reprocess_mode_auto_target') ?></option>
                            <option value="new_ticket"><?= _e('emails.admin.modals.reprocess_mode_new_ticket') ?></option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="reprocess-center-id"><?= _e('emails.admin.modals.reprocess_center_label') ?></label>
                        <select id="reprocess-center-id" class="form-control">
                            <?php foreach ($allowedCenters as $c): ?>
                                <option value="<?= (int) $c->id ?>"><?= e($c->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="reprocess-comment"><?= _e('emails.admin.modals.reprocess_comment_label') ?></label>
                        <textarea id="reprocess-comment" class="form-control" rows="3" placeholder="<?= _e('emails.admin.modals.reprocess_comment_ph') ?>"></textarea>
                    </div>
                </div>
                <div class="adm-mail-modal-footer">
                    <button type="button" class="btn btn-outline btn-sm" id="modal-reprocess-cancel" data-adm-mail-modal-close><?= _e('emails.admin.modals.btn_cancel') ?></button>
                    <button type="submit" class="btn btn-secondary btn-sm" id="btn-reprocess-submit"><?= _e('emails.admin.modals.btn_reprocess') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
