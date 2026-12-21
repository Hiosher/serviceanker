<?php
declare(strict_types=1);

use App\Core\Session;
use App\Models\CmdbSyncConflict;

/**
 * @var list<CmdbSyncConflict> $conflicts
 * @var string|null $flashSuccess
 * @var string|null $flashError
 */

$csrfToken = Session::getCsrfToken();
$canBackToExternal = Session::hasPermission('cmdb.external.manage') || Session::hasPermission('cmdb.external.sync');
$canResolveConflicts = !is_revisor() && Session::hasPermission('cmdb.external.resolve_conflicts');
?>

<div class="card">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= _e('cmdb.external.conflicts.count_badge', ['count' => count($conflicts)]) ?></span>
        <?php if ($canBackToExternal): ?>
            <a href="/admin/cmdb/external" class="btn btn-secondary btn-sm">
                <?= svg_icon('arrow-left') ?> <?= _e('cmdb.external.conflicts.btn_back') ?>
            </a>
        <?php elseif (Session::hasPermission('cmdb.view')): ?>
            <a href="/cmdb" class="btn btn-secondary btn-sm">
                <?= svg_icon('arrow-left') ?> <?= _e('cmdb.external.conflicts.btn_back') ?>
            </a>
        <?php endif; ?>
    </div>

    <div class="card-body">
        <?php if (empty($conflicts)): ?>
            <div class="adm-cmdb-empty-box text-center">
                <div class="adm-cmdb-empty-icon text-success">
                    <?= svg_icon('check-circle') ?>
                </div>
                <h3 class="text-success"><?= _e('cmdb.external.conflicts.empty_title') ?></h3>
                <p class="text-muted mb-0"><?= _e('cmdb.external.conflicts.empty_desc') ?></p>
            </div>
        <?php else: ?>
            <div class="adm-cmdb-conflict-list">
                <?php foreach ($conflicts as $idx => $cf): ?>
                    <div class="adm-cmdb-conflict-card">
                        <div class="adm-cmdb-conflict-head">
                            <div class="adm-cmdb-conflict-id">
                                <span class="badge badge-danger"><?= _e('cmdb.external.conflicts.collision_badge', ['id' => (int) $cf->id]) ?></span>
                                <strong><?= e($cf->ciName ?? __('cmdb.common.ci_object_fallback_id', ['id' => (int) $cf->ciId])) ?></strong>
                                <?php if (!empty($cf->ciNumber)): ?>
                                    <code class="adm-int-code-chip text-mono"><?= e($cf->ciNumber) ?></code>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted adm-int-subtext">
                                <?= _e('cmdb.external.conflicts.detected_at', ['datetime' => format_datetime($cf->createdAt, true)]) ?>
                            </div>
                        </div>

                        <div class="grid-two-col adm-cmdb-diff-grid">
                            <div class="adm-cmdb-diff-panel">
                                <div class="adm-cmdb-diff-title text-primary">
                                    <?= svg_icon('shield') ?>
                                    <span><?= _e('cmdb.external.conflicts.panel_local') ?></span>
                                </div>
                                <pre class="adm-cmdb-diff-pre text-mono"><?= e((string) json_encode($cf->localPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            </div>

                            <div class="adm-cmdb-diff-panel">
                                <div class="adm-cmdb-diff-title adm-cmdb-title-revisor">
                                    <?= svg_icon('server') ?>
                                    <span><?= _e('cmdb.external.conflicts.panel_remote') ?></span>
                                </div>
                                <pre class="adm-cmdb-diff-pre text-mono"><?= e((string) json_encode($cf->remotePayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            </div>
                        </div>

                        <?php if ($canResolveConflicts): ?>
                        <form method="post" action="/admin/cmdb/external/conflicts/<?= (int) $cf->id ?>/resolve" class="adm-cmdb-resolve-bar">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                            <div class="adm-cmdb-strategy-group">
                                <span class="adm-cmdb-strategy-label"><?= _e('cmdb.external.conflicts.strategy_label') ?></span>

                                <label class="radio-inline-label">
                                    <input type="radio" name="strategy" value="local_wins" checked>
                                    <span><strong><?= _e('cmdb.external.conflicts.strategy_local_strong') ?></strong> <?= _e('cmdb.external.conflicts.strategy_local_desc') ?></span>
                                </label>

                                <label class="radio-inline-label">
                                    <input type="radio" name="strategy" value="remote_wins">
                                    <span><strong><?= _e('cmdb.external.conflicts.strategy_remote_strong') ?></strong> <?= _e('cmdb.external.conflicts.strategy_remote_desc') ?></span>
                                </label>

                                <label class="radio-inline-label">
                                    <input type="radio" name="strategy" value="ignore">
                                    <span><?= _e('cmdb.external.conflicts.strategy_ignore') ?></span>
                                </label>
                            </div>

                            <div class="adm-cmdb-resolve-actions">
                                <input type="text" name="notes" placeholder="<?= _e('cmdb.external.conflicts.notes_ph') ?>" class="form-control form-control-sm adm-cmdb-notes-input">
                                <button type="submit" class="btn <?= $idx === 0 ? 'btn-primary' : 'btn-secondary' ?> btn-sm"><?= _e('cmdb.external.conflicts.btn_resolve') ?></button>
                            </div>
                        </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
