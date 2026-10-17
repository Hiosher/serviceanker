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

        <div class="nav-section">ITIL Ticketing &amp; Service</div>
        <a href="/tickets" class="nav-link <?= $currentPath === '/tickets' ? 'active' : '' ?>">
            <span>🎫</span> Ticket-Übersicht
        </a>
        <?php if (\App\Core\Session::hasPermission('ticket.create') && \App\Core\Session::get('role_slug') !== 'revisor'): ?>
            <a href="/tickets/create-incident" class="nav-link <?= $currentPath === '/tickets/create-incident' ? 'active' : '' ?>">
                <span>🚨</span> Störung melden (Incident)
            </a>
            <a href="/tickets/create-request" class="nav-link <?= $currentPath === '/tickets/create-request' ? 'active' : '' ?>">
                <span>🛒</span> Service-Katalog (Request)
            </a>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('audit.view')): ?>
            <div class="nav-section">Governance &amp; Revision</div>
            <a href="/audit" class="nav-link <?= str_starts_with($currentPath, '/audit') ? 'active' : '' ?>">
                <span>🛡️</span> Audit-Trail
            </a>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('system.settings') || \App\Core\Session::hasPermission('sla.override') || \App\Core\Session::hasPermission('audit.view')): ?>
            <div class="nav-section">ITIL Automatisierung</div>
            <a href="/admin/sla" class="nav-link <?= str_starts_with($currentPath, '/admin/sla') ? 'active' : '' ?>">
                <span>⏱️</span> SLA, Matrix &amp; Workflows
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
        <small>Meilenstein 3 &bull; ITIL-Logik &amp; Automatisierung</small>
    </div>
</aside>
