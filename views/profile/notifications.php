<?php
/**
 * @var \App\Models\User $user
 * @var \App\DTOs\UserNotificationPreferencesDto $preferencesDto
 * @var list<\App\Enums\NotificationPreset> $presets
 */
?>
<div class="card mb-lg">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2>Benachrichtigungs-Präferenzen</h2>
            <p class="text-muted">Steuere modular, zu welchen Ereignissen du E-Mail-Benachrichtigungen erhältst.</p>
        </div>
        <div>
            <a href="/profile" class="btn btn-secondary">
                &larr; Zurück zum Profil
            </a>
        </div>
    </div>

    <div class="card-body">
        <!-- 1. Aktuelles Profil & Schnell-Presets -->
        <div style="background: var(--bg-body); border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <h3 style="margin: 0; font-size: 1.05rem;">Schnell-Voreinstellungen (Presets)</h3>
                    <p class="text-muted" style="margin: 0.25rem 0 0; font-size: 0.85rem;">Wähle eine erprobte Konfiguration oder passe die Schalter individuell an.</p>
                </div>
                <div>
                    <span class="badge" style="background: #e0e7ff; color: #3730a3; font-size: 0.85rem; padding: 0.35rem 0.65rem;">
                        Aktiver Modus: <strong><?= e($preferencesDto->preset->label()) ?></strong>
                    </span>
                </div>
            </div>

            <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="applyPresetValues('urgent_only')">
                    <?= svg_icon('bell') ?> Nur Notfälle & Zuweisungen
                </button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="applyPresetValues('my_work')">
                    <?= svg_icon('check') ?> Standard (Meine Vorgänge)
                </button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="applyPresetValues('all')">
                    <?= svg_icon('plus') ?> Alles aktivieren
                </button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="applyPresetValues('none')">
                    <?= svg_icon('cross') ?> Alle stummschalten
                </button>
            </div>
        </div>

        <!-- 2. Formular mit modularen Kategorien -->
        <form method="POST" action="/profile/notifications" id="notificationsForm">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="preset" id="selectedPresetInput" value="<?= e($preferencesDto->preset->value) ?>">

            <?php foreach ($preferencesDto->groupedByCategory as $catKey => $category): ?>
                <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem; background: var(--bg-surface);">
                    <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem; color: var(--text-main);">
                        <?= e($category['label']) ?>
                    </legend>

                    <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                        <?php foreach ($category['items'] as $item): ?>
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; padding: 0.6rem 0.75rem; border-radius: 6px; background: var(--bg-body); border: 1px solid var(--border-color); gap: 1rem;">
                                <div style="flex: 1;">
                                    <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.2rem;">
                                        <strong style="color: var(--text-main); font-size: 0.92rem;"><?= e($item->label) ?></strong>
                                        <span class="text-muted" style="font-size: 0.75rem; font-family: monospace;">(<?= e($item->eventKey) ?>)</span>
                                        <?php if ($item->isMandatory): ?>
                                            <span class="badge badge-warning" style="font-size: 0.7rem; background: #fef3c7; color: #92400e;">
                                                <?= svg_icon('lock') ?> Pflichtbenachrichtigung
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-muted" style="font-size: 0.82rem; margin: 0; line-height: 1.35;">
                                        <?= e($item->description) ?>
                                    </p>
                                </div>
                                <div style="padding-top: 0.2rem;">
                                    <?php if ($item->isMandatory): ?>
                                        <input type="checkbox" checked disabled style="cursor: not-allowed; width: 1.15rem; height: 1.15rem;" title="Sicherheitsrelevante System-Mails können nicht deaktiviert werden.">
                                        <input type="hidden" name="preferences[<?= e($item->eventKey) ?>]" value="1">
                                    <?php else: ?>
                                        <label class="switch-toggle" style="display: inline-flex; align-items: center; cursor: pointer;">
                                            <input type="checkbox"
                                                   name="preferences[<?= e($item->eventKey) ?>]"
                                                   id="pref_<?= e(str_replace('.', '_', $item->eventKey)) ?>"
                                                   data-event-key="<?= e($item->eventKey) ?>"
                                                   value="1"
                                                   <?= $item->emailEnabled ? 'checked' : '' ?>
                                                   style="width: 1.15rem; height: 1.15rem; cursor: pointer;"
                                                   onchange="markCustomPreset()">
                                        </label>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>

            <div style="display: flex; justify-content: flex-end; align-items: center; gap: 1rem; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--border-color);">
                <a href="/profile" class="btn btn-secondary">Abbrechen</a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> Einstellungen speichern
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function applyPresetValues(presetName) {
    const presetInput = document.getElementById('selectedPresetInput');
    if (presetInput) {
        presetInput.value = presetName;
    }

    const urgentKeys = [
        'ticket.assigned', 'sla.warning', 'sla.breached', 'approval.requested', 'major_incident.broadcast',
        'procurement.gate_assigned', 'procurement.clarification_requested'
    ];
    const myWorkKeys = [
        'ticket.assigned', 'ticket.commented', 'ticket.created', 'ticket.status_changed',
        'sla.warning', 'sla.breached', 'approval.requested', 'approval.decided', 'major_incident.broadcast',
        'procurement.gate_assigned', 'procurement.clarification_requested', 'procurement.clarification_answered',
        'procurement.completed', 'procurement.rejected'
    ];

    const checkboxes = document.querySelectorAll('#notificationsForm input[type="checkbox"]:not([disabled])');
    checkboxes.forEach(cb => {
        const key = cb.getAttribute('data-event-key');
        if (!key) return;

        if (presetName === 'all') {
            cb.checked = true;
        } else if (presetName === 'none') {
            cb.checked = false;
        } else if (presetName === 'urgent_only') {
            cb.checked = urgentKeys.includes(key);
        } else if (presetName === 'my_work') {
            cb.checked = myWorkKeys.includes(key);
        }
    });
}

function markCustomPreset() {
    const presetInput = document.getElementById('selectedPresetInput');
    if (presetInput) {
        presetInput.value = 'custom';
    }
}
</script>

