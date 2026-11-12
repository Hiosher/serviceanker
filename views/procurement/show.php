<?php
/**
 * @var \App\Models\AppProcurementRequest $procurement
 * @var list<\App\Models\AppProcurementGateInstance> $gates
 * @var list<\App\Models\AppProcurementGateInstance> $myActiveGates
 * @var list<\App\Models\AppProcurementComment> $comments
 * @var list<\App\Models\AppProcurementAttachment> $attachments
 * @var list<\App\Models\AppProcurementGateVote> $votes
 * @var list<\App\Models\AppProcurementClarification> $clarifications
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 * @var bool $canDecideGates
 * @var bool $canTransition
 * @var bool $canExportPdf
 * @var bool $aiAvailable
 */

$votes = $votes ?? [];
$clarifications = $clarifications ?? [];
$myActiveGates = $myActiveGates ?? [];
$serviceCenterMap = $serviceCenterMap ?? [];
$positionMap = $positionMap ?? [];
$roleMap = $roleMap ?? [];
$userMap = $userMap ?? [];
$serviceCenters = $serviceCenters ?? [];
$positions = $positions ?? [];
$users = $users ?? [];
$userServiceCenterIds = $userServiceCenterIds ?? [];
$userPositionIds = $userPositionIds ?? [];

$blueprintSnapshot = $procurement->blueprintSnapshot;
$intakeSchema = is_array($blueprintSnapshot['intake_form_schema'] ?? null) ? $blueprintSnapshot['intake_form_schema'] : [];
$govSchema    = is_array($blueprintSnapshot['governance_form_schema'] ?? null) ? $blueprintSnapshot['governance_form_schema'] : [];
$allFieldSchemas = array_merge($govSchema, $intakeSchema);
$intakeLabels = [];
$intakeOptionsMap = [];
foreach ($allFieldSchemas as $field) {
    $k = (string) ($field['key'] ?? '');
    if ($k !== '') {
        $intakeLabels[$k] = (string) ($field['label'] ?? $k);
        $optSource = (string) ($field['options_source'] ?? 'custom');
        if ($optSource === 'irm_positions') {
            $intakeOptionsMap[$k] = $positionMap;
        } elseif ($optSource === 'roles') {
            $intakeOptionsMap[$k] = $roleMap;
        } elseif ($optSource === 'users') {
            $intakeOptionsMap[$k] = $userMap;
        } elseif (isset($field['options']) && is_array($field['options'])) {
            foreach ($field['options'] as $optKey => $opt) {
                if (is_array($opt)) {
                    $oVal = (string) ($opt['value'] ?? $optKey);
                    $oLbl = (string) ($opt['label'] ?? $oVal);
                } elseif (is_string($optKey) && !is_numeric($optKey)) {
                    $oVal = (string) $optKey;
                    $oLbl = (string) $opt;
                } else {
                    $oVal = (string) $opt;
                    $oLbl = (string) $opt;
                }
                $intakeOptionsMap[$k][$oVal] = $oLbl;
            }
        }
    }
}

$gateTitlesByKey = [];
foreach ($gates as $g) {
    $gateTitlesByKey[$g->gateKey] = $g->gateTitle;
}

$resolveAssigneeLabel = static function (\App\Models\AppProcurementGateInstance $gate) use ($roleMap, $serviceCenterMap, $positionMap, $userMap): string {
    $type = $gate->assigneeType;
    $val  = $gate->assigneeValue;

    if ($type === 'role') {
        $rName = $roleMap[$val] ?? \App\Enums\UserRole::tryFrom($val)?->label() ?? $val;
        return 'Rolle: ' . $rName;
    }
    if ($type === 'service_center') {
        $scName = $serviceCenterMap[(int) $val] ?? null;
        return 'Service-Center: ' . ($scName ?? ('#' . $val));
    }
    if ($type === 'position') {
        $posName = $positionMap[(int) $val] ?? null;
        return 'Stelle: ' . ($posName ?? ('#' . $val));
    }
    if ($type === 'user') {
        $uName = $userMap[(int) $val] ?? null;
        return 'Benutzer: ' . ($uName ?? ('#' . $val));
    }
    if ($type === 'requester') {
        $uName = $userMap[(int) $val] ?? null;
        return 'Antragsteller' . ($uName ? ': ' . $uName : '');
    }
    if ($type === 'business_owner') {
        return 'Anwendungsverantwortung (Business Owner)';
    }
    if ($type === 'functional_admin') {
        return 'Fachliche Administration';
    }
    if ($type === 'technical_owner') {
        return 'Technische Administration (Technical Owner)';
    }

    return ucfirst($type) . ': ' . $val;
};

// Gates nach Stage gruppieren
$gatesByStage = [];
$conditionsList = [];
foreach ($gates as $gate) {
    $gatesByStage[$gate->stageOrder . '|' . $gate->stageTitle][] = $gate;
    if ($gate->conditionsText !== null && trim($gate->conditionsText) !== '') {
        $conditionsList[] = [
            'gate_title' => $gate->gateTitle,
            'decided_by' => $gate->decidedByName ?? 'Prüfer',
            'text'       => $gate->conditionsText,
        ];
    }
}

// F-055: Aufteilung in abgeschlossene (nach oben verlagerte) und noch aktive/offene Arbeitsphasen
$completedStages = [];
$activeOrPendingStages = [];
$closedStageOrders = [];

foreach ($gatesByStage as $stageKey => $stageGates) {
    $parts = explode('|', $stageKey, 2);
    $sOrder = (int) ($parts[0] ?? 0);
    $sTitle = $parts[1] ?? $stageKey;

    $totalGates = count($stageGates);
    $satisfiedCount = 0;
    $hasActive = false;
    $hasRejected = false;
    $allDecided = true;

    foreach ($stageGates as $sg) {
        if ($sg->status->isSatisfied()) {
            $satisfiedCount++;
        }
        if ($sg->isActionable()) {
            $hasActive = true;
        }
        if ($sg->status === \App\Enums\ProcurementGateStatus::REJECTED) {
            $hasRejected = true;
        }
        if (!$sg->isDecided()) {
            $allDecided = false;
        }
    }

    $isCompleted = ($totalGates > 0 && ($allDecided || $hasRejected));

    if ($isCompleted) {
        $completedStages[$stageKey] = [
            'order'          => $sOrder,
            'title'          => $sTitle,
            'gates'          => $stageGates,
            'satisfiedCount' => $satisfiedCount,
            'totalCount'     => $totalGates,
            'hasRejected'    => $hasRejected,
        ];
        $closedStageOrders[] = $sOrder;
    } else {
        $activeOrPendingStages[$stageKey] = $stageGates;
    }
}

$maxClosedStageOrder = $closedStageOrders !== [] ? max($closedStageOrders) : null;

$votesByGate = [];
foreach ($votes ?? [] as $v) {
    $votesByGate[$v->gateInstanceId][] = $v;
}
?>
<div class="mb-3 flex-between">
    <a href="/app-procurement" class="btn btn-outline btn-sm">&larr; Zurück zur Verfahrensübersicht</a>
    <div class="d-flex gap-2">
        <?php if (!empty($canAdhoc) && !$procurement->status->isTerminal()): ?>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modal-adhoc-gate').style.display='flex'">
                ⚡ + Ad-hoc Gate einfügen
            </button>
        <?php endif; ?>
        <?php if ($canExportPdf): ?>
            <a href="/app-procurement/<?= e((string) $procurement->id) ?>/pdf" class="btn btn-primary btn-sm">
                <?= svg_icon('file-text') ?> Vollständiges Beschaffungs-PDF erzeugen
            </a>
        <?php endif; ?>
    </div>
</div>

<?php
$pipelineStep = match ($procurement->status) {
    \App\Enums\ProcurementStatus::DRAFT => 1,
    \App\Enums\ProcurementStatus::SUBMITTED => 2,
    \App\Enums\ProcurementStatus::IN_REVIEW, \App\Enums\ProcurementStatus::CLARIFICATION_NEEDED => ($procurement->currentStageKey === 'stage_0_triage' ? 2 : 3),
    \App\Enums\ProcurementStatus::APPROVED, \App\Enums\ProcurementStatus::APPROVED_WITH_CONDITIONS => 4,
    \App\Enums\ProcurementStatus::PURCHASING, \App\Enums\ProcurementStatus::ROLLOUT, \App\Enums\ProcurementStatus::COMPLETED => 5,
    default => 0,
};
$isTerminalRejected = in_array($procurement->status, [\App\Enums\ProcurementStatus::REJECTED, \App\Enums\ProcurementStatus::CANCELLED], true);
?>

<!-- Visuelle Chevron-Prozessleiste (Pipeline-Fortschritt) -->
<div class="card mb-3" style="background:#fff;border:1px solid var(--border-color,#e2e8f0);box-shadow:0 1px 3px rgba(0,0,0,0.04);">
    <div class="card-body py-2 px-3">
        <div style="display:grid;grid-template-columns:repeat(5, 1fr);gap:0.5rem;align-items:center;" class="proc-pipeline">
            <?php
            $steps = [
                1 => '1. Entwurf',
                2 => '2. Vorprüfung',
                3 => '3. Fachprüfung',
                4 => '4. Freigabe',
                5 => '5. Go-Live',
            ];
            foreach ($steps as $sNum => $sTitle):
                $isPassed = $pipelineStep > $sNum && !$isTerminalRejected;
                $isCurrent = $pipelineStep === $sNum && !$isTerminalRejected;
                $bg = $isPassed ? '#ecfdf5' : ($isCurrent ? '#eff6ff' : '#f8fafc');
                $border = $isPassed ? '#10b981' : ($isCurrent ? '#3b82f6' : '#e2e8f0');
                $textColor = $isPassed ? '#065f46' : ($isCurrent ? '#1e40af' : '#64748b');
                $icon = $isPassed ? '✓ ' : ($isCurrent ? '▶ ' : '');
            ?>
                <div style="background:<?= $bg ?>;border:1px solid <?= $border ?>;border-radius:6px;padding:0.45rem 0.6rem;text-align:center;">
                    <div style="font-size:0.8rem;font-weight:700;color:<?= $textColor ?>;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= $icon ?><?= e($sTitle) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($isTerminalRejected): ?>
            <div class="mt-2 text-center text-danger small font-weight-bold">
                ⚠️ Vorgang beendet: <?= e($procurement->status->label()) ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($procurement->status === \App\Enums\ProcurementStatus::REJECTED): ?>
    <div class="card mb-4" style="border:2px solid #ef4444;background:#fef2f2;">
        <div class="card-body flex-between" style="gap:1rem;flex-wrap:wrap;">
            <div>
                <h3 class="h5 mb-1" style="color:#991b1b;">🛑 Dieser Beschaffungsantrag wurde abgelehnt</h3>
                <p class="small mb-0" style="color:#b91c1c;">
                    Das Verfahren wurde in einem Prüf-Gate abgelehnt und ist beendet. Du kannst aus diesem Vorgang einen neuen Entwurf starten, der alle Daten, Fragebogen-Antworten und allgemeinen Anhänge übernimmt.
                </p>
            </div>
            <?php if (!empty($canRestart)): ?>
                <div>
                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/restart" style="margin:0;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('Möchten Sie einen neuen Vorgang im Entwurfsstatus auf Basis dieses abgelehnten Antrags starten? Die Intake-Daten und allgemeinen Anhänge werden übernommen.');">
                            🔄 Neuen Vorgang aus Vorlage starten
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($successors)): ?>
    <div class="card mb-4" style="border-left:4px solid #3b82f6;">
        <div class="card-body">
            <h4 class="h6 mb-2">📋 Nachfolge-Vorgänge zu diesem Antrag:</h4>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($successors as $succ): ?>
                    <div class="d-flex align-items-center justify-content-between p-2 rounded" style="background:var(--color-bg-secondary, #f8fafc);border:1px solid var(--color-border, #e2e8f0);">
                        <div class="d-flex align-items-center gap-2">
                            <a href="/app-procurement/<?= e((string) $succ->id) ?>" class="font-weight-bold">
                                <code><?= e($succ->requestNumber) ?></code> &ndash; <?= e($succ->title) ?>
                            </a>
                            <span class="badge <?= e($succ->status->badgeClass()) ?>"><?= e($succ->status->label()) ?></span>
                        </div>
                        <small class="text-muted"><?= e($succ->createdAt->format('d.m.Y H:i')) ?> Uhr</small>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($procurement->replacesProcurementId !== null): ?>
    <div class="alert alert-info mb-4" style="border-left:4px solid #2563eb;">
        <div class="d-flex align-items-start gap-2">
            <span style="font-size:1.3rem;">ℹ️</span>
            <div class="flex-grow-1">
                <strong>Nachfolge-Antrag:</strong> Dieser Vorgang basiert auf dem zuvor abgelehnten Antrag
                <a href="/app-procurement/<?= e((string) $procurement->replacesProcurementId) ?>" class="font-weight-bold">
                    <code><?= e($procurement->replacesRequestNumber ?? ('#' . $procurement->replacesProcurementId)) ?></code>
                    <?php if (!empty($predecessorProc)): ?>
                        (<?= e($predecessorProc->applicationName) ?>)
                    <?php endif; ?>
                </a>.
                <?php if (!empty($rejectionDetails)): ?>
                    <div class="mt-2 p-2 rounded" style="background:rgba(239, 68, 68, 0.08);border:1px solid rgba(239, 68, 68, 0.2);color:#991b1b;">
                        <div class="small font-weight-bold">
                            🛑 Ablehnungsgrund im Vorgänger-Gate „<?= e((string) ($rejectionDetails['gate_title'] ?? '')) ?>“:
                        </div>
                        <div class="small mt-1" style="white-space:pre-wrap;"><?= e((string) ($rejectionDetails['decision_comment'] ?? 'Keine Begründung angegeben')) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($procurement->status === \App\Enums\ProcurementStatus::DRAFT): ?>
    <div class="card mb-4" style="border:2px solid #3b82f6;background:#eff6ff;">
        <div class="card-body flex-between" style="gap:1rem;flex-wrap:wrap;">
            <div>
                <h3 class="h5 mb-1" style="color:#1e3a8a;">📝 Dieser Antrag befindet sich noch im Entwurf</h3>
                <p class="small mb-0" style="color:#1e40af;">
                    Die Beschaffung wurde noch nicht gestartet. Du kannst den Entwurf vervollständigen, alle Antworten bearbeiten und das Verfahren starten.
                </p>
            </div>
            <div class="d-flex gap-2">
                <a href="/app-procurement/<?= e((string) $procurement->id) ?>/edit" class="btn btn-primary btn-sm">
                    ✏️ Entwurf bearbeiten
                </a>
                <?php if ($procurement->requesterUserId === ($currentUserId ?? 0) || ($roleSlug ?? '') === 'admin' || !empty($canManage)): ?>
                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/submit" style="margin:0;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <button type="submit" class="btn btn-success btn-sm">
                            🚀 Verbindlich einreichen
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($procurement->isSlaPaused()): ?>
    <div class="alert alert-warning mb-3 d-flex align-items-center gap-2">
        <span style="font-size:1.25rem;">⏸️</span>
        <div>
            <strong>SLA aktuell pausiert:</strong> Es liegt eine offene Rückfrage an den Antragsteller vor. Die SLA-Bearbeitungszeit ist angehalten, bis die Rückfrage beantwortet wird.
        </div>
    </div>
<?php endif; ?>

<!-- ⚡ Fachprüfer-Cockpit (Mein Prüf-Fokus) – F-055: Prioritär ganz oben platziert -->
<?php if ($myActiveGates !== []): ?>
    <div class="card mb-4" style="border:2px solid var(--primary,#2563eb);background:#eff6ff;box-shadow:0 4px 12px rgba(37,99,235,0.08);">
        <div class="card-header flex-between" style="background:#dbeafe;border-bottom:1px solid #bfdbfe;">
            <div>
                <h2 class="h5 mb-0 font-weight-bold" style="color:#1e40af;"><?= count($myActiveGates) === 1 ? ' Aufgabe' : (count($myActiveGates) . ' Aufgaben') ?> zur Bearbeitung</h2>
            </div>
        </div>
        <div class="card-body">
            <?php foreach ($myActiveGates as $mGate): ?>
                <div class="p-3 mb-2" style="background:#fff;border:1px solid #bfdbfe;border-radius:6px;">
                    <div class="flex-between align-items-center">
                        <div>
                            <h3 class="h6 mb-1 font-weight-bold" style="color:#1e3a8a;">
                                <?= e($mGate->gateTitle) ?>
                            </h3>
                            <div class="small text-muted">
                                <?php if ($mGate->slaTargetMinutes): ?>
                                    &middot; SLA-Ziel: <?= e((string) $mGate->slaTargetMinutes) ?> Min.
                                <?php endif; ?>
                                <?php if ($mGate->requiredApprovalsCount > 1): ?>
                                    &middot; Quorum: <?= e((string) $mGate->approvalsReceivedCount) ?>/<?= e((string) $mGate->requiredApprovalsCount) ?> Stimmen
                                <?php endif; ?>
                            </div>
                        </div>
                        <div>
                            <a href="#gate-card-<?= e((string) $mGate->id) ?>" class="btn btn-primary btn-sm">
                                Zur Prüfung &darr;
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Dossier-Kopfbereich -->
<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <code><?= e($procurement->requestNumber) ?></code>
                <span class="badge <?= e($procurement->status->badgeClass()) ?>">
                    <?= e($procurement->status->label()) ?>
                </span>
            </div>
            <h1 class="h3 mb-0">
                <?= e($procurement->applicationName) ?>
                <?php if ($procurement->targetVersion): ?>
                    <span class="text-muted">(<?= e($procurement->targetVersion) ?>)</span>
                <?php endif; ?>
                &ndash; <span class="font-weight-normal"><?= e($procurement->vendorName) ?></span>
            </h1>
        </div>
    </div>
    <div class="card-body">
        <div class="grid-stats">
            <div>
                <div class="small text-muted">Antragsteller</div>
                <strong><?= e($procurement->requesterName ?? ('User #' . $procurement->requesterUserId)) ?></strong>
            </div>
            <div>
                <div class="small text-muted">Anwendungsverantwortung</div>
                <strong>
                    <?php
                    if ($procurement->businessOwnerType === 'position' && isset($positionMap[(int) $procurement->businessOwnerValue])) {
                        echo e('Stelle: ' . $positionMap[(int) $procurement->businessOwnerValue]);
                    } elseif ($procurement->businessOwnerType === 'role' && !empty($procurement->businessOwnerValue)) {
                        echo e('Rolle: ' . ($roleMap[$procurement->businessOwnerValue] ?? $procurement->businessOwnerValue));
                    } else {
                        echo e($procurement->businessOwnerName ?? 'Nicht zugewiesen');
                    }
                    ?>
                </strong>
            </div>
            <div>
                <div class="small text-muted">Fachliche Administration</div>
                <strong>
                    <?php
                    if ($procurement->functionalAdminType === 'position' && isset($positionMap[(int) $procurement->functionalAdminValue])) {
                        echo e('Stelle: ' . $positionMap[(int) $procurement->functionalAdminValue]);
                    } elseif ($procurement->functionalAdminType === 'role' && !empty($procurement->functionalAdminValue)) {
                        echo e('Rolle: ' . ($roleMap[$procurement->functionalAdminValue] ?? $procurement->functionalAdminValue));
                    } else {
                        echo e($procurement->functionalAdminName ?? 'Nicht zugewiesen');
                    }
                    ?>
                </strong>
            </div>
            <div>
                <div class="small text-muted">Technische Administration</div>
                <strong>
                    <?php
                    if ($procurement->technicalOwnerType === 'position' && isset($positionMap[(int) $procurement->technicalOwnerValue])) {
                        echo e('Stelle: ' . $positionMap[(int) $procurement->technicalOwnerValue]);
                    } elseif ($procurement->technicalOwnerType === 'role' && !empty($procurement->technicalOwnerValue)) {
                        echo e('Rolle: ' . ($roleMap[$procurement->technicalOwnerValue] ?? $procurement->technicalOwnerValue));
                    } else {
                        echo e($procurement->technicalOwnerName ?? 'Nicht zugewiesen');
                    }
                    ?>
                </strong>
            </div>
        </div>

        <?php if ($procurement->hasLinkedTransitionArtifacts()): ?>
            <div class="mt-3 p-3" style="background:#ecfdf5;border:1px solid #6ee7b7;border-radius:6px;">
                <strong style="color:#065f46;">✓ Go-Live Transition abgeschlossen – Verknüpfte Betriebs-Artefakte:</strong>
                <div class="d-flex gap-3 mt-1 flex-wrap">
                    <?php if ($procurement->linkedCmdbCiId !== null): ?>
                        <a href="/cmdb/<?= e((string) $procurement->linkedCmdbCiId) ?>" class="badge badge-success">
                            CMDB Configuration Item #<?= e((string) $procurement->linkedCmdbCiId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedContractId !== null): ?>
                        <a href="/contracts/<?= e((string) $procurement->linkedContractId) ?>" class="badge badge-success">
                            SAM Vertrag #<?= e((string) $procurement->linkedContractId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedLicenseId !== null): ?>
                        <a href="/licenses" class="badge badge-success">
                            SAM Lizenzpool #<?= e((string) $procurement->linkedLicenseId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedChangeTicketId !== null): ?>
                        <a href="/tickets/<?= e((string) $procurement->linkedChangeTicketId) ?>" class="badge badge-info">
                            Rollout-Change Ticket #<?= e((string) $procurement->linkedChangeTicketId) ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- F-055: Antrags- & Fachfragen des Antragstellers (Intake-Stammdaten) -->
        <details class="mt-4" open style="background:var(--color-bg-secondary,#f8fafc);border:1px solid var(--border-color,#e2e8f0);border-radius:6px;padding:0.75rem 1rem;">
            <summary class="font-weight-bold d-flex align-items-center justify-content-between" style="cursor:pointer;list-style:none;user-select:none;color:var(--text-color,#1e293b);">
                <div class="d-flex align-items-center gap-2">
                    <span class="text-muted" style="font-size:0.85rem;">▼</span>
                    <span>📋 Antragsangaben &amp; Fachfragen des Antragstellers</span>
                </div>
                <span class="badge badge-secondary font-weight-normal"><?= count($procurement->intakeData) ?> Felder erfasst</span>
            </summary>
            <div class="mt-3 pt-2" style="border-top:1px solid var(--border-color,#e2e8f0);">
                <?php if ($procurement->intakeData === []): ?>
                    <p class="text-muted small mb-0">Keine zusätzlichen Fachfragen im Intake erfasst.</p>
                <?php else: ?>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:0.75rem;">
                        <?php foreach ($procurement->intakeData as $k => $v): ?>
                            <div class="p-2 rounded" style="background:#fff;border:1px solid var(--border-color,#e2e8f0);">
                                <div class="small text-muted font-weight-bold mb-1"><?= e($intakeLabels[$k] ?? (string) $k) ?></div>
                                <div style="font-size:0.9rem;">
                                    <?php
                                    if (is_scalar($v)) {
                                        $vStr = (string) $v;
                                        if (isset($intakeOptionsMap[$k][$vStr])) {
                                            echo e($intakeOptionsMap[$k][$vStr]) . ' <span class="text-muted small">(' . e($vStr) . ')</span>';
                                        } elseif ($vStr === 'yes') {
                                            echo '<span class="badge badge-success">✓ Ja</span>';
                                        } elseif ($vStr === 'no') {
                                            echo '<span class="badge badge-secondary">Nein</span>';
                                        } else {
                                            echo nl2br(e($vStr));
                                        }
                                    } else {
                                        echo e((string) json_encode($v, JSON_UNESCAPED_UNICODE));
                                    }
                                    ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </details>

        <!-- F-055: Abgeschlossene Prüfphasen (Progressiver Dossier-Verlauf) -->
        <?php if ($completedStages !== []): ?>
            <div class="mt-4 pt-3" style="border-top:2px solid var(--border-color,#e2e8f0);">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h3 class="h5 mb-0 d-flex align-items-center gap-2" style="color:var(--text-color,#0f172a);">
                        <span>📜 Abgeschlossene Phasen &amp; Freigabeprotokoll</span>
                    </h3>
                    <span class="badge badge-success font-weight-normal"><?= count($completedStages) ?> <?= count($completedStages) === 1 ? 'Phase abgeschlossen' : 'Phasen abgeschlossen' ?></span>
                </div>

                <div class="d-flex flex-column gap-3">
                    <?php foreach ($completedStages as $sKey => $sData): ?>
                        <?php
                        $isLatestClosed = ($sData['order'] === $maxClosedStageOrder);
                        $stageBorder = $sData['hasRejected'] 
                            ? 'border-left:4px solid var(--danger,#ef4444);background:#fff5f5;' 
                            : 'border-left:4px solid var(--success,#10b981);background:#f8fafc;';
                        $badgeClass = $sData['hasRejected'] ? 'badge-danger' : 'badge-success';
                        $badgeText = $sData['hasRejected'] 
                            ? '✕ Abgelehnt (' . $sData['satisfiedCount'] . '/' . $sData['totalCount'] . ')' 
                            : '✓ Abgeschlossen (' . $sData['satisfiedCount'] . '/' . $sData['totalCount'] . ')';
                        ?>
                        <details class="p-3 rounded mb-3" style="border:1px solid var(--border-color,#cbd5e1);<?= $stageBorder ?>">
                            <summary class="d-flex align-items-center justify-content-between" style="cursor:pointer;list-style:none;user-select:none;">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="text-muted" style="font-size:0.85rem;">▼</span>
                                    <strong style="font-size:1rem;color:var(--text-color,#1e293b);"><?= e($sData['title']) ?></strong>
                                </div>
                                <span class="badge <?= e($badgeClass) ?>"><?= e($badgeText) ?></span>
                            </summary>

                            <div class="mt-3 pt-2" style="border-top:1px solid rgba(0,0,0,0.06);">
                                <?php foreach ($sData['gates'] as $gate): ?>
                                    <div class="mb-3 p-3 rounded" style="background:#fff;border:1px solid var(--border-color,#e2e8f0);box-shadow:0 1px 2px rgba(0,0,0,0.03);">
                                        <div class="d-flex align-items-start justify-content-between mb-2">
                                            <div>
                                                <h4 class="h6 mb-1 font-weight-bold" style="color:var(--text-color,#0f172a);">
                                                    <?= e($gate->gateTitle) ?>
                                                </h4>
                                                <div class="small text-muted">
                                                    Zuständigkeit: <?= e($resolveAssigneeLabel($gate)) ?>
                                                    <?php if ($gate->decidedAt !== null): ?>
                                                        &middot; Entschieden am <?= e($gate->decidedAt->format('d.m.Y H:i')) ?> Uhr von <strong><?= e($gate->decidedByName ?? ('User #' . $gate->decidedByUserId)) ?></strong>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <span class="badge <?= e($gate->status->badgeClass()) ?>"><?= e($gate->status->label()) ?></span>
                                        </div>

                                        <?php if ($gate->status === \App\Enums\ProcurementGateStatus::REJECTED): ?>
                                            <div class="p-2 mb-2 rounded" style="background:#fee2e2;border:1px solid #fca5a5;color:#991b1b;">
                                                <div class="small font-weight-bold">🛑 Ablehnungsentscheidung &amp; Begründung:</div>
                                                <div class="small mt-1" style="white-space:pre-wrap;"><?= e($gate->decisionComment ?? 'Keine Begründung angegeben') ?></div>
                                            </div>
                                        <?php elseif ($gate->decisionComment): ?>
                                            <div class="small text-muted mb-2 font-italic">
                                                Kommentar: „<?= e($gate->decisionComment) ?>“
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($gate->conditionsText): ?>
                                            <div class="p-2 mb-2 rounded small" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;">
                                                <strong>⚠️ Erteilte Auflagen:</strong> <?= nl2br(e($gate->conditionsText)) ?>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Erfasste Formularinhalte / Fachdaten -->
                                        <?php if ($gate->formData !== []): ?>
                                            <div class="p-2 rounded mt-2" style="background:var(--color-bg-secondary,#f8fafc);border:1px solid var(--border-color,#f1f5f9);">
                                                <div class="small text-muted font-weight-bold mb-1">Erfasste Prüfinformationen:</div>
                                                <?php foreach ($gate->formSchema as $field): ?>
                                                    <?php
                                                    $fKey    = (string) ($field['key'] ?? '');
                                                    $fLabel  = (string) ($field['label'] ?? $fKey);
                                                    $rawAns  = $gate->formData[$fKey] ?? null;
                                                    $ansText = '–';
                                                    if ($rawAns !== null && $rawAns !== '') {
                                                        if (is_scalar($rawAns)) {
                                                            $strAns = (string) $rawAns;
                                                            $ansText = $strAns;
                                                            if (isset($field['options']) && is_array($field['options'])) {
                                                                foreach ($field['options'] as $optKey => $optVal) {
                                                                    if (is_array($optVal)) {
                                                                        $oK = (string) ($optVal['value'] ?? $optKey);
                                                                        $oL = (string) ($optVal['label'] ?? $oK);
                                                                    } elseif (is_string($optKey) && !is_numeric($optKey)) {
                                                                        $oK = (string) $optKey;
                                                                        $oL = (string) $optVal;
                                                                    } else {
                                                                        $oK = (string) $optVal;
                                                                        $oL = (string) $optVal;
                                                                    }
                                                                    if ($oK === $strAns) {
                                                                        $ansText = $oL;
                                                                        break;
                                                                    }
                                                                }
                                                            } elseif ($strAns === 'yes') {
                                                                $ansText = 'Ja';
                                                            } elseif ($strAns === 'no') {
                                                                $ansText = 'Nein';
                                                            }
                                                        } else {
                                                            $ansText = json_encode($rawAns, JSON_UNESCAPED_UNICODE);
                                                        }
                                                    }
                                                    ?>
                                                    <div class="small mb-1">
                                                        <span class="text-muted"><?= e($fLabel) ?>:</span> <strong><?= e($ansText) ?></strong>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Test-Matrix bei Test-Gates einbinden falls vorhanden -->
                                        <?php 
                                        $hasTestCasesForGate = !empty($testCasesByGate[$gate->id]);
                                        $isGateTest = (isset($testService) && $testService->isTestGate($gate->gateKey, $gate->id)) || $hasTestCasesForGate;
                                        ?>
                                        <?php if ($isGateTest && $hasTestCasesForGate): ?>
                                            <details class="mt-2" style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:4px;padding:0.4rem 0.6rem;">
                                                <summary class="small font-weight-bold" style="color:#166534;cursor:pointer;">
                                                    🧪 Dokumentierte Testfälle ansehen (<?= count($testCasesByGate[$gate->id]) ?> Testfälle)
                                                </summary>
                                                <div class="mt-2">
                                                    <?php 
                                                    $testCases = $testCasesByGate[$gate->id];
                                                    $canDecideThisGate = false;
                                                    $canReassignThisGate = false;
                                                    require __DIR__ . '/_test_matrix.php'; 
                                                    ?>
                                                </div>
                                            </details>
                                        <?php endif; ?>

                                        <!-- F-055: LIFO-Wiedereröffnung NUR für die zuletzt geschlossene Phase -->
                                        <?php if ($gate->isDecided() && !empty($canReopen) && !$procurement->status->isTerminal() && $isLatestClosed): ?>
                                            <details class="mt-2" style="background:#fff1f2;border:1px solid #fecdd3;border-radius:4px;padding:0.4rem 0.6rem;">
                                                <summary class="small font-weight-bold" style="color:#9f1239;cursor:pointer;">
                                                    ↺ Aufgabe wiedereröffnen (zuletzt geschlossene Phase)
                                                </summary>
                                                <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/reopen" class="mt-2">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <div class="form-group mb-2">
                                                        <label class="small font-weight-bold">Begründung der Wiedereröffnung *</label>
                                                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="z. B. Sicherheitsanforderungen haben sich geändert..." required>
                                                    </div>
                                                    <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Möchten Sie dieses Prüf-Gate wirklich wiedereröffnen? Die Phase wandert zurück in die aktive Bearbeitung.');">
                                                        Wiedereröffnung verbindlich durchführen
                                                    </button>
                                                </form>
                                            </details>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Konsolidierte Betriebsauflagen (falls vorhanden) -->
<?php if ($conditionsList !== []): ?>
    <div class="card mb-4" style="border:2px solid #f59e0b;background:#fffbeb;">
        <div class="card-header" style="background:#fef3c7;">
            <h3 class="h5 mb-0" style="color:#92400e;">⚠️ Auflagen aus dem Fachbereich</h3>
        </div>
        <div class="card-body">
            <ul class="mb-0">
                <?php foreach ($conditionsList as $cond): ?>
                    <li class="mb-2">
                        <strong><?= e($cond['gate_title']) ?> (<?= e($cond['decided_by']) ?>):</strong>
                        <?= nl2br(e($cond['text'])) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<!-- Zentraler Hersteller-Dokumentenpool (TOMs, AVV, Angebote, Zertifikate) -->
<div class="card mb-4" style="margin-bottom:1.5rem;">
    <div class="card-header flex-between">
        <div>
            <h2 class="h4 mb-0">Dateianlagen (TOMs, AVV, Zertifikate, Angebote)</h2>
        </div>
    </div>
    <div class="card-body">
        <?php if ($attachments !== []): ?>
            <div class="table-responsive mb-3">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Dokumentkategorie</th>
                            <th>Dateiname</th>
                            <th>KI-Textextraktion</th>
                            <th>Hochgeladen von</th>
                            <th class="text-right">Download</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attachments as $att): ?>
                            <tr>
                                <td>
                                    <span class="badge <?= e($att->documentCategory->badgeClass()) ?>">
                                        <?= e($att->documentCategory->label()) ?>
                                    </span>
                                </td>
                                <td class="font-weight-bold" title="SHA-256: <?= e($att->sha256Hash) ?>"><?= e($att->originalFilename) ?></td>
                                <td>
                                    <?php if ($att->hasExtractedText()): ?>
                                        <span class="badge badge-success">✓ Für KI-Gate-Analyse bereit</span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">Binärdatei</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= e($att->uploadedByName ?? ('User #' . $att->uploadedByUserId)) ?></td>
                                <td class="text-right">
                                    <a href="/app-procurement/<?= e((string) $procurement->id) ?>/attachments/<?= e((string) $att->id) ?>/download" class="btn btn-outline btn-sm">
                                        Herunterladen
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted mb-3">Noch keine Dateien</p>
        <?php endif; ?>

        <!-- Upload-Formular -->
        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/attachments" enctype="multipart/form-data"
              style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;background:var(--bg-subtle,#f8fafc);padding:0.85rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group mb-0" style="min-width:260px;">
                <label class="small font-weight-bold" for="up_doc_cat">Dokumentkategorie</label>
                <select id="up_doc_cat" name="document_category" class="form-control form-control-sm">
                    <?php foreach ($documentCategories as $cat): ?>
                        <option value="<?= e($cat->value) ?>"><?= e($cat->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0 flex-grow-1">
                <label class="small font-weight-bold" for="up_doc_file">Dokument auswählen (PDF, TXT, MD, DOCX, HTML)</label>
                <input type="file" id="up_doc_file" name="document" class="form-control form-control-sm" required>
            </div>
            <button type="submit" class="btn btn-secondary btn-sm">
                + Dokument hochladen
            </button>
        </form>
    </div>
</div>

<!-- Aktive & noch offene Prüfphasen (Stages) -->
<?php if ($activeOrPendingStages === [] && !$procurement->status->isTerminal()): ?>
    <div class="card mb-4" style="background:#f0fdf4;border:1px solid #86efac;">
        <div class="card-body text-center py-4">
            <span style="font-size:2rem;">🎉</span>
            <h3 class="h5 mt-2 mb-1" style="color:#166534;">Alle Fachprüfphasen abgeschlossen!</h3>
            <p class="small text-muted mb-0">Sämtliche Prüfphasen wurden erfolgreich durchlaufen und im Freigabeprotokoll oben dokumentiert.</p>
        </div>
    </div>
<?php endif; ?>

<?php foreach ($activeOrPendingStages as $stageKey => $stageGates): ?>
    <?php
    $parts = explode('|', $stageKey, 2);
    $stageTitle = $parts[1] ?? $stageKey;

    $totalStageGates = count($stageGates);
    $satisfiedGatesCount = 0;
    $stageHasActive = false;
    $stageHasRejected = false;

    foreach ($stageGates as $sg) {
        if ($sg->status->isSatisfied()) {
            $satisfiedGatesCount++;
        }
        if ($sg->isActionable()) {
            $stageHasActive = true;
        }
        if ($sg->status === \App\Enums\ProcurementGateStatus::REJECTED) {
            $stageHasRejected = true;
        }
    }

    $isStageCompleted = ($totalStageGates > 0 && $satisfiedGatesCount === $totalStageGates);
    $isStageOpen = $stageHasActive || $procurement->status->isTerminal() || (!$isStageCompleted && $stageHasRejected);

    if ($isStageCompleted) {
        $stageBorderLeft = 'border-left: 4px solid var(--success, #10b981) !important;';
        $stageBadgeClass = 'badge-success';
        $stageBadgeText  = '✓ Abgeschlossen (' . $satisfiedGatesCount . '/' . $totalStageGates . ')';
    } elseif ($stageHasRejected) {
        $stageBorderLeft = 'border-left: 4px solid var(--danger, #ef4444) !important;';
        $stageBadgeClass = 'badge-danger';
        $stageBadgeText  = '✕ Abgelehnt (' . $satisfiedGatesCount . '/' . $totalStageGates . ')';
    } elseif ($stageHasActive) {
        $stageBorderLeft = 'border-left: 4px solid var(--primary, #2563eb) !important;';
        $stageBadgeClass = 'badge-info';
        $stageBadgeText  = '▶ In Bearbeitung (' . $satisfiedGatesCount . '/' . $totalStageGates . ')';
    } else {
        $stageBorderLeft = 'border-left: 4px solid var(--border-color, #cbd5e1) !important;';
        $stageBadgeClass = 'badge-secondary';
        $stageBadgeText  = '⏳ Wartend (' . $satisfiedGatesCount . '/' . $totalStageGates . ')';
    }
    ?>
    <details class="card mb-4" <?= $isStageOpen ? 'open' : '' ?> style="border:1px solid var(--border-color,#cbd5e1);<?= $stageBorderLeft ?>margin-bottom:1.5rem;">
        <summary class="card-header flex-between" style="cursor:pointer;list-style:none;user-select:none;">
            <h3 class="h5 mb-0 d-flex align-items-center gap-2">
                <span class="text-muted" style="font-size:0.85rem;">▼</span>
                <?= e($stageTitle) ?>
            </h3>
            <div>
                <span class="badge <?= e($stageBadgeClass) ?> font-weight-normal"><?= e($stageBadgeText) ?></span>
            </div>
        </summary>
        <div class="card-body">
            <?php foreach ($stageGates as $gate): ?>
                <?php
                $isRequesterForGate = $procurement->requesterUserId === ($currentUserId ?? 0);
                $isAssignedToGate = false;
                if (!empty($canDecideGates)) {
                    $isAssignedToGate = true;
                } elseif ($gate->assigneeType === 'user' && (int) $gate->assigneeValue === ($currentUserId ?? 0)) {
                    $isAssignedToGate = true;
                } elseif ($gate->assigneeType === 'requester' && ((int) $gate->assigneeValue === ($currentUserId ?? 0) || $isRequesterForGate)) {
                    $isAssignedToGate = true;
                } elseif ($gate->assigneeType === 'role' && ($gate->assigneeValue === ($roleSlug ?? '') || ($roleSlug ?? '') === 'admin')) {
                    $isAssignedToGate = true;
                } elseif ($gate->assigneeType === 'service_center' && in_array((int) $gate->assigneeValue, $userServiceCenterIds ?? [], true)) {
                    $isAssignedToGate = true;
                } elseif ($gate->assigneeType === 'position' && in_array((int) $gate->assigneeValue, $userPositionIds ?? [], true)) {
                    $isAssignedToGate = true;
                }

                $canDecideThisGate  = $isAssignedToGate;
                $canVoteThisGate    = $isAssignedToGate;
                $canReassignThisGate = $isAssignedToGate || !empty($canAssignAnyGate);

                $gateBorderLeft = match ($gate->status) {
                    \App\Enums\ProcurementGateStatus::APPROVED, \App\Enums\ProcurementGateStatus::APPROVED_WITH_CONDITIONS => 'border-left: 4px solid var(--success, #10b981) !important;',
                    \App\Enums\ProcurementGateStatus::PENDING, \App\Enums\ProcurementGateStatus::IN_PROGRESS, \App\Enums\ProcurementGateStatus::CLARIFICATION_REQUESTED => 'border-left: 4px solid var(--primary, #2563eb) !important;',
                    \App\Enums\ProcurementGateStatus::REJECTED => 'border-left: 4px solid var(--danger, #ef4444) !important;',
                    default => 'border-left: 4px solid var(--border-color, #cbd5e1) !important;',
                };
                ?>
                <div class="card mb-3" id="gate-card-<?= e((string) $gate->id) ?>" style="border:1px solid var(--border-color,#cbd5e1);<?= $gateBorderLeft ?>margin-bottom:1rem;padding:1rem;">
                    <div class="flex-between mb-2">
                        <div>
                            <h4 class="h5 mb-1">
                                <?= e($gate->gateTitle) ?>
                                <span class="badge <?= e($gate->status->badgeClass()) ?> ml-2">
                                    <?= e($gate->status->label()) ?>
                                </span>
                                <?php if ($gate->requiredApprovalsCount > 1): ?>
                                    <span class="badge badge-secondary ml-1" title="Quorum: <?= $gate->approvalsReceivedCount ?> von <?= $gate->requiredApprovalsCount ?> Stimmen">
                                        👥 Quorum: <?= $gate->approvalsReceivedCount ?>/<?= $gate->requiredApprovalsCount ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($gate->isAdhoc): ?>
                                    <span class="badge badge-warning ml-1">⚡ Ad-hoc</span>
                                <?php endif; ?>
                                <?php if ($gate->isReopened()): ?>
                                    <span class="badge badge-danger ml-1">↺ Wiedereröffnet (<?= $gate->reopenedCount ?>x)</span>
                                <?php endif; ?>
                                <?php 
                                $gateMetrics = $gateSlaMetrics[$gate->id] ?? null;
                                if ($gateMetrics !== null && $gateMetrics->targetMinutes !== null): 
                                ?>
                                    <span class="badge <?= e($gateMetrics->status->badgeClass()) ?> ml-1" title="SLA: <?= $gateMetrics->formattedElapsed() ?> verbraucht">
                                        ⏱️ <?= e($gateMetrics->status->label()) ?> (<?= $gateMetrics->formattedElapsed() ?>)
                                    </span>
                                <?php elseif ($gate->slaTargetMinutes): ?>
                                    <span class="badge badge-light ml-1" title="SLA-Zielzeit">⏱️ SLA: <?= $gate->slaTargetMinutes ?> Min</span>
                                <?php endif; ?>
                                <?php if ($gate->aiAssisted): ?>
                                    <span class="badge badge-info ml-1">✨ KI-unterstützt</span>
                                <?php endif; ?>
                            </h4>
                            <div class="small text-muted">
                                Zuständig: <strong><?= e($resolveAssigneeLabel($gate)) ?></strong>
                                <?php if ($canReassignThisGate && !$gate->status->isTerminal() && !$procurement->status->isTerminal()): ?>
                                    <button type="button" class="btn btn-outline btn-xs ml-2" onclick="openReassignModal(<?= (int) $gate->id ?>, '<?= e(addslashes($gate->gateTitle)) ?>', '<?= e($gate->assigneeType) ?>', '<?= e($gate->assigneeValue) ?>')">
                                        🔄 Zuweisen / Delegieren
                                    </button>
                                <?php endif; ?>
                            </div>

                            <?php if ($gateMetrics !== null && $gateMetrics->targetMinutes !== null && !$gate->status->isTerminal()): ?>
                                <div class="p-2 mt-2 rounded border small <?= $gateMetrics->isPaused ? 'border-info bg-info-subtle' : ($gateMetrics->ownOverdueMinutes > 0 ? 'border-danger bg-danger-subtle' : ($gateMetrics->consumedPercentage >= 80 ? 'border-warning bg-warning-subtle' : 'border-secondary bg-light')) ?>" style="border-width:1px;">
                                    <div class="flex-between">
                                        <div>
                                            <strong>⏱️ SLA-Bearbeitungszeit:</strong>
                                            <?= $gateMetrics->formattedElapsed() ?> verbraucht von <?= (int) round($gateMetrics->targetMinutes / (8 * 60)) ?> Werktagen (<?= $gateMetrics->consumedPercentage ?>%)
                                            <?php if ($gateMetrics->isPaused): ?>
                                                &bull; <span class="font-semibold text-info">SLA ruht: <?= e($gateMetrics->pauseReason ?? 'Warten auf Zuarbeit') ?></span>
                                            <?php elseif ($gateMetrics->ownOverdueMinutes > 0): ?>
                                                &bull; <span class="font-semibold text-danger">Eigene Überziehung: +<?= $gateMetrics->ownOverdueDays() ?> Tage</span>
                                            <?php else: ?>
                                                &bull; <?= $gateMetrics->formattedRemaining() ?>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($gateMetrics->aggregatedOtherOverdueMinutes > 0): ?>
                                            <div class="text-end text-muted small">
                                                Kumulierter Verzug anderer Beteiligter: <strong>+<?= $gateMetrics->aggregatedOtherOverdueDays() ?> Tage</strong>
                                                (Gesamtabweichung: <strong class="text-danger">+<?= $gateMetrics->totalOverdueDays() ?> Tage</strong>)
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex gap-2">
                            <?php if ($canDecideThisGate && $gate->isActionable() && !$procurement->status->isTerminal()): ?>
                                <button type="button"
                                        class="btn btn-secondary btn-sm btn-ai-gate-prefill"
                                        data-proc-id="<?= e((string) $procurement->id) ?>"
                                        data-gate-id="<?= e((string) $gate->id) ?>">
                                    ✨ Checkliste per KI vorbefüllen
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php $gateVotes = $votesByGate[$gate->id] ?? []; ?>
                    <?php if ($gateVotes !== []): ?>
                        <div class="mt-2 mb-2 p-2" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:4px;">
                            <span class="small font-weight-bold text-muted">Bisher abgegebene Stimmen (<?= count($gateVotes) ?> von <?= $gate->requiredApprovalsCount ?> erforderlich):</span>
                            <ul class="mb-0 pl-3 small">
                                <?php foreach ($gateVotes as $gv): ?>
                                    <li>
                                        <strong><?= e($gv->voterName ?? ('User #' . $gv->userId)) ?></strong>
                                        <?php if ($gv->onBehalfOfName): ?><span class="text-muted">(i. V. für <?= e($gv->onBehalfOfName) ?>)</span><?php endif; ?>:
                                        <span class="badge <?= $gv->isApproval() ? 'badge-success' : 'badge-danger' ?>"><?= e($gv->voteStatus->label()) ?></span>
                                        <span class="text-muted">(<?= e($gv->createdAt->format('d.m.Y H:i')) ?> UTC)</span>
                                        <?= $gv->decisionComment ? ' – <em>' . e($gv->decisionComment) . '</em>' : '' ?>
                                        <?= $gv->conditionsText ? ' – <strong>Auflagen:</strong> ' . e($gv->conditionsText) : '' ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div id="ai-gate-status-<?= e((string) $gate->id) ?>" class="small text-info mb-2" style="display:none;"></div>

                    <?php if (isset($testService) && $testService->isTestGate($gate->gateKey, $gate->id)): ?>
                        <?php
                        $testCases = $testCasesByGate[$gate->id] ?? [];
                        require __DIR__ . '/_test_matrix.php';
                        ?>
                    <?php endif; ?>

                    <?php if ($gate->status === \App\Enums\ProcurementGateStatus::SKIPPED_BY_CONDITION): ?>
                        <p class="text-muted small mb-0">
                            <em>Dieses Prüf-Gate wurde aufgrund der Antragsdaten automatisch als „Nicht erforderlich“ übersprungen.</em>
                        </p>
                    <?php elseif ($canDecideThisGate && $gate->isActionable() && !$procurement->status->isTerminal()): ?>
                        <!-- Interaktives Prüf- & Freigabeformular für das aktive Fachbereichs-Gate -->
                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/decide" class="mt-2">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="ai_assisted" id="ai_assisted_<?= e((string) $gate->id) ?>" value="<?= $gate->aiAssisted ? '1' : '0' ?>">
                            <input type="hidden" name="ai_source_attachment_ids" id="ai_sources_<?= e((string) $gate->id) ?>" value="<?= e(implode(',', $gate->aiSourceAttachmentIds)) ?>">

                            <?php foreach ($gate->formSchema as $field): ?>
                                <?php
                                $fKey   = (string) ($field['key'] ?? '');
                                $fLabel = (string) ($field['label'] ?? $fKey);
                                $fType  = (string) ($field['type'] ?? 'text');
                                $fReq   = (bool) ($field['required'] ?? false);
                                $fOpts  = is_array($field['options'] ?? null) ? $field['options'] : [];
                                $curVal = (string) ($gate->formData[$fKey] ?? '');
                                ?>
                                <div class="form-group mb-2">
                                    <label class="small font-weight-bold" for="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>">
                                        <?= e($fLabel) ?> <?= $fReq ? '*' : '' ?>
                                    </label>
                                    <?php if ($fType === 'select'): ?>
                                        <select id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                                name="gate_field_<?= e($fKey) ?>"
                                                class="form-control form-control-sm"
                                                <?= $fReq ? 'required' : '' ?>>
                                            <option value="">– Bitte bewerten –</option>
                                            <?php foreach ($fOpts as $optKey => $opt): ?>
                                                <?php
                                                if (is_array($opt)) {
                                                    $oVal = (string) ($opt['value'] ?? $optKey);
                                                    $oLbl = (string) ($opt['label'] ?? $oVal);
                                                } elseif (is_string($optKey) && !is_numeric($optKey)) {
                                                    $oVal = (string) $optKey;
                                                    $oLbl = (string) $opt;
                                                } else {
                                                    $oVal = (string) $opt;
                                                    $oLbl = (string) $opt;
                                                }
                                                ?>
                                                <option value="<?= e($oVal) ?>" <?= $curVal === $oVal ? 'selected' : '' ?>>
                                                    <?= e($oLbl) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($fType === 'textarea'): ?>
                                        <textarea id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                                  name="gate_field_<?= e($fKey) ?>"
                                                  class="form-control form-control-sm"
                                                  rows="2"
                                                  <?= $fReq ? 'required' : '' ?>><?= e($curVal) ?></textarea>
                                    <?php elseif ($fType === 'date'): ?>
                                        <input type="date"
                                               id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                               name="gate_field_<?= e($fKey) ?>"
                                               class="form-control form-control-sm"
                                               value="<?= e($curVal) ?>"
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php else: ?>
                                        <input type="text"
                                               id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                               name="gate_field_<?= e($fKey) ?>"
                                               class="form-control form-control-sm"
                                               value="<?= e($curVal) ?>"
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php endif; ?>
                                    <small class="text-info d-block" id="gquote_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"></small>
                                </div>
                            <?php endforeach; ?>

                            <div class="grid-two-col mt-3">
                                <div class="form-group mb-2">
                                    <label class="small font-weight-bold" for="gcond_<?= e((string) $gate->id) ?>">
                                        Auflagen des Fachbereichs
                                    </label>
                                    <textarea id="gcond_<?= e((string) $gate->id) ?>"
                                              name="conditions_text"
                                              class="form-control form-control-sm"
                                              rows="2"
                                              placeholder="z. B. SAML-2.0 SSO Pflicht; Speicherung ausschließlich in EU-Region..."><?= e($gate->conditionsText ?? '') ?></textarea>
                                </div>
                                <div class="form-group mb-2">
                                    <label class="small font-weight-bold" for="gcomm_<?= e((string) $gate->id) ?>">
                                        Prüfvermerk / Begründung
                                    </label>
                                    <textarea id="gcomm_<?= e((string) $gate->id) ?>"
                                              name="decision_comment"
                                              class="form-control form-control-sm"
                                              rows="2"
                                              placeholder="Ergänzende Hinweise zur Prüfung..."><?= e($gate->decisionComment ?? '') ?></textarea>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2" style="border-top:1px solid var(--border-color,#e2e8f0);">
                                <?php
                                $isTestGate = isset($testService) && $testService->isTestGate($gate->gateKey, $gate->id);
                                $testSummary = $isTestGate ? $testService->getTestSummary($gate->id) : null;
                                $isTestBlocked = $testSummary !== null && !$testSummary->isReadyForApproval;
                                ?>
                                <div class="d-flex align-items-center gap-2">
                                    <label class="small font-weight-bold mb-0" for="gdec_<?= e((string) $gate->id) ?>">Entscheidung:</label>
                                    <select id="gdec_<?= e((string) $gate->id) ?>"
                                            name="decision_status"
                                            class="form-control form-control-sm"
                                            style="max-width:260px;"
                                            onchange="var btn = this.closest('form').querySelector('button[type=submit]'); if (this.value === 'rejected' || this.value === 'clarification_required') { btn.disabled = false; btn.title = ''; } else if (<?= $isTestBlocked ? 'true' : 'false' ?>) { btn.disabled = true; btn.title = 'Freigabesperre aktiv: Offene Fehler vorhanden'; }">
                                        <option value="approved">Freigegeben (Ohne Auflagen)</option>
                                        <option value="approved_with_conditions">Freigegeben mit Auflagen</option>
                                        <option value="rejected">Abgelehnt (Veto)</option>
                                    </select>
                                </div>
                                <button type="submit"
                                        class="btn btn-primary btn-sm"
                                        <?= $isTestBlocked ? 'disabled title="Freigabesperre aktiv: Bitte beheben Sie fehlgeschlagene Tests vor der Freigabe."' : '' ?>>
                                    Gate-Entscheidung verbindlich dokumentieren
                                </button>
                            </div>
                        </form>

                        <?php
                        $userHasVoted = false;
                        foreach ($gateVotes as $gv) {
                            if ($gv->userId === ($currentUserId ?? 0)) {
                                $userHasVoted = true;
                                break;
                            }
                        }
                        $isRequester = $procurement->requesterUserId === ($currentUserId ?? 0);
                        ?>
                        <?php if ($gate->requiredApprovalsCount > 1): ?>
                            <?php if ($isRequester && $gate->assigneeType !== 'requester'): ?>
                                <div class="small text-muted mt-2 p-1" style="background:#f8fafc;">
                                    <em>ℹ️ Selbstfreigabe-Sperre: Als Antragsteller unterliegen Sie dem Vier-Augen-Prinzip (keine Freigabestimme zulässig).</em>
                                </div>
                            <?php elseif (!$userHasVoted && !empty($canVoteThisGate)): ?>
                                <details class="mt-2" style="background:#f0fdf4;border:1px solid #86efac;border-radius:4px;padding:0.4rem 0.6rem;">
                                    <summary class="small font-weight-bold" style="color:#166534;cursor:pointer;">
                                        🗳️ Eigene Stimme für Quorum abgeben (Vier-Augen-Prinzip)
                                    </summary>
                                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/vote" class="mt-2">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <div class="grid-two-col mb-2">
                                            <div>
                                                <label class="small font-weight-bold">Ihr Votum:</label>
                                                <select name="vote" class="form-control form-control-sm">
                                                    <option value="approved">Freigabe (Approved)</option>
                                                    <option value="approved_with_conditions">Freigabe unter Auflagen</option>
                                                    <option value="rejected">Ablehnung (Veto)</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="small text-muted">Vertretung (Optional User-ID):</label>
                                                <input type="number" name="on_behalf_of_user_id" class="form-control form-control-sm" placeholder="i. V. für Kollege">
                                            </div>
                                        </div>
                                        <div class="form-group mb-2">
                                            <label class="small font-weight-bold">Auflagen (nur bei Freigabe unter Auflagen):</label>
                                            <input type="text" name="conditions_text" class="form-control form-control-sm" placeholder="z. B. SAML 2.0 Zwang">
                                        </div>
                                        <div class="form-group mb-2">
                                            <label class="small text-muted">Begründung / Prüfhinweis:</label>
                                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Bemerkung zur Stimmabgabe">
                                        </div>
                                        <button type="submit" class="btn btn-success btn-sm">Stimme verbindlich erfassen</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if (!empty($canClarify)): ?>
                            <details class="mt-2" style="background:#f0f9ff;border:1px solid #bae6fd;border-radius:4px;padding:0.4rem 0.6rem;">
                                <summary class="small font-weight-bold" style="color:#0369a1;cursor:pointer;">
                                    ❓ Rückfrage an Antragsteller
                                </summary>
                                <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/clarify" class="mt-2">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <div class="form-group mb-2">
                                        <label class="small font-weight-bold">Frage an den Antragsteller *</label>
                                        <textarea name="question" class="form-control form-control-sm" rows="2" placeholder="Was genau muss nachgereicht oder präzisiert werden?" required></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-info btn-sm">Rückfrage absenden</button>
                                </form>
                            </details>
                        <?php endif; ?>
                    <?php else: ?>
                        <!-- Schreibgeschützte Anzeige: Formularwerte, Auflagen, Entscheidungshistorie -->
                        <?php if ($gate->status === \App\Enums\ProcurementGateStatus::LOCKED): ?>
                            <div class="small text-muted mt-2">
                                <em>⏳ Wird nach Freigabe der vorgeschalteten Aufgaben aktiviert.</em>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->formData !== []): ?>
                            <div class="mt-2">
                                <?php foreach ($gate->formSchema as $field): ?>
                                    <?php
                                    $fKey    = (string) ($field['key'] ?? '');
                                    $fLabel  = (string) ($field['label'] ?? $fKey);
                                    $rawAns  = $gate->formData[$fKey] ?? null;
                                    $ansText = '–';
                                    if ($rawAns !== null && $rawAns !== '') {
                                        if (is_scalar($rawAns)) {
                                            $strAns = (string) $rawAns;
                                            $ansText = $strAns;
                                            if (isset($field['options']) && is_array($field['options'])) {
                                                foreach ($field['options'] as $optKey => $optVal) {
                                                    if (is_array($optVal)) {
                                                        $oK = (string) ($optVal['value'] ?? $optKey);
                                                        $oL = (string) ($optVal['label'] ?? $oK);
                                                    } elseif (is_string($optKey) && !is_numeric($optKey)) {
                                                        $oK = (string) $optKey;
                                                        $oL = (string) $optVal;
                                                    } else {
                                                        $oK = (string) $optVal;
                                                        $oL = (string) $optVal;
                                                    }
                                                    if ($oK === $strAns) {
                                                        $ansText = $oL;
                                                        break;
                                                    }
                                                }
                                            } elseif ($strAns === 'yes') {
                                                $ansText = 'Ja';
                                            } elseif ($strAns === 'no') {
                                                $ansText = 'Nein';
                                            }
                                        } else {
                                            $ansText = json_encode($rawAns, JSON_UNESCAPED_UNICODE);
                                        }
                                    }
                                    ?>
                                    <div class="small mb-1">
                                        <strong><?= e($fLabel) ?>:</strong> <?= e($ansText) ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->conditionsText): ?>
                            <div class="small mt-2 p-2" style="background:#fffbeb;border-left:3px solid #f59e0b;">
                                <strong>Auflagen:</strong> <?= nl2br(e($gate->conditionsText)) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->decidedAt !== null): ?>
                            <div class="small text-muted mt-2">
                                Entschieden durch <strong><?= e($gate->decidedByName ?? ('User #' . $gate->decidedByUserId)) ?></strong> am <?= e($gate->decidedAt->format('d.m.Y H:i')) ?>
                                <?= $gate->decisionComment ? ' – „' . e($gate->decisionComment) . '“' : '' ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($gate->isDecided() && !empty($canReopen) && !$procurement->status->isTerminal()): ?>
                            <details class="mt-2" style="background:#fff1f2;border:1px solid #fecdd3;border-radius:4px;padding:0.4rem 0.6rem;">
                                <summary class="small font-weight-bold" style="color:#9f1239;cursor:pointer;">
                                    ↺ Aufgabe wiedereröffnen
                                </summary>
                                <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/reopen" class="mt-2">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <div class="form-group mb-2">
                                        <label class="small font-weight-bold">Begründung der Wiedereröffnung *</label>
                                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="z. B. Sicherheitsanforderungen haben sich geändert..." required>
                                    </div>
                                    <button type="submit" class="btn btn-danger btn-sm">Aufgabe verbindlich wiedereröffnen</button>
                                </form>
                            </details>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </details>
<?php endforeach; ?>

<!-- 1-Klick Go-Live Transition Cockpit (CMDB + SAM + Change) -->
<?php if ($canTransition && $procurement->status->allowsTransition() && !$procurement->status->isTerminal()): ?>
    <div class="card mb-4" style="border:2px solid #10b981;background:#ecfdf5;">
        <div class="card-header" style="background:#d1fae5;">
            <h2 class="h4 mb-0" style="color:#065f46;">🚀 1-Klick Go-Live Transition (CMDB, SAM-Vertrag, Lizenzpool &amp; Rollout-Change)</h2>
        </div>
        <div class="card-body">
            <p class="small mb-3" style="color:#065f46;">
                Alle erforderlichen Fachbereichs-Aufgaben wurden positiv abgeschlossen. Überführe die neue Anwendung jetzt per 1-Klick atomar in den regulären IT-Betrieb. Das System erzeugt dabei auch automatisch das archivierte Abschluss-PDF-Dossier.
            </p>
            <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/transition">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="grid-two-col">
                    <div>
                        <label class="d-block mb-2 font-weight-bold">
                            <input type="checkbox" name="create_cmdb_ci" value="1" checked>
                            CMDB Configuration Item (`CI#`) automatisch anlegen
                        </label>
                        <div class="form-group mb-2">
                            <label class="small font-weight-bold">CMDB-Gerätetyp (CI-Typ)</label>
                            <select name="cmdb_ci_type" class="form-control form-control-sm">
                                <?php foreach (\App\Enums\CiType::cases() as $ct): ?>
                                    <option value="<?= e($ct->value) ?>" <?= ($procurement->targetCiType === $ct->value) ? 'selected' : '' ?>>
                                        <?= e($ct->label()) ?> (<?= e($ct->value) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label class="small font-weight-bold">CMDB-Kritikalitätseinstufung</label>
                            <select name="cmdb_criticality" class="form-control form-control-sm">
                                <option value="low">Niedrig (Low)</option>
                                <option value="medium" selected>Mittel (Medium)</option>
                                <option value="high">Hoch (High)</option>
                                <option value="critical">Geschäftskritisch (Critical)</option>
                            </select>
                        </div>

                        <label class="d-block mb-2 font-weight-bold">
                            <input type="checkbox" name="create_sam_contract" value="1" checked>
                            Vertrag im Vertragsmanagement (`CTR#`) mit Kündigungswecker anlegen
                        </label>
                    </div>
                    <div>
                        <label class="d-block mb-2 font-weight-bold">
                            <input type="checkbox" name="create_sam_license_pool" value="1" checked>
                            Software-Lizenzpool im SAM anlegen (<?= e((string) ($procurement->estimatedUsersCount ?? 1)) ?> Lizenzen)
                        </label>
                        <div class="form-group mb-3">
                            <label class="small">Lizenzmetrik</label>
                            <select name="license_metric" class="form-control form-control-sm">
                                <option value="named_user">Named User</option>
                                <option value="concurrent_user">Concurrent User</option>
                                <option value="subscription">Enterprise Subscription</option>
                                <option value="per_instance">Pro Instanz / Server</option>
                            </select>
                        </div>

                        <label class="d-block mb-2 font-weight-bold">
                            <input type="checkbox" name="create_rollout_change" value="1" checked>
                             Technischen Rollout-Change (`CHG#`) für die Einführung eröffnen
                        </label>
                    </div>
                </div>
                <div class="d-flex justify-content-end mt-2">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> Go-Live Transition jetzt ausführen &amp; Abschluss-PDF archivieren
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- F-055: Konsolidierter Kommunikationsbereich (Rückfragen, Netto-SLA & Verfahrenskommunikation) -->
<div class="card mb-4" style="margin-bottom:2rem;">
    <div class="card-header flex-between">
        <h3 class="h5 mb-0 d-flex align-items-center gap-2">
            <span>💬 Verfahrenskommunikation &amp; Rückfragen</span>
        </h3>
        <span class="badge badge-secondary font-weight-normal"><?= count($clarifications ?? []) + count($comments) ?> Einträge</span>
    </div>
    <div class="card-body">
        <?php if (($clarifications ?? []) !== []): ?>
            <div class="mb-4">
                <h4 class="h6 font-weight-bold mb-2" style="color:#0369a1;">📋 Dokumentierte Klärungsschleifen (Netto-SLA):</h4>
                <?php foreach ($clarifications as $clar): ?>
                    <div class="p-3 mb-3" style="background:#fff;border:1px solid #e2e8f0;border-radius:6px;">
                        <div class="flex-between mb-1">
                            <strong><?= e($clar->gateTitle ?? ('Gate #' . $clar->gateInstanceId)) ?> &middot; Rückfrage von <?= e($clar->requestedByName ?? ('User #' . $clar->requestedByUserId)) ?></strong>
                            <span class="small text-muted"><?= e($clar->createdAt->format('d.m.Y H:i')) ?> UTC</span>
                        </div>
                        <div class="mb-2 p-2" style="background:#f8fafc;border-left:3px solid #0284c7;">
                            <?= nl2br(e($clar->question)) ?>
                        </div>
                        <?php if ($clar->isAnswered()): ?>
                            <div class="mt-2 text-success small">
                                <strong>✓ Beantwortet von <?= e($clar->answeredByName ?? ('User #' . $clar->answeredByUserId)) ?> am <?= e($clar->answeredAt?->format('d.m.Y H:i') ?? '') ?> UTC:</strong>
                                <div class="mt-1 p-2" style="background:#ecfdf5;border-left:3px solid #10b981;color:#065f46;">
                                    <?= nl2br(e($clar->answer)) ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="mt-2 p-2" style="background:#fffbeb;border-left:3px solid #f59e0b;">
                                <span class="badge badge-warning mb-2">⏳ Rückfrage noch offen &ndash; Netto-SLA pausiert</span>
                                <?php if ($procurement->requesterUserId === ($currentUserId ?? 0) || ($roleSlug ?? '') === 'admin'): ?>
                                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/clarifications/<?= e((string) $clar->id) ?>/answer" class="mt-2">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <div class="form-group mb-2">
                                            <label class="small font-weight-bold">Ihre Antwort an den Prüfer:</label>
                                            <textarea name="answer" class="form-control form-control-sm" rows="2" placeholder="Ergänzende Angaben / Klärung zur Rückfrage..." required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            Rückfrage beantworten &amp; Netto-SLA fortsetzen
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <div class="small text-muted">Wartet auf Beantwortung durch den Antragsteller (<?= e($procurement->requesterName ?? '–') ?>).</div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h4 class="h6 font-weight-bold mb-2">Stellungnahmen &amp; Verfahrenskommunikation:</h4>
        <?php if ($comments !== []): ?>
            <div class="mb-3">
                <?php foreach ($comments as $c): ?>
                    <div class="mb-2 p-2" style="background:var(--bg-subtle,#f8fafc);border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                        <div class="flex-between small text-muted mb-1">
                            <strong><?= e($c->authorName ?? ('User #' . $c->userId)) ?></strong>
                            <span><?= e($c->createdAt->format('d.m.Y H:i')) ?></span>
                        </div>
                        <div class="small"><?= nl2br(e($c->body)) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted small mb-3">Noch keine Kommentare oder Stellungnahmen erfasst.</p>
        <?php endif; ?>

        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/comments">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group mb-2">
                <textarea name="body" class="form-control form-control-sm" rows="2" required placeholder="Rückfrage an Antragsteller oder fachlichen Prüfhinweis verfassen..."></textarea>
            </div>
            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-secondary btn-sm">Nachricht speichern</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Ad-hoc Prüf-Gate einfügen -->
<div id="modal-adhoc-gate" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
    <div style="background:#fff;border-radius:8px;max-width:550px;width:90%;padding:1.5rem;box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <div class="flex-between mb-3">
            <h3 class="h5 mb-0">⚡ Ad-hoc Prüf-Gate dynamisch einfügen</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modal-adhoc-gate').style.display='none'">&times;</button>
        </div>
        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/adhoc-gate">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group mb-2">
                <label class="small font-weight-bold">Titel des Prüf-Gates *</label>
                <input type="text" name="gate_title" class="form-control form-control-sm" placeholder="z. B. Betriebsrat (BR) Mitbestimmungsprüfung" required>
            </div>
            <div class="grid-two-col mb-2">
                <div class="form-group mb-0">
                    <label class="small font-weight-bold">Zuständigkeitstyp</label>
                    <select name="assignee_type" id="adhoc_assignee_type" class="form-control form-control-sm">
                        <option value="role">Rolle</option>
                        <option value="service_center">Service-Center</option>
                        <?php if ($positions !== []): ?>
                            <option value="position">Organisatorische Stelle (IRM)</option>
                        <?php endif; ?>
                        <option value="user">Fester Benutzer</option>
                        <option value="requester">Antragsteller</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label class="small font-weight-bold">Zuständige Einheit / Rolle</label>
                    <input type="hidden" name="assignee_value" id="adhoc_assignee_value" value="revisor">

                    <select id="adhoc_val_role" class="form-control form-control-sm adhoc-val-picker">
                        <?php foreach (\App\Enums\UserRole::cases() as $ur): ?>
                            <option value="<?= e($ur->value) ?>" <?= $ur->value === 'revisor' ? 'selected' : '' ?>>
                                Rolle: <?= e($ur->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select id="adhoc_val_service_center" class="form-control form-control-sm adhoc-val-picker" style="display:none;">
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e((string) $sc->id) ?>">Service-Center: <?= e($sc->name) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <?php if ($positions !== []): ?>
                        <select id="adhoc_val_position" class="form-control form-control-sm adhoc-val-picker" style="display:none;">
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= e((string) $pos->id) ?>">Stelle: <?= e($pos->name) ?><?= $pos->code ? ' (' . e($pos->code) . ')' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <select id="adhoc_val_user" class="form-control form-control-sm adhoc-val-picker" style="display:none;">
                        <?php foreach ($users as $u): ?>
                            <option value="<?= e((string) $u->id) ?>">Benutzer: <?= e($u->fullName()) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <input type="text" id="adhoc_val_requester" class="form-control form-control-sm adhoc-val-picker" style="display:none;background:#f1f5f9;color:#475569;" value="Antragsteller (<?= e($userMap[$procurement->requesterUserId] ?? ('#' . $procurement->requesterUserId)) ?>)" readonly>
                </div>
            </div>
            <div class="grid-two-col mb-2">
                <div class="form-group mb-0">
                    <label class="small font-weight-bold">Quorum (Stimmen)</label>
                    <input type="number" name="required_approvals_count" class="form-control form-control-sm" min="1" max="10" value="1">
                </div>
                <div class="form-group mb-0">
                    <label class="small font-weight-bold">SLA-Zielzeit (Minuten)</label>
                    <input type="number" name="sla_target_minutes" class="form-control form-control-sm" placeholder="z. B. 1440 (24h)">
                </div>
            </div>
            <div class="form-group mb-3">
                <label class="small font-weight-bold">Einordnen nach Gate (Voraussetzung / DAG)</label>
                <select name="insert_after_gate_key" class="form-control form-control-sm">
                    <option value="">– Sofort aktivierbar (keine Abhängigkeit) –</option>
                    <?php foreach ($gates as $g): ?>
                        <option value="<?= e($g->gateKey) ?>"><?= e($g->stageTitle) ?> &rsaquo; <?= e($g->gateTitle) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modal-adhoc-gate').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary btn-sm">Gate jetzt zur Akte hinzufügen</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Prüf-Gate zuweisen / delegieren -->
<div id="modal-reassign-gate" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
    <div style="background:#fff;border-radius:8px;max-width:550px;width:90%;padding:1.5rem;box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <div class="flex-between mb-3">
            <h3 class="h5 mb-0" id="reassign-modal-title">🔄 Zuständigkeit übertragen / delegieren</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeReassignModal()">&times;</button>
        </div>
        <form id="reassign-gate-form" method="post" action="">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            
            <div class="grid-two-col mb-3">
                <div class="form-group mb-0">
                    <label class="small font-weight-bold">Zuständigkeitstyp</label>
                    <select name="assignee_type" id="reassign_assignee_type" class="form-control form-control-sm">
                        <option value="role">Rolle</option>
                        <option value="service_center">Service-Center</option>
                        <?php if ($positions !== []): ?>
                            <option value="position">Organisatorische Stelle (IRM)</option>
                        <?php endif; ?>
                        <option value="user">Fester Benutzer</option>
                        <option value="requester">Antragsteller</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label class="small font-weight-bold">Zuständige Einheit / Rolle / Person</label>
                    <input type="hidden" name="assignee_value" id="reassign_assignee_value" value="">

                    <select id="reassign_val_role" class="form-control form-control-sm reassign-val-picker">
                        <?php foreach (\App\Enums\UserRole::cases() as $ur): ?>
                            <option value="<?= e($ur->value) ?>">
                                Rolle: <?= e($ur->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select id="reassign_val_service_center" class="form-control form-control-sm reassign-val-picker" style="display:none;">
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e((string) $sc->id) ?>">Service-Center: <?= e($sc->name) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <?php if ($positions !== []): ?>
                        <select id="reassign_val_position" class="form-control form-control-sm reassign-val-picker" style="display:none;">
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= e((string) $pos->id) ?>">Stelle: <?= e($positionMap[(int) $pos->id] ?? $pos->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <select id="reassign_val_user" class="form-control form-control-sm reassign-val-picker" style="display:none;">
                        <?php foreach ($users as $u): ?>
                            <option value="<?= e((string) $u->id) ?>">Benutzer: <?= e($u->fullName()) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <input type="text" id="reassign_val_requester" class="form-control form-control-sm reassign-val-picker" style="display:none;background:#f1f5f9;color:#475569;" value="Antragsteller (<?= e($userMap[$procurement->requesterUserId] ?? ('#' . $procurement->requesterUserId)) ?>)" readonly>
                </div>
            </div>

            <div class="form-group mb-3">
                <label class="small font-weight-bold">Begründung für die Übertragung / Delegation</label>
                <textarea name="reason" class="form-control form-control-sm" rows="3" placeholder="z. B. Fachliche Vertretung / Zuständigkeit liegt bei Fachstelle X..."></textarea>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline btn-sm" onclick="closeReassignModal()">Abbrechen</button>
                <button type="submit" class="btn btn-primary btn-sm">Zuständigkeit verbindlich übertragen</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    document.querySelectorAll('.btn-ai-gate-prefill').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var procId = btn.getAttribute('data-proc-id');
            var gateId = btn.getAttribute('data-gate-id');
            var statusBox = document.getElementById('ai-gate-status-' + gateId);
            if (statusBox) {
                statusBox.style.display = 'block';
                statusBox.textContent = '✨ KI analysiert hochgeladene Herstellerunterlagen (TOMs, AVV, Zertifikate, Angebote) für dieses Prüf-Gate...';
            }
            btn.disabled = true;

            var fd = new FormData();
            fd.append('_csrf_token', '<?= e(\App\Core\Session::getCsrfToken()) ?>');

            fetch('/api/app-procurement/' + procId + '/gates/' + gateId + '/ai-prefill', {
                method: 'POST',
                body: fd
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                btn.disabled = false;
                if (!res.success) {
                    if (statusBox) statusBox.textContent = 'Hinweis: ' + (res.error || 'KI-Analyse fehlgeschlagen.');
                    return;
                }
                var payload = res.data || {};
                var fields = payload.suggested_fields || {};
                var quotes = payload.field_sources || {};
                var count = 0;

                Object.keys(fields).forEach(function (fKey) {
                    var el = document.getElementById('gf_' + gateId + '_' + fKey);
                    if (el && fields[fKey] !== null && fields[fKey] !== '') {
                        el.value = fields[fKey];
                        el.style.borderColor = '#3b82f6';
                        count++;
                    }
                    var qEl = document.getElementById('gquote_' + gateId + '_' + fKey);
                    if (qEl && quotes[fKey]) {
                        qEl.textContent = '✨ KI-Befund aus Herstellerunterlage: ' + quotes[fKey];
                    }
                });

                if (payload.suggested_conditions) {
                    var condEl = document.getElementById('gcond_' + gateId);
                    if (condEl && !condEl.value.trim()) {
                        condEl.value = payload.suggested_conditions;
                        condEl.style.borderColor = '#f59e0b';
                    }
                }

                var aiAssistedEl = document.getElementById('ai_assisted_' + gateId);
                if (aiAssistedEl) aiAssistedEl.value = '1';

                var aiSourcesEl = document.getElementById('ai_sources_' + gateId);
                if (aiSourcesEl && Array.isArray(payload.used_attachment_ids)) {
                    aiSourcesEl.value = payload.used_attachment_ids.join(',');
                }

                if (statusBox) {
                    statusBox.textContent = '✓ ' + count + ' Prüffelder + Auflagen-Entwurf per KI vorbefüllt (' + (payload.summary || '') + '). Bitte fachlich prüfen und freigeben.';
                }
            })
            .catch(function () {
                btn.disabled = false;
                if (statusBox) statusBox.textContent = 'Fehler bei der KI-Gate-Vorbefüllung.';
            });
        });
    });

    var adhocTypeSel = document.getElementById('adhoc_assignee_type');
    var adhocHiddenVal = document.getElementById('adhoc_assignee_value');
    if (adhocTypeSel && adhocHiddenVal) {
        var syncAdhocVal = function () {
            var t = adhocTypeSel.value;
            ['role', 'service_center', 'position', 'user', 'requester'].forEach(function (typeKey) {
                var el = document.getElementById('adhoc_val_' + typeKey);
                if (el) {
                    if (typeKey === t) {
                        el.style.display = 'block';
                        adhocHiddenVal.value = (t === 'requester') ? '<?= (int) $procurement->requesterUserId ?>' : el.value;
                    } else {
                        el.style.display = 'none';
                    }
                }
            });
        };
        adhocTypeSel.addEventListener('change', syncAdhocVal);
        document.querySelectorAll('.adhoc-val-picker').forEach(function (el) {
            el.addEventListener('change', function () {
                adhocHiddenVal.value = this.value;
            });
        });
        syncAdhocVal();
    }

    var reassignTypeSel = document.getElementById('reassign_assignee_type');
    var reassignHiddenVal = document.getElementById('reassign_assignee_value');

    function syncReassignVal(preferredVal) {
        if (!reassignTypeSel || !reassignHiddenVal) return;
        var t = reassignTypeSel.value;
        ['role', 'service_center', 'position', 'user', 'requester'].forEach(function (typeKey) {
            var el = document.getElementById('reassign_val_' + typeKey);
            if (el) {
                if (typeKey === t) {
                    el.style.display = 'block';
                    if (preferredVal !== undefined && preferredVal !== null && preferredVal !== '') {
                        el.value = preferredVal;
                    }
                    reassignHiddenVal.value = (t === 'requester') ? '<?= (int) $procurement->requesterUserId ?>' : el.value;
                } else {
                    el.style.display = 'none';
                }
            }
        });
    }

    if (reassignTypeSel && reassignHiddenVal) {
        reassignTypeSel.addEventListener('change', function () {
            syncReassignVal();
        });
        document.querySelectorAll('.reassign-val-picker').forEach(function (el) {
            el.addEventListener('change', function () {
                reassignHiddenVal.value = this.value;
            });
        });
    }

    window.openReassignModal = function (gateId, gateTitle, currentType, currentValue) {
        var form = document.getElementById('reassign-gate-form');
        if (form) {
            form.action = '/app-procurement/<?= (int) $procurement->id ?>/gates/' + gateId + '/reassign';
        }
        var titleEl = document.getElementById('reassign-modal-title');
        if (titleEl) {
            titleEl.textContent = '🔄 Zuständigkeit übertragen: ' + gateTitle;
        }
        if (reassignTypeSel) {
            reassignTypeSel.value = currentType || 'role';
        }
        syncReassignVal(currentValue);
        var modal = document.getElementById('modal-reassign-gate');
        if (modal) modal.style.display = 'flex';
    };

    window.closeReassignModal = function () {
        var modal = document.getElementById('modal-reassign-gate');
        if (modal) modal.style.display = 'none';
    };
})();
</script>
