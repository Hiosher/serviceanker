<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ScimApiToken> $tokens
 * @var list<\App\Models\ScimGroupMapping> $mappings
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\ServiceCenter> $centers
 * @var \App\DTOs\Module\ModuleStatusInfoDto $status
 * @var string $scimBaseUrl
 */
use App\Core\Session;
use App\Middleware\CsrfMiddleware;

$newScimToken = Session::getFlash('new_scim_token');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/admin/settings" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zu den Einstellungen</a>
    </div>
</div>

<?php if ($newScimToken): ?>
    <div class="adm-scim-token-reveal">
        <h3 class="adm-scim-token-title">
            <?= svg_icon('shield') ?> Neues SCIM Bearer-Token generiert
        </h3>
        <p class="adm-scim-token-desc">
            <strong>Wichtig:</strong> Kopiere dieses Bearer-Token jetzt. Aus Sicherheitsgründen wird es im Klartext <strong>nicht wieder angezeigt</strong>.
        </p>
        <div class="adm-scim-copy-row">
            <input type="text" id="new_scim_token_field" class="form-control text-mono adm-scim-copy-input" value="<?= e((string) $newScimToken) ?>" readonly>
            <button type="button" class="btn btn-secondary" data-copy-target="new_scim_token_field">
                <?= svg_icon('copy') ?> Kopieren
            </button>
        </div>
    </div>
<?php endif; ?>

<!-- Modulstatus & Endpunkt-Informationen -->
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>Schnittstellen-Konfiguration &amp; Status</h2>
        <div>
            <?php if ($status->isEnabled): ?>
                <span class="badge badge-success"><?= svg_icon('check-circle') ?> SCIM Aktiv</span>
            <?php else: ?>
                <span class="badge badge-warning"><?= svg_icon('alert-octagon') ?> SCIM Inaktiv (Modul deaktiviert)</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <div class="grid-two-col">
            <div class="form-group">
                <label for="scim_base_url_field">SCIM 2.0 Basis-URL (Endpoint)</label>
                <div class="adm-scim-copy-row">
                    <input type="text" class="form-control text-mono adm-scim-copy-input" value="<?= e((string) $scimBaseUrl) ?>" readonly id="scim_base_url_field">
                    <button type="button" class="btn btn-outline btn-sm" data-copy-target="scim_base_url_field" title="Basis-URL kopieren">
                        <?= svg_icon('copy') ?> Kopieren
                    </button>
                </div>
            </div>
            <div class="form-group">
                <label>Unterstützte Ressourcen (RFC 7643 / RFC 7644)</label>
                <div class="adm-scim-endpoint-tags">
                    <code>/Users</code>
                    <code>/Groups</code>
                    <code>/ServiceProviderConfig</code>
                    <code>/Schemas</code>
                </div>
            </div>
        </div>

        <?php if (!$status->isEnabled): ?>
            <div class="alert alert-warning adm-scim-disabled-alert">
                Das SCIM-Modul ist derzeit in den Systemeinstellungen deaktiviert. Alle Anfragen an <code>/api/scim/v2/*</code> antworten mit HTTP 503.
                Du kannst das Modul unter <a href="/admin/settings?tab=modules">Systemeinstellungen <?= svg_icon('arrow-right') ?> Modulverwaltung</a> über das Vier-Augen-Prinzip aktivieren.
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Tokens -->
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>SCIM API-Tokens</h2>
        <div class="action-group">
            <span class="badge badge-neutral"><?= count($tokens) ?> Tokens</span>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-scim-token">
                <?= svg_icon('plus') ?> Neues Token
            </button>
        </div>
    </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Präfix</th>
                        <th>Status</th>
                        <th>Gültig bis</th>
                        <th>Zuletzt genutzt</th>
                        <th class="text-right">Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tokens)): ?>
                        <tr>
                            <td colspan="6" class="empty-cell">
                                Es wurden noch keine SCIM API-Tokens generiert.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tokens as $t): ?>
                            <tr>
                                <td>
                                    <strong><?= e((string) $t->name) ?></strong>
                                    <?php if ($t->createdByName): ?>
                                        <div class="adm-usr-subtext">Erstellt von <?= e((string) $t->createdByName) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= e((string) $t->tokenPrefix) ?></code></td>
                                <td>
                                    <?php if (!$t->isActive): ?>
                                        <span class="badge badge-danger">Widerrufen</span>
                                    <?php elseif ($t->isExpired(new DateTimeImmutable())): ?>
                                        <span class="badge badge-warning">Abgelaufen</span>
                                    <?php else: ?>
                                        <span class="badge badge-success">Aktiv</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-mono">
                                    <?= $t->expiresAt ? e($t->expiresAt->format('d.m.Y H:i')) : '<span class="text-muted">Unbegrenzt</span>' ?>
                                </td>
                                <td class="text-mono text-muted">
                                    <?= $t->lastUsedAt ? e($t->lastUsedAt->format('d.m.Y H:i')) : 'Nie' ?>
                                </td>
                                <td class="text-right">
                                    <?php if ($t->isActive): ?>
                                        <form action="/admin/scim/tokens/<?= (int) $t->id ?>/revoke" method="POST" class="inline-form" data-confirm="Möchtest du dieses SCIM-Token wirklich widerrufen? Eingehende IdP-Synchronisationen über dieses Token werden sofort blockiert." data-confirm-title="SCIM-Token widerrufen">
                                            <?= CsrfMiddleware::field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline text-danger" title="Token widerrufen">
                                                Widerrufen
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<!-- Mappings Liste -->
<div class="card">
    <div class="card-header flex-between">
        <h2>Gruppen- &amp; Rollen-Mappings</h2>
        <div class="action-group">
            <span class="badge badge-neutral"><?= count($mappings) ?> Mappings</span>
            <button type="button" class="btn btn-secondary btn-sm" data-modal-open="modal-create-scim-mapping">
                <?= svg_icon('plus') ?> Neues Mapping
            </button>
        </div>
    </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>IdP-Gruppenname</th>
                        <th>Ziel-Rolle</th>
                        <th>Ziel-Service-Center</th>
                        <th class="text-right">Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($mappings)): ?>
                        <tr>
                            <td colspan="4" class="empty-cell">
                                Es wurden noch keine SCIM Gruppen-Mappings angelegt. Benutzer ohne zugeordnete Gruppe erhalten die Standardrolle <em>Melder (Requester)</em>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($mappings as $m): ?>
                            <tr>
                                <td><strong><?= e((string) $m->scimGroupName) ?></strong></td>
                                <td>
                                    <span class="badge badge-primary"><?= e((string) ($m->roleName ?? $m->roleSlug ?? 'Unbekannt')) ?></span>
                                </td>
                                <td>
                                    <?= $m->serviceCenterName ? e((string) $m->serviceCenterName) : '<span class="text-muted">–</span>' ?>
                                </td>
                                <td class="text-right">
                                    <form action="/admin/scim/mappings/<?= (int) $m->id ?>/delete" method="POST" class="inline-form" data-confirm="Möchtest du dieses Gruppen-Mapping wirklich löschen?" data-confirm-title="Gruppen-Mapping löschen">
                                        <?= CsrfMiddleware::field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline text-danger">
                                            <?= svg_icon('trash') ?> Löschen
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
    </div>
</div>

<!-- Modal: Neues SCIM-Token erzeugen -->
<div id="modal-create-scim-token" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createScimTokenModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createScimTokenModalTitle" class="mt-0 mb-0">Neues SCIM-Token erzeugen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-scim-token" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>

        <form action="/admin/scim/tokens" method="POST" class="form-stack">
            <?= CsrfMiddleware::field() ?>
            <div class="form-group mb-0">
                <label for="token_name">Name / System *</label>
                <input type="text" id="token_name" name="name" class="form-control" required placeholder="z. B. Entra ID Provisioning Agent" maxlength="100">
            </div>
            <div class="form-group mb-0">
                <label for="expires_days">Gültigkeitsdauer</label>
                <select id="expires_days" name="expires_days" class="form-control">
                    <option value="30">30 Tage</option>
                    <option value="90" selected>90 Tage (Empfohlen)</option>
                    <option value="180">180 Tage</option>
                    <option value="365">1 Jahr (365 Tage)</option>
                    <option value="0">Unbegrenzt (Nicht empfohlen)</option>
                </select>
            </div>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-scim-token">Abbrechen</button>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('key') ?> Token generieren
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Neues Mapping anlegen -->
<div id="modal-create-scim-mapping" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createScimMappingModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createScimMappingModalTitle" class="mt-0 mb-0">Neues Mapping anlegen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-scim-mapping" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>

        <form action="/admin/scim/mappings" method="POST" class="form-stack">
            <?= CsrfMiddleware::field() ?>
            <div class="form-group mb-0">
                <label for="scim_group_name">IdP-Gruppenname *</label>
                <input type="text" id="scim_group_name" name="scim_group_name" class="form-control" required placeholder="z. B. SG-ServiceDesk-Agents oder Entra-Admins" maxlength="150">
                <small class="text-muted">Exakter Gruppenname wie im Identity Provider übermittelt.</small>
            </div>
            <div class="form-group mb-0">
                <label for="target_role_id">Ziel-Rolle (ServiceAnker) *</label>
                <select id="target_role_id" name="target_role_id" class="form-control" required>
                    <option value="">– Bitte Rolle wählen –</option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= (int) $r->id ?>"><?= e((string) $r->name) ?> (<?= e((string) $r->slug) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0">
                <label for="target_service_center_id">Ziel-Service-Center (Optional)</label>
                <select id="target_service_center_id" name="target_service_center_id" class="form-control">
                    <option value="">– Kein Service-Center zuweisen –</option>
                    <?php foreach ($centers as $c): ?>
                        <option value="<?= (int) $c->id ?>"><?= e((string) $c->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-scim-mapping">Abbrechen</button>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('plus') ?> Mapping speichern
                </button>
            </div>
        </form>
    </div>
</div>
