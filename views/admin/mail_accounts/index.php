<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\MailAccount> $accounts
 * @var list<\App\Models\ServiceCenter>|null $serviceCenters
 */

$accounts = $accounts ?? [];
$canManage = isset($canManage)
    ? ((bool) $canManage && !is_revisor())
    : (\App\Core\Session::hasPermission('mail_account.manage') && !is_revisor());
?>

<div class="adm-mail-root" data-admin-mail-root>
    <?php $accountsTotal = isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($accounts); ?>
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= _e('emails.admin.toolbar.accounts_count', ['count' => $accountsTotal]) ?></span>
        </div>
        <?php if ($canManage): ?>
            <div class="page-toolbar-right action-group">
                <a href="/admin/mail-accounts/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> <?= _e('emails.admin.toolbar.new_account_lg') ?>
                </a>
            </div>
        <?php endif; ?>
    </div>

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
                <strong><?= _e('emails.admin.alerts.ticketing_disabled_title') ?></strong> <?= _e('emails.admin.alerts.ticketing_disabled_acc') ?>
            </div>
        </div>
    <?php endif; ?>

    <div id="mail-accounts-alert" class="adm-mail-feedback is-hidden"></div>

    <div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
        <div class="card-header flex-between">
            <h2><?= _e('emails.admin.accounts.card_title') ?></h2>
            <span class="badge badge-neutral"><?= (int) $accountsTotal ?></span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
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
                                    <?php if ($canManage): ?>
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
        $paginationItemCount = count($accounts);
        require __DIR__ . '/../../partials/pagination.php';
        ?>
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
</div>
