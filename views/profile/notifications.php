<?php
/**
 * @var \App\Models\User $user
 * @var \App\DTOs\UserNotificationPreferencesDto $preferencesDto
 * @var list<\App\Enums\NotificationPreset> $presets
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between justify-content-end">
        <a href="/profile" class="btn btn-secondary">
            &larr; <?= _e('portal.profile_notifications.back_to_profile') ?>
        </a>
    </div>

    <div class="card-body">
        <!-- 1. Aktuelles Profil & Schnell-Voreinstellungen -->
        <div class="preset-panel">
            <div class="flex-between mb-md">
                <div>
                    <h3 class="mt-0 mb-xs text-base"><?= _e('portal.profile_notifications.presets_title') ?></h3>
                    <p class="text-muted text-sm mb-0"><?= _e('portal.profile_notifications.presets_desc') ?></p>
                </div>
                <div>
                    <span class="badge badge-primary">
                        <?= _e('portal.profile_notifications.active_mode') ?> <strong><?= e($preferencesDto->preset->label()) ?></strong>
                    </span>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary btn-sm" data-notification-preset="urgent_only">
                    <?= svg_icon('bell') ?> <?= _e('portal.profile_notifications.preset_urgent') ?>
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-notification-preset="my_work">
                    <?= svg_icon('check') ?> <?= _e('portal.profile_notifications.preset_my_work') ?>
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-notification-preset="all">
                    <?= svg_icon('plus') ?> <?= _e('portal.profile_notifications.preset_all') ?>
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-notification-preset="none">
                    <?= svg_icon('ban') ?> <?= _e('portal.profile_notifications.preset_none') ?>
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
                                                <?= svg_icon('lock') ?> <?= _e('portal.profile_notifications.mandatory_badge') ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-muted text-xs mb-0">
                                        <?= e($item->description) ?>
                                    </p>
                                </div>
                                <div>
                                    <?php if ($item->isMandatory): ?>
                                        <input type="checkbox" checked disabled title="<?= _e('portal.profile_notifications.mandatory_title') ?>">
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
                <a href="/profile" class="btn btn-secondary"><?= _e('common.cancel') ?></a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= _e('portal.profile_notifications.save_btn') ?>
                </button>
            </div>
        </form>
    </div>
</div>
