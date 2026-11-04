<?php
/**
 * @var \App\Models\User $user
 * @var list<\App\Models\UserDeputy> $myDeputies
 * @var list<\App\Models\UserDeputy> $representedByMe
 * @var list<\App\Models\User> $assignableUsers
 */
?>
<div class="card mb-lg">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2>Genehmigungs-Stellvertreter (Deputies)</h2>
            <p class="text-muted">Hinterlegen Sie Kollegen, die bei Abwesenheit oder Urlaub Freigaben und Genehmigungsschritte in Ihrem Namen durchführen dürfen.</p>
        </div>
        <div>
            <a href="/profile" class="btn btn-secondary">
                &larr; Zurück zum Profil
            </a>
        </div>
    </div>

    <div class="card-body">
        <!-- Informations-Banner -->
        <div style="background: var(--bg-body, #f8fafc); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--radius, 6px); padding: 1rem 1.25rem; margin-bottom: 1.5rem; display: flex; gap: 0.75rem; align-items: flex-start;">
            <div style="color: var(--color-primary, #3b82f6); margin-top: 2px;">
                <?= svg_icon('shield') ?>
            </div>
            <div style="font-size: 0.88rem; color: var(--text-muted, #475569);">
                <strong>Revisionssichere Vertretung:</strong> Wenn Ihr Stellvertreter eine Genehmigung für Sie erteilt oder ablehnt, wird dies im Audit-Trail und im Vorgangsverlauf transparent dokumentiert (<em>„in Stellvertretung entschieden durch...“</em>).
            </div>
        </div>

        <!-- 1. Meine Stellvertreter -->
        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Meine hinterlegten Stellvertreter</legend>

            <?php if (empty($myDeputies)): ?>
                <p class="text-muted" style="margin: 0.5rem 0 1rem; font-size: 0.9rem;">
                    Sie haben derzeit keine Stellvertreter hinterlegt. Anstehende Genehmigungsschritte können nur von Ihnen selbst oder System-Administratoren entschieden werden.
                </p>
            <?php else: ?>
                <div class="table-responsive mb-md">
                    <table class="table table-hover" style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 2px solid var(--border-color); text-align: left; font-size: 0.85rem;">
                                <th style="padding: 0.5rem;">Stellvertreter</th>
                                <th style="padding: 0.5rem;">E-Mail</th>
                                <th style="padding: 0.5rem;">Gültigkeitszeitraum</th>
                                <th style="padding: 0.5rem;">Status</th>
                                <th style="padding: 0.5rem; text-align: right;">Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myDeputies as $deputy): ?>
                                <tr style="border-bottom: 1px solid var(--border-color); font-size: 0.88rem;">
                                    <td style="padding: 0.65rem 0.5rem;">
                                        <strong><?= e($deputy->deputyName ?? 'Benutzer #' . $deputy->deputyUserId) ?></strong>
                                    </td>
                                    <td style="padding: 0.65rem 0.5rem; color: var(--text-muted);">
                                        <?= e($deputy->deputyEmail ?? '–') ?>
                                    </td>
                                    <td style="padding: 0.65rem 0.5rem;">
                                        <?php if ($deputy->validFrom || $deputy->validUntil): ?>
                                            <?= e($deputy->validFrom ? date('d.m.Y', strtotime($deputy->validFrom)) : 'sofort') ?>
                                            &ndash;
                                            <?= e($deputy->validUntil ? date('d.m.Y', strtotime($deputy->validUntil)) : 'unbefristet') ?>
                                        <?php else: ?>
                                            <span class="text-muted">Dauerhaft / Unbefristet</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 0.65rem 0.5rem;">
                                        <?php if ($deputy->isCurrentlyValid()): ?>
                                            <span class="badge badge-success">Aktiv &amp; Gültig</span>
                                        <?php elseif (!$deputy->isActive): ?>
                                            <span class="badge" style="background:#f1f5f9;color:#64748b;">Deaktiviert</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">Außerhalb Zeitraum</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 0.65rem 0.5rem; text-align: right; white-space: nowrap;">
                                        <form method="post" action="/profile/deputies/<?= e($deputy->id) ?>/toggle" style="display: inline-block; margin-right: 0.35rem;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" title="<?= $deputy->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                <?= $deputy->isActive ? 'Pausieren' : 'Aktivieren' ?>
                                            </button>
                                        </form>
                                        <form method="post" action="/profile/deputies/<?= e($deputy->id) ?>/delete" style="display: inline-block;" data-confirm="Möchten Sie diese Stellvertretung wirklich entfernen?" data-confirm-title="Stellvertretung entfernen">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="Löschen">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <!-- Formular: Neuen Stellvertreter hinzufügen -->
            <div style="background: var(--bg-surface, #fff); border: 1px dashed var(--border-color); border-radius: var(--radius); padding: 1rem; margin-top: 1rem;">
                <h4 style="margin: 0 0 0.75rem; font-size: 0.9rem;">Neuen Stellvertreter benennen</h4>
                <form method="post" action="/profile/deputies" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="grid-three-col" style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 0.75rem; align-items: flex-end;">
                        <div class="form-group mb-0">
                            <label for="deputy_user_id" style="font-size: 0.8rem; font-weight: 600;">Kollege / Benutzer *</label>
                            <select id="deputy_user_id" name="deputy_user_id" class="form-control form-control-sm" required>
                                <option value="">– Benutzer auswählen –</option>
                                <?php foreach ($assignableUsers as $u): ?>
                                    <option value="<?= e($u->id) ?>">
                                        <?= e($u->fullName()) ?> (<?= e($u->roleName) ?><?= $u->department ? ' &bull; ' . e($u->department) : '' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="valid_from" style="font-size: 0.8rem; font-weight: 600;">Gültig ab (optional)</label>
                            <input type="date" id="valid_from" name="valid_from" class="form-control form-control-sm">
                        </div>

                        <div class="form-group mb-0">
                            <label for="valid_until" style="font-size: 0.8rem; font-weight: 600;">Gültig bis (optional)</label>
                            <input type="date" id="valid_until" name="valid_until" class="form-control form-control-sm">
                        </div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; margin-top: 0.75rem;">
                        <button type="submit" class="btn btn-sm btn-primary">
                            <?= svg_icon('plus') ?> Stellvertreter hinzufügen
                        </button>
                    </div>
                </form>
            </div>
        </fieldset>

        <!-- 2. Für wen bin ich als Stellvertreter hinterlegt? -->
        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Für wen vertrete ich Genehmigungen?</legend>

            <?php if (empty($representedByMe)): ?>
                <p class="text-muted" style="margin: 0.5rem 0 0; font-size: 0.9rem;">
                    Sie sind derzeit von keinem Kollegen als Stellvertreter benannt.
                </p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 2px solid var(--border-color); text-align: left; font-size: 0.85rem;">
                                <th style="padding: 0.5rem;">Vertretene Person</th>
                                <th style="padding: 0.5rem;">E-Mail</th>
                                <th style="padding: 0.5rem;">Gültigkeitszeitraum</th>
                                <th style="padding: 0.5rem;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($representedByMe as $rep): ?>
                                <tr style="border-bottom: 1px solid var(--border-color); font-size: 0.88rem;">
                                    <td style="padding: 0.65rem 0.5rem;">
                                        <strong><?= e($rep->userName ?? 'Benutzer #' . $rep->userId) ?></strong>
                                    </td>
                                    <td style="padding: 0.65rem 0.5rem; color: var(--text-muted);">
                                        <?= e($rep->userEmail ?? '–') ?>
                                    </td>
                                    <td style="padding: 0.65rem 0.5rem;">
                                        <?php if ($rep->validFrom || $rep->validUntil): ?>
                                            <?= e($rep->validFrom ? date('d.m.Y', strtotime($rep->validFrom)) : 'sofort') ?>
                                            &ndash;
                                            <?= e($rep->validUntil ? date('d.m.Y', strtotime($rep->validUntil)) : 'unbefristet') ?>
                                        <?php else: ?>
                                            <span class="text-muted">Dauerhaft / Unbefristet</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 0.65rem 0.5rem;">
                                        <?php if ($rep->isCurrentlyValid()): ?>
                                            <span class="badge badge-success">Aktiv &amp; Vertretungsberechtigt</span>
                                        <?php elseif (!$rep->isActive): ?>
                                            <span class="badge" style="background:#f1f5f9;color:#64748b;">Deaktiviert</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">Außerhalb Zeitraum</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </fieldset>
    </div>
</div>

