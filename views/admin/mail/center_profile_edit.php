<?php
declare(strict_types=1);

/**
 * @var \App\Models\ServiceCenter $center
 * @var ?\App\Models\MailCenterProfile $profile
 * @var list<\App\Models\MailAccount> $accounts
 */
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <a href="/admin/mail?tab=center-profiles" class="btn btn-outline btn-sm">
                <?= svg_icon('arrow-left') ?> <?= _e('emails.admin.toolbar.back') ?>
            </a>
        </div>
    </div>

    <form method="POST" action="/admin/mail/center-profiles/<?= (int) $center->id ?>">
        <?= \App\Core\Csrf::tokenField() ?>

        <div class="card mb-lg">
            <div class="card-header">
                <h2><?= _e('emails.admin.center_edit.card_accounts') ?></h2>
            </div>
            <div class="card-body">
                <div class="adm-mail-form-grid-2">
                    <div class="form-group">
                        <label for="inbound_account_id"><?= _e('emails.admin.center_edit.inbound_label') ?></label>
                        <select name="inbound_account_id" id="inbound_account_id" class="form-control">
                            <option value=""><?= _e('emails.admin.center_edit.select_default') ?></option>
                            <?php foreach ($accounts as $acc): ?>
                                <?php if ($acc->isIngestEnabled): ?>
                                    <option value="<?= (int) $acc->id ?>" <?= ($profile !== null && $profile->inboundAccountId === $acc->id) ? 'selected' : '' ?>>
                                        <?= e($acc->name) ?> (<?= e($acc->emailAddress) ?>)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="outbound_account_id"><?= _e('emails.admin.center_edit.outbound_label') ?></label>
                        <select name="outbound_account_id" id="outbound_account_id" class="form-control">
                            <option value=""><?= _e('emails.admin.center_edit.select_default') ?></option>
                            <?php foreach ($accounts as $acc): ?>
                                <?php if ($acc->isOutboundEnabled): ?>
                                    <option value="<?= (int) $acc->id ?>" <?= ($profile !== null && $profile->outboundAccountId === $acc->id) ? 'selected' : '' ?>>
                                        <?= e($acc->name) ?> (<?= e($acc->emailAddress) ?>)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group mb-none">
                    <label for="sender_display_name"><?= _e('emails.admin.center_edit.sender_name_label') ?></label>
                    <input type="text" name="sender_display_name" id="sender_display_name" class="form-control"
                           placeholder="<?= _e('emails.admin.center_edit.sender_name_ph', ['center' => $center->name]) ?>"
                           value="<?= e($profile?->senderDisplayName ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2><?= _e('emails.admin.center_edit.card_signature') ?></h2>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="email_signature_html"><?= _e('emails.admin.center_edit.html_signature_label') ?></label>
                    <textarea name="email_signature_html" id="email_signature_html" class="form-control text-mono" rows="4"><?= e($profile?->emailSignatureHtml ?? '') ?></textarea>
                </div>

                <div class="form-group mb-none">
                    <label for="email_signature_text"><?= _e('emails.admin.center_edit.text_signature_label') ?></label>
                    <textarea name="email_signature_text" id="email_signature_text" class="form-control text-mono" rows="3"><?= e($profile?->emailSignatureText ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2><?= _e('emails.admin.center_edit.card_auto_reply') ?></h2>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="auto_reply_enabled" value="1" <?= ($profile === null || $profile->autoReplyEnabled) ? 'checked' : '' ?>>
                        <span><?= _e('emails.admin.center_edit.auto_reply_checkbox') ?></span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="auto_reply_subject_template"><?= _e('emails.admin.center_edit.subject_label') ?></label>
                    <input type="text" name="auto_reply_subject_template" id="auto_reply_subject_template" class="form-control"
                           value="<?= e($profile?->autoReplySubjectTemplate ?? __('emails.admin.center_edit.subject_default')) ?>">
                    <small class="text-muted"><?= _e('emails.admin.center_edit.placeholders_prefix') ?> <code>{ticket_number}</code>, <code>{subject}</code>, <code>{service_center}</code></small>
                </div>

                <div class="form-group mb-none">
                    <label for="auto_reply_body_template"><?= _e('emails.admin.center_edit.body_label') ?></label>
                    <textarea name="auto_reply_body_template" id="auto_reply_body_template" class="form-control" rows="4"
                              placeholder="<?= _e('emails.admin.center_edit.body_ph') ?>"><?= e($profile?->autoReplyBodyTemplate ?? '') ?></textarea>
                    <small class="text-muted"><?= _e('emails.admin.center_edit.placeholders_prefix') ?> <code>{ticket_number}</code>, <code>{subject}</code>, <code>{requester_name}</code>, <code>{service_center}</code></small>
                </div>
            </div>
        </div>

        <?php
        $currentTransferMode = $profile?->transferNotificationMode ?? \App\Enums\TransferNotificationMode::AGENTS;
        $currentTransferEmail = $profile?->transferNotificationEmail ?? '';
        ?>
        <div class="card mb-lg">
            <div class="card-header">
                <h2><?= _e('emails.admin.center_edit.card_transfer_notify') ?></h2>
            </div>
            <div class="card-body">
                <div class="adm-mail-transfer-modes" data-transfer-mode-group>
                    <?php foreach (\App\Enums\TransferNotificationMode::cases() as $modeOption): ?>
                        <?php $isChecked = ($currentTransferMode === $modeOption); ?>
                        <label class="adm-mail-transfer-option">
                            <input type="radio"
                                   name="transfer_notification_mode"
                                   value="<?= e($modeOption->value) ?>"
                                   <?= $isChecked ? 'checked' : '' ?>>
                            <span class="adm-mail-transfer-option-text">
                                <strong><?= e($modeOption->label()) ?></strong>
                                <span class="adm-mail-transfer-option-desc"><?= e($modeOption->description()) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div id="transfer-notification-email-wrap"
                     class="form-group mb-none adm-mail-transfer-email-wrap<?= $currentTransferMode === \App\Enums\TransferNotificationMode::DISTRIBUTION_EMAIL ? '' : ' is-hidden' ?>">
                    <label for="transfer_notification_email">
                        <?= _e('emails.admin.center_edit.transfer_email_label') ?> <span class="text-danger">*</span>
                    </label>
                    <input type="email"
                           name="transfer_notification_email"
                           id="transfer_notification_email"
                           class="form-control"
                           placeholder="<?= _e('emails.admin.center_edit.transfer_email_ph') ?>"
                           value="<?= e($currentTransferEmail) ?>"
                           <?= $currentTransferMode === \App\Enums\TransferNotificationMode::DISTRIBUTION_EMAIL ? 'required' : '' ?>>
                </div>
            </div>
        </div>

        <div class="form-actions-end">
            <a href="/admin/mail?tab=center-profiles" class="btn btn-secondary"><?= _e('emails.admin.center_edit.btn_cancel') ?></a>
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('save') ?> <?= _e('emails.admin.center_edit.btn_save') ?>
            </button>
        </div>
    </form>
</div>
