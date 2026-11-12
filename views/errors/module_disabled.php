<?php
/**
 * @var \App\Enums\SystemModule $module
 * @var bool $isAdmin
 */
$isLoggedIn = \App\Core\Session::has('user_id');
?>
<div class="module-disabled-wrap">
    <div class="card text-center">
        <div class="module-disabled-icon">
            <?= svg_icon($module->icon(), ['style' => 'width: 32px; height: 32px;']) ?>
        </div>

        <?php if ($isLoggedIn): ?>
            <h2 class="mb-xs">Funktion nicht aktiviert</h2>
        <?php else: ?>
            <h1 class="guest-feedback-title">Funktion nicht aktiviert</h1>
        <?php endif; ?>

        <p class="text-muted mb-sm">
            Das Modul <strong><?= e($module->label()) ?></strong> ist in deiner ServiceAnker-Instanz derzeit nicht aktiviert.
        </p>

        <p class="small text-muted mb-lg">
            <?= e($module->description()) ?><br>
            Wenn du Zugriff auf diese Funktion benötigst, wende dich bitte an deinen zuständigen Systemadministrator.
        </p>

        <?php if ($isAdmin): ?>
            <div class="module-disabled-admin-box">
                <div class="fw-bold small mb-xs">
                    Hinweis für Administratoren
                </div>
                <div class="small text-muted">
                    Du kannst dieses Modul in den Systemeinstellungen unter <strong>Module &amp; Funktionen</strong> aktivieren. Die Aktivierung unterliegt dem technischen Vier-Augen-Prinzip.
                </div>
                <div class="mt-sm">
                    <a href="/admin/settings?tab=modules" class="btn btn-secondary btn-sm">
                        Zur Modulverwaltung
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <div class="d-flex gap-xs justify-center">
            <a href="/" class="btn btn-primary">
                <?= svg_icon('arrow-left') ?> Zurück zur Startseite
            </a>
        </div>
    </div>
</div>
