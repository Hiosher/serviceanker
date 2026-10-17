<?php
/**
 * @var \App\Models\ServiceCenter $center
 * @var ?\App\Models\MailCenterProfile $profile
 * @var list<\App\Models\MailAccount> $accounts
 */

$csrfToken = \App\Core\Session::get('csrf_token', '');
?>

<div class="container-fluid" style="padding: 1.5rem 0; max-width: 900px; margin: 0 auto;">
    <div style="margin-bottom: 1.5rem;">
        <a href="/admin/mail/center-profiles" class="text-muted" style="text-decoration: none;">&larr; Zurück zur Matrix</a>
        <h2 style="margin: 8px 0 4px 0;">Mail-Profil anpassen: <?= e($center->name) ?></h2>
        <p class="text-muted" style="margin: 0;">
            Definieren Sie Postfach-Zuweisungen, Absendernamen, Vorlagen und Signaturen für dieses Service-Center.
        </p>
    </div>

    <form method="POST" action="/admin/mail/center-profiles/<?= e($center->id) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <div class="card" style="padding: 1.5rem; margin-bottom: 1.5rem;">
            <h3 style="margin-top: 0; font-size: 1.15rem; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 0.75rem;">
                📬 Postfach-Zuweisung (Inbound / Outbound)
            </h3>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-top: 1rem;">
                <div class="form-group">
                    <label for="inbound_account_id" style="font-weight: 600; display: block; margin-bottom: 4px;">
                        Standard Inbound-Postfach (Ticket-Eingang)
                    </label>
                    <select name="inbound_account_id" id="inbound_account_id" class="form-control" style="width: 100%;">
                        <option value="">-- System-Standard / Kein spezifisches Postfach --</option>
                        <?php foreach ($accounts as $acc): ?>
                            <?php if ($acc->isIngestEnabled): ?>
                                <option value="<?= e($acc->id) ?>" <?= ($profile !== null && $profile->inboundAccountId === $acc->id) ? 'selected' : '' ?>>
                                    <?= e($acc->name) ?> (<?= e($acc->emailAddress) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Postfach, das eingehende E-Mails für dieses Service-Center empfängt.</small>
                </div>

                <div class="form-group">
                    <label for="outbound_account_id" style="font-weight: 600; display: block; margin-bottom: 4px;">
                        Standard Outbound-Postfach (Versand)
                    </label>
                    <select name="outbound_account_id" id="outbound_account_id" class="form-control" style="width: 100%;">
                        <option value="">-- System-Standard (Default Outbound Postfach) --</option>
                        <?php foreach ($accounts as $acc): ?>
                            <?php if ($acc->isOutboundEnabled): ?>
                                <option value="<?= e($acc->id) ?>" <?= ($profile !== null && $profile->outboundAccountId === $acc->id) ? 'selected' : '' ?>>
                                    <?= e($acc->name) ?> (<?= e($acc->emailAddress) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Postfach, über das ausgehende Benachrichtigungen dieses Centers gesendet werden.</small>
                </div>
            </div>

            <div class="form-group" style="margin-top: 1.25rem;">
                <label for="sender_display_name" style="font-weight: 600; display: block; margin-bottom: 4px;">
                    Center-spezifischer Absendername (From Display Name)
                </label>
                <input type="text" name="sender_display_name" id="sender_display_name" class="form-control" style="width: 100%;"
                       placeholder="z.B. ServiceAnker <?= e($center->name) ?> Support"
                       value="<?= e($profile?->senderDisplayName ?? '') ?>">
                <small class="text-muted">Wird Empfängern als Absendername angezeigt (überschreibt den Postfach-Standardnamen).</small>
            </div>
        </div>

        <div class="card" style="padding: 1.5rem; margin-bottom: 1.5rem;">
            <h3 style="margin-top: 0; font-size: 1.15rem; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 0.75rem;">
                ✍️ Signaturen &amp; Disclaimer
            </h3>

            <div class="form-group" style="margin-top: 1rem;">
                <label for="email_signature_html" style="font-weight: 600; display: block; margin-bottom: 4px;">
                    HTML-Signatur / Disclaimer
                </label>
                <textarea name="email_signature_html" id="email_signature_html" class="form-control" rows="4" style="width: 100%; font-family: monospace;"><?= e($profile?->emailSignatureHtml ?? '') ?></textarea>
                <small class="text-muted">Wird am Ende von HTML-E-Mails dieses Service-Centers angefügt (HTML-Tags erlaubt).</small>
            </div>

            <div class="form-group" style="margin-top: 1rem;">
                <label for="email_signature_text" style="font-weight: 600; display: block; margin-bottom: 4px;">
                    Text-Signatur (Plaintext)
                </label>
                <textarea name="email_signature_text" id="email_signature_text" class="form-control" rows="3" style="width: 100%; font-family: monospace;"><?= e($profile?->emailSignatureText ?? '') ?></textarea>
                <small class="text-muted">Wird bei reinen Text-E-Mails angefügt.</small>
            </div>
        </div>

        <div class="card" style="padding: 1.5rem; margin-bottom: 1.5rem;">
            <h3 style="margin-top: 0; font-size: 1.15rem; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 0.75rem;">
                🤖 Eingangsbestätigung (Auto-Reply)
            </h3>

            <div class="form-group" style="margin-top: 1rem;">
                <label style="font-weight: 600; display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="auto_reply_enabled" value="1" <?= ($profile === null || $profile->autoReplyEnabled) ? 'checked' : '' ?>>
                    Automatische Eingangsbestätigung für neue Tickets versenden
                </label>
                <small class="text-muted" style="display: block; margin-top: 2px;">
                    Sendet dem Requester sofort nach Ticketerstellung eine automatisierte Bestätigung mit Ticket-Nummer.
                </small>
            </div>

            <div class="form-group" style="margin-top: 1rem;">
                <label for="auto_reply_subject_template" style="font-weight: 600; display: block; margin-bottom: 4px;">
                    Betreff-Vorlage
                </label>
                <input type="text" name="auto_reply_subject_template" id="auto_reply_subject_template" class="form-control" style="width: 100%;"
                       value="<?= e($profile?->autoReplySubjectTemplate ?? 'Eingangsbestätigung: [{ticket_number}] {subject}') ?>">
                <small class="text-muted">Verfügbare Platzhalter: <code>{ticket_number}</code>, <code>{subject}</code>, <code>{service_center}</code></small>
            </div>

            <div class="form-group" style="margin-top: 1rem;">
                <label for="auto_reply_body_template" style="font-weight: 600; display: block; margin-bottom: 4px;">
                    Text-Vorlage für die Eingangsbestätigung
                </label>
                <textarea name="auto_reply_body_template" id="auto_reply_body_template" class="form-control" rows="4" style="width: 100%;"
                          placeholder="Guten Tag {requester_name}, vielen Dank für Ihre Nachricht. Ihr Anliegen wurde unter Ticket {ticket_number} erfasst..."><?= e($profile?->autoReplyBodyTemplate ?? '') ?></textarea>
                <small class="text-muted">Verfügbare Platzhalter: <code>{ticket_number}</code>, <code>{subject}</code>, <code>{requester_name}</code>, <code>{service_center}</code></small>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 1rem; margin-top: 1.5rem;">
            <a href="/admin/mail/center-profiles" class="btn btn-secondary">Abbrechen</a>
            <button type="submit" class="btn btn-primary">💾 Profil speichern</button>
        </div>
    </form>
</div>
