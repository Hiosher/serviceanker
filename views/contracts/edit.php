<?php
/**
 * @var \App\Models\Contract $contract
 * @var list<\App\Models\User> $users
 * @var list<\App\Enums\ContractStatus> $contractStatuses
 * @var list<\App\Enums\ContractType> $contractTypes
 */
?>
<div class="mb-lg flex-between">
    <a href="/contracts/<?= (int) $contract->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zum Vertrag</a>
</div>

<div class="card form-card-medium">
    <div class="card-header">
        <h2>Vertrag bearbeiten: <?= e($contract->title) ?></h2>
    </div>
    <div class="card-body">
        <form method="post" action="/contracts/<?= (int) $contract->id ?>" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="contract_number">Vertragsnummer *</label>
                    <input type="text" id="contract_number" name="contract_number" class="form-control" required value="<?= e($contract->contractNumber) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="title">Vertragstitel *</label>
                    <input type="text" id="title" name="title" class="form-control" required value="<?= e($contract->title) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="contract_type">Vertragstyp *</label>
                    <select id="contract_type" name="contract_type" class="form-control" required>
                        <?php foreach ($contractTypes as $tp): ?>
                            <option value="<?= e($tp->value) ?>" <?= $contract->contractType === $tp ? 'selected' : '' ?>>
                                <?= e($tp->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="vendor_name">Lieferant / Partner / Hersteller *</label>
                    <input type="text" id="vendor_name" name="vendor_name" class="form-control" required value="<?= e($contract->vendorName) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cost_amount">Kostenbetrag (&euro;)</label>
                    <input type="number" step="0.01" id="cost_amount" name="cost_amount" class="form-control" value="<?= $contract->costAmount !== null ? e((string) $contract->costAmount) : '' ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="cost_interval">Zahlungsintervall</label>
                    <select id="cost_interval" name="cost_interval" class="form-control">
                        <option value="yearly" <?= $contract->costInterval === 'yearly' ? 'selected' : '' ?>>Jährlich</option>
                        <option value="monthly" <?= $contract->costInterval === 'monthly' ? 'selected' : '' ?>>Monatlich</option>
                        <option value="one_time" <?= $contract->costInterval === 'one_time' ? 'selected' : '' ?>>Einmalig</option>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cost_center">Kostenstelle (KST)</label>
                    <input type="text" id="cost_center" name="cost_center" class="form-control" value="<?= e($contract->costCenter ?? '') ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="responsible_user_id">Fachlicher Verantwortlicher *</label>
                    <select id="responsible_user_id" name="responsible_user_id" class="form-control" data-searchable="true" required>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u->id ?>" <?= $contract->responsibleUserId === $u->id ? 'selected' : '' ?>>
                                <?= e($u->fullName()) ?> (<?= e($u->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="start_date">Vertragsbeginn *</label>
                    <input type="date" id="start_date" name="start_date" class="form-control" required value="<?= e($contract->startDate->format('Y-m-d')) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="end_date">Vertragsende / Laufzeitende</label>
                    <input type="date" id="end_date" name="end_date" class="form-control" value="<?= $contract->endDate ? e($contract->endDate->format('Y-m-d')) : '' ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cancellation_period_days">Kündigungsfrist (in Tagen) *</label>
                    <input type="number" id="cancellation_period_days" name="cancellation_period_days" class="form-control" required value="<?= (int) $contract->cancellationPeriodDays ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="auto_renewal_months">Automatische Verlängerung (in Monaten)</label>
                    <input type="number" id="auto_renewal_months" name="auto_renewal_months" class="form-control" value="<?= (int) $contract->autoRenewalMonths ?>">
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="status">Vertragsstatus *</label>
                <select id="status" name="status" class="form-control" required>
                    <?php foreach ($contractStatuses as $st): ?>
                        <option value="<?= e($st->value) ?>" <?= $contract->status === $st ? 'selected' : '' ?>>
                            <?= e($st->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="notes">Notizen &amp; Vertragsdetails</label>
                <textarea id="notes" name="notes" rows="3" class="form-control"><?= e($contract->notes ?? '') ?></textarea>
            </div>

            <div class="form-actions-end">
                <a href="/contracts/<?= (int) $contract->id ?>" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>
