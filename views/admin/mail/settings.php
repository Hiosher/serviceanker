<?php
/**
 * @var \App\DTOs\SaveGlobalMailSettingsDto $settings
 */

$csrfToken = \App\Core\Session::get('csrf_token', '');
?>

<div class="container-fluid" style="padding: 1.5rem 0; max-width: 900px; margin: 0 auto;">
    <div style="margin-bottom: 1.5rem;">
        <a href="/admin/mail" class="text-muted" style="text-decoration: none;">&larr; Zurück zur Übersicht</a>
        <h2 style="margin: 8px 0 4px 0;">⚙️ Allgemeine Mailing-Einstellungen</h2>
        <p class="text-muted" style="margin: 0;">
            Systemweite Parameter für Rate-Limits, Loop-Protection, Dateianhänge und globale Standardabsender.
        </p>
    </div>

    <form method="POST" action="/admin/mail/settings">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <div class="card" style="padding: 1.5rem; margin-bottom: 1.5rem;">
            <h3 style="margin-top: 0; font-size: 1.15rem; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 0.75rem;">
                🛡️ Schutz vor Mail-Loops &amp; Rate-Limiting
            </h3>

            <div class="form-group" style="margin-top: 1rem;">
                <label style="font-weight: 600; display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="loop_protection_enabled" value="1" <?= $settings->loopProtectionEnabled ? 'checked' : '' ?>>
                    Mehrstufige RFC-3834 Loop-Protection aktivieren
                </label>
                <small class="text-muted" style="display: block; margin-top: 2px;">
                    Filtert automatisch Auto-Responder, Out-of-Office, Mailer-Daemons und systemeigene Absenderadressen.
                </small>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-top: 1.25rem;">
                <div class="form-group">
                    <label for="rate_limit_max_emails" style="font-weight: 600; display: block; margin-bottom: 4px;">
                        Max. E-Mails pro Absender
                    </label>
                    <input type="number" min="1" max="1000" name="rate_limit_max_emails" id="rate_limit_max_emails" class="form-control" style="width: 100%;"
                           value="<?= e($settings->rateLimitMaxEmails) ?>" required>
                    <small class="text-muted">Schwellenwert für Ingest-Drosselung.</small>
                </div>

                <div class="form-group">
                    <label for="rate_limit_window_minutes" style="font-weight: 600; display: block; margin-bottom: 4px;">
                        Zeitfenster (Minuten)
                    </label>
                    <input type="number" min="1" max="1440" name="rate_limit_window_minutes" id="rate_limit_window_minutes" class="form-control" style="width: 100%;"
                           value="<?= e($settings->rateLimitWindowMinutes) ?>" required>
                    <small class="text-muted">Zeitraum zur Zählung der E-Mails eines Absenders.</small>
                </div>
            </div>
        </div>

        <div class="card" style="padding: 1.5rem; margin-bottom: 1.5rem;">
            <h3 style="margin-top: 0; font-size: 1.15rem; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 0.75rem;">
                📎 Dateianhänge &amp; Globale Limits
            </h3>

            <div class="form-group" style="margin-top: 1rem;">
                <label for="max_attachment_size_mb" style="font-weight: 600; display: block; margin-bottom: 4px;">
                    Max. Anhangsgröße pro Datei (Megabyte)
                </label>
                <input type="number" min="1" max="100" name="max_attachment_size_mb" id="max_attachment_size_mb" class="form-control" style="width: 100%;"
                       value="<?= e($settings->maxAttachmentSizeMb) ?>" required>
                <small class="text-muted">Größere Anhänge werden beim Ingest abgelehnt oder abgeschnitten.</small>
            </div>
        </div>

        <div class="card" style="padding: 1.5rem; margin-bottom: 1.5rem;">
            <h3 style="margin-top: 0; font-size: 1.15rem; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 0.75rem;">
                📮 Globaler Fallback-Absender
            </h3>
            <p class="text-muted" style="font-size: 0.85rem; margin-top: 4px;">
                Wird verwendet, wenn weder ein Service-Center-Profil noch ein Standard-Outbound-Konto greift.
            </p>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-top: 1rem;">
                <div class="form-group">
                    <label for="fallback_sender_name" style="font-weight: 600; display: block; margin-bottom: 4px;">
                        Standard-Absendername
                    </label>
                    <input type="text" name="fallback_sender_name" id="fallback_sender_name" class="form-control" style="width: 100%;"
                           value="<?= e($settings->fallbackSenderName) ?>" required>
                </div>

                <div class="form-group">
                    <label for="fallback_sender_email" style="font-weight: 600; display: block; margin-bottom: 4px;">
                        Standard-Absender-E-Mail
                    </label>
                    <input type="email" name="fallback_sender_email" id="fallback_sender_email" class="form-control" style="width: 100%;"
                           value="<?= e($settings->fallbackSenderEmail) ?>" required>
                </div>
            </div>

            <div class="form-group" style="margin-top: 1.25rem;">
                <label style="font-weight: 600; display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="auto_reply_enabled" value="1" <?= $settings->autoReplyEnabled ? 'checked' : '' ?>>
                    Globale Eingangsbestätigungen standardmäßig aktivieren
                </label>
            </div>
        </div>

        <div class="card" style="padding: 1.5rem; margin-bottom: 1.5rem;">
            <h3 style="margin-top: 0; font-size: 1.15rem; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 0.75rem;">
                📜 Systemweiter Footer &amp; Disclaimer
            </h3>

            <div class="form-group" style="margin-top: 1rem;">
                <label for="global_disclaimer_html" style="font-weight: 600; display: block; margin-bottom: 4px;">
                    HTML-Footer / Disclaimer (systemweit)
                </label>
                <textarea name="global_disclaimer_html" id="global_disclaimer_html" class="form-control" rows="3" style="width: 100%; font-family: monospace;"><?= e($settings->globalDisclaimerHtml ?? '') ?></textarea>
                <small class="text-muted">Wird am Ende aller ausgehenden HTML-Mails angefügt.</small>
            </div>

            <div class="form-group" style="margin-top: 1rem;">
                <label for="global_disclaimer_text" style="font-weight: 600; display: block; margin-bottom: 4px;">
                    Text-Footer / Disclaimer (systemweit)
                </label>
                <textarea name="global_disclaimer_text" id="global_disclaimer_text" class="form-control" rows="3" style="width: 100%; font-family: monospace;"><?= e($settings->globalDisclaimerText ?? '') ?></textarea>
                <small class="text-muted">Wird am Ende aller ausgehenden Text-Mails angefügt.</small>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 1rem; margin-top: 1.5rem;">
            <a href="/admin/mail" class="btn btn-secondary">Abbrechen</a>
            <button type="submit" class="btn btn-primary">💾 Einstellungen speichern</button>
        </div>
    </form>
</div>
