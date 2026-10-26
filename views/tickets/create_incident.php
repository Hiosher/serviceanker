<?php
use App\Enums\Impact;
use App\Enums\Urgency;

/**
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var list<string> $categories
 * @var list<\App\Models\ServiceCatalogItem> $templates
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var \App\Models\ConfigurationItem|null $selectedCi
 * @var string|null $initialTitle
 * @var string|null $initialDescription
 */

$templates = $templates ?? [];
$serviceCenters = $serviceCenters ?? [];
$selectedCi = $selectedCi ?? null;
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Störung melden</h2>
        </div>
        <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zurück</a>
    </div>

    <?php require dirname(__DIR__) . '/partials/broadcast_banner.php'; ?>

    <form method="post" action="/tickets/incident" enctype="multipart/form-data" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <?php if ($selectedCi !== null): ?>
            <input type="hidden" name="ci_id" value="<?= e($selectedCi->id) ?>">
            <div class="alert alert-info flex-between mb-3" style="background:#f0f9ff;border:1px solid #bae6fd;padding:0.75rem 1rem;border-radius:6px;">
                <div>
                    <strong>Verknüpftes Gerät:</strong>
                    <span><?= e($selectedCi->name) ?> (<code><?= e($selectedCi->ciNumber) ?></code>)</span>
                    <?php if ($selectedCi->assetTag): ?>
                        <span class="badge bg-secondary font-monospace ms-2"><?= e($selectedCi->assetTag) ?></span>
                    <?php endif; ?>
                </div>
                <span class="badge <?= e($selectedCi->status->badgeClass()) ?>"><?= e($selectedCi->status->label()) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($templates !== []): ?>
            <div class="form-group" style="background:var(--bg-subtle,#f8fafc);padding:0.75rem 1rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                <label for="template_selector" style="font-weight:600;">Vorlage wählen</label>
                <select id="template_selector" class="form-control" onchange="onTemplateSelect(this.value)">
                    <option value="">– Keine Vorlage –</option>
                    <?php foreach ($templates as $tmpl): ?>
                        <option value="<?= e($tmpl->id) ?>">[<?= e($tmpl->category) ?>] <?= e($tmpl->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="title">Betreff *</label>
            <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                   value="<?= e($initialTitle ?? '') ?>"
                   placeholder="z.B. VPN-Verbindung bricht ab" autocomplete="off">
            <div id="deflection-suggestions" class="mt-2" style="display:none;"></div>
        </div>

        <?php if (!empty($serviceCenters)): ?>
            <div class="form-group">
                <label for="service_center_id">Service-Center</label>
                <select id="service_center_id" name="service_center_id" class="form-control">
                    <?php foreach ($serviceCenters as $sc): ?>
                        <option value="<?= e($sc->id) ?>" <?= $sc->slug === 'it' ? 'selected' : '' ?>>
                            <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? ' (Vertraulich)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="grid-two-col">
            <div class="form-group">
                <label for="category">Kategorie *</label>
                <select id="category" name="category" class="form-control" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="attachment">Anhang (max. 10 MB)</label>
                <input type="file" id="attachment" name="attachment" class="form-control"
                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group">
                <label for="impact">Auswirkung *</label>
                <select id="impact" name="impact" class="form-control" required>
                    <?php foreach ($impacts as $impact): ?>
                        <option value="<?= e($impact->value) ?>" <?= $impact === Impact::MEDIUM ? 'selected' : '' ?>>
                            <?= e($impact->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="urgency">Dringlichkeit *</label>
                <select id="urgency" name="urgency" class="form-control" required>
                    <?php foreach ($urgencies as $urgency): ?>
                        <option value="<?= e($urgency->value) ?>" <?= $urgency === Urgency::MEDIUM ? 'selected' : '' ?>>
                            <?= e($urgency->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="description">Beschreibung *</label>
            <textarea id="description" name="description" rows="6" class="form-control" required minlength="10"
                      placeholder="Beschreibung der Störung"><?= e(!empty($initialDescription) ? $initialDescription : (!empty($initialTitle) ? $initialTitle : '')) ?></textarea>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Störung melden</button>
            <a href="/tickets" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>

<script>
const incidentTemplates = <?= json_encode(array_map(fn($t) => [
    'id'                           => $t->id,
    'name'                         => $t->name,
    'category'                     => $t->category,
    'default_title_prefix'         => $t->defaultTitlePrefix,
    'default_description_template' => $t->defaultDescriptionTemplate,
    'default_impact'               => $t->defaultImpact->value,
    'default_urgency'              => $t->defaultUrgency->value,
    'default_service_center_id'    => $t->defaultServiceCenterId,
], $templates), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

function onTemplateSelect(templateId) {
    if (!templateId) return;

    // Suche Template aus lokalem Cache oder lade via API-Endpunkt /api/templates/{id}
    const local = incidentTemplates.find(t => String(t.id) === String(templateId));
    if (local) {
        applyTemplateData(local);
    } else {
        fetch('/api/templates/' + encodeURIComponent(templateId))
            .then(res => res.json())
            .then(res => {
                if (res.success && res.data) {
                    applyTemplateData(res.data);
                }
            })
            .catch(err => console.error('Fehler beim Laden der Vorlage:', err));
    }
}

function applyTemplateData(data) {
    if (data.default_title_prefix) {
        const titleEl = document.getElementById('title');
        titleEl.value = data.default_title_prefix;
        titleEl.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (data.category) {
        const catSelect = document.getElementById('category');
        let found = false;
        for (let i = 0; i < catSelect.options.length; i++) {
            if (catSelect.options[i].value === data.category) {
                catSelect.selectedIndex = i;
                found = true;
                break;
            }
        }
        if (!found) {
            const opt = new Option(data.category, data.category, true, true);
            catSelect.add(opt);
        }
    }
    if (data.default_impact) {
        const impSelect = document.getElementById('impact');
        impSelect.value = data.default_impact;
    }
    if (data.default_urgency) {
        const urgSelect = document.getElementById('urgency');
        urgSelect.value = data.default_urgency;
    }
    if (data.default_description_template) {
        document.getElementById('description').value = data.default_description_template;
    }
    if (data.default_service_center_id) {
        const scSelect = document.getElementById('service_center_id');
        if (scSelect) {
            scSelect.value = data.default_service_center_id;
        }
    }
}
</script>

<script type="module">
    import { initTicketDeflection } from '/assets/js/modules/deflection.js';
    initTicketDeflection('#title', '#deflection-suggestions');
</script>
