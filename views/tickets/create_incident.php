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
                <select id="template_selector" class="form-control" data-searchable="true" onchange="onTemplateSelect(this.value)">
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
                <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true" onchange="filterIncidentCategories()">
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
                <select id="category" name="category" class="form-control" data-searchable="true" required>
                    <?php if (!empty($structuredCategories)): ?>
                        <?php foreach ($structuredCategories as $scat): ?>
                            <option value="<?= e($scat->name) ?>"
                                    data-global="<?= $scat->isGlobal ? '1' : '0' ?>"
                                    data-centers="<?= e(implode(',', $scat->serviceCenterIds)) ?>">
                                <?= e($scat->name) ?><?= $scat->isGlobal ? ' (Global)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="attachment">Anhang (max. 10 MB)</label>
                <input type="file" id="attachment" name="attachment" class="form-control"
                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
            </div>
        </div>

        <?php $roleSlug = (string) \App\Core\Session::get('role_slug', 'requester'); ?>
        <?php if ($roleSlug === 'requester'): ?>
            <div class="form-group">
                <label for="user_priority" style="font-weight:600;">Dringlichkeit / Priorität aus Ihrer Sicht</label>
                <select id="user_priority" name="user_priority" class="form-control" onchange="onUserPriorityChange(this.value)">
                    <option value="low" selected>P4 – Niedrig (Standard: Regulärer Ablauf, keine akute Arbeitsblockade)</option>
                    <option value="medium">P3 – Mittel / Normal (Arbeit ist beeinträchtigt, aber Workaround möglich)</option>
                    <option value="high">P2 – Hoch (Wichtige Arbeitsaufgabe komplett blockiert)</option>
                    <option value="critical">P1 – Kritisch (Ausfall betrifft gesamte Abteilung oder dringende Frist)</option>
                </select>
                <small class="form-text text-muted" style="color:var(--text-muted,#64748b);font-size:0.85rem;margin-top:0.25rem;display:block;">
                    Wähle deine persönliche Einschätzung. Die verbindliche ITIL-Einwertung nach Auswirkung &amp; Dringlichkeit erfolgt durch den IT-Support bei Ticket-Übernahme.
                </small>
                <input type="hidden" id="impact" name="impact" value="low">
                <input type="hidden" id="urgency" name="urgency" value="low">
            </div>
        <?php else: ?>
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
        <?php endif; ?>

        <div class="form-group">
            <label for="description">Beschreibung *</label>
            <textarea id="description" name="description" rows="6" class="form-control" required minlength="10"
                      placeholder="Beschreibung der Störung"><?= e(!empty($initialDescription) ? $initialDescription : (!empty($initialTitle) ? $initialTitle : '')) ?></textarea>
            <div id="description-screenshot-preview" style="display:none;"></div>
            <small class="form-text text-muted" style="color:var(--text-muted);font-size:0.8rem;margin-top:0.25rem;display:block;">
                <?= svg_icon('camera', ['class' => 'icon', 'style' => 'vertical-align:-2px;margin-right:2px;']) ?> Tipp: Screenshots aus der Zwischenablage können per <kbd>Strg</kbd>+<kbd>V</kbd> direkt hier eingefügt werden.
            </small>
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

function onUserPriorityChange(val) {
    const impactEl = document.getElementById('impact');
    const urgencyEl = document.getElementById('urgency');
    if (!impactEl || !urgencyEl) return;
    switch(val) {
        case 'critical':
            impactEl.value = 'critical';
            urgencyEl.value = 'critical';
            break;
        case 'high':
            impactEl.value = 'medium';
            urgencyEl.value = 'high';
            break;
        case 'medium':
            impactEl.value = 'medium';
            urgencyEl.value = 'medium';
            break;
        case 'low':
        default:
            impactEl.value = 'low';
            urgencyEl.value = 'low';
            break;
    }
}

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
        if (impSelect) impSelect.value = data.default_impact;
    }
    if (data.default_urgency) {
        const urgSelect = document.getElementById('urgency');
        if (urgSelect) urgSelect.value = data.default_urgency;
    }
    const userPrioSelect = document.getElementById('user_priority');
    if (userPrioSelect && data.default_urgency) {
        if (data.default_urgency === 'critical' || data.default_impact === 'critical') userPrioSelect.value = 'critical';
        else if (data.default_urgency === 'high' || data.default_impact === 'high') userPrioSelect.value = 'high';
        else if (data.default_urgency === 'medium' || data.default_impact === 'medium') userPrioSelect.value = 'medium';
        else userPrioSelect.value = 'low';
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

function enableScreenshotPaste(textareaId, fileInputId, previewContainerId) {
    const textarea = document.getElementById(textareaId);
    const fileInput = document.getElementById(fileInputId);
    const previewContainer = document.getElementById(previewContainerId);
    if (!textarea || !fileInput) return;

    function renderPreview(file) {
        if (!previewContainer) return;
        if (!file || !file.type.startsWith('image/')) {
            previewContainer.style.display = 'none';
            previewContainer.innerHTML = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = function(e) {
            const sizeKb = Math.round(file.size / 1024);
            previewContainer.style.display = 'flex';
            previewContainer.style.cssText = 'display:flex;align-items:center;gap:0.75rem;padding:0.5rem 0.75rem;margin-top:0.5rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#cbd5e1);border-radius:6px;';
            previewContainer.innerHTML = `
                <img src="${e.target.result}" alt="Vorschau" style="max-height:50px;max-width:80px;border-radius:4px;border:1px solid var(--border-color);object-fit:cover;">
                <div style="flex:1;min-width:0;font-size:0.82rem;">
                    <div style="font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${file.name}</div>
                    <div style="color:var(--text-muted);font-size:0.75rem;">${sizeKb} KB (aus Zwischenablage eingefügt)</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline" style="color:var(--danger);border-color:var(--danger);font-size:0.75rem;padding:2px 8px;" title="Screenshot entfernen">
                    &times; Entfernen
                </button>
            `;

            previewContainer.querySelector('button').addEventListener('click', function() {
                fileInput.value = '';
                previewContainer.style.display = 'none';
                previewContainer.innerHTML = '';
            });
        };
        reader.readAsDataURL(file);
    }

    textarea.addEventListener('paste', function(e) {
        const clipboardData = e.clipboardData || window.clipboardData;
        if (!clipboardData || !clipboardData.items) return;

        for (let i = 0; i < clipboardData.items.length; i++) {
            const item = clipboardData.items[i];
            if (item.type.indexOf('image') !== -1) {
                const blob = item.getAsFile();
                if (!blob) continue;

                const now = new Date();
                const pad = (n) => String(n).padStart(2, '0');
                const stamp = `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}-${pad(now.getSeconds())}`;
                const ext = blob.type.split('/')[1] || 'png';
                const filename = `screenshot_${stamp}.${ext}`;

                const file = new File([blob], filename, { type: blob.type || 'image/png' });
                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    fileInput.files = dt.files;
                } catch (err) {}

                renderPreview(file);
                break;
            }
        }
    });

    fileInput.addEventListener('change', function() {
        if (fileInput.files && fileInput.files[0]) {
            renderPreview(fileInput.files[0]);
        } else {
            renderPreview(null);
        }
    });
}
enableScreenshotPaste('description', 'attachment', 'description-screenshot-preview');
function filterIncidentCategories() {
    const scSelect = document.getElementById('service_center_id');
    const catSelect = document.getElementById('category');
    if (!catSelect || !scSelect) return;

    const selectedScId = scSelect.value;
    const currentVal = catSelect.value;
    let hasCurrentVisible = false;

    for (let i = 0; i < catSelect.options.length; i++) {
        const opt = catSelect.options[i];
        if (!opt.value) continue;
        const isGlobal = opt.getAttribute('data-global') === '1';
        const centersStr = opt.getAttribute('data-centers');
        if (centersStr === null) continue;

        const centers = centersStr ? centersStr.split(',') : [];
        let visible = false;
        if (!selectedScId || isGlobal || centers.includes(selectedScId)) {
            visible = true;
        }

        opt.hidden = !visible;
        opt.disabled = !visible;

        if (visible && opt.value === currentVal) {
            hasCurrentVisible = true;
        }
    }

    if (!hasCurrentVisible) {
        for (let i = 0; i < catSelect.options.length; i++) {
            if (!catSelect.options[i].hidden && !catSelect.options[i].disabled) {
                catSelect.value = catSelect.options[i].value;
                break;
            }
        }
    }
}
document.addEventListener('DOMContentLoaded', filterIncidentCategories);
filterIncidentCategories();
</script>

<script type="module">
    import { initTicketDeflection } from '/assets/js/modules/deflection.js';
    initTicketDeflection('#title', '#deflection-suggestions');
</script>
