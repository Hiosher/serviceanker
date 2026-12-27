<?php
declare(strict_types=1);

/**
 * @var \App\Enums\SystemEmailTemplate $template
 * @var array<string, mixed> $resolved
 * @var ?int $serviceCenterId
 * @var ?\App\Models\ServiceCenter $serviceCenter
 * @var bool $canEditScope
 * @var list<array{key: string, token: string, label: string, isBlock: bool}> $placeholders
 * @var string|null $templateLocale
 * @var array<string, \App\DTOs\LocaleManifestDto>|null $availableTemplateLocales
 */

$templateLocale           = $templateLocale ?? \App\Core\LocaleContext::current();
$availableTemplateLocales = $availableTemplateLocales ?? \App\Core\LocaleRegistry::all();
$resolvedLocale           = (string) ($resolved['resolvedLocale'] ?? $templateLocale);

$backParams = ['tab' => 'templates', 'tpl_locale' => $templateLocale];
if ($serviceCenterId !== null) {
    $backParams['tpl_sc'] = $serviceCenterId;
}
$backUrl         = '/admin/mail?' . http_build_query($backParams);
$source          = (string) ($resolved['source'] ?? 'system_default');
$hasDirectRecord = (bool) ($resolved['hasDirectRecord'] ?? false);
$isActive        = (bool) ($resolved['isActive'] ?? true);

$simplePlaceholders = array_values(array_filter($placeholders, static fn(array $p): bool => !$p['isBlock']));
$blockPlaceholders  = array_values(array_filter($placeholders, static fn(array $p): bool => $p['isBlock']));
$activeManifest     = $availableTemplateLocales[$templateLocale] ?? \App\Core\LocaleContext::manifest($templateLocale);
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <a href="<?= safe_href($backUrl) ?>" class="btn btn-outline btn-sm">
                <?= svg_icon('arrow-left') ?> <?= _e('emails.admin.toolbar.back') ?>
            </a>
            <code class="adm-mail-template-key"><?= e($template->value) ?></code>
            <?php if ($serviceCenter !== null): ?>
                <span class="badge badge-info"><?= _e('emails.admin.templates.scope_center', ['name' => $serviceCenter->name]) ?></span>
            <?php else: ?>
                <span class="badge badge-neutral"><?= _e('emails.admin.templates.edit_scope_global') ?></span>
            <?php endif; ?>
            <span class="badge badge-info"><?= svg_icon('globe') ?> <?= e($activeManifest->nativeName) ?> (<?= e(strtoupper($templateLocale)) ?>)</span>
            <?php if ($template->isMandatory()): ?>
                <span class="badge badge-info"><?= svg_icon('lock') ?> <?= _e('emails.admin.templates.mandatory_badge_long') ?></span>
            <?php endif; ?>
        </div>

        <div class="page-toolbar-right action-group">
            <form method="GET"
                  action="<?= safe_href('/admin/mail/templates/' . rawurlencode($template->value) . '/edit') ?>"
                  class="adm-mail-template-scope-form">
                <?php if ($serviceCenterId !== null): ?>
                    <input type="hidden" name="sc" value="<?= (int) $serviceCenterId ?>">
                <?php endif; ?>
                <label for="tpl-edit-locale" class="adm-mail-template-scope-label"><?= _e('emails.admin.templates.locale_label') ?></label>
                <select name="locale" id="tpl-edit-locale" class="form-control form-control-sm" data-submit-on-change="true">
                    <?php foreach ($availableTemplateLocales as $locCode => $manifest): ?>
                        <option value="<?= e($locCode) ?>" <?= $templateLocale === $locCode ? 'selected' : '' ?>>
                            <?= e($manifest->nativeName) ?> (<?= e(strtoupper($locCode)) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if ($canEditScope && $hasDirectRecord): ?>
                <form method="POST"
                      action="/admin/mail/templates/<?= e(rawurlencode($template->value)) ?>/reset"
                      data-confirm="<?= $serviceCenter !== null
                          ? _e('emails.admin.templates.edit_confirm_reset_center', ['locale' => strtoupper($templateLocale)])
                          : _e('emails.admin.templates.edit_confirm_reset_global', ['locale' => strtoupper($templateLocale)]) ?>">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <input type="hidden" name="locale" value="<?= e($templateLocale) ?>">
                    <?php if ($serviceCenterId !== null): ?>
                        <input type="hidden" name="service_center_id" value="<?= (int) $serviceCenterId ?>">
                    <?php endif; ?>
                    <button type="submit" class="btn btn-outline btn-sm">
                        <?= svg_icon('rotate-ccw') ?>
                        <?= $serviceCenter !== null ? _e('emails.admin.templates.edit_btn_reset_center') : _e('emails.admin.templates.edit_btn_reset_global') ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="adm-mail-template-grid">
        <div class="adm-mail-template-main">
            <form method="POST" action="/admin/mail/templates/<?= e(rawurlencode($template->value)) ?>">
                <?= \App\Core\Csrf::tokenField() ?>
                <input type="hidden" name="locale" value="<?= e($templateLocale) ?>">
                <?php if ($serviceCenterId !== null): ?>
                    <input type="hidden" name="service_center_id" value="<?= (int) $serviceCenterId ?>">
                <?php endif; ?>

                <div class="card mb-lg">
                    <div class="card-header">
                        <h2><?= _e('emails.admin.templates.edit_card_title') ?></h2>
                        <div class="action-group">
                            <?php if ($source === 'center_override'): ?>
                                <span class="badge badge-info"><?= _e('emails.admin.templates.source_center_long') ?></span>
                            <?php elseif ($source === 'global_custom'): ?>
                                <span class="badge badge-success"><?= _e('emails.admin.templates.source_global') ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= _e('emails.admin.templates.source_default') ?></span>
                            <?php endif; ?>
                            <?php if ($resolvedLocale !== $templateLocale): ?>
                                <span class="badge badge-warning"><?= _e('emails.admin.templates.fallback_badge', ['locale' => strtoupper($resolvedLocale)]) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <p class="text-muted mt-none"><?= e($template->description()) ?></p>

                        <div class="form-group">
                            <label class="adm-mail-check-label">
                                <input type="checkbox"
                                       name="is_active"
                                       value="1"
                                       <?= $isActive ? 'checked' : '' ?>
                                       <?= ($template->isMandatory() || !$canEditScope) ? 'disabled' : '' ?>>
                                <span>
                                    <?php if ($template->isMandatory()): ?>
                                        <?= _e('emails.admin.templates.edit_mandatory_label') ?>
                                    <?php else: ?>
                                        <?= _e('emails.admin.templates.edit_active_label') ?>
                                    <?php endif; ?>
                                </span>
                            </label>
                        </div>

                        <div class="form-group">
                            <label for="tpl-subject"><?= _e('emails.admin.templates.edit_subject_label') ?></label>
                            <input type="text"
                                   name="subject_template"
                                   id="tpl-subject"
                                   class="form-control text-mono"
                                   maxlength="255"
                                   required
                                   data-placeholder-target
                                   <?= !$canEditScope ? 'readonly' : '' ?>
                                   value="<?= e((string) ($resolved['subjectTemplate'] ?? '')) ?>">
                        </div>

                        <div class="form-group mb-none">
                            <label for="tpl-body"><?= _e('emails.admin.templates.edit_body_label') ?></label>
                            <textarea name="body_template"
                                      id="tpl-body"
                                      class="form-control text-mono adm-mail-template-textarea"
                                      rows="16"
                                      required
                                      data-placeholder-target
                                      <?= !$canEditScope ? 'readonly' : '' ?>><?= e((string) ($resolved['bodyTemplate'] ?? '')) ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="form-actions-end">
                    <a href="<?= safe_href($backUrl) ?>" class="btn btn-secondary"><?= _e('emails.admin.templates.edit_btn_cancel') ?></a>
                    <?php if ($canEditScope): ?>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('save') ?> <?= _e('emails.admin.templates.edit_btn_save') ?>
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <aside class="adm-mail-template-sidebar">
            <div class="card mb-lg">
                <div class="card-header">
                    <h2><?= _e('emails.admin.templates.placeholders_title') ?></h2>
                </div>
                <div class="card-body">
                    <p class="text-muted adm-mail-template-hint">
                        <?= _e('emails.admin.templates.placeholders_hint') ?>
                    </p>

                    <div class="adm-mail-chip-list">
                        <?php foreach ($simplePlaceholders as $ph): ?>
                            <button type="button"
                                    class="adm-mail-placeholder-chip"
                                    data-insert-placeholder="<?= e($ph['token']) ?>"
                                    <?= !$canEditScope ? 'disabled' : '' ?>>
                                <code class="adm-mail-chip-token"><?= e($ph['token']) ?></code>
                                <span class="adm-mail-chip-label"><?= e($ph['label']) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($blockPlaceholders !== []): ?>
                        <h3 class="adm-mail-sidebar-subheading"><?= _e('emails.admin.templates.blocks_title') ?></h3>
                        <p class="text-muted adm-mail-template-hint">
                            <?= _e('emails.admin.templates.blocks_hint_prefix') ?> <code>{#key}</code> <?= _e('emails.admin.templates.blocks_hint_middle') ?> <code>{/key}</code> <?= _e('emails.admin.templates.blocks_hint_suffix') ?>
                        </p>
                        <div class="adm-mail-chip-list">
                            <?php foreach ($blockPlaceholders as $ph): ?>
                                <button type="button"
                                        class="adm-mail-placeholder-chip"
                                        data-insert-placeholder="<?= e($ph['token']) ?>"
                                        <?= !$canEditScope ? 'disabled' : '' ?>>
                                    <code class="adm-mail-chip-token">{#<?= e(str_replace('_block', '', $ph['key'])) ?>}...</code>
                                    <span class="adm-mail-chip-label"><?= e($ph['label']) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </aside>
    </div>
</div>
