<?php
declare(strict_types=1);

/**
 * @var \App\Models\User $user
 * @var \App\DTOs\UserNotificationPreferencesDto $preferencesDto
 * @var list<\App\Enums\NotificationPreset> $presets
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/profile" class="btn btn-outline btn-sm">
            <?= svg_icon('chevron-left') ?> <?= _e('portal.profile_notifications.back_to_profile') ?>
        </a>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-body">
        <!-- 1. Aktuelles Profil & Schnell-Voreinstellungen -->
        <div class="preset-panel">
            <div class="flex-between mb-md">
                <div>
                    <h3 class="mt-none mb-xs text-base"><?= _e('portal.profile_notifications.presets_title') ?></h3>
                    <p class="text-muted text-sm mb-none"><?= _e('portal.profile_notifications.presets_desc') ?></p>
                </div>
                <div>
                    <span class="badge badge-primary">
                        <?= _e('portal.profile_notifications.active_mode') ?> <strong><?= e($preferencesDto->preset->label()) ?></strong>
                    </span>
                </div>
            </div>

            <div class="action-group">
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

        <!-- 2. Formular mit rollen- und modulgefilterten Kategorien -->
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
                            <?php $inputId = 'pref_' . str_replace('.', '_', $item->eventKey); ?>
                            <div class="notification-item-row">
                                <div class="flex-1">
                                    <div class="action-group mb-xs">
                                        <label for="<?= e($inputId) ?>" class="text-bold"><?= e($item->label) ?></label>
                                        <?php if ($item->isMandatory): ?>
                                            <span class="badge badge-warning">
                                                <?= svg_icon('lock') ?> <?= _e('portal.profile_notifications.mandatory_badge') ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-muted text-xs mb-none">
                                        <?= e($item->description) ?>
                                    </p>
                                </div>
                                <div>
                                    <?php if ($item->isMandatory): ?>
                                        <label class="switch-toggle" title="<?= _e('portal.profile_notifications.mandatory_title') ?>">
                                            <input type="checkbox"
                                                   id="<?= e($inputId) ?>"
                                                   checked
                                                   disabled
                                                   aria-label="<?= e($item->label) ?>">
                                        </label>
                                        <input type="hidden" name="preferences[<?= e($item->eventKey) ?>]" value="1">
                                    <?php else: ?>
                                        <label class="switch-toggle">
                                            <input type="checkbox"
                                                   name="preferences[<?= e($item->eventKey) ?>]"
                                                   id="<?= e($inputId) ?>"
                                                   data-event-key="<?= e($item->eventKey) ?>"
                                                   aria-label="<?= e($item->label) ?>"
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

            <div class="flex-end mt-lg">
                <a href="/profile" class="btn btn-secondary"><?= _e('common.cancel') ?></a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= _e('portal.profile_notifications.save_btn') ?>
                </button>
            </div>
        </form>
    </div>
</div>
