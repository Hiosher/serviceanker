<?php
/**
 * @var list<\App\Models\ServiceCatalogItem> $catalogItems
 * @var ?int $selectedCatalogId
 * @var ?\App\Models\ServiceCatalogItem $activeItem
 * @var list<\App\Enums\Urgency> $urgencies
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<string> $categories
 * @var \App\Models\User|null $currentUser
 * @var string $searchQuery
 * @var string $selectedCategory
 */
use App\Enums\TicketType;
use App\Enums\Urgency;

$catalogItems     ??= [];
$activeItem       ??= null;
$urgencies        ??= [];
$serviceCenters   ??= [];
$categories       ??= [];
$searchQuery      = $searchQuery ?? '';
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
    <?php
    $activeUsers                 = $activeUsers ?? [];
    $isStaff                     = !empty($isStaff);
    $allowOnBehalfForEndUser     = isset($allowOnBehalfForEndUser) ? (bool) $allowOnBehalfForEndUser : $isStaff;
    $allowCoRequestersForEndUser = isset($allowCoRequestersForEndUser) ? (bool) $allowCoRequestersForEndUser : $isStaff;
    $showOnBehalfField           = !empty($activeUsers) && ($isStaff || $allowOnBehalfForEndUser);
    $showCoReqField              = !empty($activeUsers) && ($isStaff || $allowCoRequestersForEndUser);
    $hasEditableCoReqFields      = $showOnBehalfField || $showCoReqField;
    $currentUserId               = $currentUserId ?? (int) \App\Core\Session::get('user_id', 0);
    $currentUser                 = ($currentUser ?? null) instanceof \App\Models\User ? $currentUser : null;

    $primaryName = $currentUser !== null
        ? $currentUser->fullName()
        : trim((string) \App\Core\Session::get('user_name', ''));
    if ($primaryName === '') {
        $primaryName = __('tickets.co_requesters.primary_self_fallback');
    }
    $primaryDepartment = $currentUser?->department ?? '';
    $primaryEmail      = $currentUser !== null
        ? $currentUser->email
        : trim((string) \App\Core\Session::get('user_email', ''));
    $primaryMetaParts = array_values(array_filter(
        [$primaryDepartment, $primaryEmail],
        static fn(string $v): bool => $v !== ''
    ));

    $initialSelectedSc = null;
    foreach ($serviceCenters as $scCandidate) {
        if ($activeItem->defaultServiceCenterId !== null && $scCandidate->id === $activeItem->defaultServiceCenterId) {
            $initialSelectedSc = $scCandidate;
            break;
        }
        if ($activeItem->defaultServiceCenterId === null && $scCandidate->slug === 'it') {
            $initialSelectedSc = $scCandidate;
            break;
        }
    }
    if ($initialSelectedSc === null && $serviceCenters !== []) {
        $initialSelectedSc = $serviceCenters[0];
    }
    $initialCenterAllowsCoReq = $isStaff || $initialSelectedSc === null || $initialSelectedSc->allowRequesterCoRequesters;
    $coReqCardOpen            = $isStaff || ($hasEditableCoReqFields && $initialCenterAllowsCoReq);

    $urgencyBadgeMap = [
        Urgency::CRITICAL->value => 'badge-danger',
        Urgency::HIGH->value     => 'badge-warning',
        Urgency::MEDIUM->value   => 'badge-info',
        Urgency::LOW->value      => 'badge-neutral',
    ];
    $urgencyMeta = [];
    foreach (Urgency::cases() as $uCase) {
        $urgencyMeta[$uCase->value] = [
            'label'      => $uCase->label(),
            'badgeClass' => $urgencyBadgeMap[$uCase->value] ?? 'badge-neutral',
        ];
    }
    $initialUrgencyBadgeClass = $urgencyBadgeMap[$activeItem->defaultUrgency->value] ?? 'badge-neutral';
    $urgencyMetaJson = json_encode(
        $urgencyMeta,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
    );
    ?>
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <a href="/tickets/create-request" class="btn btn-outline btn-sm">
                <?= svg_icon('arrow-left') ?> <?= _e('tickets.create_request.btn_back_to_catalog') ?>
            </a>
        </div>
    </div>

    <!-- Erfassungsmaske für die gewählte Leistung (2-Spalten-Layout analog Bearbeitungssicht, F-115) -->
    <form method="post" action="/tickets/request"
          enctype="multipart/form-data"
          class="ticket-create-form"
          data-ticket-create-form="request"
          data-urgency-meta="<?= e($urgencyMetaJson ?: '{}') ?>">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <input type="hidden" name="catalog_item_id" value="<?= e($activeItem->id) ?>">

        <div class="grid-ticket-detail">
            <!-- Linke Hauptspalte: Leistungs-Kopf, Betreff, Begründung & separate Karte Zusatzangaben -->
            <div class="form-stack">
                <section class="card form-stack">
                    <div class="catalog-info-box flex-between">
                        <div class="ticket-create-catalog-info">
                            <div class="ticket-create-catalog-badges">
                                <strong><?= e($activeItem->name) ?></strong>
                                <span class="badge badge-neutral"><?= e($activeItem->category) ?></span>
                                <?php if ($activeItem->requiresApproval): ?>
                                    <span class="badge badge-warning"><?= svg_icon('shield', ['class' => 'icon']) ?> <?= _e('tickets.create_request.requires_approval_full') ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="text-muted ticket-create-catalog-desc">
                                <?= e($activeItem->description) ?>
                            </p>
                        </div>
                        <a href="/tickets/create-request" class="btn btn-outline btn-sm ticket-create-switch-btn">
                            <?= _e('tickets.create_request.btn_other_service') ?>
                        </a>
                    </div>

                    <div class="form-group">
                        <label for="title"><?= _e('tickets.common.title_required') ?></label>
                        <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                               value="<?= e($activeItem->defaultTitlePrefix ?? ($activeItem->name . ': ')) ?>"
                               placeholder="<?= _e('tickets.create_request.title_placeholder') ?>">
                    </div>

                    <div class="form-group">
                        <label for="description"><?= _e('tickets.create_request.justification_label') ?></label>
                        <textarea id="description" name="description" rows="6" class="form-control" required minlength="10"
                                  placeholder="<?= _e('tickets.create_request.justification_placeholder') ?>"><?= e($activeItem->defaultDescriptionTemplate ?? '') ?></textarea>
                        <small class="text-muted ticket-create-field-hint">
                            <?= svg_icon('camera', ['class' => 'icon']) ?>
                            <span><?= _e('tickets.common.screenshot_tip_prefix') ?> <kbd><?= _e('tickets.common.screenshot_tip_key_mod') ?></kbd>+<kbd><?= _e('tickets.common.screenshot_tip_key_v') ?></kbd> <?= _e('tickets.common.screenshot_tip_suffix') ?></span>
                        </small>
                    </div>
                </section>

                <?php if ($activeItem->formSchema !== []): ?>
                    <section class="card" id="ticket-create-custom-fields-card">
                        <div class="card-header">
                            <h2><?= _e('tickets.create_request.custom_fields_legend') ?></h2>
                        </div>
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
                    </section>
                <?php endif; ?>
            </div>

            <!-- Rechte Seitenleiste: Identische Reihenfolge zur Bearbeitungssicht (F-115) -->
            <aside class="form-stack ticket-detail-sidebar">
                <!-- 1. Melder & Mitmelder -->
                <details class="card card-collapsible"
                         id="ticket-co-requesters-card"
                         data-co-requester-section="true"
                         data-is-staff="<?= $isStaff ? '1' : '0' ?>"
                         <?= $coReqCardOpen ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.co_requesters.card_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge badge-neutral" data-co-requester-count-badge="true">1</span>
                        </div>
                    </summary>

                    <div class="card-collapsible-content form-stack">
                        <div class="co-requester-list">
                            <div class="co-requester-item co-requester-item-primary"
                                 data-primary-requester-card="true"
                                 data-self-name="<?= e($primaryName) ?>"
                                 data-self-department="<?= e($primaryDepartment) ?>"
                                 data-self-email="<?= e($primaryEmail) ?>">
                                <div class="co-requester-item-info">
                                    <div class="co-requester-item-name">
                                        <span data-primary-requester-name="true"><?= e($primaryName) ?></span>
                                        <span class="badge badge-info"><?= _e('tickets.co_requesters.primary_label') ?></span>
                                    </div>
                                    <div class="co-requester-item-meta<?= $primaryMetaParts === [] ? ' is-hidden' : '' ?>" data-primary-requester-meta="true">
                                        <?= e(implode(' · ', $primaryMetaParts)) ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if ($hasEditableCoReqFields): ?>
                            <div class="form-stack" data-co-requester-controls="true">
                                <?php if ($showOnBehalfField): ?>
                                    <div class="form-group">
                                        <label for="req_on_behalf_of_user_id"><?= _e('tickets.common.on_behalf_of_label') ?></label>
                                        <select id="req_on_behalf_of_user_id" name="on_behalf_of_user_id" class="form-control" data-searchable="true">
                                            <option value=""><?= _e('tickets.common.on_behalf_of_self') ?></option>
                                            <?php foreach ($activeUsers as $uOpt): ?>
                                                <?php if ($uOpt->id === $currentUserId) continue; ?>
                                                <option value="<?= (int) $uOpt->id ?>"
                                                        data-user-name="<?= e($uOpt->fullName()) ?>"
                                                        data-user-department="<?= e($uOpt->department ?? '') ?>"
                                                        data-user-email="<?= e($uOpt->email) ?>">
                                                    <?= e($uOpt->fullName()) ?>
                                                </option>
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
                                        <div class="co-requester-chips is-hidden" data-co-requester-chips="true"></div>
                                        <small class="text-muted"><?= _e('tickets.co_requesters.form_create_hint') ?></small>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if (!$isStaff): ?>
                                <p class="text-muted ticket-create-sidebar-hint<?= $initialCenterAllowsCoReq ? ' is-hidden' : '' ?>" data-co-requester-restricted-hint="true">
                                    <?= svg_icon('lock', ['class' => 'icon']) ?>
                                    <span><?= _e('js.co_requesters.center_restricted_hint') ?></span>
                                </p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="text-muted ticket-create-sidebar-hint">
                                <?= svg_icon($isStaff ? 'info' : 'lock', ['class' => 'icon']) ?>
                                <span><?= !$isStaff && !empty($activeUsers) ? _e('tickets.co_requesters.disabled_for_request_hint') : _e('tickets.co_requesters.empty_list') ?></span>
                            </p>
                        <?php endif; ?>
                    </div>
                </details>

                <!-- 2. Klassifizierung -->
                <details class="card card-collapsible" id="ticket-create-classification-card" open>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.classification_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge <?= e($initialUrgencyBadgeClass) ?>" data-live-urgency-badge="true"><?= e($activeItem->defaultUrgency->label()) ?></span>
                        </div>
                    </summary>

                    <div class="card-collapsible-content form-stack">
                        <?php if (!empty($serviceCenters)): ?>
                            <div class="form-group">
                                <label for="service_center_id"><?= _e('tickets.common.service_center') ?></label>
                                <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true">
                                    <?php foreach ($serviceCenters as $sc): ?>
                                        <option value="<?= e($sc->id) ?>"
                                                data-allow-co-requesters="<?= $sc->allowRequesterCoRequesters ? '1' : '0' ?>"
                                                <?= ($initialSelectedSc !== null && $sc->id === $initialSelectedSc->id) ? 'selected' : '' ?>>
                                            <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <dl class="meta-list ticket-create-meta-list">
                            <dt><?= _e('tickets.show.meta_category') ?></dt>
                            <dd><span class="badge badge-neutral"><?= e($activeItem->category) ?></span></dd>

                            <?php if ($activeItem->requiresApproval): ?>
                                <dt><?= _e('tickets.create_request.classification_approval_label') ?></dt>
                                <dd>
                                    <span class="badge badge-warning">
                                        <?= svg_icon('shield', ['class' => 'icon']) ?> <?= _e('tickets.create_request.requires_approval_short') ?>
                                    </span>
                                </dd>
                            <?php endif; ?>
                        </dl>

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
                </details>

                <!-- 3. Dateianhänge -->
                <?php
                $attachmentInputId   = 'attachment';
                $attachmentPreviewId = 'request-screenshot-preview';
                $attachmentCardId    = 'ticket-create-attachments-card';
                require __DIR__ . '/partials/create_attachments_card.php';
                ?>
            </aside>
        </div>

        <!-- Schlanke Sticky-Aktionsleiste analog zur Bearbeitungssicht -->
        <div class="ticket-sticky-footer-wrap" id="ticket-create-action-bar-wrap">
            <div class="ticket-sticky-footer">
                <div class="ticket-sticky-bar">
                    <div class="ticket-sticky-bar-primary ticket-create-sticky-context">
                        <span class="badge <?= e(TicketType::SERVICE_REQUEST->badgeClass()) ?>"><?= e(TicketType::SERVICE_REQUEST->shortLabel()) ?></span>
                        <strong class="ticket-create-sticky-service-name"><?= e($activeItem->name) ?></strong>
                        <?php if ($activeItem->requiresApproval): ?>
                            <span class="badge badge-warning"><?= svg_icon('shield', ['class' => 'icon']) ?> <?= _e('tickets.create_request.requires_approval_short') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="ticket-sticky-bar-secondary">
                        <a href="/tickets/create-request" class="btn btn-outline btn-sm"><?= _e('tickets.common.cancel') ?></a>
                        <button type="submit" class="btn btn-primary btn-sm"><?= _e('tickets.create_request.btn_submit') ?></button>
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php endif; ?>
