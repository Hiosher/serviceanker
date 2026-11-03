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
$isSidebarCollapsed = ($_COOKIE['serviceanker_sidebar_collapsed'] ?? '') === 'true';

$userId = (int) ($currentUser['id'] ?? \App\Core\Session::get('user_id', 0));
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$quickLinks = [];
$isCurrentPinned = false;
if ($userId > 0) {
    try {
        $container = \App\Core\Container::getInstance();
        if ($container->has(\App\Services\UserQuickLinkService::class) || class_exists(\App\Services\UserQuickLinkService::class)) {
            /** @var \App\Services\UserQuickLinkService $quickLinkService */
            $quickLinkService = $container->get(\App\Services\UserQuickLinkService::class);
            $quickLinks = $quickLinkService->getQuickLinks($userId);
            foreach ($quickLinks as $ql) {
                if ($ql->url === $currentPath) {
                    $isCurrentPinned = true;
                    break;
                }
            }
        }
    } catch (\Throwable) {
        $quickLinks = [];
    }
}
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
<body class="layout-app<?= $isSidebarCollapsed ? ' sidebar-collapsed' : '' ?>" id="app-layout">
    <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
    <?php require dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-location">
                <h1 class="topbar-title-text"><?= e($locationTitle) ?></h1>
                <?php if ($currentRole === 'revisor'): ?>
                    <span class="badge badge-revisor" title="Nur Lesezugriff">
                        <?= svg_icon('lock') ?> Prüfmodus (nur Lesen)
                    </span>
                <?php endif; ?>
                <?php if ($userId > 0): ?>
                    <button type="button" class="topbar-pin-btn<?= $isCurrentPinned ? ' is-pinned' : '' ?>" id="topbar-pin-current-btn" title="<?= $isCurrentPinned ? 'Aus Schnellzugriffen entfernen' : 'Aktuelle Ansicht als Schnellzugriff anheften' ?>" aria-label="Aktuelle Ansicht anheften" data-current-title="<?= e($locationTitle) ?>" data-current-url="<?= e($currentPath) ?>" data-is-pinned="<?= $isCurrentPinned ? '1' : '0' ?>">
                        <?= svg_icon('pin') ?>
                    </button>
                <?php endif; ?>
            </div>

            <div class="topbar-center">
                <button type="button" class="topbar-search-trigger" id="global-search-trigger" aria-label="Globale Suche öffnen (Strg + K)" title="Globale Suche (Strg + K)">
                    <span class="search-trigger-icon"><?= svg_icon('search') ?></span>
                    <span class="search-trigger-placeholder">Suchen...</span>
                    <kbd class="search-trigger-kbd"><abbr title="Strg">Ctrl</abbr> K</kbd>
                </button>

                <nav class="topbar-quick-links" id="topbar-quick-links-nav" aria-label="Persönliche Schnellzugriffe">
                    <?php foreach ($quickLinks as $link): ?>
                        <a href="<?= e($link->url) ?>" class="quick-link-chip<?= $currentPath === $link->url ? ' active' : '' ?>" title="<?= e($link->title) ?>">
                            <span class="chip-icon"><?= svg_icon($link->icon ?: 'bookmark') ?></span>
                            <span class="chip-title"><?= e($link->title) ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <?php if ($userId > 0): ?>
                    <button type="button" class="topbar-manage-links-btn" id="quick-links-manage-trigger" title="Schnellzugriffe verwalten" aria-label="Schnellzugriffe verwalten">
                        <?= svg_icon('plus') ?>
                    </button>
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

    <!-- Globale Suche (Spotlight Modal) -->
    <div class="modal-backdrop-spotlight" id="global-search-modal" role="dialog" aria-modal="true" aria-labelledby="global-search-input" style="display:none;">
        <div class="spotlight-card">
            <div class="spotlight-header">
                <span class="spotlight-search-icon"><?= svg_icon('search') ?></span>
                <input type="text" id="global-search-input" class="spotlight-input" placeholder="Tickets (#123), Assets, Wissen, Personen, Changes..." autocomplete="off" spellcheck="false">
                <button type="button" class="spotlight-close-btn" id="global-search-close-btn" title="Schließen (Esc)" aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <div class="spotlight-body" id="global-search-results">
                <div class="spotlight-hint">
                    Geben Sie mindestens 2 Zeichen ein, um Tickets, Assets, Wissen und Kontakte zu durchsuchen.
                </div>
            </div>
            <div class="spotlight-footer">
                <div class="spotlight-keys-guide">
                    <span><kbd class="mini-kbd">&uarr;</kbd> <kbd class="mini-kbd">&darr;</kbd> Navigieren</span>
                    <span><kbd class="mini-kbd">&crarr;</kbd> Öffnen</span>
                    <span><kbd class="mini-kbd">Esc</kbd> Schließen</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Schnellzugriffe verwalten Modal -->
    <div class="modal-backdrop-spotlight" id="quick-links-manage-modal" role="dialog" aria-modal="true" style="display:none;">
        <div class="quick-links-modal-card">
            <div class="modal-card-header">
                <div class="modal-title-wrap">
                    <span class="modal-title-icon"><?= svg_icon('pin') ?></span>
                    <h3 class="modal-title">Meine Schnellzugriffe</h3>
                </div>
                <button type="button" class="spotlight-close-btn" id="quick-links-modal-close" aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <div class="modal-card-body">
                <div class="quick-links-list" id="quick-links-manage-list">
                    <!-- Dynamisch via JavaScript befüllt -->
                </div>

                <div class="quick-links-add-form">
                    <h4 class="form-section-title">Schnellzugriff konfigurieren</h4>
                    <form id="quick-link-form" class="ql-form">
                        <input type="hidden" id="ql-id" name="id" value="">
                        <div class="ql-form-row">
                            <label for="ql-title">Name</label>
                            <input type="text" id="ql-title" name="title" class="form-control form-control-sm" placeholder="z. B. Meine offenen Tickets" maxlength="60" required>
                        </div>
                        <div class="ql-form-row">
                            <label for="ql-url">Pfad / URL (relativ)</label>
                            <input type="text" id="ql-url" name="url" class="form-control form-control-sm" placeholder="/tickets" maxlength="255" required>
                        </div>
                        <div class="ql-form-row">
                            <label for="ql-icon">Icon</label>
                            <select id="ql-icon" name="icon" class="form-control form-control-sm">
                                <option value="bookmark">Lesezeichen (Standard)</option>
                                <option value="ticket">Ticket</option>
                                <option value="server">Server / Asset</option>
                                <option value="book-open">Wissen / Dokumentation</option>
                                <option value="users">Benutzer / Team</option>
                                <option value="git-pull-request">Change</option>
                                <option value="alert-triangle">Problem / Störung</option>
                                <option value="shield">Sicherheit / IRM</option>
                                <option value="star">Favorit / Stern</option>
                                <option value="activity">Status / Aktivität</option>
                            </select>
                        </div>
                        <div class="ql-form-actions">
                            <button type="button" class="btn btn-secondary btn-sm" id="ql-cancel-edit-btn" style="display:none;">Abbrechen</button>
                            <button type="submit" class="btn btn-primary btn-sm" id="ql-submit-btn">Speichern</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script type="module" src="/assets/js/app.js?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/js/app.js') ? filemtime(dirname(__DIR__, 2) . '/public/assets/js/app.js') : '1' ?>"></script>
</body>
</html>
