<?php
declare(strict_types=1);
/**
 * Startseiten-Widget „Navigation & Schnellzugriff“ (F-054).
 * Zeigt je Sidebar-Gruppe eine Kachel mit allen für den Benutzer verfügbaren Menüpunkten
 * (ohne „Startseite“).
 *
 * @var list<\App\DTOs\Navigation\NavigationGroupDto>|null $navigationTiles
 * @var list<\App\DTOs\Navigation\NavigationGroupDto>|null $navigationGroups
 */
$_resolvedNavTiles = $navigationTiles ?? navigation_dashboard_tiles($navigationGroups ?? null);
?>
<?php if ($_resolvedNavTiles !== []): ?>
<section class="portal-navigation mb-lg" aria-label="<?= _e('portal.dashboard.nav_tiles_aria') ?>">
    <div class="grid-nav-tiles">
        <?php foreach ($_resolvedNavTiles as $navTile): ?>
            <div class="nav-tile" data-nav-tile-id="<?= e($navTile->id) ?>">
                <div class="nav-tile-header">
                    <span class="nav-tile-icon" aria-hidden="true"><?= svg_icon($navTile->icon) ?></span>
                    <h3><?= e($navTile->title) ?></h3>
                </div>
                <ul class="nav-tile-links">
                    <?php foreach ($navTile->items as $navTileItem): ?>
                        <li><a href="<?= e($navTileItem->href) ?>"><?= e($navTileItem->label) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
