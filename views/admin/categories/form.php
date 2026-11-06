<?php
use App\Models\ServiceCenter;
use App\Models\TicketCategory;

/**
 * @var TicketCategory|null $category
 * @var list<ServiceCenter> $serviceCenters
 * @var string $title
 */

$isEdit = $category !== null;
$actionUrl = $isEdit ? "/admin/categories/{$category->id}" : "/admin/categories";
$csrfToken = \App\Core\Session::getCsrfToken();

$assignedCenterIds = $isEdit ? $category->serviceCenterIds : [];
$isGlobal = $isEdit ? $category->isGlobal : false;
$appliesToTickets = $isEdit ? $category->appliesToTickets : true;
$appliesToKb = $isEdit ? $category->appliesToKb : true;
$isActive = $isEdit ? $category->isActive : true;
$sortOrder = $isEdit ? $category->sortOrder : 0;
$currentColor = $isEdit ? $category->color : 'slate';
$currentIcon = $isEdit ? $category->icon : 'folder';
?>
<div class="card" style="max-width:850px;margin:0 auto;">
    <div class="card-header flex-between">
        <h2><?= e($title) ?></h2>
        <a href="/admin/categories" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
        </a>
    </div>

    <div class="card-body">
        <form method="post" action="<?= e($actionUrl) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

            <!-- Basis-Stammdaten -->
            <div class="grid-two-col mb-md" style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <div class="form-group">
                    <label for="name" style="font-weight:600;">Kategoriename *</label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="100"
                           placeholder="z.B. Netzwerk &amp; VPN" value="<?= e($category?->name ?? '') ?>"
                           oninput="autoGenerateSlug(this.value)">
                </div>

                <div class="form-group">
                    <label for="slug" style="font-weight:600;">Technischer Slug</label>
                    <input type="text" id="slug" name="slug" class="form-control" maxlength="100"
                           placeholder="z.B. network-vpn (automatisch wenn leer)" value="<?= e($category?->slug ?? '') ?>">
                    <small class="form-text text-muted" style="font-size:0.8rem;color:var(--text-muted,#64748b);">
                        Dient zur eindeutigen Identifikation in APIs &amp; Filtern.
                    </small>
                </div>
            </div>

            <div class="form-group mb-md">
                <label for="description" style="font-weight:600;">Beschreibung / Ausfüllhilfe (optional)</label>
                <input type="text" id="description" name="description" class="form-control" maxlength="255"
                       placeholder="Kurzer Hinweis für Melder und Bearbeiter" value="<?= e($category?->description ?? '') ?>">
            </div>

            <!-- Optik & Badges -->
            <div class="grid-two-col mb-md" style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <div class="form-group">
                    <label for="icon" style="font-weight:600;">Icon (Tabler / Lucide Name)</label>
                    <input type="text" id="icon" name="icon" class="form-control" maxlength="50"
                           placeholder="folder, wifi, device-laptop, key, building..." value="<?= e($currentIcon) ?>">
                </div>

                <div class="form-group">
                    <label for="color" style="font-weight:600;">Farb-Badge</label>
                    <select id="color" name="color" class="form-control">
                        <?php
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
                        foreach ($colors as $colKey => $colLabel): ?>
                            <option value="<?= e($colKey) ?>" <?= ($currentColor === $colKey) ? 'selected' : '' ?>>
                                <?= e($colLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Service-Center-Zuordnung (n:m) -->
            <div class="card mb-md" style="background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);padding:1rem;border-radius:var(--radius-md,6px);">
                <div class="form-group mb-sm">
                    <label style="display:flex;align-items:center;gap:0.5rem;font-weight:600;cursor:pointer;">
                        <input type="checkbox" id="is_global" name="is_global" value="1" <?= $isGlobal ? 'checked' : '' ?> onchange="toggleServiceCenterSelection(this.checked)">
                        <span><?= svg_icon('world') ?> <strong>Global für alle Service-Center verfügbar</strong></span>
                    </label>
                    <small class="text-muted" style="display:block;margin-left:1.75rem;font-size:0.8rem;">
                        Wenn aktiviert, steht die Kategorie automatisch in jedem bestehenden und zukünftigen Service-Center zur Verfügung.
                    </small>
                </div>

                <div id="service_centers_container" style="margin-top:1rem;margin-left:1.75rem;<?= $isGlobal ? 'display:none;' : '' ?>">
                    <label style="font-weight:600;display:block;margin-bottom:0.5rem;">
                        Zugeordnete Service-Center (n:m Verknüpfung) *
                    </label>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(220px, 1fr));gap:0.5rem;">
                        <?php foreach ($serviceCenters as $sc): ?>
                            <label style="display:flex;align-items:center;gap:0.5rem;background:var(--bg-surface,#fff);padding:0.5rem 0.75rem;border:1px solid var(--border-color,#e2e8f0);border-radius:4px;cursor:pointer;">
                                <input type="checkbox" name="service_center_ids[]" value="<?= e($sc->id) ?>"
                                       <?= in_array($sc->id, $assignedCenterIds, true) ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= e($sc->codePrefix ? "[{$sc->codePrefix}] " : '') ?><?= e($sc->name) ?></strong>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <small class="text-muted" style="display:block;margin-top:0.5rem;font-size:0.8rem;">
                        Wähle ein oder mehrere Service-Center aus, für die diese Kategorie zur Verfügung stehen soll.
                    </small>
                </div>
            </div>

            <!-- Gültigkeitsbereiche & Status -->
            <div class="grid-two-col mb-md" style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <div>
                    <label style="font-weight:600;margin-bottom:0.5rem;display:block;">Verwendungsbereiche</label>
                    <div style="display:flex;flex-direction:column;gap:0.5rem;">
                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                            <input type="checkbox" name="applies_to_tickets" value="1" <?= $appliesToTickets ? 'checked' : '' ?>>
                            <span>Tickets (Störungen &amp; Service Requests)</span>
                        </label>
                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                            <input type="checkbox" name="applies_to_kb" value="1" <?= $appliesToKb ? 'checked' : '' ?>>
                            <span>Wissensdatenbank (Knowledge Base)</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label style="font-weight:600;margin-bottom:0.5rem;display:block;">Optionen &amp; Sortierung</label>
                    <div class="form-group mb-sm">
                        <label for="sort_order" style="font-size:0.85rem;">Sortierreihenfolge</label>
                        <input type="number" id="sort_order" name="sort_order" class="form-control form-control-sm" value="<?= e($sortOrder) ?>" style="width:120px;">
                    </div>
                    <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;margin-top:0.5rem;">
                        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        <span><strong>Kategorie ist aktiv</strong></span>
                    </label>
                </div>
            </div>

            <!-- Aktionen -->
            <div class="form-actions" style="display:flex;gap:0.75rem;margin-top:1.5rem;border-top:1px solid var(--border-color,#e2e8f0);padding-top:1rem;">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= $isEdit ? 'Änderungen speichern' : 'Kategorie erstellen' ?>
                </button>
                <a href="/admin/categories" class="btn btn-outline">Abbrechen</a>
            </div>
        </form>
    </div>
</div>

<script>
function toggleServiceCenterSelection(isGlobal) {
    const container = document.getElementById('service_centers_container');
    if (container) {
        container.style.display = isGlobal ? 'none' : 'block';
    }
}

function autoGenerateSlug(name) {
    const slugInput = document.getElementById('slug');
    <?php if (!$isEdit): ?>
    if (slugInput && (slugInput.dataset.touched !== 'true' || slugInput.value === '')) {
        let s = name.toLowerCase().trim();
        s = s.replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
        s = s.replace(/[^a-z0-9_-]+/g, '-');
        s = s.replace(/^-+|-+$/g, '');
        slugInput.value = s;
    }
    <?php endif; ?>
}

document.getElementById('slug')?.addEventListener('input', function() {
    this.dataset.touched = 'true';
});
</script>

