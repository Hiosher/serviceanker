<?php
/**
 * Startseiten-Widget „Navigation & Schnellzugriff“ (F-054).
 * Zeigt je Sidebar-Gruppe eine Kachel mit allen für den Benutzer verfügbaren Menüpunkten
 * (ohne „Startseite“). Datenquelle ist ausschließlich der NavigationService.
 */
$navigationService = new \App\Services\NavigationService();
$navigationTiles   = $navigationService->filterForDashboard($navigationService->buildForCurrentRequest());
?>
<?php if ($navigationTiles !== []): ?>
<section class="portal-navigation mb-lg" aria-labelledby="navigation-tiles-heading">
    <div class="portal-section-header">
        <h2 id="navigation-tiles-heading">Navigation &amp; Schnellzugriff</h2>
    </div>

    <div class="grid-nav-tiles">
        <?php foreach ($navigationTiles as $navTile): ?>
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
