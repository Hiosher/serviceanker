<?php
/**
 * @var \App\Models\User $user
 * @var \App\DTOs\UserNotificationPreferencesDto $preferencesDto
 * @var list<\App\Enums\NotificationPreset> $presets
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>Benachrichtigungs-Präferenzen</h2>
        <a href="/profile" class="btn btn-secondary">
            &larr; Zurück zum Profil
        </a>
    </div>

    <div class="card-body">
        <!-- 1. Aktuelles Profil & Schnell-Voreinstellungen -->
        <div class="preset-panel">
            <div class="flex-between mb-md">
                <div>
                    <h3 class="mt-0 mb-xs text-base">Schnell-Voreinstellungen</h3>
                    <p class="text-muted text-sm mb-0">Wähle eine erprobte Konfiguration oder passe die Schalter individuell an.</p>
                </div>
                <div>
                    <span class="badge badge-primary">
                        Aktiver Modus: <strong><?= e($preferencesDto->preset->label()) ?></strong>
                    </span>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary btn-sm" data-notification-preset="urgent_only">
                    <?= svg_icon('bell') ?> Nur Notfälle &amp; Zuweisungen
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-notification-preset="my_work">
                    <?= svg_icon('check') ?> Standard (Meine Vorgänge)
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-notification-preset="all">
                    <?= svg_icon('plus') ?> Alles aktivieren
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-notification-preset="none">
                    <?= svg_icon('ban') ?> Alle stummschalten
                </button>
            </div>
        </div>

        <!-- 2. Formular mit modularen Kategorien -->
        <form method="POST" action="/profile/notifications" id="notificationsForm">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="preset" id="selectedPresetInput" value="<?= e($preferencesDto->preset->value) ?>">

            <?php foreach ($preferencesDto->groupedByCategory as $catKey => $category): ?>
                <fieldset class="profile-fieldset">
                    <legend class="profile-legend">
                        <?= e($category['label']) ?>
                    </legend>

                    <div class="form-stack">
                        <?php foreach ($category['items'] as $item): ?>
                            <div class="notification-item-row">
                                <div class="flex-1">
                                    <div class="d-flex align-items-center gap-2 flex-wrap mb-xs">
                                        <strong><?= e($item->label) ?></strong>
                                        <span class="text-muted text-mono text-xs">(<?= e($item->eventKey) ?>)</span>
                                        <?php if ($item->isMandatory): ?>
                                            <span class="badge badge-warning">
                                                <?= svg_icon('lock') ?> Pflichtbenachrichtigung
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-muted text-xs mb-0">
                                        <?= e($item->description) ?>
                                    </p>
                                </div>
                                <div>
                                    <?php if ($item->isMandatory): ?>
                                        <input type="checkbox" checked disabled title="Sicherheitsrelevante System-Mails können nicht deaktiviert werden.">
                                        <input type="hidden" name="preferences[<?= e($item->eventKey) ?>]" value="1">
                                    <?php else: ?>
                                        <label class="switch-toggle">
                                            <input type="checkbox"
                                                   name="preferences[<?= e($item->eventKey) ?>]"
                                                   id="pref_<?= e(str_replace('.', '_', $item->eventKey)) ?>"
                                                   data-event-key="<?= e($item->eventKey) ?>"
                                                   value="1"
                                                   <?= $item->emailEnabled ? 'checked' : '' ?>>
                                        </label>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>

            <div class="flex-end gap-2 mt-lg">
                <a href="/profile" class="btn btn-secondary">Abbrechen</a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> Einstellungen speichern
                </button>
            </div>
        </form>
    </div>
</div>
