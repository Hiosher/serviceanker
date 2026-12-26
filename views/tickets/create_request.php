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
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <a href="/tickets" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('tickets.common.back_to_overview') ?></a>
        </div>
    </div>

    <!-- Katalog-Übersicht mit Such- und Filterfunktion -->
    <section class="card">
        <?php if ($catalogItems === []): ?>
            <div class="alert alert-error"><?= _e('tickets.create_request.catalog_empty_alert') ?></div>
        <?php else: ?>
            <div class="catalog-toolbar mb-lg">
                <div class="catalog-search-wrapper">
                    <span class="catalog-search-icon"><?= svg_icon('search', ['class' => 'icon']) ?></span>
                    <input type="search"
                           id="catalog-search-input"
                           class="form-control catalog-search-input"
                           placeholder="<?= _e('tickets.create_request.search_placeholder') ?>"
                           value="<?= e($searchQuery) ?>"
                           autocomplete="off"
                           aria-label="<?= _e('tickets.create_request.search_aria') ?>">
                    <button type="button" class="catalog-search-clear" id="catalog-search-clear" title="<?= _e('tickets.create_request.search_clear_title') ?>" style="display: <?= $searchQuery !== '' ? 'inline-flex' : 'none' ?>;">
                        <?= svg_icon('x', ['class' => 'icon']) ?>
                    </button>
                </div>
                <div class="catalog-meta">
                    <span class="badge badge-neutral" id="catalog-count-badge"><?= _e('tickets.create_request.count_badge', ['count' => count($catalogItems)]) ?></span>
                </div>
            </div>

            <?php if ($categories !== []): ?>
                <div class="catalog-categories mb-lg" role="group" aria-label="<?= _e('tickets.create_request.categories_aria') ?>">
                    <button type="button"
                            class="btn btn-sm <?= ($selectedCategory === '' || $selectedCategory === 'all') ? 'btn-primary active' : 'btn-outline' ?> catalog-category-btn"
                            data-category="all">
                        <?= _e('tickets.create_request.category_all') ?>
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
                            <span class="badge badge-neutral"><?= e($item->category) ?></span>
                            <?php if ($item->requiresApproval): ?>
                                <span class="badge badge-warning" title="<?= _e('tickets.create_request.requires_approval_title') ?>"><?= svg_icon('shield', ['class' => 'icon']) ?> <?= _e('tickets.create_request.requires_approval_short') ?></span>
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
                                <?= _e('tickets.create_request.btn_select') ?> &rarr;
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
                    <h3 style="margin-bottom: 0.25rem;"><?= _e('tickets.create_request.empty_title') ?></h3>
                    <p class="text-muted" style="margin-bottom: 1rem;"><?= _e('tickets.create_request.empty_desc') ?></p>
                    <button type="button" class="btn btn-outline btn-sm" id="catalog-reset-filters"><?= _e('tickets.create_request.btn_reset_filters') ?></button>
                </div>
            </div>
        <?php endif; ?>
    </section>

<?php else: ?>
    <!-- Erfassungsmaske für die gewählte Leistung -->
    <div class="grid-admin-users">
        <section class="card">
            <div class="card-header flex-between justify-content-end">
                <a href="/tickets/create-request" class="btn btn-outline btn-sm">&larr; <?= _e('tickets.create_request.btn_back_to_catalog') ?></a>
            </div>

            <div class="catalog-info-box mb-lg flex-between">
                <div>
                    <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
                        <strong><?= e($activeItem->name) ?></strong>
                        <span class="badge badge-neutral"><?= e($activeItem->category) ?></span>
                        <?php if ($activeItem->requiresApproval): ?>
                            <span class="badge badge-warning"><?= svg_icon('shield', ['class' => 'icon']) ?> <?= _e('tickets.create_request.requires_approval_full') ?></span>
                        <?php endif; ?>
                    </div>
                    <p style="margin:0.4rem 0 0;font-size:0.88rem;color:var(--text-muted);">
                        <?= e($activeItem->description) ?>
                    </p>
                </div>
                <a href="/tickets/create-request" class="btn btn-outline btn-sm" style="white-space:nowrap;margin-left:1rem;">
                    <?= _e('tickets.create_request.btn_other_service') ?>
                </a>
            </div>

            <form method="post" action="/tickets/request" enctype="multipart/form-data" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" name="catalog_item_id" value="<?= e($activeItem->id) ?>">

                <?php
                $activeUsers = $activeUsers ?? [];
                $isStaff = !empty($isStaff);
                $allowOnBehalfForEndUser = isset($allowOnBehalfForEndUser) ? (bool) $allowOnBehalfForEndUser : $isStaff;
                $allowCoRequestersForEndUser = isset($allowCoRequestersForEndUser) ? (bool) $allowCoRequestersForEndUser : $isStaff;
                $showOnBehalfField = !empty($activeUsers) && ($isStaff || $allowOnBehalfForEndUser);
                $showCoReqField = !empty($activeUsers) && ($isStaff || $allowCoRequestersForEndUser);
                $currentUserId = $currentUserId ?? (int) \App\Core\Session::get('user_id', 0);
                ?>
                <?php if ($showOnBehalfField || $showCoReqField): ?>
                    <div class="co-requester-section" data-co-requester-section="true">
                        <div class="grid-two-col">
                            <?php if ($showOnBehalfField): ?>
                                <div class="form-group">
                                    <label for="req_on_behalf_of_user_id"><?= _e('tickets.common.on_behalf_of_label') ?></label>
                                    <select id="req_on_behalf_of_user_id" name="on_behalf_of_user_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.on_behalf_of_self') ?></option>
                                        <?php foreach ($activeUsers as $uOpt): ?>
                                            <?php if ($uOpt->id === $currentUserId) continue; ?>
                                            <option value="<?= (int) $uOpt->id ?>"><?= e($uOpt->fullName()) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (!$isStaff): ?>
                                        <small class="text-muted"><?= _e('tickets.co_requesters.on_behalf_end_user_hint') ?></small>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($showCoReqField): ?>
                                <div class="form-group"
                                     data-co-requester-picker="true"
                                     data-max-co-requesters="20"
                                     data-current-user-id="<?= (int) $currentUserId ?>"
                                     data-is-staff="<?= $isStaff ? '1' : '0' ?>">
                                    <label for="req_co_requester_select"><?= _e('tickets.co_requesters.form_create_label') ?></label>
                                    <div class="co-requester-picker-row">
                                        <select id="req_co_requester_select" class="form-control" data-searchable="true" data-co-requester-select="true">
                                            <option value=""><?= _e('tickets.co_requesters.form_create_placeholder') ?></option>
                                            <?php foreach ($activeUsers as $uOpt): ?>
                                                <?php if ($uOpt->id === $currentUserId) continue; ?>
                                                <option value="<?= (int) $uOpt->id ?>"><?= e($uOpt->fullName()) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="button" class="btn btn-outline btn-sm" data-co-requester-add="true">
                                            <?= svg_icon('plus') ?> <?= _e('tickets.co_requesters.form_create_btn_add') ?>
                                        </button>
                                    </div>
                                    <div class="co-requester-chips d-none" data-co-requester-chips="true"></div>
                                    <small class="text-muted"><?= _e('tickets.co_requesters.form_create_hint') ?></small>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$isStaff): ?>
                            <p class="text-muted d-none" data-co-requester-restricted-hint="true"><?= _e('js.co_requesters.center_restricted_hint') ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($serviceCenters)): ?>
                    <div class="form-group">
                        <label for="service_center_id"><?= _e('tickets.common.service_center') ?></label>
                        <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true">
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e($sc->id) ?>"
                                        data-allow-co-requesters="<?= $sc->allowRequesterCoRequesters ? '1' : '0' ?>"
                                        <?= ($activeItem->defaultServiceCenterId !== null && $sc->id === $activeItem->defaultServiceCenterId) || ($activeItem->defaultServiceCenterId === null && $sc->slug === 'it') ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="title"><?= _e('tickets.common.title_required') ?></label>
                        <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                               value="<?= e($activeItem->defaultTitlePrefix ?? ($activeItem->name . ': ')) ?>"
                               placeholder="<?= _e('tickets.create_request.title_placeholder') ?>">
                    </div>

                    <div class="form-group">
                        <label for="urgency"><?= _e('tickets.common.urgency_required') ?></label>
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
                        <legend><?= _e('tickets.create_request.custom_fields_legend') ?></legend>
                        <div class="grid-two-col">
                            <?php foreach ($activeItem->formSchema as $field):
                                $fName        = (string) ($field['name'] ?? $field['key'] ?? '');
                                $fLabel       = (string) ($field['label'] ?? $fName);
                                $fType        = (string) ($field['type'] ?? 'text');
                                $fReq         = (bool) ($field['required'] ?? false);
                                $fPlaceholder = (string) ($field['placeholder'] ?? '');
                                $fOptions     = isset($field['options']) && is_array($field['options']) ? $field['options'] : [];
                                $inputId      = 'cf_' . $fName;

                                // CMDB und Bedingungslogik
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
                                            <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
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
                                            <option value=""><?= _e('tickets.create_request.cmdb_loading_option') ?></option>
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
                                               placeholder="<?= e($fPlaceholder ?: __('tickets.create_request.cmdb_auto_placeholder')) ?>"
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
                    <label for="description"><?= _e('tickets.create_request.justification_label') ?></label>
                    <textarea id="description" name="description" rows="4" class="form-control" required minlength="10"
                              placeholder="<?= _e('tickets.create_request.justification_placeholder') ?>"><?= e($activeItem->defaultDescriptionTemplate ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="attachment"><?= _e('tickets.common.attachment_label') ?></label>
                    <input type="file" id="attachment" name="attachment" class="form-control"
                           accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                </div>

                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary"><?= _e('tickets.create_request.btn_submit') ?></button>
                    <a href="/tickets/create-request" class="btn btn-outline"><?= _e('tickets.common.cancel') ?></a>
                </div>
            </form>
        </section>

        <aside class="card">
            <div class="card-header">
                <h2><?= _e('tickets.create_request.sidebar_other_services') ?></h2>
            </div>
            <div class="mb-md">
                <a href="/tickets/create-request" class="btn btn-outline btn-sm" style="display:block;text-align:center;">
                    <?= svg_icon('search', ['class' => 'icon']) ?> <?= _e('tickets.create_request.sidebar_show_all') ?>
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

