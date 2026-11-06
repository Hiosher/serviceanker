<?php
/**
 * @var list<\App\Models\ServiceCatalogItem> $catalogItems
 * @var ?int $selectedCatalogId
 * @var ?\App\Models\ServiceCatalogItem $activeItem
 * @var list<\App\Enums\Urgency> $urgencies
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<string> $categories
 * @var string $searchQuery
 * @var string $selectedCategory
 */
use App\Enums\Urgency;

$catalogItems ??= [];
$activeItem ??= null;
$urgencies ??= [];
$serviceCenters ??= [];
$categories ??= [];
$searchQuery = $searchQuery ?? '';
$selectedCategory = $selectedCategory ?? '';
?>

<?php if ($activeItem === null): ?>
    <!-- Katalog-Übersicht mit Such- und Filterfunktion -->
    <section class="card">
        <div class="card-header flex-between">
            <div>
                <h2>Servicekatalog</h2>
            </div>
            <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zurück</a>
        </div>

        <?php if ($catalogItems === []): ?>
            <div class="alert alert-error">Es sind aktuell keine Leistungen im Servicekatalog hinterlegt.</div>
        <?php else: ?>
            <div class="catalog-toolbar mb-lg">
                <div class="catalog-search-wrapper">
                    <span class="catalog-search-icon"><?= svg_icon('search', ['class' => 'icon']) ?></span>
                    <input type="search"
                           id="catalog-search-input"
                           class="form-control catalog-search-input"
                           placeholder="Leistungen durchsuchen (z. B. VPN, Laptop, Software)..."
                           value="<?= e($searchQuery) ?>"
                           autocomplete="off"
                           aria-label="Leistungen durchsuchen">
                    <button type="button" class="catalog-search-clear" id="catalog-search-clear" title="Suche löschen" style="display: <?= $searchQuery !== '' ? 'inline-flex' : 'none' ?>;">
                        <?= svg_icon('x', ['class' => 'icon']) ?>
                    </button>
                </div>
                <div class="catalog-meta">
                    <span class="badge" id="catalog-count-badge"><?= count($catalogItems) ?> Leistungen</span>
                </div>
            </div>

            <?php if ($categories !== []): ?>
                <div class="catalog-categories mb-lg" role="group" aria-label="Kategoriefilter">
                    <button type="button"
                            class="btn btn-sm <?= ($selectedCategory === '' || $selectedCategory === 'all') ? 'btn-primary active' : 'btn-outline' ?> catalog-category-btn"
                            data-category="all">
                        Alle
                    </button>
                    <?php foreach ($categories as $cat): ?>
                        <button type="button"
                                class="btn btn-sm <?= $selectedCategory === $cat ? 'btn-primary active' : 'btn-outline' ?> catalog-category-btn"
                                data-category="<?= e($cat) ?>">
                            <?= e($cat) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="catalog-grid" id="catalog-grid">
                <?php
                $toLower = fn(string $s): string => function_exists('mb_strtolower') ? mb_strtolower($s) : strtolower($s);
                foreach ($catalogItems as $item):
                    $lowerName = $toLower($item->name);
                    $lowerDesc = $toLower($item->description);
                    $lowerCat  = $toLower($item->category);
                    $lowerKw   = $toLower($item->keywords ?? '');

                    $matchesServer = true;
                    if ($searchQuery !== '') {
                        $q = $toLower($searchQuery);
                        $matchesServer = str_contains($lowerName, $q)
                            || str_contains($lowerDesc, $q)
                            || str_contains($lowerCat, $q)
                            || str_contains($lowerKw, $q);
                    }
                    if ($matchesServer && $selectedCategory !== '' && $selectedCategory !== 'all') {
                        $matchesServer = ($item->category === $selectedCategory);
                    }
                ?>
                    <article class="catalog-card"
                             data-catalog-item
                             data-id="<?= e($item->id) ?>"
                             data-name="<?= e($lowerName) ?>"
                             data-category="<?= e($item->category) ?>"
                             data-category-lower="<?= e($lowerCat) ?>"
                             data-description="<?= e($lowerDesc) ?>"
                             data-keywords="<?= e($lowerKw) ?>"
                             style="<?= $matchesServer ? '' : 'display:none;' ?>">
                        <div class="catalog-card-header">
                            <span class="badge"><?= e($item->category) ?></span>
                            <?php if ($item->requiresApproval): ?>
                                <span class="badge badge-warning" title="Erfordert Genehmigung"><?= svg_icon('shield', ['class' => 'icon']) ?> Genehmigung</span>
                            <?php endif; ?>
                        </div>
                        <div class="catalog-card-body">
                            <h3 class="catalog-card-title"><?= e($item->name) ?></h3>
                            <p class="catalog-card-desc"><?= e($item->description) ?></p>
                        </div>
                        <div class="catalog-card-footer">
                            <span class="catalog-card-urgency text-muted">
                                <?= svg_icon('hourglass', ['class' => 'icon']) ?> <?= e($item->defaultUrgency->label()) ?>
                            </span>
                            <a href="/tickets/create-request?catalog_item_id=<?= e($item->id) ?>" class="btn btn-primary btn-sm">
                                Auswählen &rarr;
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div id="catalog-empty-state" class="catalog-empty" style="display: none;">
                <div class="text-center" style="padding: 3rem 1rem;">
                    <div style="font-size: 2rem; color: var(--text-muted); margin-bottom: 0.5rem;">
                        <?= svg_icon('search', ['class' => 'icon', 'style' => 'width: 2.5rem; height: 2.5rem;']) ?>
                    </div>
                    <h3 style="margin-bottom: 0.25rem;">Keine Leistungen gefunden</h3>
                    <p class="text-muted" style="margin-bottom: 1rem;">Für deinen Suchbegriff bzw. Filter wurden keine passenden Leistungen gefunden.</p>
                    <button type="button" class="btn btn-outline btn-sm" id="catalog-reset-filters">Filter zurücksetzen</button>
                </div>
            </div>
        <?php endif; ?>
    </section>

<?php else: ?>
    <!-- Erfassungsmaske für die gewählte Leistung -->
    <div class="grid-admin-users">
        <section class="card">
            <div class="card-header flex-between">
                <div>
                    <h2>Anfrage stellen</h2>
                </div>
                <a href="/tickets/create-request" class="btn btn-outline btn-sm">&larr; Zurück zum Katalog</a>
            </div>

            <div class="catalog-info-box mb-lg flex-between">
                <div>
                    <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
                        <strong><?= e($activeItem->name) ?></strong>
                        <span class="badge"><?= e($activeItem->category) ?></span>
                        <?php if ($activeItem->requiresApproval): ?>
                            <span class="badge badge-warning"><?= svg_icon('shield', ['class' => 'icon']) ?> Genehmigung erforderlich</span>
                        <?php endif; ?>
                    </div>
                    <p style="margin:0.4rem 0 0;font-size:0.88rem;color:var(--text-muted);">
                        <?= e($activeItem->description) ?>
                    </p>
                </div>
                <a href="/tickets/create-request" class="btn btn-outline btn-sm" style="white-space:nowrap;margin-left:1rem;">
                    Andere Leistung
                </a>
            </div>

            <form method="post" action="/tickets/request" enctype="multipart/form-data" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" name="catalog_item_id" value="<?= e($activeItem->id) ?>">

                <?php if (!empty($serviceCenters)): ?>
                    <div class="form-group">
                        <label for="service_center_id">Service-Center</label>
                        <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true">
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e($sc->id) ?>" <?= ($activeItem->defaultServiceCenterId !== null && $sc->id === $activeItem->defaultServiceCenterId) || ($activeItem->defaultServiceCenterId === null && $sc->slug === 'it') ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? ' (Vertraulich)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="title">Betreff *</label>
                        <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                               value="<?= e($activeItem->defaultTitlePrefix ?? ($activeItem->name . ': ')) ?>"
                               placeholder="Kurzer Titel">
                    </div>

                    <div class="form-group">
                        <label for="urgency">Dringlichkeit *</label>
                        <select id="urgency" name="urgency" class="form-control" required>
                            <?php foreach ($urgencies as $urgency): ?>
                                <option value="<?= e($urgency->value) ?>" <?= $urgency === $activeItem->defaultUrgency ? 'selected' : '' ?>>
                                    <?= e($urgency->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if ($activeItem->formSchema !== []): ?>
                    <fieldset class="schema-fieldset">
                        <legend>Zusatzangaben</legend>
                        <div class="grid-two-col">
                            <?php foreach ($activeItem->formSchema as $field):
                                $fName        = (string) ($field['name'] ?? $field['key'] ?? '');
                                $fLabel       = (string) ($field['label'] ?? $fName);
                                $fType        = (string) ($field['type'] ?? 'text');
                                $fReq         = (bool) ($field['required'] ?? false);
                                $fPlaceholder = (string) ($field['placeholder'] ?? '');
                                $fOptions     = isset($field['options']) && is_array($field['options']) ? $field['options'] : [];
                                $inputId      = 'cf_' . $fName;

                                // F-015: CMDB und Bedingungslogik
                                $dependsOn    = isset($field['depends_on']) && is_array($field['depends_on']) ? $field['depends_on'] : null;
                                $ciType       = (string) ($field['ci_type'] ?? '');
                                $sourceField  = (string) ($field['source_field'] ?? '');
                                $ciAttribute  = (string) ($field['ci_attribute'] ?? '');
                                $readOnly     = !empty($field['read_only']);
                            ?>
                                <div class="form-group custom-field-group"
                                     data-field-name="<?= e($fName) ?>"
                                     data-required="<?= $fReq ? '1' : '0' ?>"
                                     <?php if ($dependsOn !== null): ?>
                                         data-depends-field="<?= e($dependsOn['field'] ?? '') ?>"
                                         data-depends-operator="<?= e($dependsOn['operator'] ?? 'equals') ?>"
                                         data-depends-value="<?= e(is_array($dependsOn['value'] ?? null) ? json_encode($dependsOn['value']) : (string)($dependsOn['value'] ?? '')) ?>"
                                     <?php endif; ?>>
                                    <label for="<?= e($inputId) ?>">
                                        <?= e($fLabel) ?> <?= $fReq ? '<span class="text-danger">*</span>' : '' ?>
                                    </label>

                                    <?php if ($fType === 'select'): ?>
                                        <select id="<?= e($inputId) ?>"
                                                name="custom_fields[<?= e($fName) ?>]"
                                                class="form-control"
                                                data-cf-input
                                                <?= $fReq ? 'required' : '' ?>>
                                            <option value="">– Bitte wählen –</option>
                                            <?php foreach ($fOptions as $opt): ?>
                                                <option value="<?= e($opt) ?>"><?= e($opt) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($fType === 'cmdb_ci'): ?>
                                        <select id="<?= e($inputId) ?>"
                                                name="custom_fields[<?= e($fName) ?>]"
                                                class="form-control cmdb-ci-select"
                                                data-searchable="true"
                                                data-cf-input
                                                data-field-name="<?= e($fName) ?>"
                                                data-ci-type="<?= e($ciType) ?>"
                                                <?= $fReq ? 'required' : '' ?>>
                                            <option value="">– CMDB-Objekt laden... –</option>
                                        </select>
                                    <?php elseif ($fType === 'cmdb_attribute'): ?>
                                        <input type="text"
                                               id="<?= e($inputId) ?>"
                                               name="custom_fields[<?= e($fName) ?>]"
                                               class="form-control cmdb-attribute-input"
                                               data-cf-input
                                               data-field-name="<?= e($fName) ?>"
                                               data-source-field="<?= e($sourceField) ?>"
                                               data-ci-attribute="<?= e($ciAttribute) ?>"
                                               placeholder="<?= e($fPlaceholder ?: 'Wird automatisch aus CMDB befüllt') ?>"
                                               <?= $readOnly ? 'readonly' : '' ?>
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php elseif ($fType === 'textarea'): ?>
                                        <textarea id="<?= e($inputId) ?>"
                                                  name="custom_fields[<?= e($fName) ?>]"
                                                  rows="3"
                                                  class="form-control"
                                                  data-cf-input
                                                  placeholder="<?= e($fPlaceholder) ?>"
                                                  <?= $fReq ? 'required' : '' ?>></textarea>
                                    <?php elseif ($fType === 'date'): ?>
                                        <input type="date"
                                               id="<?= e($inputId) ?>"
                                               name="custom_fields[<?= e($fName) ?>]"
                                               class="form-control"
                                               data-cf-input
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php elseif ($fType === 'number' || $fType === 'integer'): ?>
                                        <input type="number"
                                               id="<?= e($inputId) ?>"
                                               name="custom_fields[<?= e($fName) ?>]"
                                               class="form-control"
                                               data-cf-input
                                               placeholder="<?= e($fPlaceholder) ?>"
                                               <?= isset($field['min']) ? 'min="' . e($field['min']) . '"' : '' ?>
                                               <?= isset($field['max']) ? 'max="' . e($field['max']) . '"' : '' ?>
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php else: ?>
                                        <input type="text"
                                               id="<?= e($inputId) ?>"
                                               name="custom_fields[<?= e($fName) ?>]"
                                               class="form-control"
                                               data-cf-input
                                               placeholder="<?= e($fPlaceholder) ?>"
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php endif; ?>

                <div class="form-group">
                    <label for="description">Begründung *</label>
                    <textarea id="description" name="description" rows="4" class="form-control" required minlength="10"
                              placeholder="Begründung der Anfrage"><?= e($activeItem->defaultDescriptionTemplate ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="attachment">Anhang (max. 10 MB)</label>
                    <input type="file" id="attachment" name="attachment" class="form-control"
                           accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                </div>

                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Anfrage einreichen</button>
                    <a href="/tickets/create-request" class="btn btn-outline">Abbrechen</a>
                </div>
            </form>
        </section>

        <aside class="card">
            <div class="card-header">
                <h2>Weitere Leistungen</h2>
            </div>
            <div class="mb-md">
                <a href="/tickets/create-request" class="btn btn-outline btn-sm" style="display:block;text-align:center;">
                    <?= svg_icon('search', ['class' => 'icon']) ?> Alle im Katalog anzeigen
                </a>
            </div>
            <div class="form-stack">
                <?php foreach ($catalogItems as $item): ?>
                    <a href="/tickets/create-request?catalog_item_id=<?= e($item->id) ?>"
                       class="catalog-side-link <?= ($item->id === $activeItem->id) ? 'active' : '' ?>">
                        <div><strong><?= e($item->name) ?></strong></div>
                        <small class="text-muted"><?= e($item->category) ?></small>
                    </a>
                <?php endforeach; ?>
            </div>
        </aside>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Katalog-Filter & Suche (Übersichtsseite)
    const searchInput = document.getElementById('catalog-search-input');
    const searchClear = document.getElementById('catalog-search-clear');
    const categoryBtns = document.querySelectorAll('.catalog-category-btn');
    const catalogCards = document.querySelectorAll('[data-catalog-item]');
    const emptyState = document.getElementById('catalog-empty-state');
    const countBadge = document.getElementById('catalog-count-badge');
    const resetBtn = document.getElementById('catalog-reset-filters');

    if (searchInput) {
        let activeCategory = 'all';

        function filterCatalog() {
            const query = (searchInput.value || '').toLowerCase().trim();
            let visibleCount = 0;

            catalogCards.forEach(card => {
                const name = card.dataset.name || '';
                const desc = card.dataset.description || '';
                const cat = card.dataset.category || '';
                const kw = card.dataset.keywords || '';

                const matchesQuery = !query || name.includes(query) || desc.includes(query) || cat.toLowerCase().includes(query) || kw.includes(query);
                const matchesCat = activeCategory === 'all' || cat === activeCategory;

                if (matchesQuery && matchesCat) {
                    card.style.display = '';
                    visibleCount++;
                } else {
                    card.style.display = 'none';
                }
            });

            if (countBadge) {
                countBadge.textContent = `${visibleCount} Leistung${visibleCount === 1 ? '' : 'en'}`;
            }
            if (emptyState) {
                emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
            }
            if (searchClear) {
                searchClear.style.display = query ? 'inline-flex' : 'none';
            }
        }

        searchInput.addEventListener('input', filterCatalog);
        if (searchClear) {
            searchClear.addEventListener('click', () => {
                searchInput.value = '';
                filterCatalog();
                searchInput.focus();
            });
        }

        categoryBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                categoryBtns.forEach(b => b.classList.remove('btn-primary', 'active'));
                categoryBtns.forEach(b => b.classList.add('btn-outline'));
                btn.classList.add('btn-primary', 'active');
                btn.classList.remove('btn-outline');
                activeCategory = btn.dataset.category;
                filterCatalog();
            });
        });

        if (resetBtn) {
            resetBtn.addEventListener('click', () => {
                searchInput.value = '';
                activeCategory = 'all';
                categoryBtns.forEach(b => {
                    if (b.dataset.category === 'all') {
                        b.classList.add('btn-primary', 'active');
                        b.classList.remove('btn-outline');
                    } else {
                        b.classList.remove('btn-primary', 'active');
                        b.classList.add('btn-outline');
                    }
                });
                filterCatalog();
            });
        }
    }

    // 2. F-015: Dynamische Bedingungslogik & CMDB-Integration (Formularseite)
    const dynamicGroups = document.querySelectorAll('.custom-field-group[data-depends-field]');
    const cmdbCiSelects = document.querySelectorAll('.cmdb-ci-select');

    function evaluateDependencies() {
        dynamicGroups.forEach(group => {
            const parentName = group.dataset.dependsField;
            const operator = group.dataset.dependsOperator || 'equals';
            const expectedRaw = group.dataset.dependsValue || '';

            const parentGroup = document.querySelector(`.custom-field-group[data-field-name="${parentName}"]`);
            const parentInput = parentGroup ? parentGroup.querySelector('[data-cf-input]') : null;

            let parentVal = '';
            if (parentInput) {
                if (parentInput.type === 'checkbox') {
                    parentVal = parentInput.checked ? '1' : '0';
                } else {
                    parentVal = parentInput.value;
                }
            }

            let isSatisfied = false;
            switch (operator) {
                case 'equals':
                    isSatisfied = (String(parentVal).trim() === String(expectedRaw).trim());
                    break;
                case 'not_equals':
                    isSatisfied = (String(parentVal).trim() !== String(expectedRaw).trim());
                    break;
                case 'is_not_empty':
                    isSatisfied = (parentVal !== null && String(parentVal).trim() !== '');
                    break;
                case 'in':
                    let expectedArr = [];
                    try {
                        expectedArr = JSON.parse(expectedRaw);
                    } catch (e) {
                        expectedArr = expectedRaw.split(',').map(s => s.trim());
                    }
                    if (!Array.isArray(expectedArr)) expectedArr = [expectedArr];
                    isSatisfied = expectedArr.map(String).includes(String(parentVal).trim());
                    break;
                default:
                    isSatisfied = true;
            }

            const childInput = group.querySelector('[data-cf-input]');
            const isOriginallyRequired = group.dataset.required === '1';

            if (isSatisfied) {
                group.style.display = '';
                if (childInput) {
                    childInput.disabled = false;
                    if (isOriginallyRequired) {
                        childInput.required = true;
                    }
                }
            } else {
                group.style.display = 'none';
                if (childInput) {
                    childInput.disabled = true; // Verhindert Übermittlung von Phantomwerten
                    childInput.required = false; // Verhindert HTML5-Validierungsfehler
                }
            }
        });
    }

    // Initialisiere CMDB-Dropdowns
    cmdbCiSelects.forEach(select => {
        const ciType = select.dataset.ciType || '';
        const url = '/api/cmdb/options' + (ciType ? '?type=' + encodeURIComponent(ciType) : '');

        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(res => res.json())
            .then(response => {
                const items = response.data || [];
                select.innerHTML = '<option value="">– Bitte wählen –</option>';
                items.forEach(ci => {
                    const opt = document.createElement('option');
                    opt.value = ci.id;
                    opt.textContent = `${ci.name} (${ci.ci_number})`;
                    select.appendChild(opt);
                });
            })
            .catch(() => {
                select.innerHTML = '<option value="">Fehler beim Laden der CMDB-Objekte</option>';
            });

        select.addEventListener('change', function() {
            const fieldName = select.dataset.fieldName;
            const ciId = select.value;
            const targetInputs = document.querySelectorAll(`.cmdb-attribute-input[data-source-field="${fieldName}"]`);

            if (!ciId) {
                targetInputs.forEach(input => {
                    input.value = '';
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                });
                return;
            }

            fetch(`/api/cmdb/${ciId}/attributes`, { headers: { 'Accept': 'application/json' } })
                .then(res => res.json())
                .then(res => {
                    const data = res.data || {};
                    targetInputs.forEach(input => {
                        const attrKey = input.dataset.ciAttribute;
                        let val = data[attrKey];
                        if (val === undefined && data.attributes && typeof data.attributes === 'object') {
                            val = data.attributes[attrKey];
                        }
                        input.value = (val !== undefined && val !== null) ? val : '';
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                })
                .catch(() => {
                    targetInputs.forEach(input => { input.value = ''; });
                });
        });
    });

    // Event-Listener für alle dynamischen Felder zur Re-Evaluation
    document.querySelectorAll('[data-cf-input]').forEach(input => {
        input.addEventListener('change', evaluateDependencies);
        input.addEventListener('input', evaluateDependencies);
    });

    // Initiale Auswertung
    evaluateDependencies();
});
</script>
