<?php
declare(strict_types=1);
/**
 * Gemeinsame Seitenleisten-Karte „Dateianhänge“ für die Ticket-Erfassung
 * (Störungen & Service-Anfragen, F-115 – konsistent zur Bearbeitungssicht).
 *
 * @var string|null $attachmentInputId
 * @var string|null $attachmentPreviewId
 * @var string|null $attachmentCardId
 */
$attachmentInputId   = isset($attachmentInputId) && $attachmentInputId !== '' ? (string) $attachmentInputId : 'attachment';
$attachmentPreviewId = isset($attachmentPreviewId) && $attachmentPreviewId !== '' ? (string) $attachmentPreviewId : 'create-attachment-preview';
$attachmentCardId    = isset($attachmentCardId) && $attachmentCardId !== '' ? (string) $attachmentCardId : 'ticket-create-attachments-card';
?>
<details class="card card-collapsible" id="<?= e($attachmentCardId) ?>" data-attachment-card="true">
    <summary class="card-header cursor-pointer flex-between">
        <div class="card-summary-left">
            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
            <strong><?= _e('tickets.show.attachments_heading') ?></strong>
        </div>
        <div class="card-summary-right">
            <span class="badge badge-neutral" data-attachment-count-badge="true">0</span>
        </div>
    </summary>

    <div class="card-collapsible-content form-stack">
        <div class="form-group">
            <label for="<?= e($attachmentInputId) ?>"><?= _e('tickets.common.attachment_label') ?></label>
            <input type="file"
                   id="<?= e($attachmentInputId) ?>"
                   name="attachment"
                   class="form-control"
                   data-attachment-input="true"
                   accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
        </div>
        <div id="<?= e($attachmentPreviewId) ?>" class="ticket-create-attachment-preview is-hidden" data-attachment-preview="true"></div>
        <p class="text-muted ticket-create-sidebar-hint" data-attachment-empty-hint="true">
            <?= svg_icon('paperclip', ['class' => 'icon']) ?>
            <span><?= _e('tickets.create_common.attachment_paste_hint') ?></span>
        </p>
    </div>
</details>
