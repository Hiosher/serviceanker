<?php
declare(strict_types=1);

use App\Models\ServiceCenter;
use App\Models\TicketCategory;

/**
 * @var TicketCategory|null $category
 * @var list<ServiceCenter> $serviceCenters
 * @var string $title
 */

$isEdit = $category !== null;
$actionUrl = $isEdit ? '/admin/categories/' . (int) $category->id : '/admin/categories';
$csrfToken = \App\Core\Session::getCsrfToken();

$assignedCenterIds = $isEdit ? $category->serviceCenterIds : [];
$isGlobal = $isEdit ? $category->isGlobal : false;
$appliesToTickets = $isEdit ? $category->appliesToTickets : true;
$appliesToKb = $isEdit ? $category->appliesToKb : true;
$isActive = $isEdit ? $category->isActive : true;
$sortOrder = $isEdit ? $category->sortOrder : 0;
$currentColor = $isEdit ? $category->color : 'slate';
$currentIcon = $isEdit ? $category->icon : 'folder';

$colors = [
    'slate'   => 'Schiefergrau (Standard)',
    'blue'    => 'Blau (IT & Infrastruktur)',
    'cyan'    => 'Cyan (Netzwerk)',
    'indigo'  => 'Indigo (Software & Cloud)',
    'purple'  => 'Lila (Identität & Sicherheit)',
    'amber'   => 'Bernstein (Organisation & Facility)',
    'orange'  => 'Orange (Umzug & Mobiliar)',
    'yellow'  => 'Gelb (Beschaffung)',
    'green'   => 'Grün (Urlaub & Abwesenheit)',
    'emerald' => 'Smaragdgrün (Personal & HR)',
    'teal'    => 'Türkis (Verträge)',
    'red'     => 'Rot (Dringlichkeit / Warnung)',
];
?>
<div class="card adm-cat-form-card" id="admin-category-form-root" data-is-edit="<?= $isEdit ? '1' : '0' ?>">
    <div class="card-header flex-between">
        <h2><?= e((string) $title) ?></h2>
        <a href="/admin/categories" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
        </a>
    </div>

    <div class="card-body">
        <form method="post" action="<?= e((string) $actionUrl) ?>" class="form-stack">
            <input type="hidden" name="_csrf" value="<?= e((string) $csrfToken) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="name">Kategoriename *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="100"
                           placeholder="z. B. Netzwerk &amp; VPN" value="<?= e((string) ($category?->name ?? '')) ?>"
                           data-cat-name-input="1">
                </div>

                <div class="form-group mb-0">
                    <label for="slug">Technischer Slug</label>
                    <input type="text" id="slug" name="slug" class="form-control text-mono" maxlength="100"
                           placeholder="z. B. network-vpn (automatisch wenn leer)" value="<?= e((string) ($category?->slug ?? '')) ?>">
                    <small class="form-hint">Format: Kleinbuchstaben, Zahlen und Bindestriche</small>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="description">Beschreibung / Ausfüllhilfe (optional)</label>
                <input type="text" id="description" name="description" class="form-control" maxlength="255"
                       placeholder="Kurzer Hinweis für Melder und Bearbeiter" value="<?= e((string) ($category?->description ?? '')) ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="icon">Symbolname (SVG-Icon)</label>
                    <input type="text" id="icon" name="icon" class="form-control" maxlength="50"
                           placeholder="folder, network, workstation, key, building..." value="<?= e((string) $currentIcon) ?>">
                </div>

                <div class="form-group mb-0">
                    <label for="color">Farb-Badge</label>
                    <select id="color" name="color" class="form-control">
                        <?php foreach ($colors as $colKey => $colLabel): ?>
                            <option value="<?= e((string) $colKey) ?>" <?= ($currentColor === $colKey) ? 'selected' : '' ?>>
                                <?= e((string) $colLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="adm-cat-sc-box">
                <div class="form-group mb-0">
                    <label class="adm-cat-check-label">
                        <input type="checkbox" id="is_global" name="is_global" value="1" <?= $isGlobal ? 'checked' : '' ?> data-cat-global-toggle="1">
                        <span><?= svg_icon('world') ?> <strong>Global für alle Service-Center verfügbar</strong></span>
                    </label>
                </div>

                <div id="service_centers_container" class="adm-cat-sc-section<?= $isGlobal ? ' d-none' : '' ?>">
                    <label class="adm-cat-sc-heading">Zugeordnete Service-Center *</label>
                    <div class="adm-cat-sc-grid">
                        <?php foreach ($serviceCenters as $sc): ?>
                            <label class="adm-cat-sc-card">
                                <input type="checkbox" name="service_center_ids[]" value="<?= (int) $sc->id ?>"
                                       <?= in_array($sc->id, $assignedCenterIds, true) ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= e((string) ($sc->codePrefix ? "[{$sc->codePrefix}] " : '')) ?><?= e((string) $sc->name) ?></strong>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="grid-two-col">
                <div>
                    <label class="adm-cat-group-title">Verwendungsbereiche</label>
                    <div class="adm-cat-check-stack">
                        <label class="adm-cat-check-label">
                            <input type="checkbox" name="applies_to_tickets" value="1" <?= $appliesToTickets ? 'checked' : '' ?>>
                            <span>Tickets (Störungen &amp; Anfragen)</span>
                        </label>
                        <label class="adm-cat-check-label">
                            <input type="checkbox" name="applies_to_kb" value="1" <?= $appliesToKb ? 'checked' : '' ?>>
                            <span>Wissensdatenbank</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="adm-cat-group-title">Optionen &amp; Sortierung</label>
                    <div class="form-group mb-0">
                        <label for="sort_order">Sortierreihenfolge</label>
                        <input type="number" id="sort_order" name="sort_order" class="form-control form-control-sm adm-cat-sort-input" value="<?= (int) $sortOrder ?>">
                    </div>
                    <label class="adm-cat-check-label adm-cat-active-toggle">
                        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        <span><strong>Kategorie ist aktiv</strong></span>
                    </label>
                </div>
            </div>

            <div class="adm-cat-form-actions">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= $isEdit ? 'Änderungen speichern' : 'Kategorie erstellen' ?>
                </button>
                <a href="/admin/categories" class="btn btn-outline">Abbrechen</a>
            </div>
        </form>
    </div>
</div>
