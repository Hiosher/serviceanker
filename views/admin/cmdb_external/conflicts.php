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
?>

<div class="card">
    <div class="card-header flex-between">
        <h2>Synchronisationskonflikte – Inventar (CMDB) (<?= (int) count($conflicts) ?>)</h2>
        <a href="/admin/cmdb/external" class="btn btn-secondary btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zu Connectors
        </a>
    </div>

    <div class="card-body">
        <?php if (empty($conflicts)): ?>
            <div class="adm-cmdb-empty-box text-center">
                <div class="adm-cmdb-empty-icon text-success">
                    <?= svg_icon('check-circle') ?>
                </div>
                <h3 class="text-success">Keine offenen Konflikte</h3>
                <p class="text-muted mb-0">Alle Inventarobjekte (CI) befinden sich im synchronen Zustand.</p>
            </div>
        <?php else: ?>
            <div class="adm-cmdb-conflict-list">
                <?php foreach ($conflicts as $idx => $cf): ?>
                    <div class="adm-cmdb-conflict-card">
                        <div class="adm-cmdb-conflict-head">
                            <div class="adm-cmdb-conflict-id">
                                <span class="badge badge-danger">Kollision #<?= (int) $cf->id ?></span>
                                <strong><?= e($cf->ciName ?? 'Inventarobjekt #' . $cf->ciId) ?></strong>
                                <?php if (!empty($cf->ciNumber)): ?>
                                    <code class="adm-int-code-chip text-mono"><?= e($cf->ciNumber) ?></code>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted adm-int-subtext">
                                Erkannt: <?= e(\App\Core\View::formatLocal($cf->createdAt, 'd.m.Y H:i:s')) ?>
                            </div>
                        </div>

                        <div class="grid-two-col adm-cmdb-diff-grid">
                            <div class="adm-cmdb-diff-panel">
                                <div class="adm-cmdb-diff-title text-primary">
                                    <?= svg_icon('shield') ?>
                                    <span>ServiceAnker (Lokal)</span>
                                </div>
                                <pre class="adm-cmdb-diff-pre text-mono"><?= e((string) json_encode($cf->localPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            </div>

                            <div class="adm-cmdb-diff-panel">
                                <div class="adm-cmdb-diff-title adm-cmdb-title-revisor">
                                    <?= svg_icon('server') ?>
                                    <span>Externes System (Remote)</span>
                                </div>
                                <pre class="adm-cmdb-diff-pre text-mono"><?= e((string) json_encode($cf->remotePayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            </div>
                        </div>

                        <form method="post" action="/admin/cmdb/external/conflicts/<?= (int) $cf->id ?>/resolve" class="adm-cmdb-resolve-bar">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                            <div class="adm-cmdb-strategy-group">
                                <span class="adm-cmdb-strategy-label">Strategie wählen:</span>

                                <label class="radio-inline-label">
                                    <input type="radio" name="strategy" value="local_wins" checked>
                                    <span><strong>Lokal gewinnt</strong> (überschreibt Quellsystem)</span>
                                </label>

                                <label class="radio-inline-label">
                                    <input type="radio" name="strategy" value="remote_wins">
                                    <span><strong>Remote gewinnt</strong> (Quellsystem übernehmen)</span>
                                </label>

                                <label class="radio-inline-label">
                                    <input type="radio" name="strategy" value="ignore">
                                    <span>Ignorieren</span>
                                </label>
                            </div>

                            <div class="adm-cmdb-resolve-actions">
                                <input type="text" name="notes" placeholder="Optionale Begründung..." class="form-control form-control-sm adm-cmdb-notes-input">
                                <button type="submit" class="btn <?= $idx === 0 ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Konflikt auflösen</button>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
