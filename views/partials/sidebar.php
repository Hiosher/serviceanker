<?php
declare(strict_types=1);
/**
 * Hauptnavigation (Sidebar).
 * Sämtliche Modul- und RBAC-Bedingungen werden zentral vorbereitet (F-054).
 *
 * @var list<\App\DTOs\Navigation\NavigationGroupDto>|null $navigationGroups
 */
$_resolvedNavGroups      = $navigationGroups ?? navigation_groups();
$_brandAppName           = (string) ($brandAppName ?? 'ServiceAnker');
$_brandLogoDisplay       = (string) ($brandLogoDisplay ?? 'logo_and_title');
$_brandLogoLightUrl      = (string) ($brandLogoLightUrl ?? '');
$_brandLogoDarkUrl       = (string) ($brandLogoDarkUrl ?? '');
$_brandFaviconUrl        = (string) ($brandFaviconUrl ?? '/assets/favicon.svg');
$_brandHasCustomLight    = (bool) ($brandHasCustomLogoLight ?? ($_brandLogoLightUrl !== ''));
$_brandHasCustomDark     = (bool) ($brandHasCustomLogoDark ?? ($_brandLogoDarkUrl !== ''));
$_brandHasCustomFavicon  = (bool) ($brandHasCustomFavicon ?? false);
$_brandHasAnyLogo        = $_brandHasCustomLight || $_brandHasCustomDark;
$_brandIsLogoOnly        = $_brandHasAnyLogo && $_brandLogoDisplay === 'logo_only';
?>
<aside class="app-sidebar" id="app-sidebar">
    <div class="sidebar-brand<?= $_brandIsLogoOnly ? ' is-logo-only' : '' ?>">
        <a href="/" class="brand-link" title="<?= e($_brandAppName) ?>">
            <?php if ($_brandHasAnyLogo): ?>
                <span class="brand-logo-expanded">
                    <?php if ($_brandHasCustomLight && $_brandHasCustomDark): ?>
                        <img src="<?= e($_brandLogoLightUrl) ?>" alt="<?= e($_brandAppName) ?>" class="brand-logo-img brand-logo-for-light-sidebar">
                        <img src="<?= e($_brandLogoDarkUrl) ?>" alt="<?= e($_brandAppName) ?>" class="brand-logo-img brand-logo-for-dark-sidebar">
                    <?php else: ?>
                        <img src="<?= e($_brandHasCustomDark ? $_brandLogoDarkUrl : $_brandLogoLightUrl) ?>" alt="<?= e($_brandAppName) ?>" class="brand-logo-img">
                    <?php endif; ?>
                </span>
                <span class="brand-logo-collapsed" aria-hidden="true">
                    <?php if ($_brandHasCustomFavicon): ?>
                        <img src="<?= e($_brandFaviconUrl) ?>" alt="" class="brand-collapsed-favicon">
                    <?php else: ?>
                        <span class="brand-icon"><?= svg_icon('anchor') ?></span>
                    <?php endif; ?>
                </span>
            <?php else: ?>
                <span class="brand-icon"><?= svg_icon('anchor') ?></span>
            <?php endif; ?>
            <div class="brand-text<?= $_brandIsLogoOnly ? ' sr-only' : '' ?>">
                <div class="brand-name"><?= e($_brandAppName) ?></div>
            </div>
        </a>
        <button type="button" class="sidebar-toggle-btn" id="sidebar-toggle-btn" aria-label="<?= _e('navigation.sidebar_collapse_aria') ?>" title="<?= _e('navigation.sidebar_collapse_title') ?>">
            <?= svg_icon('panel-left') ?>
        </button>
    </div>
    <nav class="sidebar-nav">
        <?php foreach ($_resolvedNavGroups as $navGroup): ?>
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
                        <a href="<?= e($navItem->href) ?>" class="nav-link <?= $navItem->isActive ? 'active' : '' ?>">
                            <span class="nav-link-label"><?= e($navItem->label) ?></span>
                            <?php if ($navItem->badgeCount !== null && $navItem->badgeCount > 0): ?>
                                <span class="badge badge-warning nav-link-badge" title="<?= e($navItem->badgeTitle ?? __('navigation.pending_dual_control_title', ['count' => $navItem->badgeCount])) ?>">
                                    <?= (int) $navItem->badgeCount ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </nav>

    <?php if (has_visible_documentation()): ?>
        <div class="sidebar-footer">
            <a href="/documentation" class="sidebar-footer-link" title="<?= _e('navigation.documentation_footer') ?>">
                <span class="sidebar-footer-icon" aria-hidden="true"><?= svg_icon('book-open') ?></span>
                <span class="sidebar-footer-text"><?= _e('navigation.documentation_footer') ?></span>
            </a>
        </div>
    <?php endif; ?>
</aside>
