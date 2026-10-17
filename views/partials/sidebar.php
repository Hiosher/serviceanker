<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
?>
<aside class="app-sidebar">
    <div class="sidebar-brand">
        <span class="brand-icon">⚓</span>
        <div>
            <div class="brand-name">ServiceAnker</div>
            <div class="brand-sub">ITIL v4 ITSM Suite</div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">Übersicht</div>
        <a href="/" class="nav-link <?= $currentPath === '/' ? 'active' : '' ?>">
            <span>📊</span> Dashboard
        </a>

        <?php if (\App\Core\Session::hasPermission('audit.view')): ?>
            <div class="nav-section">Governance &amp; Revision</div>
            <a href="/audit" class="nav-link <?= str_starts_with($currentPath, '/audit') ? 'active' : '' ?>">
                <span>🛡️</span> Audit-Trail
            </a>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('user.view')): ?>
            <div class="nav-section">Administration</div>
            <a href="/admin/users" class="nav-link <?= str_starts_with($currentPath, '/admin/users') ? 'active' : '' ?>">
                <span>👥</span> Benutzer &amp; RBAC
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <small>Meilenstein 1 &bull; Core &amp; RBAC</small>
    </div>
</aside>
