<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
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
        <?php if (\App\Core\Session::hasPermission('ticket.create') && $roleSlug !== 'revisor'): ?>
            <a href="/tickets/create-incident" class="nav-link <?= $currentPath === '/tickets/create-incident' ? 'active' : '' ?>">
                <span>🚨</span> Störung melden (Incident)
            </a>
            <a href="/tickets/create-request" class="nav-link <?= $currentPath === '/tickets/create-request' ? 'active' : '' ?>">
                <span>🛒</span> Service-Katalog (Request)
            </a>
            <a href="/tickets/create-change" class="nav-link <?= $currentPath === '/tickets/create-change' ? 'active' : '' ?>">
                <span>🔄</span> Change Request (RFC)
            </a>
        <?php endif; ?>

        <div class="nav-section">Wissensmanagement &amp; CMDB</div>
        <a href="/kb" class="nav-link <?= str_starts_with($currentPath, '/kb') ? 'active' : '' ?>">
            <span>📚</span> Wissensdatenbank (KB)
        </a>
        <a href="/cmdb" class="nav-link <?= str_starts_with($currentPath, '/cmdb') ? 'active' : '' ?>">
            <span>🗄️</span> CMDB &amp; Configuration Items
        </a>

        <?php if (\App\Core\Session::hasPermission('audit.view')): ?>
            <div class="nav-section">Reporting &amp; Revision</div>
            <a href="/reports" class="nav-link <?= str_starts_with($currentPath, '/reports') ? 'active' : '' ?>">
                <span>📈</span> KPI &amp; Berichte
            </a>
            <a href="/revisor" class="nav-link <?= str_starts_with($currentPath, '/revisor') ? 'active' : '' ?>">
                <span>🛡️</span> Revisor-Cockpit
            </a>
            <a href="/audit" class="nav-link <?= $currentPath === '/audit' ? 'active' : '' ?>">
                <span>📜</span> Audit-Trail
            </a>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('system.settings') || \App\Core\Session::hasPermission('sla.override') || \App\Core\Session::hasPermission('template.view') || \App\Core\Session::hasPermission('template.manage')): ?>
            <div class="nav-section">ITIL Automatisierung</div>
            <?php if (\App\Core\Session::hasPermission('system.settings') || \App\Core\Session::hasPermission('sla.override')): ?>
                <a href="/admin/sla" class="nav-link <?= str_starts_with($currentPath, '/admin/sla') ? 'active' : '' ?>">
                    <span>⏱️</span> SLA, Matrix &amp; Workflows
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('template.view') || \App\Core\Session::hasPermission('template.manage') || \App\Core\Session::hasPermission('system.settings')): ?>
                <a href="/admin/templates" class="nav-link <?= str_starts_with($currentPath, '/admin/templates') ? 'active' : '' ?>">
                    <span>📋</span> Vorlagen &amp; Katalog
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('user.view') || \App\Core\Session::hasPermission('system.settings') || \App\Core\Session::hasPermission('template.view') || \App\Core\Session::hasPermission('template.manage') || \App\Core\Session::hasPermission('service_center.manage')): ?>
            <div class="nav-section">Administration</div>
            <?php if (\App\Core\Session::hasPermission('service_center.manage')): ?>
                <a href="/admin/service-centers" class="nav-link <?= str_starts_with($currentPath, '/admin/service-centers') ? 'active' : '' ?>">
                    <span>🏢</span> Service-Center (ESM)
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('user.view')): ?>
                <a href="/admin/users" class="nav-link <?= str_starts_with($currentPath, '/admin/users') ? 'active' : '' ?>">
                    <span>👥</span> Benutzer
                </a>
                <a href="/admin/roles" class="nav-link <?= str_starts_with($currentPath, '/admin/roles') ? 'active' : '' ?>">
                    <span>🛡️</span> Rollen &amp; Berechtigungen
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('ldap.view') || \App\Core\Session::hasPermission('ldap.manage')): ?>
                <a href="/admin/ldap" class="nav-link <?= str_starts_with($currentPath, '/admin/ldap') ? 'active' : '' ?>">
                    <span>🔑</span> Verzeichnisdienst (LDAP)
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('mail_account.view') || \App\Core\Session::hasPermission('mail_account.manage')): ?>
                <a href="/admin/mail-accounts" class="nav-link <?= str_starts_with($currentPath, '/admin/mail-accounts') ? 'active' : '' ?>">
                    <span>✉️</span> E-Mail-Postfächer
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('mail.manage')): ?>
                <a href="/admin/mail" class="nav-link <?= $currentPath === '/admin/mail' || str_starts_with($currentPath, '/admin/mail/center-profiles') || str_starts_with($currentPath, '/admin/mail/settings') ? 'active' : '' ?>">
                    <span>⚙️</span> Mail-Administration
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('mail_monitor.view')): ?>
                <a href="/admin/mail/monitor" class="nav-link <?= str_starts_with($currentPath, '/admin/mail/monitor') ? 'active' : '' ?>">
                    <span>📊</span> Mail-Monitor &amp; Queue
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('system.settings')): ?>
                <a href="/admin/gdpr" class="nav-link <?= str_starts_with($currentPath, '/admin/gdpr') ? 'active' : '' ?>">
                    <span>🔒</span> DSGVO &amp; Bereinigung
                </a>
            <?php endif; ?>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <small>ServiceAnker &bull; ITIL v4 Enterprise Suite</small>
    </div>
</aside>
