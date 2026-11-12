<?php
declare(strict_types=1);

/**
 * @var \App\Models\ServiceCenter $center
 * @var ?\App\Models\MailCenterProfile $profile
 * @var list<\App\Models\MailAccount> $accounts
 */
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="adm-mail-page-header">
        <div class="adm-mail-page-title-group">
            <a href="/admin/mail?tab=center-profiles" class="adm-mail-back-link">
                <?= svg_icon('arrow-left') ?> Zurück
            </a>
            <h2 class="mt-0 mb-0">Profil: <?= e($center->name) ?></h2>
        </div>
    </div>

    <form method="POST" action="/admin/mail/center-profiles/<?= (int) $center->id ?>">
        <?= \App\Core\Csrf::tokenField() ?>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Postfächer</h2>
            </div>
            <div class="card-body">
                <div class="adm-mail-form-grid-2">
                    <div class="form-group">
                        <label for="inbound_account_id">Eingehendes Postfach</label>
                        <select name="inbound_account_id" id="inbound_account_id" class="form-control">
                            <option value="">– Standard –</option>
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
                        <label for="outbound_account_id">Ausgehendes Postfach</label>
                        <select name="outbound_account_id" id="outbound_account_id" class="form-control">
                            <option value="">– Standard –</option>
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

                <div class="form-group mb-0">
                    <label for="sender_display_name">Absendername</label>
                    <input type="text" name="sender_display_name" id="sender_display_name" class="form-control"
                           placeholder="z. B. ServiceAnker <?= e($center->name) ?>"
                           value="<?= e($profile?->senderDisplayName ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Signatur</h2>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="email_signature_html">HTML-Signatur</label>
                    <textarea name="email_signature_html" id="email_signature_html" class="form-control text-mono" rows="4"><?= e($profile?->emailSignatureHtml ?? '') ?></textarea>
                </div>

                <div class="form-group mb-0">
                    <label for="email_signature_text">Text-Signatur</label>
                    <textarea name="email_signature_text" id="email_signature_text" class="form-control text-mono" rows="3"><?= e($profile?->emailSignatureText ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Eingangsbestätigung</h2>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="auto_reply_enabled" value="1" <?= ($profile === null || $profile->autoReplyEnabled) ? 'checked' : '' ?>>
                        <span>Automatische Eingangsbestätigung versenden</span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="auto_reply_subject_template">Betreff</label>
                    <input type="text" name="auto_reply_subject_template" id="auto_reply_subject_template" class="form-control"
                           value="<?= e($profile?->autoReplySubjectTemplate ?? 'Eingangsbestätigung: [{ticket_number}] {subject}') ?>">
                    <small class="text-muted">Platzhalter: <code>{ticket_number}</code>, <code>{subject}</code>, <code>{service_center}</code></small>
                </div>

                <div class="form-group mb-0">
                    <label for="auto_reply_body_template">Nachricht</label>
                    <textarea name="auto_reply_body_template" id="auto_reply_body_template" class="form-control" rows="4"
                              placeholder="Hallo {requester_name}, vielen Dank für deine Nachricht. Dein Anliegen wurde unter Ticket {ticket_number} erfasst..."><?= e($profile?->autoReplyBodyTemplate ?? '') ?></textarea>
                    <small class="text-muted">Platzhalter: <code>{ticket_number}</code>, <code>{subject}</code>, <code>{requester_name}</code>, <code>{service_center}</code></small>
                </div>
            </div>
        </div>

        <div class="form-actions-end">
            <a href="/admin/mail?tab=center-profiles" class="btn btn-secondary">Abbrechen</a>
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('save') ?> Speichern
            </button>
        </div>
    </form>
</div>
