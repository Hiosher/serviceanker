<?php
/**
 * @var list<\App\Models\UserPosition> $userPositions
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var list<\App\Models\User> $allUsers
 * @var list<\App\Models\OrgPosition> $allPositions
 * @var int $currentUserId
 * @var int|null $selectedCiId
 */
$allPositions = $allPositions ?? [];
$selectedCiId = (int) ($selectedCiId ?? 0);
$entitlementsJson = json_encode(array_values(array_map(static function (\App\Models\IrmEntitlement $ent): array {
    return [
        'id'          => $ent->id,
        'ci_id'       => $ent->ciId,
        'name'        => $ent->name,
        'identifier'  => $ent->identifier,
        'risk'        => $ent->riskLevel->label(),
        'description' => $ent->description ?? '',
    ];
}, $allEntitlements ?? [])), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div class="card">
    <div class="card-header">
        <h2>Berechtigung anfordern (Service-Katalog)</h2>
    </div>

    <div class="card-body">
        <form method="POST" action="/irm/request" class="form-stack" data-irm-request-form="true" data-entitlements="<?= e((string) $entitlementsJson) ?>">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="ci_id">1. Anwendung / System (CI) *</label>
                <select id="ci_id" name="ci_id" class="form-control" data-searchable="true" required>
                    <option value="">-- Anwendung auswählen --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="entitlement_id">2. Gewünschte Berechtigung / Rolle *</label>
                <?php
                $initialMatching = $selectedCiId > 0
                    ? array_values(array_filter($allEntitlements ?? [], static fn($e) => $e->ciId === $selectedCiId))
                    : [];
                ?>
                <select id="entitlement_id" name="entitlement_id" class="form-control" data-searchable="true" required <?= $selectedCiId > 0 && !empty($initialMatching) ? '' : 'disabled' ?>>
                    <?php if ($selectedCiId > 0): ?>
                        <?php if (empty($initialMatching)): ?>
                            <option value="">-- Keine Berechtigungen für diese Anwendung vorhanden --</option>
                        <?php else: ?>
                            <option value="">-- Berechtigung / Rolle auswählen (<?= (int) count($initialMatching) ?> verfügbar) --</option>
                            <?php foreach ($initialMatching as $ent): ?>
                                <option value="<?= (int) $ent->id ?>" title="<?= e($ent->description ?? '') ?>">
                                    <?= e($ent->name) ?> (<?= e($ent->identifier) ?>) [Risiko: <?= e($ent->riskLevel->label()) ?>]
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <option value="">-- Zuerst eine Anwendung auswählen --</option>
                    <?php endif; ?>
                </select>
                <small id="entitlement_hint" class="text-muted <?= $selectedCiId > 0 && empty($initialMatching) ? 'd-block' : 'd-none' ?>">
                    <?= $selectedCiId > 0 && empty($initialMatching) ? 'Für das ausgewählte System wurden noch keine Berechtigungen oder Rollen hinterlegt.' : '' ?>
                </small>
                <div id="entitlement_detail_box" class="irm-entitlement-detail-box d-none">
                    <span id="entitlement_detail_desc"></span>
                </div>
            </div>

            <div class="form-group">
                <label>3. Berechtigungsempfänger *</label>
                <div class="radio-inline-group">
                    <label class="radio-inline-label">
                        <input type="radio" name="recipient_type" value="position" id="recipient_type_position" checked>
                        <span>Organisatorische Stelle (Standard)</span>
                    </label>
                    <label class="radio-inline-label">
                        <input type="radio" name="recipient_type" value="user" id="recipient_type_user">
                        <span>Einzelperson (Sonderrecht / Ausnahme)</span>
                    </label>
                </div>

                <div id="position_recipient_wrapper">
                    <select id="target_position_id" name="target_position_id" class="form-control" data-searchable="true" required>
                        <option value="">-- Organisatorische Stelle auswählen --</option>
                        <?php foreach ($allPositions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>">
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' [' . e($pos->department) . ']' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="user_recipient_wrapper" class="d-none">
                    <div class="alert alert-warning irm-special-rights-alert">
                        <?= svg_icon('warning', ['class' => 'irm-alert-icon']) ?>
                        <div>
                            <strong>Vermerk zu Sonderrechten:</strong>
                            Direkte Zuweisungen an Einzelpersonen stellen personengebundene Sonderrechte dar und sind nur in begründeten Ausnahmefällen zulässig (z. B. befristete Vertretung, Sonderprojekt). Solche Sonderrechte erfordern eine gesonderte Begründung sowie eine 4-Augen-Freigabe durch Führungskraft und Fachverantwortlichen.
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="target_user_id">Person auswählen *</label>
                        <select id="target_user_id" name="target_user_id" class="form-control" data-searchable="true">
                            <option value="<?= (int) $currentUserId ?>">Für mich selbst beantragen</option>
                            <?php foreach ($allUsers as $u): ?>
                                <?php if ($u->id !== $currentUserId): ?>
                                    <option value="<?= (int) $u->id ?>">Für Mitarbeiter: <?= e($u->fullName()) ?> (<?= e($u->username) ?>)</option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-0">
                        <label for="exception_justification">Gesonderte Begründung für das Sonderrecht (Ausnahme) *</label>
                        <textarea id="exception_justification" name="exception_justification" class="form-control" rows="3" placeholder="Bitte begründe separat, warum dieses Recht direkt der Person und nicht der organisatorischen Stelle zugewiesen werden muss (z. B. befristetes Sonderprojekt, Vertretung)..."></textarea>
                    </div>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="validity_type">4. Gültigkeitsdauer *</label>
                    <select id="validity_type" name="validity_type" class="form-control">
                        <option value="permanent">Dauerhaft (Unbefristet)</option>
                        <option value="temporary">Befristet bis Stichtag (Sonderprojekt)</option>
                    </select>
                </div>
                <div class="form-group mb-0 d-none" id="valid_until_container">
                    <label for="valid_until">Ablaufdatum (Stichtag) *</label>
                    <input type="date" id="valid_until" name="valid_until" class="form-control" min="<?= e(date('Y-m-d')) ?>">
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="justification">5. Fachliche Begründung *</label>
                <textarea id="justification" name="justification" class="form-control" rows="4" placeholder="Bitte begründe den Bedarf für diese Berechtigung (z. B. Aufgabenübernahme, Tätigkeitsbereich)..." required></textarea>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary">Berechtigungsantrag einreichen</button>
            </div>
        </form>
    </div>
</div>
