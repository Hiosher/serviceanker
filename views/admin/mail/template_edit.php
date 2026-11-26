<?php
declare(strict_types=1);

/**
 * @var \App\Enums\SystemEmailTemplate $template
 * @var array<string, mixed> $resolved
 * @var ?int $serviceCenterId
 * @var ?\App\Models\ServiceCenter $serviceCenter
 * @var bool $canEditScope
 * @var list<array{key: string, token: string, label: string, isBlock: bool}> $placeholders
 */

$backUrl = '/admin/mail?tab=templates' . ($serviceCenterId !== null ? '&tpl_sc=' . (int) $serviceCenterId : '');
$source  = (string) ($resolved['source'] ?? 'system_default');
$hasDirectRecord = (bool) ($resolved['hasDirectRecord'] ?? false);
$isActive = (bool) ($resolved['isActive'] ?? true);

$simplePlaceholders = array_values(array_filter($placeholders, static fn(array $p): bool => !$p['isBlock']));
$blockPlaceholders  = array_values(array_filter($placeholders, static fn(array $p): bool => $p['isBlock']));
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="adm-mail-page-header">
        <div class="adm-mail-page-title-group">
            <a href="<?= e($backUrl) ?>" class="adm-mail-back-link">
                <?= svg_icon('arrow-left') ?> Zurück
            </a>
            <code class="adm-mail-template-key"><?= e($template->value) ?></code>
            <?php if ($serviceCenter !== null): ?>
                <span class="badge badge-info">Service-Center: <?= e($serviceCenter->name) ?></span>
            <?php else: ?>
                <span class="badge badge-neutral">Global</span>
            <?php endif; ?>
            <?php if ($template->isMandatory()): ?>
                <span class="badge badge-info"><?= svg_icon('lock') ?> Pflicht-Mail</span>
            <?php endif; ?>
        </div>

        <?php if ($canEditScope && $hasDirectRecord): ?>
            <form method="POST"
                  action="/admin/mail/templates/<?= e(rawurlencode($template->value)) ?>/reset"
                  data-confirm="<?= e($serviceCenter !== null ? 'Möchtest du die Service-Center-Überschreibung wirklich entfernen? Danach gilt wieder die globale Vorlage.' : 'Möchtest du diese Vorlage wirklich auf den Systemstandard zurücksetzen?') ?>">
                <?= \App\Core\Csrf::tokenField() ?>
                <?php if ($serviceCenterId !== null): ?>
                    <input type="hidden" name="service_center_id" value="<?= (int) $serviceCenterId ?>">
                <?php endif; ?>
                <button type="submit" class="btn btn-outline btn-sm">
                    <?= svg_icon('rotate-ccw') ?>
                    <?= $serviceCenter !== null ? 'Überschreibung entfernen' : 'Auf Systemstandard zurücksetzen' ?>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="adm-mail-template-grid">
        <div class="adm-mail-template-main">
            <form method="POST" action="/admin/mail/templates/<?= e(rawurlencode($template->value)) ?>">
                <?= \App\Core\Csrf::tokenField() ?>
                <?php if ($serviceCenterId !== null): ?>
                    <input type="hidden" name="service_center_id" value="<?= (int) $serviceCenterId ?>">
                <?php endif; ?>

                <div class="card mb-lg">
                    <div class="card-header">
                        <h2>Vorlageninhalt</h2>
                        <?php if ($source === 'center_override'): ?>
                            <span class="badge badge-info">Service-Center-Überschreibung</span>
                        <?php elseif ($source === 'global_custom'): ?>
                            <span class="badge badge-success">Global angepasst</span>
                        <?php else: ?>
                            <span class="badge badge-neutral">Systemstandard</span>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <p class="text-muted mt-0"><?= e($template->description()) ?></p>

                        <div class="form-group">
                            <label class="adm-mail-check-label">
                                <input type="checkbox"
                                       name="is_active"
                                       value="1"
                                       <?= $isActive ? 'checked' : '' ?>
                                       <?= ($template->isMandatory() || !$canEditScope) ? 'disabled' : '' ?>>
                                <span>
                                    <?php if ($template->isMandatory()): ?>
                                        Automatischer Versand aktiv (Sicherheits-Pflichtmail, nicht deaktivierbar)
                                    <?php else: ?>
                                        Automatischer E-Mail-Versand für dieses Ereignis aktiv
                                    <?php endif; ?>
                                </span>
                            </label>
                        </div>

                        <div class="form-group">
                            <label for="tpl-subject">Betreff *</label>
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

                        <div class="form-group mb-0">
                            <label for="tpl-body">Textkörper (Plain-Text) *</label>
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
                    <a href="<?= e($backUrl) ?>" class="btn btn-secondary">Abbrechen</a>
                    <?php if ($canEditScope): ?>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('save') ?> Vorlage speichern
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <aside class="adm-mail-template-sidebar">
            <div class="card mb-lg">
                <div class="card-header">
                    <h2>Platzhalter</h2>
                </div>
                <div class="card-body">
                    <p class="text-muted adm-mail-template-hint">
                        Klicke auf einen Platzhalter, um ihn an der aktuellen Cursor-Position im Betreff oder Textkörper einzufügen.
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
                        <h3 class="adm-mail-sidebar-subheading">Optionale Blöcke</h3>
                        <p class="text-muted adm-mail-template-hint">
                            Inhalte zwischen <code>{#key}</code> und <code>{/key}</code> werden nur ausgegeben, wenn ein Wert vorhanden ist.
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
