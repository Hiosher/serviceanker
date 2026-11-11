<?php
/**
 * Hauptnavigation (Sidebar).
 * Sämtliche Modul- und RBAC-Bedingungen liegen zentral im NavigationService (F-054),
 * der auch das Startseiten-Widget „Navigation & Schnellzugriff“ speist.
 */
$navigationGroups = (new \App\Services\NavigationService())->buildForCurrentRequest();
?>
<aside class="app-sidebar" id="app-sidebar">
    <div class="sidebar-brand">
        <a href="/" class="brand-link" style="display:flex;align-items:center;gap:0.75rem;text-decoration:none;color:inherit;">
            <span class="brand-icon"><?= svg_icon('anchor') ?></span>
            <div class="brand-text">
                <div class="brand-name">ServiceAnker</div>
            </div>
        </a>
        <button type="button" class="sidebar-toggle-btn" id="sidebar-toggle-btn" aria-label="Sidebar einklappen" title="Navigation verkleinern">
            <?= svg_icon('panel-left') ?>
        </button>
    </div>
    <nav class="sidebar-nav">
        <?php foreach ($navigationGroups as $navGroup): ?>
            <?php if ($navGroup->items === []) { continue; } ?>
            <details class="nav-group" data-nav-id="<?= e($navGroup->id) ?>" <?= $navGroup->isOpen ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon($navGroup->icon) ?></span>
                        <span><?= e($navGroup->title) ?></span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <?php foreach ($navGroup->items as $navItem): ?>
                        <a href="<?= e($navItem->href) ?>" class="nav-link <?= $navItem->isActive ? 'active' : '' ?>"><?= e($navItem->label) ?></a>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="/documentation" class="sidebar-footer-link" title="ServiceAnker Dokumentation">
            <span class="sidebar-footer-icon" aria-hidden="true"><?= svg_icon('book-open', ['style' => 'width:16px;height:16px;']) ?></span>
            <span class="sidebar-footer-text">ServiceAnker Dokumentation</span>
        </a>
    </div>
</aside>
<script>
(function () {
    var layout = document.getElementById('app-layout') || document.querySelector('.layout-app');
    if (layout && window.innerWidth > 768) {
        try {
            var collapsed = localStorage.getItem('serviceanker_sidebar_collapsed');
            if (collapsed === 'true') {
                layout.classList.add('sidebar-collapsed');
            } else if (collapsed === 'false') {
                layout.classList.remove('sidebar-collapsed');
            }
        } catch (e) {}
    }
    var groups = document.querySelectorAll('#app-sidebar .nav-group');
    for (var i = 0; i < groups.length; i++) {
        var group = groups[i];
        var hasActive = Boolean(group.querySelector('.nav-link.active'));
        if (hasActive) {
            group.classList.add('has-active-link');
            group.open = true;
        }
        var navId = group.getAttribute('data-nav-id');
        if (navId) {
            try {
                var savedState = sessionStorage.getItem('serviceanker_sidebar_' + navId);
                if (savedState === 'open') {
                    group.open = true;
                } else if (savedState === 'closed' && !hasActive) {
                    group.open = false;
                }
            } catch (e) {}
        }
    }
})();
</script>
