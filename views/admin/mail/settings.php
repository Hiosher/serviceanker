<?php
declare(strict_types=1);

/**
 * @var \App\DTOs\SaveGlobalMailSettingsDto $settings
 */
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="adm-mail-page-header">
        <div class="adm-mail-page-title-group">
            <a href="/admin/mail" class="adm-mail-back-link">
                <?= svg_icon('arrow-left') ?> Zurück
            </a>
            <h2 class="mt-0 mb-0">E-Mail-Einstellungen</h2>
        </div>
    </div>

    <form method="POST" action="/admin/mail/settings">
        <?= \App\Core\Csrf::tokenField() ?>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Schleifenschutz &amp; Limits</h2>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="loop_protection_enabled" value="1" <?= $settings->loopProtectionEnabled ? 'checked' : '' ?>>
                        <span>Schleifenschutz aktivieren (Auto-Submitted / Abwesenheitsnotizen filtern)</span>
                    </label>
                </div>

                <div class="adm-mail-form-grid-2">
                    <div class="form-group mb-0">
                        <label for="rate_limit_max_emails">Max. E-Mails pro Absender *</label>
                        <input type="number" min="1" max="1000" name="rate_limit_max_emails" id="rate_limit_max_emails" class="form-control"
                               value="<?= (int) $settings->rateLimitMaxEmails ?>" required>
                    </div>

                    <div class="form-group mb-0">
                        <label for="rate_limit_window_minutes">Zeitfenster (Minuten) *</label>
                        <input type="number" min="1" max="1440" name="rate_limit_window_minutes" id="rate_limit_window_minutes" class="form-control"
                               value="<?= (int) $settings->rateLimitWindowMinutes ?>" required>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Dateianhänge</h2>
            </div>
            <div class="card-body">
                <div class="form-group mb-0">
                    <label for="max_attachment_size_mb">Max. Dateigröße je Anhang (MB) *</label>
                    <input type="number" min="1" max="100" name="max_attachment_size_mb" id="max_attachment_size_mb" class="form-control adm-mail-narrow-input"
                           value="<?= (int) $settings->maxAttachmentSizeMb ?>" required>
                    <small class="text-muted">Zulässiger Bereich: 1 bis 100 MB</small>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Standard-Absender &amp; Eingangsbestätigung</h2>
            </div>
            <div class="card-body">
                <div class="adm-mail-form-grid-2">
                    <div class="form-group">
                        <label for="fallback_sender_name">Absendername *</label>
                        <input type="text" name="fallback_sender_name" id="fallback_sender_name" class="form-control"
                               value="<?= e($settings->fallbackSenderName) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="fallback_sender_email">E-Mail-Adresse *</label>
                        <input type="email" name="fallback_sender_email" id="fallback_sender_email" class="form-control"
                               value="<?= e($settings->fallbackSenderEmail) ?>" required>
                    </div>
                </div>

                <div class="form-group mb-0">
                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="auto_reply_enabled" value="1" <?= $settings->autoReplyEnabled ? 'checked' : '' ?>>
                        <span>Eingangsbestätigungen standardmäßig aktivieren</span>
                    </label>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Signatur &amp; Fußzeile</h2>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="global_disclaimer_html">HTML-Fußzeile</label>
                    <textarea name="global_disclaimer_html" id="global_disclaimer_html" class="form-control text-mono" rows="3"><?= e($settings->globalDisclaimerHtml ?? '') ?></textarea>
                </div>

                <div class="form-group mb-0">
                    <label for="global_disclaimer_text">Text-Fußzeile</label>
                    <textarea name="global_disclaimer_text" id="global_disclaimer_text" class="form-control text-mono" rows="3"><?= e($settings->globalDisclaimerText ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <div class="form-actions-end">
            <a href="/admin/mail" class="btn btn-secondary">Abbrechen</a>
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('save') ?> Speichern
            </button>
        </div>
    </form>
</div>
