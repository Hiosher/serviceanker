<?php
/**
 * @var \App\Enums\SystemModule $module
 * @var bool $isAdmin
 */
?>
<div class="content-container" style="max-width: 680px; margin: 3rem auto; padding: 0 1rem;">
    <div class="card" style="text-align: center; padding: 2.5rem 2rem;">
        <div style="display: inline-flex; align-items: center; justify-content: center; width: 64px; height: 64px; border-radius: 50%; background: var(--bg-hover, #f1f5f9); color: var(--text-muted, #64748b); margin-bottom: 1.5rem;">
            <?= svg_icon($module->icon(), 'width: 32px; height: 32px;') ?>
        </div>

        <h1 style="font-size: 1.5rem; font-weight: 600; margin-bottom: 0.75rem; color: var(--text-main, #0f172a);">
            Funktion nicht aktiviert
        </h1>

        <p style="font-size: 1.05rem; color: var(--text-secondary, #475569); margin-bottom: 1rem;">
            Das Modul <strong><?= e($module->label()) ?></strong> ist in Ihrer ServiceAnker-Instanz derzeit nicht aktiviert.
        </p>

        <p style="color: var(--text-muted, #64748b); font-size: 0.925rem; line-height: 1.5; margin-bottom: 2rem;">
            <?= e($module->description()) ?><br>
            Wenn Sie Zugriff auf diese Funktion benötigen, wenden Sie sich bitte an Ihren zuständigen Systemadministrator.
        </p>

        <?php if ($isAdmin): ?>
            <div style="background: var(--bg-subtle, #f8fafc); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--radius, 6px); padding: 1rem; margin-bottom: 1.5rem; text-align: left;">
                <div style="font-weight: 600; font-size: 0.875rem; color: var(--text-main, #0f172a); margin-bottom: 0.25rem;">
                    Hinweis für Administratoren
                </div>
                <div style="font-size: 0.85rem; color: var(--text-muted, #64748b);">
                    Sie können dieses Modul in den Systemeinstellungen unter <strong>Module &amp; Funktionen</strong> aktivieren. Die Aktivierung unterliegt dem technischen Vier-Augen-Prinzip.
                </div>
                <div style="margin-top: 0.75rem;">
                    <a href="/admin/settings?tab=modules" class="btn btn-secondary btn-sm">
                        Zur Modulverwaltung
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <div style="display: flex; gap: 0.75rem; justify-content: center;">
            <a href="/" class="btn btn-primary">
                <?= svg_icon('arrow-left') ?> Zurück zur Startseite
            </a>
        </div>
    </div>
</div>
