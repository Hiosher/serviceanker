<?php
/**
 * @var string $content
 * @var string|null $pageTitle
 */
$currentUser = (array) \App\Core\Session::get('user', []);
$currentRole = (string) \App\Core\Session::get('role_slug', 'guest');
$rawTitle = (string) ($pageTitle ?? 'ServiceAnker');
$locationTitle = trim(explode(' – ', $rawTitle)[0]);
if ($locationTitle === 'Dashboard') {
    $locationTitle = 'Startseite';
}
$baseDirForFlag = dirname(__DIR__, 2);
$isMaintenanceActive = file_exists($baseDirForFlag . '/storage/maintenance.flag')
    || file_exists($baseDirForFlag . '/app/storage/maintenance.flag');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    <title><?= e($pageTitle ?? 'ServiceAnker') ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="stylesheet" href="/assets/css/main.css?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/css/main.css') ? filemtime(dirname(__DIR__, 2) . '/public/assets/css/main.css') : '1' ?>">
    <link rel="stylesheet" href="/assets/css/components.css?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/css/components.css') ? filemtime(dirname(__DIR__, 2) . '/public/assets/css/components.css') : '1' ?>">
</head>
<body class="layout-app" id="app-layout">
    <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
    <?php require dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-location">
                <button type="button" class="topbar-icon-btn sidebar-toggle-btn" id="sidebar-toggle-topbar" aria-label="Navigation ein-/ausblenden" title="Navigation umschalten">
                    <?= svg_icon('panel-left') ?>
                </button>
                <h1 class="topbar-title-text"><?= e($locationTitle) ?></h1>
                <?php if ($currentRole === 'revisor'): ?>
                    <span class="badge badge-revisor" title="Nur Lesezugriff">
                        <?= svg_icon('lock') ?> Prüfmodus (nur Lesen)
                    </span>
                <?php endif; ?>
            </div>

            <div class="topbar-actions">
                <a href="/kb" class="topbar-icon-btn" title="Hilfe &amp; Wissensdatenbank" aria-label="Hilfe">
                    <?= svg_icon('help-circle') ?>
                </a>

                <div class="topbar-dropdown" id="user-menu-container">
                    <button type="button" class="topbar-avatar-btn" id="user-menu-toggle" aria-haspopup="true" aria-expanded="false" title="Benutzerkonto: <?= e($currentUser['full_name'] ?? 'Benutzer') ?>">
                        <span class="avatar-icon"><?= svg_icon('user') ?></span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end" id="user-dropdown-menu" role="menu">
                        <div class="dropdown-user-header">
                            <strong class="dropdown-user-name"><?= e($currentUser['full_name'] ?? 'Unbekannt') ?></strong>
                            <span class="dropdown-user-role"><?= e($currentUser['role_label'] ?? $currentRole) ?></span>
                        </div>
                        <div class="dropdown-divider"></div>
                        <a href="/profile" class="dropdown-item" role="menuitem">
                            <?= svg_icon('user') ?>
                            <span>Mein Profil &amp; Kennwort</span>
                        </a>
                        <div class="dropdown-divider"></div>
                        <form method="post" action="/logout" class="dropdown-logout-form">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <button type="submit" class="dropdown-item dropdown-item-danger" role="menuitem">
                                <?= svg_icon('ban') ?>
                                <span>Abmelden</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <?php if ($isMaintenanceActive): ?>
            <div id="global-maintenance-banner" style="background:#fef3c7;border-bottom:2px solid #f59e0b;color:#92400e;padding:0.65rem 1.5rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;font-size:0.9rem;">
                <div style="display:flex;align-items:center;gap:0.6rem;">
                    <?= svg_icon('warning', ['style' => 'width:18px;height:18px;color:#d97706;flex-shrink:0;']) ?>
                    <span>
                        <strong>Wartungsmodus aktiv</strong> (<code>/storage/maintenance.flag</code> gesetzt) – Alle regulären Benutzer werden auf die Wartungsseite umgeleitet und Hintergrund-Worker sind pausiert.
                    </span>
                </div>
                <a href="/admin/settings?tab=maintenance" class="btn btn-sm" style="background:#d97706;color:#ffffff;border:none;font-weight:600;padding:0.3rem 0.75rem;border-radius:4px;text-decoration:none;">
                    Wartungsmodus verwalten &rarr;
                </a>
            </div>
        <?php endif; ?>

        <div class="app-scroll-area">
            <main class="app-content">
                <?php require dirname(__DIR__) . '/partials/flash_messages.php'; ?>
                <?= $content ?>
            </main>
        </div>
    </div>

    <script type="module" src="/assets/js/app.js?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/js/app.js') ? filemtime(dirname(__DIR__, 2) . '/public/assets/js/app.js') : '1' ?>"></script>
</body>
</html>
