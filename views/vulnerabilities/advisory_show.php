<?php
declare(strict_types=1);
/**
 * @var \App\Models\VulnerabilityAdvisory $advisory
 * @var list<\App\Models\VulnerabilityAdvisoryProduct> $products
 * @var list<\App\Models\VulnerabilityAdvisoryMatch> $matches
 * @var list<\App\Models\VulnerabilityFinding> $findings
 * @var array<int, array{id: int, finding_number: string, status: string}> $existingCiFindingsMap
 * @var int $defaultFollowupScId
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Enums\VulnerabilityAdvisoryTriageStatus> $triageStatuses
 * @var bool $canTriage
 * @var bool $aiEnabled
 */
$existingCiFindingsMap = $existingCiFindingsMap ?? [];
$defaultFollowupScId = $defaultFollowupScId ?? ($serviceCenters[0]->id ?? 0);
$newCiIds = [];
foreach ($matches as $mItem) {
    if ($mItem->ciId !== null && !isset($existingCiFindingsMap[$mItem->ciId])) {
        $newCiIds[$mItem->ciId] = true;
    }
}
$newCiIdList = array_keys($newCiIds);
?>
<div class="page-toolbar" id="vulnerability-advisory-root" data-advisory-id="<?= (int) $advisory->id ?>">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities/triage" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.nav.triage') ?></a>
        <span class="badge <?= e($advisory->baseSeverity->badgeClass()) ?>"><?= e($advisory->baseSeverity->label()) ?></span>
        <span class="badge <?= e($advisory->triageStatus->badgeClass()) ?>"><?= e($advisory->triageStatus->label()) ?></span>
        <?php if ($advisory->isKev): ?>
            <span class="badge badge-danger">CISA KEV</span>
        <?php endif; ?>
        <?php if ($advisory->isReopened()): ?>
            <span class="badge badge-warning"><?= _e('vulnerabilities.triage.badge_reopened') ?></span>
        <?php endif; ?>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (!empty($advisory->references)): ?>
            <a href="<?= safe_href((string) $advisory->references[0]) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm"><?= svg_icon('link') ?> <?= _e('vulnerabilities.advisory.btn_source') ?></a>
        <?php endif; ?>
        <?php if ($canTriage && $aiEnabled): ?>
            <button type="button" class="btn btn-outline btn-sm" data-vuln-ai-action="summary" data-advisory-id="<?= (int) $advisory->id ?>">
                <?= svg_icon('sparkles') ?> <?= _e('vulnerabilities.advisory.btn_ai_summary') ?>
            </button>
            <button type="button" class="btn btn-outline btn-sm" data-vuln-ai-action="triage" data-advisory-id="<?= (int) $advisory->id ?>">
                <?= svg_icon('sparkles') ?> <?= _e('vulnerabilities.advisory.btn_ai_triage') ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<div id="vuln-ai-draft-card" class="card mb-lg is-hidden">
    <div class="card-header flex-between">
        <h3><?= svg_icon('sparkles') ?> <?= _e('vulnerabilities.advisory.ai_draft_title') ?></h3>
        <span id="vuln-ai-draft-model" class="badge badge-info"></span>
    </div>
    <div class="card-body form-stack">
        <div id="vuln-ai-draft-content"></div>
        <div class="action-group">
            <button type="button" id="vuln-ai-apply-rationale" class="btn btn-secondary btn-sm is-hidden"><?= _e('vulnerabilities.advisory.btn_apply_rationale') ?></button>
        </div>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header">
            <h2><?= e($advisory->advisoryKey) ?></h2>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt>CVE</dt>
                <dd class="text-mono"><?= e($advisory->cveId ?? '–') ?></dd>
                <dt>CVSS</dt>
                <dd class="text-mono"><?= $advisory->effectiveCvssScore() !== null ? e(format_number($advisory->effectiveCvssScore(), 1)) : '–' ?></dd>
                <dt>EPSS</dt>
                <dd class="text-mono"><?= $advisory->epssScore !== null ? e(format_number($advisory->epssScore * 100, 2) . '%') : '–' ?></dd>
                <dt><?= _e('vulnerabilities.advisory.vendor_source') ?></dt>
                <dd><?= e($advisory->sourceType) ?></dd>
                <dt><?= _e('vulnerabilities.triage.col_published') ?></dt>
                <dd><?= $advisory->publishedAt !== null ? e(format_datetime($advisory->publishedAt)) : '–' ?></dd>
                <?php if ($advisory->triageRationale !== null): ?>
                    <dt><?= _e('vulnerabilities.advisory.rationale_label') ?></dt>
                    <dd><?= e($advisory->triageRationale) ?></dd>
                <?php endif; ?>
                <?php if ($advisory->exclusionRuleName !== null): ?>
                    <dt><?= _e('vulnerabilities.exclusions.applied_rule_label') ?></dt>
                    <dd><a href="/vulnerabilities/triage?view=exclusions" class="badge badge-info"><?= e($advisory->exclusionRuleName) ?></a></dd>
                <?php endif; ?>
                <?php if ($advisory->isReopened() && $advisory->reopenedAt !== null): ?>
                    <dt><?= _e('vulnerabilities.recorrelate.reopened_label') ?></dt>
                    <dd>
                        <?= e(format_datetime($advisory->reopenedAt)) ?>
                        <?php if ($advisory->reopenedReason !== null): ?>
                            – <?= e($advisory->reopenedReason) ?>
                        <?php endif; ?>
                    </dd>
                <?php endif; ?>
            </dl>
            <?php if ($advisory->description !== null): ?>
                <hr class="section-divider">
                <div><?= nl2br(e($advisory->description)) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canTriage): ?>
    <div class="card">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.advisory.triage_form_title') ?></h3>
        </div>
        <div class="card-body">
            <form method="post" action="/vulnerabilities/advisories/<?= (int) $advisory->id ?>/triage" class="form-stack">
                <?= \App\Core\Csrf::tokenField() ?>
                <input type="hidden" name="ai_assisted" id="tr_ai_assisted" value="0">
                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="tr_decision"><?= _e('vulnerabilities.triage.col_triage_status') ?> *</label>
                        <select id="tr_decision" name="triage_status" class="form-control" required>
                            <?php foreach ($triageStatuses as $ts): ?>
                                <option value="<?= e($ts->value) ?>" <?= $advisory->triageStatus === $ts ? 'selected' : '' ?>><?= e($ts->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="tr_sc"><?= _e('vulnerabilities.filter.service_center') ?> *</label>
                        <select id="tr_sc" name="service_center_id" class="form-control" required>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group mb-none">
                    <label for="tr_rationale"><?= _e('vulnerabilities.advisory.rationale_label') ?></label>
                    <textarea id="tr_rationale" name="rationale" class="form-control" rows="3" placeholder="<?= _e('vulnerabilities.advisory.rationale_ph') ?>" data-advisory-rationale="true"><?= e($advisory->triageRationale ?? '') ?></textarea>
                    <div id="advisory-rationale-hint" class="text-muted text-sm <?= $advisory->triageStatus === \App\Enums\VulnerabilityAdvisoryTriageStatus::NOT_AFFECTED ? '' : 'is-hidden' ?>">
                        <?= _e('vulnerabilities.advisory.rationale_required_hint') ?>
                    </div>
                </div>
                <?php if ($isCmdbEnabled ?? true): ?>
                <div class="form-group mb-none">
                    <label for="tr_cis"><?= _e('vulnerabilities.advisory.affected_cis_label') ?></label>
                    <select id="tr_cis" name="affected_ci_ids[]" class="form-control" multiple size="5">
                        <?php
                        $matchedCiIds = [];
                        foreach ($matches as $m) {
                            if ($m->ciId !== null) {
                                $matchedCiIds[$m->ciId] = true;
                            }
                        }
                        ?>
                        <?php foreach ($cis as $c): ?>
                            <option value="<?= (int) $c->id ?>" <?= isset($matchedCiIds[$c->id]) ? 'selected' : '' ?>>
                                <?= e($c->ciNumber) ?> – <?= e($c->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div>
                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.advisory.btn_save_triage') ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if (!empty($products)): ?>
<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="vuln_advisory_products">
    <div class="card-header">
        <h3><?= _e('vulnerabilities.advisory.products_title', ['count' => count($products)]) ?></h3>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.triage.col_vendor') ?></th>
                    <th><?= _e('vulnerabilities.triage.col_product') ?></th>
                    <th><?= _e('vulnerabilities.advisory.col_version_affected') ?></th>
                    <th><?= _e('vulnerabilities.advisory.col_version_fixed') ?></th>
                    <th><?= _e('vulnerabilities.advisory.col_identifier') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $prod): ?>
                    <tr>
                        <td><?= e($prod->vendor ?? '–') ?></td>
                        <td class="text-bold"><?= e($prod->product) ?></td>
                        <td class="text-mono text-sm"><?= e($prod->versionAffected ?? '–') ?></td>
                        <td class="text-mono text-sm"><?= e($prod->versionFixed ?? '–') ?></td>
                        <td class="text-mono text-sm">
                            <?= e($prod->cpe23 ?? $prod->purl ?? $prod->ecosystem ?? '–') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($products);
    $tableFooterKey = 'vuln_advisory_products';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>
<?php endif; ?>

<div class="grid-two-col mb-lg">
    <div class="card" data-table-fullscreen-card="true" data-fs-key="vuln_advisory_matches">
        <div class="card-header flex-between">
            <h3><?= _e('vulnerabilities.advisory.matches_title', ['count' => count($matches)]) ?></h3>
            <?php if (!empty($newCiIdList)): ?>
                <span class="badge badge-warning"><?= _e('vulnerabilities.advisory.new_cis_without_finding', ['count' => count($newCiIdList)]) ?></span>
            <?php endif; ?>
        </div>
        <?php if ($canTriage && !empty($newCiIdList) && !empty($serviceCenters)): ?>
        <div class="card-body" data-fs-non-table="true">
            <form method="post" action="/vulnerabilities/advisories/<?= (int) $advisory->id ?>/create-new-ci-findings" class="filter-bar">
                <?= \App\Core\Csrf::tokenField() ?>
                <?php foreach ($newCiIdList as $nCiId): ?>
                    <input type="hidden" name="ci_ids[]" value="<?= (int) $nCiId ?>">
                <?php endforeach; ?>
                <div class="form-group filter-field mb-none">
                    <label for="followup_sc_id"><?= _e('vulnerabilities.filter.service_center') ?></label>
                    <select id="followup_sc_id" name="service_center_id" class="form-control form-control-sm" required>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= (int) $sc->id ?>" <?= $sc->id === $defaultFollowupScId ? 'selected' : '' ?>><?= e($sc->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <?= svg_icon('plus') ?> <?= _e('vulnerabilities.advisory.btn_create_new_ci_findings', ['count' => count($newCiIdList)]) ?>
                    </button>
                </div>
            </form>
        </div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.advisory.match_type') ?></th>
                        <th><?= _e('vulnerabilities.advisory.match_target') ?></th>
                        <th><?= _e('vulnerabilities.advisory.match_confidence') ?></th>
                        <th><?= _e('vulnerabilities.advisory.col_finding_status') ?></th>
                        <th><?= _e('vulnerabilities.advisory.match_reason') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($matches)): ?>
                        <tr><td colspan="5" class="empty-cell"><?= _e('vulnerabilities.advisory.matches_empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($matches as $m): ?>
                            <tr>
                                <td><span class="badge badge-info"><?= e($m->matchType->label()) ?></span></td>
                                <td>
                                    <?php if ($m->ciId !== null): ?>
                                        <?php if ($isCmdbEnabled ?? true): ?>
                                            <a href="/cmdb/<?= (int) $m->ciId ?>"><?= e($m->ciName ?? ('CI #' . $m->ciId)) ?></a>
                                        <?php else: ?>
                                            <span><?= e($m->ciName ?? ('CI #' . $m->ciId)) ?></span>
                                        <?php endif; ?>
                                    <?php elseif ($m->watchlistName !== null): ?>
                                        <?= e($m->watchlistName) ?>
                                    <?php else: ?>
                                        <?= e($m->licenseName ?? '–') ?>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= e($m->confidence->badgeClass()) ?>"><?= e($m->confidence->label()) ?></span></td>
                                <td>
                                    <?php if ($m->ciId !== null && isset($existingCiFindingsMap[$m->ciId])): ?>
                                        <?php $ef = $existingCiFindingsMap[$m->ciId]; ?>
                                        <a href="/vulnerabilities/findings/<?= (int) $ef['id'] ?>" class="badge badge-success text-mono"><?= e($ef['finding_number']) ?></a>
                                    <?php elseif ($m->ciId !== null): ?>
                                        <span class="badge badge-warning"><?= _e('vulnerabilities.advisory.badge_no_finding_yet') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted text-sm">–</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-sm"><?= e($m->matchDetails ?? '–') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($matches);
        $tableFooterKey = 'vuln_advisory_matches';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <div class="card" data-table-fullscreen-card="true" data-fs-key="vuln_advisory_findings">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.advisory.findings_title', ['count' => count($findings)]) ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.col.number') ?></th>
                        <th><?= _e('vulnerabilities.col.asset_host') ?></th>
                        <th><?= _e('vulnerabilities.col.risk') ?></th>
                        <th><?= _e('vulnerabilities.col.status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($findings)): ?>
                        <tr><td colspan="4" class="empty-cell"><?= _e('vulnerabilities.advisory.findings_empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($findings as $f): ?>
                            <tr>
                                <td><a href="/vulnerabilities/findings/<?= (int) $f->id ?>" class="text-mono text-bold"><?= e($f->findingNumber) ?></a></td>
                                <td><?= e($f->ciName ?? $f->hostIdentifier ?? '–') ?></td>
                                <td><span class="badge <?= e($f->effectiveRisk->badgeClass()) ?>"><?= e($f->effectiveRisk->label()) ?></span></td>
                                <td><span class="badge <?= e($f->status->badgeClass()) ?>"><?= e($f->status->label()) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($findings);
        $tableFooterKey = 'vuln_advisory_findings';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>
</div>
