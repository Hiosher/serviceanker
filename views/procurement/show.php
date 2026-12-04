<?php
/**
 * @var \App\Models\AppProcurementRequest $procurement
 * @var \App\Models\AppProcurementRequest|null $predecessorProc
 * @var array<string, mixed>|null $rejectionDetails
 * @var list<\App\Models\AppProcurementRequest> $successors
 * @var bool $canRestart
 * @var list<\App\Models\AppProcurementGateInstance> $gates
 * @var array<int, \App\DTOs\Procurement\ProcurementGateSlaMetricsDto> $gateSlaMetrics
 * @var list<\App\Models\AppProcurementGateInstance> $myActiveGates
 * @var list<\App\Models\AppProcurementComment> $comments
 * @var list<\App\Models\AppProcurementAttachment> $attachments
 * @var list<\App\Models\AppProcurementGateVote> $votes
 * @var list<\App\Models\AppProcurementClarification> $clarifications
 * @var list<\App\Models\AppProcurementEmail> $emails
 * @var array<int, list<\App\Models\AppProcurementAttachment>> $emailAttachmentsMap
 * @var list<\App\Models\AppProcurementSlaPause> $openVendorPauses
 * @var ?string $requesterEmail
 * @var array{email: string, name: ?string, accountId: ?int, signatureText: ?string, serviceCenterName: string} $senderContext
 * @var bool $canSendEmail
 * @var array<int, list<\App\Models\AppProcurementTestCase>> $testCasesByGate
 * @var array<int, bool> $testGateMap
 * @var array<int, \App\DTOs\Procurement\ProcurementTestSummaryDto> $testSummariesByGate
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\OrgPosition> $positions
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\User> $users
 * @var bool $canDecideGates
 * @var bool $canVote
 * @var bool $canReopen
 * @var bool $canAssignAnyGate
 * @var bool $canAdhoc
 * @var bool $canClarify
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
$roles = $roles ?? [];
$users = $users ?? [];
$ciTypes = $ciTypes ?? [];
$testCasesByGate = $testCasesByGate ?? [];
$testGateMap = $testGateMap ?? [];
$testSummariesByGate = $testSummariesByGate ?? [];
$gateSlaMetrics = $gateSlaMetrics ?? [];
$userServiceCenterIds = $userServiceCenterIds ?? [];
$userPositionIds = $userPositionIds ?? [];

$blueprintSnapshot = $procurement->blueprintSnapshot;
$intakeSchema = is_array($blueprintSnapshot['intake_form_schema'] ?? null) ? $blueprintSnapshot['intake_form_schema'] : [];
$govSchema    = is_array($blueprintSnapshot['governance_form_schema'] ?? null) ? $blueprintSnapshot['governance_form_schema'] : [];
$allFieldSchemas = array_merge($govSchema, $intakeSchema);

$uploadedDocCats = [];
foreach ($attachments as $att) {
    $uploadedDocCats[$att->documentCategory->value] = true;
}

$gateRequiredDocsMap = [];
foreach (($blueprintSnapshot['stages'] ?? []) as $stSnap) {
    foreach (($stSnap['gates'] ?? []) as $gSnap) {
        $gKeySnap = (string) ($gSnap['gate_key'] ?? '');
        if ($gKeySnap !== '' && !empty($gSnap['required_document_categories']) && is_array($gSnap['required_document_categories'])) {
            $gateRequiredDocsMap[$gKeySnap] = array_values(array_filter(array_map('strval', $gSnap['required_document_categories'])));
        }
    }
}

$transitionConfig = is_array($blueprintSnapshot['pdf_config']['transition_config'] ?? null)
    ? $blueprintSnapshot['pdf_config']['transition_config']
    : [];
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

$resolveAssigneeLabel = static function (\App\Models\AppProcurementGateInstance $gate) use ($roleMap, $serviceCenterMap, $positionMap, $userMap): string {
    $type = $gate->assigneeType;
    $val  = $gate->assigneeValue;

    if ($type === 'role') {
        $rName = $roleMap[$val] ?? $val;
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
        return 'Anwendungsverantwortung';
    }
    if ($type === 'functional_admin') {
        return 'Fachliche Administration';
    }
    if ($type === 'technical_owner') {
        return 'Technische Administration';
    }

    return ucfirst($type) . ': ' . $val;
};

// Gates nach Phase gruppieren
$gatesByStage = [];
$conditionsList = [];
foreach ($gates as $gate) {
    $gatesByStage[$gate->stageOrder . '|' . $gate->stageTitle][] = $gate;
    if ($gate->conditionsText !== null && trim($gate->conditionsText) !== '') {
        $conditionsList[] = [
            'gate_title' => $gate->gateTitle,
            'decided_by' => $gate->decidedByName ?? 'Prüfinstanz',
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
    $hasRejected = false;
    $allDecided = true;

    foreach ($stageGates as $sg) {
        if ($sg->status->isSatisfied()) {
            $satisfiedCount++;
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
foreach ($votes as $v) {
    $votesByGate[$v->gateInstanceId][] = $v;
}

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

<div class="proc-workspace-split" id="procurement-dossier-root">
<div class="proc-workspace-main">

<div class="proc-dossier-top-sticky">
    <button type="button"
            class="btn btn-outline btn-sm proc-dossier-floating-toggle"
            data-dossier-toggle="1"
            aria-expanded="false"
            aria-controls="proc-dossier-sidebar"
            title="Beschaffungsakte rechts einblenden">
        <?= svg_icon('book-open') ?> <span data-dossier-toggle-label>Beschaffungsakte einblenden</span>
    </button>
</div>

<div class="page-toolbar proc-top-toolbar">
    <div class="page-toolbar-left">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (!empty($canAdhoc) && !$procurement->status->isTerminal()): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-adhoc-gate">
                <?= svg_icon('plus') ?> Ad-hoc-Prüfschritt einfügen
            </button>
        <?php endif; ?>
        <?php if ($canExportPdf): ?>
            <a href="/app-procurement/<?= e((string) $procurement->id) ?>/pdf" class="btn btn-primary btn-sm">
                <?= svg_icon('file-text') ?> PDF-Dossier erzeugen
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Prozessfortschritt (Pipeline) -->
<div class="card mb-4">
    <div class="card-body">
        <div class="proc-pipeline" style="padding: 0;">
            <?php
            $steps = [
                1 => '1. Entwurf',
                2 => '2. Vorprüfung',
                3 => '3. Fachprüfung',
                4 => '4. Freigabe',
                5 => '5. Einführung',
            ];
            foreach ($steps as $sNum => $sTitle):
                $isPassed = $pipelineStep > $sNum && !$isTerminalRejected;
                $isCurrent = $pipelineStep === $sNum && !$isTerminalRejected;
                $stepClass = $isPassed ? 'is-done' : ($isCurrent ? 'is-active' : ($isTerminalRejected && $pipelineStep === $sNum ? 'is-rejected' : ''));
            ?>
                <div class="proc-pipeline-step <?= e($stepClass) ?>">
                    <div class="small" style="display: flex; align-items: center; gap: 0.35rem; font-weight: 600;">
                        <?php if ($isPassed): ?>
                            <?= svg_icon('check-circle') ?>
                        <?php elseif ($isCurrent): ?>
                            <?= svg_icon('chevron-right') ?>
                        <?php endif; ?>
                        <span><?= e($sTitle) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($isTerminalRejected): ?>
            <div class="small text-danger mt-2" style="display: flex; align-items: center; gap: 0.35rem;">
                <?= svg_icon('alert-circle') ?>
                <strong>Vorgang beendet: <?= e($procurement->status->label()) ?></strong>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($procurement->status === \App\Enums\ProcurementStatus::REJECTED): ?>
    <div class="proc-banner proc-banner-danger">
        <div class="proc-toolbar" style="margin-bottom: 0;">
            <div>
                <h2 class="h5 mb-1 text-danger" style="display: flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('x-circle') ?>
                    <span>Dieser Beschaffungsantrag wurde abgelehnt</span>
                </h2>
                <p class="small mb-0">
                    Das Verfahren wurde in einem Prüfschritt abgelehnt und beendet. Du kannst aus diesem Vorgang einen neuen Entwurf starten, der alle Antragsdaten und allgemeinen Anhänge übernimmt.
                </p>
            </div>
            <?php if (!empty($canRestart)): ?>
                <form method="post"
                      action="/app-procurement/<?= e((string) $procurement->id) ?>/restart"
                      data-confirm="Möchtest du auf Basis dieses abgelehnten Antrags einen neuen Entwurf starten? Alle Antragsangaben und allgemeinen Anhänge werden übernommen."
                      data-confirm-title="Neuen Entwurf starten"
                      data-confirm-type="warning"
                      data-confirm-btn="Entwurf anlegen"
                      style="margin: 0;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <?= svg_icon('rotate-ccw') ?> Neuen Entwurf aus Vorlage starten
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($successors)): ?>
    <div class="proc-banner proc-banner-info">
        <h3 class="h6 mb-2" style="display: flex; align-items: center; gap: 0.4rem;">
            <?= svg_icon('link') ?>
            <span>Nachfolge-Vorgänge zu diesem Antrag</span>
        </h3>
        <div style="display: flex; flex-direction: column; gap: 0.5rem;">
            <?php foreach ($successors as $succ): ?>
                <div class="proc-subbox-surface" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.5rem;">
                    <div class="proc-toolbar-actions">
                        <a href="/app-procurement/<?= e((string) $succ->id) ?>">
                            <code><?= e($succ->requestNumber) ?></code> – <strong><?= e($succ->title) ?></strong>
                        </a>
                        <span class="badge <?= e($succ->status->badgeClass()) ?>"><?= e($succ->status->label()) ?></span>
                    </div>
                    <small class="text-muted text-mono"><?= e($succ->createdAt->format('d.m.Y H:i')) ?> Uhr</small>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($procurement->replacesProcurementId !== null): ?>
    <div class="proc-banner proc-banner-info">
        <div style="display: flex; align-items: flex-start; gap: 0.6rem;">
            <?= svg_icon('info') ?>
            <div style="flex: 1;">
                <strong>Nachfolge-Antrag:</strong> Dieser Vorgang basiert auf dem zuvor abgelehnten Antrag
                <a href="/app-procurement/<?= e((string) $procurement->replacesProcurementId) ?>">
                    <code><?= e($procurement->replacesRequestNumber ?? ('#' . $procurement->replacesProcurementId)) ?></code>
                    <?php if (!empty($predecessorProc)): ?>
                        (<?= e($predecessorProc->applicationName) ?>)
                    <?php endif; ?>
                </a>.
                <?php if (!empty($rejectionDetails)): ?>
                    <div class="proc-banner proc-banner-danger mt-2 mb-0">
                        <div class="small">
                            <strong>Ablehnungsgrund im Vorgänger-Prüfschritt „<?= e((string) ($rejectionDetails['gate_title'] ?? '')) ?>“:</strong>
                        </div>
                        <div class="small mt-1" style="white-space: pre-wrap;"><?= e((string) ($rejectionDetails['decision_comment'] ?? 'Keine Begründung angegeben')) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($procurement->status === \App\Enums\ProcurementStatus::DRAFT): ?>
    <div class="proc-banner proc-banner-info">
        <div class="proc-toolbar" style="margin-bottom: 0;">
            <div>
                <h2 class="h5 mb-1" style="display: flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('edit') ?>
                    <span>Dieser Antrag befindet sich noch im Entwurf</span>
                </h2>
                <p class="small text-muted mb-0">
                    Das Prüfverfahren wurde noch nicht gestartet. Du kannst den Entwurf vervollständigen und anschließend verbindlich einreichen.
                </p>
            </div>
            <div class="proc-toolbar-actions">
                <a href="/app-procurement/<?= e((string) $procurement->id) ?>/edit" class="btn btn-outline btn-sm">
                    <?= svg_icon('edit') ?> Entwurf bearbeiten
                </a>
                <?php if ($procurement->requesterUserId === ($currentUserId ?? 0) || ($roleSlug ?? '') === 'admin' || !empty($canManage)): ?>
                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/submit" style="margin: 0;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <?= svg_icon('send') ?> Verbindlich einreichen
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($procurement->isSlaPaused()): ?>
    <div class="alert alert-warning mb-4" style="display: flex; align-items: center; gap: 0.6rem;">
        <?= svg_icon('clock') ?>
        <div>
            <strong>Bearbeitungsfrist pausiert:</strong> Es liegt eine offene Rückfrage an den Antragsteller vor. Die Fristberechnung ruht, bis die Rückfrage beantwortet wird.
        </div>
    </div>
<?php endif; ?>

<!-- Fachprüfer-Cockpit (Mein Prüf-Fokus) – F-055: Prioritär ganz oben platziert -->
<?php if ($myActiveGates !== []): ?>
    <div class="card mb-4" style="border-left: 4px solid var(--primary);">
        <div class="card-header">
            <h2 class="h5 mb-0" style="display: flex; align-items: center; gap: 0.4rem;">
                <?= svg_icon('zap') ?>
                <span>Fachprüfer-Cockpit (Mein Prüf-Fokus)</span>
            </h2>
            <span class="badge badge-info"><?= e((string) count($myActiveGates)) ?> <?= count($myActiveGates) === 1 ? 'offene Aufgabe' : 'offene Aufgaben' ?></span>
        </div>
        <div class="card-body">
            <div style="display: flex; flex-direction: column; gap: 0.65rem;">
                <?php foreach ($myActiveGates as $mGate): ?>
                    <div class="proc-subbox" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
                        <div>
                            <strong><?= e($mGate->gateTitle) ?></strong>
                            <div class="small text-muted">
                                <span><?= e($mGate->stageTitle) ?></span>
                                <?php if ($mGate->slaTargetMinutes): ?>
                                    · Frist-Ziel: <?= e((string) (int) round($mGate->slaTargetMinutes / 60)) ?> Std.
                                <?php endif; ?>
                                <?php if ($mGate->requiredApprovalsCount > 1): ?>
                                    · Quorum: <?= e((string) $mGate->approvalsReceivedCount) ?>/<?= e((string) $mGate->requiredApprovalsCount) ?> Stimmen
                                <?php endif; ?>
                            </div>
                        </div>
                        <a href="#gate-card-<?= e((string) $mGate->id) ?>" class="btn btn-primary btn-sm">
                            Zur Prüfung <?= svg_icon('arrow-down') ?>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Dossier-Kopfbereich -->
<div class="card mb-4">
    <div class="card-header">
        <div>
            <div class="proc-toolbar-actions mb-1">
                <code><?= e($procurement->requestNumber) ?></code>
                <span class="badge <?= e($procurement->status->badgeClass()) ?>">
                    <?= e($procurement->status->label()) ?>
                </span>
            </div>
            <h2 class="h4 mb-0">
                <?= e($procurement->applicationName) ?>
                <?php if ($procurement->targetVersion): ?>
                    <span class="text-muted">(<?= e($procurement->targetVersion) ?>)</span>
                <?php endif; ?>
                – <span class="text-muted"><?= e($procurement->vendorName) ?></span>
            </h2>
        </div>
    </div>
    <div class="card-body">
        <div class="proc-meta-grid">
            <div>
                <span class="proc-meta-label">Antragsteller</span>
                <span class="proc-meta-val"><?= e($procurement->requesterName ?? ('Benutzer #' . $procurement->requesterUserId)) ?></span>
            </div>
            <div>
                <span class="proc-meta-label">Anwendungsverantwortung</span>
                <span class="proc-meta-val">
                    <?php
                    if ($procurement->businessOwnerType === 'position' && isset($positionMap[(int) $procurement->businessOwnerValue])) {
                        echo e('Stelle: ' . $positionMap[(int) $procurement->businessOwnerValue]);
                    } elseif ($procurement->businessOwnerType === 'role' && !empty($procurement->businessOwnerValue)) {
                        echo e('Rolle: ' . ($roleMap[$procurement->businessOwnerValue] ?? $procurement->businessOwnerValue));
                    } else {
                        echo e($procurement->businessOwnerName ?? 'Nicht zugewiesen');
                    }
                    ?>
                </span>
            </div>
            <div>
                <span class="proc-meta-label">Fachliche Administration</span>
                <span class="proc-meta-val">
                    <?php
                    if ($procurement->functionalAdminType === 'position' && isset($positionMap[(int) $procurement->functionalAdminValue])) {
                        echo e('Stelle: ' . $positionMap[(int) $procurement->functionalAdminValue]);
                    } elseif ($procurement->functionalAdminType === 'role' && !empty($procurement->functionalAdminValue)) {
                        echo e('Rolle: ' . ($roleMap[$procurement->functionalAdminValue] ?? $procurement->functionalAdminValue));
                    } else {
                        echo e($procurement->functionalAdminName ?? 'Nicht zugewiesen');
                    }
                    ?>
                </span>
            </div>
            <div>
                <span class="proc-meta-label">Technische Administration</span>
                <span class="proc-meta-val">
                    <?php
                    if ($procurement->technicalOwnerType === 'position' && isset($positionMap[(int) $procurement->technicalOwnerValue])) {
                        echo e('Stelle: ' . $positionMap[(int) $procurement->technicalOwnerValue]);
                    } elseif ($procurement->technicalOwnerType === 'role' && !empty($procurement->technicalOwnerValue)) {
                        echo e('Rolle: ' . ($roleMap[$procurement->technicalOwnerValue] ?? $procurement->technicalOwnerValue));
                    } else {
                        echo e($procurement->technicalOwnerName ?? 'Nicht zugewiesen');
                    }
                    ?>
                </span>
            </div>
        </div>

        <?php if ($procurement->hasLinkedTransitionArtifacts()): ?>
            <div class="proc-banner proc-banner-success mt-3 mb-0">
                <strong style="display: inline-flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('check-circle') ?>
                    <span>Betriebsüberführung abgeschlossen – Verknüpfte Einträge:</span>
                </strong>
                <div class="proc-toolbar-actions mt-2">
                    <?php if ($procurement->linkedCmdbCiId !== null): ?>
                        <a href="/cmdb/<?= e((string) $procurement->linkedCmdbCiId) ?>" class="badge badge-success">
                            Inventar-Eintrag #<?= e((string) $procurement->linkedCmdbCiId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedContractId !== null): ?>
                        <a href="/contracts/<?= e((string) $procurement->linkedContractId) ?>" class="badge badge-success">
                            Vertrag #<?= e((string) $procurement->linkedContractId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedLicenseId !== null): ?>
                        <a href="/licenses/<?= e((string) $procurement->linkedLicenseId) ?>" class="badge badge-success">
                            Lizenzbestand #<?= e((string) $procurement->linkedLicenseId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedChangeTicketId !== null): ?>
                        <a href="/changes/<?= e((string) $procurement->linkedChangeTicketId) ?>" class="badge badge-info">
                            Einführungs-Änderung #<?= e((string) $procurement->linkedChangeTicketId) ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- F-057: Schnellzugriff auf die 3 Reiter der rechten Beschaffungsakte -->
        <div class="proc-dossier-quickbar">
            <span class="small text-muted"><strong>Beschaffungsakte öffnen:</strong></span>
            <button type="button" class="btn btn-outline btn-sm" data-dossier-open-tab="intake">
                <?= svg_icon('file-text') ?> Antragsangaben (<?= count($procurement->intakeData) ?>)
            </button>
            <button type="button" class="btn btn-outline btn-sm" data-dossier-open-tab="stages">
                <?= svg_icon('check-circle') ?> Abgeschlossene Phasen (<?= e((string) count($completedStages)) ?>)
            </button>
            <button type="button" class="btn btn-outline btn-sm" data-dossier-open-tab="docs">
                <?= svg_icon('folder') ?> Unterlagen &amp; Auflagen (<?= e((string) count($attachments)) ?>)
            </button>
        </div>
    </div>
</div>

<!-- Aktive & noch offene Prüfphasen -->
<?php if ($activeOrPendingStages === [] && !$procurement->status->isTerminal()): ?>
    <div class="proc-banner proc-banner-success">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <?= svg_icon('check-circle') ?>
            <div>
                <h3 class="h6 mb-0">Alle Fachprüfphasen abgeschlossen</h3>
                <p class="small text-muted mb-0">Sämtliche Prüfphasen wurden erfolgreich durchlaufen und oben im Freigabeprotokoll dokumentiert.</p>
            </div>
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
        $stageBorderColor = 'var(--success)';
        $stageBadgeClass = 'badge-success';
        $stageBadgeText  = 'Abgeschlossen (' . $satisfiedGatesCount . '/' . $totalStageGates . ')';
    } elseif ($stageHasRejected) {
        $stageBorderColor = 'var(--danger)';
        $stageBadgeClass = 'badge-danger';
        $stageBadgeText  = 'Abgelehnt (' . $satisfiedGatesCount . '/' . $totalStageGates . ')';
    } elseif ($stageHasActive) {
        $stageBorderColor = 'var(--primary)';
        $stageBadgeClass = 'badge-info';
        $stageBadgeText  = 'In Bearbeitung (' . $satisfiedGatesCount . '/' . $totalStageGates . ')';
    } else {
        $stageBorderColor = 'var(--border-input)';
        $stageBadgeClass = 'badge-neutral';
        $stageBadgeText  = 'Wartend (' . $satisfiedGatesCount . '/' . $totalStageGates . ')';
    }
    ?>
    <details class="proc-accordion mb-4" <?= $isStageOpen ? 'open' : '' ?> style="border-left: 4px solid <?= e($stageBorderColor) ?>;">
        <summary>
            <span><?= e($stageTitle) ?></span>
            <span class="badge <?= e($stageBadgeClass) ?>"><?= e($stageBadgeText) ?></span>
        </summary>
        <div class="proc-accordion-body">
            <?php foreach ($stageGates as $gate): ?>
                <?php
                $isRequesterForGate = $procurement->requesterUserId === ($currentUserId ?? 0);
                if (isset($gateAuthMap) && is_array($gateAuthMap) && array_key_exists($gate->id, $gateAuthMap)) {
                    $isAssignedToGate = (bool) $gateAuthMap[$gate->id] || !empty($canDecideGates);
                } else {
                    $isAssignedToGate = !empty($canDecideGates)
                        || ($gate->assigneeType === 'user' && (int) $gate->assigneeValue === ($currentUserId ?? 0))
                        || ($gate->assigneeType === 'requester' && ((int) $gate->assigneeValue === ($currentUserId ?? 0) || $isRequesterForGate))
                        || ($gate->assigneeType === 'role' && ($gate->assigneeValue === ($roleSlug ?? '') || ($roleSlug ?? '') === 'admin'))
                        || ($gate->assigneeType === 'service_center' && in_array((int) $gate->assigneeValue, $userServiceCenterIds ?? [], true))
                        || ($gate->assigneeType === 'position' && in_array((int) $gate->assigneeValue, $userPositionIds ?? [], true));
                }

                $canDecideThisGate   = $isAssignedToGate;
                $canVoteThisGate     = $isAssignedToGate;
                $canReassignThisGate = $isAssignedToGate || !empty($canAssignAnyGate);

                $gateCardMod = match ($gate->status) {
                    \App\Enums\ProcurementGateStatus::APPROVED => 'is-approved',
                    \App\Enums\ProcurementGateStatus::APPROVED_WITH_CONDITIONS => 'is-conditions',
                    \App\Enums\ProcurementGateStatus::PENDING,
                    \App\Enums\ProcurementGateStatus::IN_PROGRESS,
                    \App\Enums\ProcurementGateStatus::CLARIFICATION_REQUESTED => 'is-mine',
                    \App\Enums\ProcurementGateStatus::REJECTED => 'is-rejected',
                    \App\Enums\ProcurementGateStatus::LOCKED => 'is-locked',
                    default => '',
                };
                ?>
                <div class="proc-gate-card <?= e($gateCardMod) ?>" id="gate-card-<?= e((string) $gate->id) ?>">
                    <div class="proc-toolbar" style="margin-bottom: 0.5rem;">
                        <div>
                            <div class="proc-toolbar-actions mb-1">
                                <h4 class="h5 mb-0"><?= e($gate->gateTitle) ?></h4>
                                <span class="badge <?= e($gate->status->badgeClass()) ?>">
                                    <?= e($gate->status->label()) ?>
                                </span>
                                <?php if ($gate->requiredApprovalsCount > 1): ?>
                                    <span class="badge badge-neutral" title="Quorum: <?= e((string) $gate->approvalsReceivedCount) ?> von <?= e((string) $gate->requiredApprovalsCount) ?> Stimmen">
                                        Quorum: <?= e((string) $gate->approvalsReceivedCount) ?>/<?= e((string) $gate->requiredApprovalsCount) ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($gate->isAdhoc): ?>
                                    <span class="badge badge-warning">Ad-hoc</span>
                                <?php endif; ?>
                                <?php if ($gate->isReopened()): ?>
                                    <span class="badge badge-danger">Wiedereröffnet (<?= e((string) $gate->reopenedCount) ?>x)</span>
                                <?php endif; ?>
                                <?php
                                $gateMetrics = $gateSlaMetrics[$gate->id] ?? null;
                                if ($gateMetrics !== null && $gateMetrics->targetMinutes !== null):
                                ?>
                                    <span class="badge <?= e($gateMetrics->status->badgeClass()) ?>" title="Bearbeitungsfrist: <?= e($gateMetrics->formattedElapsed()) ?> verbraucht">
                                        <?= e($gateMetrics->status->label()) ?> (<?= e($gateMetrics->formattedElapsed()) ?>)
                                    </span>
                                <?php elseif ($gate->slaTargetMinutes): ?>
                                    <span class="badge badge-neutral">Frist-Ziel: <?= e((string) $gate->slaTargetMinutes) ?> Min.</span>
                                <?php endif; ?>
                                <?php if ($gate->aiAssisted): ?>
                                    <span class="badge badge-info">KI-unterstützt</span>
                                <?php endif; ?>
                            </div>

                            <div class="small text-muted proc-toolbar-actions">
                                <span>Zuständig: <strong><?= e($resolveAssigneeLabel($gate)) ?></strong></span>
                                <?php if ($canReassignThisGate && !$gate->status->isTerminal() && !$procurement->status->isTerminal()): ?>
                                    <button type="button"
                                            class="btn btn-outline btn-sm"
                                            data-open-reassign="1"
                                            data-proc-id="<?= e((string) $procurement->id) ?>"
                                            data-gate-id="<?= e((string) $gate->id) ?>"
                                            data-gate-title="<?= e($gate->gateTitle) ?>"
                                            data-assignee-type="<?= e($gate->assigneeType) ?>"
                                            data-assignee-value="<?= e($gate->assigneeValue) ?>">
                                        <?= svg_icon('users') ?> Zuweisen / Delegieren
                                    </button>
                                <?php endif; ?>
                            </div>
                            <?php $reqDocCatsForGate = $gateRequiredDocsMap[$gate->gateKey] ?? []; ?>
                            <?php if ($reqDocCatsForGate !== []): ?>
                                <div class="small mt-1" style="display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap;">
                                    <span class="text-muted"><strong>Pflichtdokumente vor Freigabe:</strong></span>
                                    <?php foreach ($reqDocCatsForGate as $reqCatKey): ?>
                                        <?php
                                        $catEnum = \App\Enums\ProcurementDocumentCategory::tryFrom($reqCatKey);
                                        $catLbl = $catEnum !== null ? $catEnum->label() : $reqCatKey;
                                        $hasUploadedCat = isset($uploadedDocCats[$reqCatKey]);
                                        ?>
                                        <span class="badge <?= $hasUploadedCat ? 'badge-success' : 'badge-danger' ?>">
                                            <?= e($catLbl) ?> (<?= $hasUploadedCat ? 'vorhanden' : 'fehlt' ?>)
                                        </span>
                                    <?php endforeach; ?>
                                    <button type="button" class="btn btn-outline btn-xs" data-dossier-open-tab="docs">
                                        <?= svg_icon('folder') ?> Unterlagen öffnen
                                    </button>
                                </div>
                            <?php endif; ?>

                            <?php if ($gateMetrics !== null && $gateMetrics->targetMinutes !== null && !$gate->status->isTerminal()): ?>
                                <?php
                                $slaBannerMod = $gateMetrics->isPaused
                                    ? 'proc-banner-info'
                                    : ($gateMetrics->ownOverdueMinutes > 0 ? 'proc-banner-danger' : ($gateMetrics->consumedPercentage >= 80 ? 'proc-banner-warning' : ''));
                                ?>
                                <div class="proc-banner <?= e($slaBannerMod) ?> mt-2 mb-0 small" style="padding: 0.55rem 0.85rem;">
                                    <div class="proc-toolbar" style="margin-bottom: 0;">
                                        <div>
                                            <strong>Bearbeitungsfrist:</strong>
                                            <?= e($gateMetrics->formattedElapsed()) ?> verbraucht von <?= e((string) (int) round($gateMetrics->targetMinutes / (8 * 60))) ?> Werktagen (<?= e((string) $gateMetrics->consumedPercentage) ?> %)
                                            <?php if ($gateMetrics->isPaused): ?>
                                                · <span class="text-primary">Frist ruht: <?= e($gateMetrics->pauseReason ?? 'Warten auf Zuarbeit') ?></span>
                                            <?php elseif ($gateMetrics->ownOverdueMinutes > 0): ?>
                                                · <span class="text-danger">Eigene Überziehung: +<?= e((string) $gateMetrics->ownOverdueDays()) ?> Tage</span>
                                            <?php else: ?>
                                                · <?= e($gateMetrics->formattedRemaining()) ?>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($gateMetrics->aggregatedOtherOverdueMinutes > 0): ?>
                                            <div class="text-muted small">
                                                Verzug anderer Beteiligter: <strong>+<?= e((string) $gateMetrics->aggregatedOtherOverdueDays()) ?> Tage</strong>
                                                (Gesamtabweichung: <strong class="text-danger">+<?= e((string) $gateMetrics->totalOverdueDays()) ?> Tage</strong>)
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="proc-toolbar-actions">
                            <button type="button"
                                    class="btn btn-outline btn-sm"
                                    data-dossier-open-tab="intake"
                                    title="Antragsangaben, Vorphasen und Unterlagen in der rechten Seitenleiste einblenden">
                                <?= svg_icon('book-open') ?> Akte einblenden
                            </button>
                            <?php if (!empty($aiAvailable) && $canDecideThisGate && $gate->isActionable() && !$procurement->status->isTerminal()): ?>
                                <button type="button"
                                        class="btn btn-secondary btn-sm btn-ai-gate-prefill"
                                        data-proc-id="<?= e((string) $procurement->id) ?>"
                                        data-gate-id="<?= e((string) $gate->id) ?>">
                                    <?= svg_icon('sparkles') ?> Prüffelder per KI vorbefüllen
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php $gateVotes = $votesByGate[$gate->id] ?? []; ?>
                    <?php if ($gateVotes !== []): ?>
                        <div class="proc-subbox mt-2 mb-2 small">
                            <span class="text-muted"><strong>Abgegebene Stimmen (<?= e((string) count($gateVotes)) ?> von <?= e((string) $gate->requiredApprovalsCount) ?> erforderlich):</strong></span>
                            <ul class="mb-0 mt-1">
                                <?php foreach ($gateVotes as $gv): ?>
                                    <li>
                                        <strong><?= e($gv->voterName ?? ('Benutzer #' . $gv->userId)) ?></strong>
                                        <?php if ($gv->onBehalfOfName): ?><span class="text-muted">(i. V. für <?= e($gv->onBehalfOfName) ?>)</span><?php endif; ?>:
                                        <span class="badge <?= $gv->isApproval() ? 'badge-success' : 'badge-danger' ?>"><?= e($gv->voteStatus->label()) ?></span>
                                        <span class="text-muted text-mono">(<?= e($gv->createdAt->format('d.m.Y H:i')) ?> UTC)</span>
                                        <?= $gv->decisionComment ? ' – <em>' . e($gv->decisionComment) . '</em>' : '' ?>
                                        <?= $gv->conditionsText ? ' – <strong>Auflagen:</strong> ' . e($gv->conditionsText) : '' ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div id="ai-gate-status-<?= e((string) $gate->id) ?>" class="small text-primary mb-2" style="display: none;"></div>

                    <?php if (!empty($testGateMap[$gate->id])): ?>
                        <?php
                        $testCases = $testCasesByGate[$gate->id] ?? [];
                        require __DIR__ . '/_test_matrix.php';
                        ?>
                    <?php endif; ?>

                    <?php if ($gate->status === \App\Enums\ProcurementGateStatus::SKIPPED_BY_CONDITION): ?>
                        <p class="text-muted small mb-0">
                            <em>Dieser Prüfschritt wurde aufgrund der Antragsangaben automatisch als „Nicht erforderlich“ übersprungen.</em>
                        </p>
                    <?php elseif ($canDecideThisGate && $gate->isActionable() && !$procurement->status->isTerminal()): ?>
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
                                <div class="form-group">
                                    <label for="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>">
                                        <?= e($fLabel) ?><?= $fReq ? ' *' : '' ?>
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
                                    <small class="text-primary d-block" id="gquote_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"></small>
                                </div>
                            <?php endforeach; ?>

                            <div class="grid-two-col mt-2">
                                <div class="form-group">
                                    <label for="gcond_<?= e((string) $gate->id) ?>">Auflagen des Fachbereichs</label>
                                    <textarea id="gcond_<?= e((string) $gate->id) ?>"
                                              name="conditions_text"
                                              class="form-control form-control-sm"
                                              rows="2"
                                              placeholder="z. B. SAML-2.0-Anbindung erforderlich; Speicherung ausschließlich in EU-Region..."><?= e($gate->conditionsText ?? '') ?></textarea>
                                </div>
                                <div class="form-group">
                                    <label for="gcomm_<?= e((string) $gate->id) ?>">Prüfvermerk / Begründung</label>
                                    <textarea id="gcomm_<?= e((string) $gate->id) ?>"
                                              name="decision_comment"
                                              class="form-control form-control-sm"
                                              rows="2"
                                              placeholder="Ergänzende Hinweise zur Prüfung..."><?= e($gate->decisionComment ?? '') ?></textarea>
                                </div>
                            </div>

                            <div class="proc-toolbar mt-2 pt-2" style="border-top: 1px solid var(--border-color); margin-bottom: 0;">
                                <?php
                                $isTestGate = !empty($testGateMap[$gate->id]);
                                $testSummary = $isTestGate ? ($testSummariesByGate[$gate->id] ?? null) : null;
                                $isTestBlocked = $testSummary !== null && !$testSummary->isReadyForApproval;
                                ?>
                                <div class="proc-toolbar-actions">
                                    <label class="small mb-0" for="gdec_<?= e((string) $gate->id) ?>"><strong>Entscheidung:</strong></label>
                                    <select id="gdec_<?= e((string) $gate->id) ?>"
                                            name="decision_status"
                                            class="form-control form-control-sm"
                                            style="max-width: 260px;"
                                            data-test-blocked-select="1"
                                            data-test-blocked="<?= $isTestBlocked ? '1' : '0' ?>">
                                        <option value="approved">Freigegeben (ohne Auflagen)</option>
                                        <option value="approved_with_conditions">Freigegeben mit Auflagen</option>
                                        <option value="rejected">Abgelehnt (Veto)</option>
                                    </select>
                                </div>
                                <button type="submit"
                                        class="btn btn-primary btn-sm"
                                        <?= $isTestBlocked ? 'disabled title="Freigabesperre aktiv: Bitte behebe fehlgeschlagene Tests vor der Freigabe."' : '' ?>>
                                    <?= svg_icon('check') ?> Entscheidung speichern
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
                                <div class="proc-subbox mt-2 small text-muted">
                                    <em>Selbstfreigabe-Sperre: Als Antragsteller unterliegst du dem Vier-Augen-Prinzip (keine eigene Freigabestimme zulässig).</em>
                                </div>
                            <?php elseif (!$userHasVoted && !empty($canVoteThisGate)): ?>
                                <details class="proc-accordion mt-2">
                                    <summary>
                                        <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                            <?= svg_icon('check-square') ?>
                                            <span>Eigene Stimme für Quorum abgeben (Vier-Augen-Prinzip)</span>
                                        </span>
                                    </summary>
                                    <div class="proc-accordion-body">
                                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/vote">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <div class="grid-two-col">
                                                <div class="form-group">
                                                    <label for="vote_sel_<?= e((string) $gate->id) ?>">Dein Votum</label>
                                                    <select id="vote_sel_<?= e((string) $gate->id) ?>" name="vote" class="form-control form-control-sm">
                                                        <option value="approved">Freigabe</option>
                                                        <option value="approved_with_conditions">Freigabe unter Auflagen</option>
                                                        <option value="rejected">Ablehnung (Veto)</option>
                                                    </select>
                                                </div>
                                                <div class="form-group">
                                                    <label for="vote_behalf_<?= e((string) $gate->id) ?>">Vertretung (Benutzer-ID, optional)</label>
                                                    <input type="number" id="vote_behalf_<?= e((string) $gate->id) ?>" name="on_behalf_of_user_id" class="form-control form-control-sm" placeholder="i. V. für Person">
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label for="vote_cond_<?= e((string) $gate->id) ?>">Auflagen (bei Freigabe unter Auflagen)</label>
                                                <input type="text" id="vote_cond_<?= e((string) $gate->id) ?>" name="conditions_text" class="form-control form-control-sm" placeholder="z. B. SAML-2.0-Pflicht">
                                            </div>
                                            <div class="form-group">
                                                <label for="vote_reason_<?= e((string) $gate->id) ?>">Begründung / Prüfhinweis</label>
                                                <input type="text" id="vote_reason_<?= e((string) $gate->id) ?>" name="reason" class="form-control form-control-sm" placeholder="Bemerkung zur Stimmabgabe">
                                            </div>
                                            <button type="submit" class="btn btn-primary btn-sm">
                                                <?= svg_icon('check') ?> Stimme erfassen
                                            </button>
                                        </form>
                                    </div>
                                </details>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if (!empty($canClarify) || $isAssignedToGate): ?>
                            <details class="proc-accordion mt-2">
                                <summary>
                                    <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                        <?= svg_icon('help-circle') ?>
                                        <span>Rückfrage an Antragsteller stellen</span>
                                    </span>
                                </summary>
                                <div class="proc-accordion-body">
                                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/clarify">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <div class="form-group">
                                            <label for="clar_q_<?= e((string) $gate->id) ?>">Frage an den Antragsteller *</label>
                                            <textarea id="clar_q_<?= e((string) $gate->id) ?>" name="question" class="form-control form-control-sm" rows="2" placeholder="Was genau muss nachgereicht oder präzisiert werden?" required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-secondary btn-sm">
                                            <?= svg_icon('send') ?> Rückfrage absenden
                                        </button>
                                    </form>
                                </div>
                            </details>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($gate->status === \App\Enums\ProcurementGateStatus::LOCKED): ?>
                            <div class="small text-muted mt-2">
                                <em>Wird nach Freigabe der vorgeschalteten Prüfschritte aktiviert.</em>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->formData !== []): ?>
                            <div class="proc-subbox mt-2">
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
                                            $ansText = (string) json_encode($rawAns, JSON_UNESCAPED_UNICODE);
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
                            <div class="proc-banner proc-banner-warning mt-2 mb-0 small">
                                <strong>Auflagen:</strong> <?= nl2br(e($gate->conditionsText)) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->decidedAt !== null): ?>
                            <div class="small text-muted mt-2">
                                Entschieden durch <strong><?= e($gate->decidedByName ?? ('Benutzer #' . $gate->decidedByUserId)) ?></strong> am <span class="text-mono"><?= e($gate->decidedAt->format('d.m.Y H:i')) ?></span>
                                <?= $gate->decisionComment ? ' – „' . e($gate->decisionComment) . '“' : '' ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($gate->isDecided() && !empty($canReopen) && !$procurement->status->isTerminal()): ?>
                            <details class="proc-accordion mt-2">
                                <summary class="text-danger">
                                    <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                        <?= svg_icon('rotate-ccw') ?>
                                        <span>Prüfschritt wiedereröffnen</span>
                                    </span>
                                </summary>
                                <div class="proc-accordion-body">
                                    <form method="post"
                                          action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/reopen"
                                          data-confirm="Möchtest du diesen Prüfschritt wirklich wiedereröffnen?"
                                          data-confirm-title="Prüfschritt wiedereröffnen"
                                          data-confirm-type="danger"
                                          data-confirm-btn="Wiedereröffnen">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <div class="form-group">
                                            <label for="reopen_active_<?= e((string) $gate->id) ?>">Begründung der Wiedereröffnung *</label>
                                            <input type="text" id="reopen_active_<?= e((string) $gate->id) ?>" name="reason" class="form-control form-control-sm" placeholder="z. B. Nachgereichte Sicherheitsunterlagen..." required>
                                        </div>
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            <?= svg_icon('rotate-ccw') ?> Prüfschritt wiedereröffnen
                                        </button>
                                    </form>
                                </div>
                            </details>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </details>
<?php endforeach; ?>

<!-- Betriebsüberführung (Inventar + Vertrag + Lizenzbestand + Einführungs-Änderung) -->
<?php if ($canTransition && $procurement->status->allowsTransition() && !$procurement->status->isTerminal()): ?>
    <div class="card mb-4" style="border-left: 4px solid var(--success);">
        <div class="card-header">
            <h2 class="h5 mb-0" style="display: flex; align-items: center; gap: 0.4rem;">
                <?= svg_icon('check-circle') ?>
                <span>Betriebsüberführung (Inventar, Vertrag, Lizenzbestand &amp; Einführungs-Änderung)</span>
            </h2>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                Alle erforderlichen Fachprüfungen wurden positiv abgeschlossen. Überführe die Anwendung jetzt in den regulären Betrieb und erzeuge automatisch das Abschluss-PDF.
            </p>
            <?php
            $ciReq  = !empty($transitionConfig['create_cmdb_ci']['required']);
            $ciDef  = $ciReq || ($transitionConfig['create_cmdb_ci']['default'] ?? true);
            $ctrReq = !empty($transitionConfig['create_sam_contract']['required']);
            $ctrDef = $ctrReq || ($transitionConfig['create_sam_contract']['default'] ?? true);
            $licReq = !empty($transitionConfig['create_sam_license_pool']['required']);
            $licDef = $licReq || ($transitionConfig['create_sam_license_pool']['default'] ?? true);
            $chgReq = !empty($transitionConfig['create_rollout_change']['required']);
            $chgDef = $chgReq || ($transitionConfig['create_rollout_change']['default'] ?? true);
            ?>
            <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/transition">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="grid-two-col">
                    <div class="proc-subbox">
                        <div class="form-group">
                            <?php if ($ciReq): ?>
                                <input type="hidden" name="create_cmdb_ci" value="1">
                            <?php endif; ?>
                            <label style="display: flex; align-items: center; gap: 0.45rem;">
                                <input type="checkbox" name="create_cmdb_ci" value="1" <?= $ciDef ? 'checked' : '' ?> <?= $ciReq ? 'disabled' : '' ?>>
                                <span>Inventar-Eintrag (<code>CI#</code>) automatisch anlegen</span>
                                <?php if ($ciReq): ?>
                                    <span class="badge badge-success">Pflicht</span>
                                <?php endif; ?>
                            </label>
                        </div>
                        <div class="form-group">
                            <label for="tr_ci_type">Inventar-Gerätetyp</label>
                            <select id="tr_ci_type" name="cmdb_ci_type" class="form-control form-control-sm">
                                <?php foreach ($ciTypes as $ct): ?>
                                    <option value="<?= e($ct->value) ?>" <?= ($procurement->targetCiType === $ct->value) ? 'selected' : '' ?>>
                                        <?= e($ct->label()) ?> (<?= e($ct->value) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="tr_crit">Kritikalitätseinstufung</label>
                            <select id="tr_crit" name="cmdb_criticality" class="form-control form-control-sm">
                                <option value="low">Niedrig</option>
                                <option value="medium" selected>Mittel</option>
                                <option value="high">Hoch</option>
                                <option value="critical">Geschäftskritisch</option>
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <?php if ($ctrReq): ?>
                                <input type="hidden" name="create_sam_contract" value="1">
                            <?php endif; ?>
                            <label style="display: flex; align-items: center; gap: 0.45rem;">
                                <input type="checkbox" name="create_sam_contract" value="1" <?= $ctrDef ? 'checked' : '' ?> <?= $ctrReq ? 'disabled' : '' ?>>
                                <span>Vertrag (<code>CTR#</code>) mit Kündigungserinnerung anlegen</span>
                                <?php if ($ctrReq): ?>
                                    <span class="badge badge-success">Pflicht</span>
                                <?php endif; ?>
                            </label>
                        </div>
                    </div>

                    <div class="proc-subbox">
                        <div class="form-group">
                            <?php if ($licReq): ?>
                                <input type="hidden" name="create_sam_license_pool" value="1">
                            <?php endif; ?>
                            <label style="display: flex; align-items: center; gap: 0.45rem;">
                                <input type="checkbox" name="create_sam_license_pool" value="1" <?= $licDef ? 'checked' : '' ?> <?= $licReq ? 'disabled' : '' ?>>
                                <span>Lizenzbestand anlegen (<?= e((string) ($procurement->estimatedUsersCount ?? 1)) ?> Lizenzen)</span>
                                <?php if ($licReq): ?>
                                    <span class="badge badge-success">Pflicht</span>
                                <?php endif; ?>
                            </label>
                        </div>
                        <div class="form-group">
                            <label for="tr_lic_metric">Lizenzmetrik</label>
                            <select id="tr_lic_metric" name="license_metric" class="form-control form-control-sm">
                                <option value="named_user">Namentliche Benutzerlizenz</option>
                                <option value="concurrent_user">Gleichzeitige Nutzung</option>
                                <option value="subscription">Unternehmens-Abonnement</option>
                                <option value="per_instance">Pro Instanz / Server</option>
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <?php if ($chgReq): ?>
                                <input type="hidden" name="create_rollout_change" value="1">
                            <?php endif; ?>
                            <label style="display: flex; align-items: center; gap: 0.45rem;">
                                <input type="checkbox" name="create_rollout_change" value="1" <?= $chgDef ? 'checked' : '' ?> <?= $chgReq ? 'disabled' : '' ?>>
                                <span>Einführungs-Änderung (<code>CHG#</code>) eröffnen</span>
                                <?php if ($chgReq): ?>
                                    <span class="badge badge-success">Pflicht</span>
                                <?php endif; ?>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="text-right mt-3">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> Betriebsüberführung ausführen
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- F-072: Bidirektionale E-Mail-Kommunikation (Hersteller & Beteiligte) -->
<?php
$emailsList          = $emails ?? [];
$emailAttachmentsMap = $emailAttachmentsMap ?? [];
$openVendorPauses    = $openVendorPauses ?? [];
$canSendEmail        = (bool) ($canSendEmail ?? false);
$senderContext       = $senderContext ?? ['email' => 'servicedesk@serviceanker.local', 'name' => null, 'accountId' => null, 'signatureText' => null, 'serviceCenterName' => 'Service-Center'];
$defaultEmailSubject = '[' . $procurement->requestNumber . '] ' . $procurement->applicationName . ' – ' . $procurement->title;
$emailTotalCount     = count($emailsList);
?>
<div class="card mb-lg" id="procurement-emails">
    <div class="card-header">
        <h2 class="h5 mb-0">
            <?= svg_icon('mail') ?>
            <span>E-Mail-Kommunikation</span>
        </h2>
        <div class="action-group">
            <?php if ($openVendorPauses !== []): ?>
                <span class="badge badge-warning"><?= svg_icon('pause') ?> Warten auf Hersteller (Frist pausiert)</span>
            <?php endif; ?>
            <span class="badge badge-neutral"><?= (int) $emailTotalCount ?> Nachrichten</span>
        </div>
    </div>
    <div class="card-body">
        <?php if ($openVendorPauses !== []): ?>
            <div class="proc-banner proc-banner-warning mb-md">
                <div class="proc-toolbar">
                    <div>
                        <strong>Bearbeitungsfrist pausiert (Warten auf Herstellerantwort)</strong>
                        <div class="text-sm text-muted">
                            Aktiv seit <?= e(\App\Core\View::formatLocal($openVendorPauses[0]->startedAt, 'd.m.Y H:i')) ?> – läuft bei Eingang einer Antwort automatisch weiter.
                        </div>
                    </div>
                    <?php if ($canSendEmail): ?>
                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/sla/resume-vendor-pause">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <button type="submit" class="btn btn-outline btn-sm">
                                <?= svg_icon('play') ?> Frist jetzt fortsetzen
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($emailsList !== []): ?>
            <div class="proc-email-stream">
                <?php foreach ($emailsList as $emailIdx => $em): ?>
                    <?php
                    $isInbound = $em->direction === \App\Enums\EmailDirection::INBOUND;
                    $isRecent  = $emailIdx >= max(0, $emailTotalCount - 2);
                    $emAtts    = $emailAttachmentsMap[$em->id] ?? [];
                    $emDateStr = \App\Core\View::formatLocal($em->createdAt, 'd.m.Y H:i');
                    ?>
                    <details class="proc-email-item <?= $isInbound ? 'proc-email-item-inbound' : 'proc-email-item-outbound' ?>"
                             data-email-id="<?= (int) $em->id ?>"
                             data-direction="<?= e($em->direction->value) ?>"
                             data-recipient-type="<?= e($em->recipientType->value) ?>"
                             data-from-email="<?= e($em->fromEmail) ?>"
                             data-from-name="<?= e((string) ($em->fromName ?? '')) ?>"
                             data-to-email="<?= e($em->toEmail) ?>"
                             data-to-name="<?= e((string) ($em->toName ?? '')) ?>"
                             data-subject="<?= e($em->subject) ?>"
                             data-created-at="<?= e($emDateStr) ?>"
                             data-gate-id="<?= e((string) ($em->gateInstanceId ?? '')) ?>"<?= $isRecent ? ' open' : '' ?>>
                        <summary class="proc-email-summary">
                            <div class="proc-email-summary-left">
                                <span class="badge <?= $isInbound ? 'badge-success' : 'badge-info' ?>"><?= e($em->actionLabel()) ?></span>
                                <strong><?= e($em->subject) ?></strong>
                                <?php if ($em->gateTitle !== null): ?>
                                    <span class="badge badge-neutral"><?= e($em->gateTitle) ?></span>
                                <?php endif; ?>
                                <?php if ($emAtts !== []): ?>
                                    <span class="badge badge-neutral"><?= svg_icon('paperclip') ?> <?= (int) count($emAtts) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="proc-email-summary-meta">
                                <span><?= $isInbound ? 'Von: ' . e($em->formattedSender()) : 'An: ' . e($em->formattedRecipient()) ?></span>
                                <span class="text-mono"><?= e($emDateStr) ?></span>
                            </div>
                        </summary>
                        <div class="proc-email-body-wrap">
                            <div class="proc-email-headers">
                                <div><strong>Von:</strong> <?= e($em->formattedSender()) ?><?php if ($em->sentByUserName !== null): ?> (gesendet von <?= e($em->sentByUserName) ?>)<?php endif; ?></div>
                                <div><strong>An:</strong> <?= e($em->formattedRecipient()) ?></div>
                                <?php if ($em->ccEmails !== null): ?>
                                    <div><strong>CC:</strong> <?= e($em->ccEmails) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="proc-email-body-text proc-email-raw-body"><?= e($em->bodyText) ?></div>

                            <?php if ($emAtts !== []): ?>
                                <div class="proc-email-attachments">
                                    <span class="text-sm text-muted"><?= svg_icon('paperclip') ?> Importierte Anhänge:</span>
                                    <?php foreach ($emAtts as $eAtt): ?>
                                        <a href="/app-procurement/<?= e((string) $procurement->id) ?>/attachments/<?= e((string) $eAtt->id) ?>/download" class="btn btn-outline btn-sm">
                                            <?= svg_icon('download') ?> <?= e($eAtt->originalFilename) ?> (<?= (int) max(1, round($eAtt->fileSizeBytes / 1024)) ?> KB)
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($canSendEmail): ?>
                                <div class="proc-email-item-actions">
                                    <button type="button" class="btn btn-outline btn-sm" data-proc-email-reply="1">
                                        <?= svg_icon('reply') ?> Antworten
                                    </button>
                                    <button type="button" class="btn btn-outline btn-sm" data-proc-email-forward="1">
                                        <?= svg_icon('forward') ?> Weiterleiten
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted text-sm mb-md">Noch keine E-Mail-Korrespondenz zu diesem Beschaffungsvorgang erfasst. Antworten auf <code class="text-mono">[<?= e($procurement->requestNumber) ?>]</code> werden hier automatisch zugeordnet.</p>
        <?php endif; ?>

        <?php if ($canSendEmail): ?>
            <?php
            $initialToEmail = (string) ($procurement->vendorContactEmail ?? '');
            $initialToName  = (string) ($procurement->vendorContactName ?? '');
            $initialPreset  = $initialToEmail !== '' ? 'vendor' : 'external';
            ?>
            <form method="post"
                  action="/app-procurement/<?= e((string) $procurement->id) ?>/emails/send"
                  id="procurement-email-form"
                  class="proc-email-composer"
                  data-request-number="<?= e($procurement->requestNumber) ?>"
                  data-default-subject="<?= e($defaultEmailSubject) ?>">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" name="recipient_type" id="proc_email_recipient_type" value="third_party">
                <input type="hidden" name="reply_to_email_id" id="proc_email_reply_to_id" value="">
                <input type="hidden" name="action_type" id="proc_email_action_type" value="compose">

                <div class="proc-email-sender-hint">
                    Absenderpostfach (Service-Center): <strong class="text-mono"><?= e((string) $senderContext['email']) ?></strong> · Betreff-Zuordnung: <code class="text-mono">[<?= e($procurement->requestNumber) ?>]</code>
                </div>

                <div id="proc-email-action-banner" class="proc-email-action-banner d-none">
                    <span id="proc-email-action-banner-text"></span>
                    <button type="button" id="proc-email-reset-action" class="btn btn-outline btn-sm">
                        <?= svg_icon('x') ?> Zurücksetzen
                    </button>
                </div>

                <div class="proc-email-presets">
                    <span class="text-sm text-muted">Empfänger-Vorbelegung:</span>
                    <?php if ($procurement->vendorContactEmail !== null): ?>
                        <button type="button"
                                class="btn btn-outline btn-sm proc-email-preset-btn<?= $initialPreset === 'vendor' ? ' is-active' : '' ?>"
                                data-proc-email-preset="vendor"
                                data-recipient-type="third_party"
                                data-email="<?= e($procurement->vendorContactEmail) ?>"
                                data-name="<?= e((string) ($procurement->vendorContactName ?? $procurement->vendorName)) ?>">
                            <?= svg_icon('building') ?> Hersteller (<?= e($procurement->vendorContactName ?? $procurement->vendorName) ?>)
                        </button>
                    <?php endif; ?>
                    <?php if (!empty($requesterEmail)): ?>
                        <button type="button"
                                class="btn btn-outline btn-sm proc-email-preset-btn"
                                data-proc-email-preset="requester"
                                data-recipient-type="requester"
                                data-email="<?= e((string) $requesterEmail) ?>"
                                data-name="<?= e((string) ($procurement->requesterName ?? '')) ?>">
                            <?= svg_icon('user') ?> Antragsteller (<?= e((string) ($procurement->requesterName ?? $requesterEmail)) ?>)
                        </button>
                    <?php endif; ?>
                    <button type="button"
                            class="btn btn-outline btn-sm proc-email-preset-btn<?= $initialPreset === 'external' ? ' is-active' : '' ?>"
                            data-proc-email-preset="external"
                            data-recipient-type="third_party"
                            data-email=""
                            data-name="">
                        <?= svg_icon('mail') ?> Externer Empfänger
                    </button>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="proc_email_to">Empfänger (E-Mail) *</label>
                        <input type="email" id="proc_email_to" name="to_email" class="form-control form-control-sm"
                               value="<?= e($initialToEmail) ?>" required placeholder="z. B. vertrieb@hersteller.example">
                    </div>
                    <div class="form-group">
                        <label for="proc_email_to_name">Empfänger-Name (optional)</label>
                        <input type="text" id="proc_email_to_name" name="to_name" class="form-control form-control-sm"
                               value="<?= e($initialToName) ?>" placeholder="z. B. Account Management">
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="proc_email_cc">CC (optional, kommagetrennt)</label>
                        <input type="text" id="proc_email_cc" name="cc_emails" class="form-control form-control-sm"
                               placeholder="a@example.org, b@example.org">
                    </div>
                    <div class="form-group">
                        <label for="proc_email_gate">Zugeordnetes Prüf-Gate (optional)</label>
                        <select id="proc_email_gate" name="gate_instance_id" class="form-control form-control-sm">
                            <option value="">Allgemeine Verfahrenskommunikation</option>
                            <?php foreach ($gates as $emGate): ?>
                                <?php if ($emGate->status !== \App\Enums\ProcurementGateStatus::SKIPPED_BY_CONDITION): ?>
                                    <option value="<?= (int) $emGate->id ?>">
                                        <?= e($emGate->stageTitle) ?> – <?= e($emGate->gateTitle) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="proc_email_subject">Betreff *</label>
                    <input type="text" id="proc_email_subject" name="subject" class="form-control form-control-sm"
                           value="<?= e($defaultEmailSubject) ?>" required>
                </div>

                <div class="form-group">
                    <label for="proc_email_body">Nachricht *</label>
                    <textarea id="proc_email_body" name="body_text" class="form-control form-control-sm" rows="4" required
                              placeholder="Rückfrage an den Hersteller (z. B. Anforderung von Angebot, TOMs, AVV oder Sicherheitszertifikat)..."></textarea>
                </div>

                <?php if ($procurement->status !== \App\Enums\ProcurementStatus::DRAFT && !$procurement->status->isTerminal()): ?>
                    <div class="form-group">
                        <label class="proc-email-checkbox-row">
                            <input type="checkbox" name="pause_sla_for_vendor" value="1">
                            <span>Bearbeitungsfrist (Netto-SLA) bis zur Antwort pausieren (Warten auf Hersteller)</span>
                        </label>
                    </div>
                <?php endif; ?>

                <div class="form-actions">
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <?= svg_icon('send') ?> E-Mail senden
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- F-055: Konsolidierter Kommunikationsbereich -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="h5 mb-0" style="display: flex; align-items: center; gap: 0.4rem;">
            <?= svg_icon('message-square') ?>
            <span>Verfahrenskommunikation &amp; Rückfragen</span>
        </h2>
        <span class="badge badge-neutral"><?= e((string) (count($clarifications) + count($comments))) ?> Einträge</span>
    </div>
    <div class="card-body">
        <?php if ($clarifications !== []): ?>
            <div class="mb-4">
                <h3 class="h6 mb-2">Dokumentierte Klärungsschleifen (Bearbeitungsfrist)</h3>
                <?php foreach ($clarifications as $clar): ?>
                    <div class="proc-subbox-surface mb-3">
                        <div class="proc-toolbar" style="margin-bottom: 0.4rem;">
                            <strong><?= e($clar->gateTitle ?? ('Prüfschritt #' . $clar->gateInstanceId)) ?> · Rückfrage von <?= e($clar->requestedByName ?? ('Benutzer #' . $clar->requestedByUserId)) ?></strong>
                            <span class="small text-muted text-mono"><?= e($clar->createdAt->format('d.m.Y H:i')) ?> UTC</span>
                        </div>
                        <div class="proc-banner proc-banner-info mb-2 small">
                            <?= nl2br(e($clar->question)) ?>
                        </div>
                        <?php if ($clar->isAnswered()): ?>
                            <div class="proc-banner proc-banner-success mb-0 small">
                                <strong>Beantwortet von <?= e($clar->answeredByName ?? ('Benutzer #' . $clar->answeredByUserId)) ?> am <span class="text-mono"><?= e($clar->answeredAt?->format('d.m.Y H:i') ?? '') ?></span> UTC:</strong>
                                <div class="mt-1"><?= nl2br(e($clar->answer)) ?></div>
                            </div>
                        <?php else: ?>
                            <div class="proc-banner proc-banner-warning mb-0">
                                <span class="badge badge-warning mb-2">Rückfrage offen – Bearbeitungsfrist pausiert</span>
                                <?php if ($procurement->requesterUserId === ($currentUserId ?? 0) || ($roleSlug ?? '') === 'admin'): ?>
                                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/clarifications/<?= e((string) $clar->id) ?>/answer" class="mt-1">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <div class="form-group">
                                            <label for="clar_ans_<?= e((string) $clar->id) ?>">Deine Antwort an die Prüfinstanz *</label>
                                            <textarea id="clar_ans_<?= e((string) $clar->id) ?>" name="answer" class="form-control form-control-sm" rows="2" placeholder="Ergänzende Angaben zur Rückfrage..." required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            <?= svg_icon('send') ?> Rückfrage beantworten &amp; Frist fortsetzen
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

        <h3 class="h6 mb-2">Stellungnahmen &amp; Verfahrensnotizen</h3>
        <?php if ($comments !== []): ?>
            <div class="comment-stream mb-3">
                <?php foreach ($comments as $c): ?>
                    <div class="comment-card comment-public">
                        <div class="comment-header proc-toolbar" style="margin-bottom: 0.4rem;">
                            <strong><?= e($c->authorName ?? ('Benutzer #' . $c->userId)) ?></strong>
                            <span class="text-muted text-mono"><?= e($c->createdAt->format('d.m.Y H:i')) ?></span>
                        </div>
                        <div class="comment-body"><?= nl2br(e($c->body)) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted small mb-3">Noch keine Stellungnahmen erfasst.</p>
        <?php endif; ?>

        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/comments">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group">
                <label for="proc_comment_body">Neue Stellungnahme oder Notiz *</label>
                <textarea id="proc_comment_body" name="body" class="form-control form-control-sm" rows="2" required placeholder="Fachlichen Prüfhinweis oder Verfahrensnotiz erfassen..."></textarea>
            </div>
            <div class="text-right">
                <button type="submit" class="btn btn-secondary btn-sm">
                    <?= svg_icon('send') ?> Nachricht speichern
                </button>
            </div>
        </form>
    </div>
</div>

</div><!-- /.proc-workspace-main -->

<div class="proc-dossier-backdrop" data-dossier-close="1"></div>

<!-- F-057: Ausklappbare rechte Beschaffungsakte (Split-Screen-Seitenleiste) -->
<aside class="proc-dossier-sidebar" id="proc-dossier-sidebar" aria-label="Beschaffungsakte">
    <div class="proc-dossier-header">
        <h2 class="proc-dossier-header-title">
            <?= svg_icon('book-open') ?>
            <span>Beschaffungsakte</span>
            <code class="small"><?= e($procurement->requestNumber) ?></code>
        </h2>
        <button type="button" class="btn btn-outline btn-sm" data-dossier-close="1" title="Beschaffungsakte schließen">
            <?= svg_icon('x') ?> Schließen
        </button>
    </div>

    <div class="proc-dossier-tabs" role="tablist" aria-label="Bereiche der Beschaffungsakte">
        <button type="button"
                class="proc-dossier-tab-btn is-active"
                role="tab"
                aria-selected="true"
                data-dossier-tab-btn="intake">
            <?= svg_icon('file-text') ?>
            <span>Antrag (<?= count($procurement->intakeData) ?>)</span>
        </button>
        <button type="button"
                class="proc-dossier-tab-btn"
                role="tab"
                aria-selected="false"
                data-dossier-tab-btn="stages">
            <?= svg_icon('check-circle') ?>
            <span>Vorphasen (<?= e((string) count($completedStages)) ?>)</span>
        </button>
        <button type="button"
                class="proc-dossier-tab-btn"
                role="tab"
                aria-selected="false"
                data-dossier-tab-btn="docs">
            <?= svg_icon('folder') ?>
            <span>Unterlagen (<?= e((string) count($attachments)) ?>)</span>
        </button>
    </div>

    <div class="proc-dossier-body">
        <!-- Tab 1: Antrag & Intake -->
        <div class="proc-dossier-pane is-active" data-dossier-pane="intake" role="tabpanel">
            <div class="proc-subbox mb-3">
                <div class="small text-muted mb-1"><strong>Eckdaten &amp; Zuständigkeiten</strong></div>
                <div class="small mb-1">
                    <span class="text-muted">Anwendung:</span>
                    <strong><?= e($procurement->applicationName) ?><?= $procurement->targetVersion ? ' (' . e($procurement->targetVersion) . ')' : '' ?></strong>
                </div>
                <div class="small mb-1">
                    <span class="text-muted">Hersteller:</span>
                    <strong><?= e($procurement->vendorName) ?></strong>
                </div>
                <div class="small mb-1">
                    <span class="text-muted">Hersteller-Kontakt:</span>
                    <?php if ($procurement->vendorContactName !== null || $procurement->vendorContactEmail !== null): ?>
                        <strong><?= e((string) ($procurement->vendorContactName ?? '–')) ?></strong>
                        <?php if ($procurement->vendorContactEmail !== null): ?>
                            <span class="text-mono">(<?= e($procurement->vendorContactEmail) ?>)</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-muted">Nicht hinterlegt</span>
                    <?php endif; ?>
                </div>
                <?php if ($canSendEmail): ?>
                    <details class="mt-sm">
                        <summary class="text-sm text-muted"><?= svg_icon('edit') ?> Hersteller-Kontakt bearbeiten</summary>
                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/vendor-contact" class="mt-sm">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <div class="form-group">
                                <label for="sidebar_vendor_contact_name">Ansprechpartner</label>
                                <input type="text" id="sidebar_vendor_contact_name" name="vendor_contact_name" class="form-control form-control-sm"
                                       value="<?= e((string) ($procurement->vendorContactName ?? '')) ?>" placeholder="Name / Team">
                            </div>
                            <div class="form-group">
                                <label for="sidebar_vendor_contact_email">E-Mail-Adresse</label>
                                <input type="email" id="sidebar_vendor_contact_email" name="vendor_contact_email" class="form-control form-control-sm"
                                       value="<?= e((string) ($procurement->vendorContactEmail ?? '')) ?>" placeholder="vertrieb@hersteller.example">
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('save') ?> Speichern</button>
                            </div>
                        </form>
                    </details>
                <?php endif; ?>
                <div class="small mb-1">
                    <span class="text-muted">Betriebsmodell:</span>
                    <strong><?= e($procurement->deploymentModel->label()) ?></strong>
                </div>
                <div class="small mb-1">
                    <span class="text-muted">Antragsteller:</span>
                    <strong><?= e($procurement->requesterName ?? ('Benutzer #' . $procurement->requesterUserId)) ?></strong>
                </div>
            </div>

            <!-- F-055: Antrags- & Fachfragen des Antragstellers (Intake-Stammdaten) -->
            <div class="proc-toolbar" style="margin-bottom: 0.75rem;">
                <h3 class="h6 mb-0" style="display: flex; align-items: center; gap: 0.45rem;">
                    <?= svg_icon('file-text') ?>
                    <span>Antragsangaben &amp; Fachfragen des Antragstellers</span>
                </h3>
                <span class="badge badge-neutral"><?= count($procurement->intakeData) ?> Felder erfasst</span>
            </div>

            <?php if ($procurement->intakeData === []): ?>
                <p class="text-muted small mb-0">Keine zusätzlichen Fachfragen erfasst.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 0.65rem;">
                    <?php foreach ($procurement->intakeData as $k => $v): ?>
                        <div class="proc-subbox-surface">
                            <span class="proc-meta-label"><?= e($intakeLabels[$k] ?? (string) $k) ?></span>
                            <div class="small">
                                <?php
                                if (is_scalar($v)) {
                                    $vStr = (string) $v;
                                    if (isset($intakeOptionsMap[$k][$vStr])) {
                                        echo '<strong>' . e($intakeOptionsMap[$k][$vStr]) . '</strong> <span class="text-muted">(' . e($vStr) . ')</span>';
                                    } elseif ($vStr === 'yes') {
                                        echo '<span class="badge badge-success">Ja</span>';
                                    } elseif ($vStr === 'no') {
                                        echo '<span class="badge badge-neutral">Nein</span>';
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

        <!-- Tab 2: Abgeschlossene Phasen & Freigabeprotokoll -->
        <div class="proc-dossier-pane" data-dossier-pane="stages" role="tabpanel">
            <div class="proc-toolbar" style="margin-bottom: 0.85rem;">
                <h3 class="h6 mb-0" style="display: flex; align-items: center; gap: 0.45rem;">
                    <?= svg_icon('check-circle') ?>
                    <span>Abgeschlossene Phasen &amp; Freigabeprotokoll</span>
                </h3>
                <span class="badge badge-success"><?= e((string) count($completedStages)) ?> <?= count($completedStages) === 1 ? 'Phase abgeschlossen' : 'Phasen abgeschlossen' ?></span>
            </div>

            <?php if ($completedStages === []): ?>
                <p class="text-muted small mb-0">Noch keine Prüfphase vollständig abgeschlossen.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                    <?php foreach ($completedStages as $sKey => $sData): ?>
                        <?php
                        $isLatestClosed = ($sData['order'] === $maxClosedStageOrder);
                        $badgeClass = $sData['hasRejected'] ? 'badge-danger' : 'badge-success';
                        $badgeText = $sData['hasRejected']
                            ? 'Abgelehnt (' . $sData['satisfiedCount'] . '/' . $sData['totalCount'] . ')'
                            : 'Abgeschlossen (' . $sData['satisfiedCount'] . '/' . $sData['totalCount'] . ')';
                        ?>
                        <details class="proc-accordion" open style="border-left: 4px solid <?= $sData['hasRejected'] ? 'var(--danger)' : 'var(--success)' ?>;">
                            <summary>
                                <span><?= e($sData['title']) ?></span>
                                <span class="badge <?= e($badgeClass) ?>"><?= e($badgeText) ?></span>
                            </summary>

                            <div class="proc-accordion-body">
                                <?php foreach ($sData['gates'] as $gate): ?>
                                    <?php
                                    $closedGateMod = $gate->status === \App\Enums\ProcurementGateStatus::REJECTED
                                        ? 'is-rejected'
                                        : ($gate->status === \App\Enums\ProcurementGateStatus::APPROVED_WITH_CONDITIONS ? 'is-conditions' : 'is-approved');
                                    ?>
                                    <div class="proc-gate-card <?= e($closedGateMod) ?>">
                                        <div class="proc-toolbar" style="margin-bottom: 0.5rem;">
                                            <div>
                                                <h4 class="h6 mb-1"><?= e($gate->gateTitle) ?></h4>
                                                <div class="small text-muted">
                                                    Zuständigkeit: <?= e($resolveAssigneeLabel($gate)) ?>
                                                    <?php if ($gate->decidedAt !== null): ?>
                                                        · Entschieden am <span class="text-mono"><?= e($gate->decidedAt->format('d.m.Y H:i')) ?></span> Uhr von <strong><?= e($gate->decidedByName ?? ('Benutzer #' . $gate->decidedByUserId)) ?></strong>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <span class="badge <?= e($gate->status->badgeClass()) ?>"><?= e($gate->status->label()) ?></span>
                                        </div>

                                        <?php if ($gate->status === \App\Enums\ProcurementGateStatus::REJECTED): ?>
                                            <div class="proc-banner proc-banner-danger mb-2">
                                                <div class="small"><strong>Ablehnungsentscheidung &amp; Begründung:</strong></div>
                                                <div class="small mt-1" style="white-space: pre-wrap;"><?= e($gate->decisionComment ?? 'Keine Begründung angegeben') ?></div>
                                            </div>
                                        <?php elseif ($gate->decisionComment): ?>
                                            <div class="small text-muted mb-2">
                                                Prüfvermerk: „<?= e($gate->decisionComment) ?>“
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($gate->conditionsText): ?>
                                            <div class="proc-banner proc-banner-warning mb-2 small">
                                                <strong>Erteilte Auflagen:</strong> <?= nl2br(e($gate->conditionsText)) ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($gate->formData !== []): ?>
                                            <div class="proc-subbox mt-2">
                                                <div class="small text-muted mb-1"><strong>Erfasste Prüfinformationen:</strong></div>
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
                                                            $ansText = (string) json_encode($rawAns, JSON_UNESCAPED_UNICODE);
                                                        }
                                                    }
                                                    ?>
                                                    <div class="small mb-1">
                                                        <span class="text-muted"><?= e($fLabel) ?>:</span> <strong><?= e($ansText) ?></strong>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php
                                        $hasTestCasesForGate = !empty($testCasesByGate[$gate->id]);
                                        $isGateTest = !empty($testGateMap[$gate->id]) || $hasTestCasesForGate;
                                        ?>
                                        <?php if ($isGateTest && $hasTestCasesForGate): ?>
                                            <details class="proc-accordion mt-2">
                                                <summary>
                                                    <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                                        <?= svg_icon('check-square') ?>
                                                        <span>Dokumentierte Testfälle ansehen (<?= e((string) count($testCasesByGate[$gate->id])) ?> Testfälle)</span>
                                                    </span>
                                                </summary>
                                                <div class="proc-accordion-body">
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
                                            <details class="proc-accordion mt-2">
                                                <summary class="text-danger">
                                                    <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                                        <?= svg_icon('rotate-ccw') ?>
                                                        <span>Prüfschritt wiedereröffnen (zuletzt geschlossene Phase)</span>
                                                    </span>
                                                </summary>
                                                <div class="proc-accordion-body">
                                                    <form method="post"
                                                          action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/reopen"
                                                          data-confirm="Möchtest du diesen Prüfschritt wirklich wiedereröffnen? Die Phase kehrt zurück in die aktive Bearbeitung."
                                                          data-confirm-title="Prüfschritt wiedereröffnen"
                                                          data-confirm-type="danger"
                                                          data-confirm-btn="Wiedereröffnen">
                                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                        <div class="form-group">
                                                            <label for="reopen_closed_<?= e((string) $gate->id) ?>">Begründung der Wiedereröffnung *</label>
                                                            <input type="text" id="reopen_closed_<?= e((string) $gate->id) ?>" name="reason" class="form-control form-control-sm" placeholder="z. B. Geänderte Sicherheitsanforderungen..." required>
                                                        </div>
                                                        <button type="submit" class="btn btn-danger btn-sm">
                                                            <?= svg_icon('rotate-ccw') ?> Prüfschritt wiedereröffnen
                                                        </button>
                                                    </form>
                                                </div>
                                            </details>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tab 3: Unterlagen & Auflagen -->
        <div class="proc-dossier-pane" data-dossier-pane="docs" role="tabpanel">
            <?php if ($conditionsList !== []): ?>
                <div class="proc-banner proc-banner-warning mb-3">
                    <h3 class="h6 mb-2" style="display: flex; align-items: center; gap: 0.4rem;">
                        <?= svg_icon('alert-triangle') ?>
                        <span>Auflagen aus den Fachprüfungen</span>
                    </h3>
                    <ul class="mb-0">
                        <?php foreach ($conditionsList as $cond): ?>
                            <li class="mb-1 small">
                                <strong><?= e($cond['gate_title']) ?> (<?= e($cond['decided_by']) ?>):</strong>
                                <?= nl2br(e($cond['text'])) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="proc-toolbar" style="margin-bottom: 0.75rem;">
                <h3 class="h6 mb-0" style="display: flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('folder') ?>
                    <span>Dateianlagen &amp; Herstellerunterlagen</span>
                </h3>
                <span class="badge badge-neutral"><?= e((string) count($attachments)) ?> Dateien</span>
            </div>

            <?php if ($attachments !== []): ?>
                <div style="display: flex; flex-direction: column; gap: 0.55rem;" class="mb-3">
                    <?php foreach ($attachments as $att): ?>
                        <div class="proc-subbox-surface">
                            <div class="proc-toolbar" style="margin-bottom: 0.35rem;">
                                <span class="badge <?= e($att->documentCategory->badgeClass()) ?>">
                                    <?= e($att->documentCategory->label()) ?>
                                </span>
                                <?php if ($att->hasExtractedText()): ?>
                                    <?php if (!empty($aiAvailable)): ?>
                                        <span class="badge badge-success">Für KI-Analyse bereit</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">Text extrahiert</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Binärdatei</span>
                                <?php endif; ?>
                            </div>
                            <div class="proc-toolbar" style="margin-bottom: 0;">
                                <div class="small" title="SHA-256: <?= e($att->sha256Hash) ?>">
                                    <strong><?= e($att->originalFilename) ?></strong>
                                    <div class="text-muted">Hochgeladen von <?= e($att->uploadedByName ?? ('Benutzer #' . $att->uploadedByUserId)) ?></div>
                                </div>
                                <a href="/app-procurement/<?= e((string) $procurement->id) ?>/attachments/<?= e((string) $att->id) ?>/download" class="btn btn-outline btn-sm">
                                    <?= svg_icon('download') ?> Herunterladen
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-3">Noch keine Unterlagen hinterlegt.</p>
            <?php endif; ?>

            <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/attachments" enctype="multipart/form-data" class="proc-subbox">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group">
                    <label for="up_doc_cat">Dokumentkategorie</label>
                    <select id="up_doc_cat" name="document_category" class="form-control form-control-sm">
                        <?php foreach ($documentCategories as $cat): ?>
                            <option value="<?= e($cat->value) ?>"><?= e($cat->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="up_doc_file">Dokument auswählen (PDF, TXT, MD, DOCX, HTML) *</label>
                    <input type="file" id="up_doc_file" name="document" class="form-control form-control-sm" required>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm">
                    <?= svg_icon('upload') ?> Dokument hochladen
                </button>
            </form>
        </div>
    </div>
</aside>
</div><!-- /.proc-workspace-split -->

<!-- Dialog: Ad-hoc Prüfschritt einfügen -->
<div id="modal-adhoc-gate" class="sa-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="adhoc-modal-title" style="display: none;">
    <div class="sa-modal-card sa-modal-card-lg">
        <div class="sa-modal-header">
            <h3 class="sa-modal-title" id="adhoc-modal-title">Ad-hoc-Prüfschritt einfügen</h3>
            <button type="button" class="sa-modal-close" data-modal-close="1" aria-label="Schließen">
                <?= svg_icon('x') ?>
            </button>
        </div>
        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/adhoc-gate">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="sa-modal-body">
                <div class="form-group">
                    <label for="adhoc_gate_title">Titel des Prüfschritts *</label>
                    <input type="text" id="adhoc_gate_title" name="gate_title" class="form-control form-control-sm" placeholder="z. B. Betriebsrat – Mitbestimmungsprüfung" required>
                </div>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="adhoc_assignee_type">Zuständigkeitstyp</label>
                        <select name="assignee_type" id="adhoc_assignee_type" class="form-control form-control-sm" data-requester-id="<?= e((string) $procurement->requesterUserId) ?>">
                            <option value="role">Rolle</option>
                            <option value="service_center">Service-Center</option>
                            <?php if ($positions !== []): ?>
                                <option value="position">Organisatorische Stelle</option>
                            <?php endif; ?>
                            <option value="user">Einzelperson</option>
                            <option value="requester">Antragsteller</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Zuständige Einheit / Person</label>
                        <input type="hidden" name="assignee_value" id="adhoc_assignee_value" value="revisor">

                        <select id="adhoc_val_role" class="form-control form-control-sm adhoc-val-picker" aria-label="Rolle auswählen">
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= e($r->slug) ?>" <?= $r->slug === 'revisor' ? 'selected' : '' ?>>
                                    Rolle: <?= e($r->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <select id="adhoc_val_service_center" class="form-control form-control-sm adhoc-val-picker" aria-label="Service-Center auswählen" style="display: none;">
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e((string) $sc->id) ?>">Service-Center: <?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <?php if ($positions !== []): ?>
                            <select id="adhoc_val_position" class="form-control form-control-sm adhoc-val-picker" aria-label="Stelle auswählen" style="display: none;">
                                <?php foreach ($positions as $pos): ?>
                                    <option value="<?= e((string) $pos->id) ?>">Stelle: <?= e($pos->name) ?><?= $pos->code ? ' (' . e($pos->code) . ')' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <select id="adhoc_val_user" class="form-control form-control-sm adhoc-val-picker" aria-label="Benutzer auswählen" style="display: none;">
                            <?php foreach ($users as $u): ?>
                                <option value="<?= e((string) $u->id) ?>">Benutzer: <?= e($u->fullName()) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <input type="text" id="adhoc_val_requester" class="form-control form-control-sm adhoc-val-picker" style="display: none;" value="Antragsteller (<?= e($userMap[$procurement->requesterUserId] ?? ('#' . $procurement->requesterUserId)) ?>)" readonly>
                    </div>
                </div>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="adhoc_quorum">Quorum (Stimmen)</label>
                        <input type="number" id="adhoc_quorum" name="required_approvals_count" class="form-control form-control-sm" min="1" max="10" value="1">
                    </div>
                    <div class="form-group">
                        <label for="adhoc_sla">Frist-Zielzeit (Minuten)</label>
                        <input type="number" id="adhoc_sla" name="sla_target_minutes" class="form-control form-control-sm" placeholder="z. B. 1440 (24 Std.)">
                    </div>
                </div>
                <div class="form-group mb-0">
                    <label for="adhoc_insert_after">Einordnen nach Prüfschritt (Voraussetzung)</label>
                    <select id="adhoc_insert_after" name="insert_after_gate_key" class="form-control form-control-sm">
                        <option value="">– Sofort aktivierbar (keine Abhängigkeit) –</option>
                        <?php foreach ($gates as $g): ?>
                            <option value="<?= e($g->gateKey) ?>"><?= e($g->stageTitle) ?> &rsaquo; <?= e($g->gateTitle) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="sa-modal-footer">
                <button type="button" class="btn btn-outline btn-sm" data-modal-close="1">Abbrechen</button>
                <button type="submit" class="btn btn-primary btn-sm">Prüfschritt hinzufügen</button>
            </div>
        </form>
    </div>
</div>

<!-- Dialog: Prüfschritt zuweisen / delegieren -->
<div id="modal-reassign-gate" class="sa-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="reassign-modal-title" style="display: none;">
    <div class="sa-modal-card sa-modal-card-lg">
        <div class="sa-modal-header">
            <h3 class="sa-modal-title" id="reassign-modal-title">Zuständigkeit übertragen</h3>
            <button type="button" class="sa-modal-close" data-modal-close="1" aria-label="Schließen">
                <?= svg_icon('x') ?>
            </button>
        </div>
        <form id="reassign-gate-form" method="post" action="">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="sa-modal-body">
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="reassign_assignee_type">Zuständigkeitstyp</label>
                        <select name="assignee_type" id="reassign_assignee_type" class="form-control form-control-sm" data-requester-id="<?= e((string) $procurement->requesterUserId) ?>">
                            <option value="role">Rolle</option>
                            <option value="service_center">Service-Center</option>
                            <?php if ($positions !== []): ?>
                                <option value="position">Organisatorische Stelle</option>
                            <?php endif; ?>
                            <option value="user">Einzelperson</option>
                            <option value="requester">Antragsteller</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Zuständige Einheit / Person</label>
                        <input type="hidden" name="assignee_value" id="reassign_assignee_value" value="">

                        <select id="reassign_val_role" class="form-control form-control-sm reassign-val-picker" aria-label="Rolle auswählen">
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= e($r->slug) ?>">Rolle: <?= e($r->name) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <select id="reassign_val_service_center" class="form-control form-control-sm reassign-val-picker" aria-label="Service-Center auswählen" style="display: none;">
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e((string) $sc->id) ?>">Service-Center: <?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <?php if ($positions !== []): ?>
                            <select id="reassign_val_position" class="form-control form-control-sm reassign-val-picker" aria-label="Stelle auswählen" style="display: none;">
                                <?php foreach ($positions as $pos): ?>
                                    <option value="<?= e((string) $pos->id) ?>">Stelle: <?= e($positionMap[(int) $pos->id] ?? $pos->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <select id="reassign_val_user" class="form-control form-control-sm reassign-val-picker" aria-label="Benutzer auswählen" style="display: none;">
                            <?php foreach ($users as $u): ?>
                                <option value="<?= e((string) $u->id) ?>">Benutzer: <?= e($u->fullName()) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <input type="text" id="reassign_val_requester" class="form-control form-control-sm reassign-val-picker" style="display: none;" value="Antragsteller (<?= e($userMap[$procurement->requesterUserId] ?? ('#' . $procurement->requesterUserId)) ?>)" readonly>
                    </div>
                </div>

                <div class="form-group mb-0">
                    <label for="reassign_reason">Begründung für die Übertragung</label>
                    <textarea id="reassign_reason" name="reason" class="form-control form-control-sm" rows="3" placeholder="z. B. Fachliche Vertretung oder geänderte Zuständigkeit..."></textarea>
                </div>
            </div>
            <div class="sa-modal-footer">
                <button type="button" class="btn btn-outline btn-sm" data-modal-close="1">Abbrechen</button>
                <button type="submit" class="btn btn-primary btn-sm">Zuständigkeit übertragen</button>
            </div>
        </form>
    </div>
</div>
