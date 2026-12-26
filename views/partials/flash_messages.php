<?php
declare(strict_types=1);

$flashes = \App\Core\Session::pullFlashes();
$errorModal = \App\Core\Session::pullErrorModal();

$normalizedFlashes = [];
foreach ($flashes as $flash) {
    if (!is_array($flash)) {
        continue;
    }
    $rawType = strtolower(trim((string) ($flash['type'] ?? '')));
    $message = trim((string) ($flash['message'] ?? ''));
    if ($message === '' || !in_array($rawType, ['success', 'info', 'warning', 'error', 'danger'], true)) {
        continue;
    }
    $toastType = match ($rawType) {
        'success'         => 'success',
        'warning'         => 'warning',
        'error', 'danger' => 'danger',
        default           => 'info',
    };
    $alertType = $toastType === 'danger' ? 'error' : $toastType;
    $normalizedFlashes[] = [
        'toastType' => $toastType,
        'alertType' => $alertType,
        'message'   => $message,
    ];
}

if ($normalizedFlashes !== []):
?>
<div class="sa-flash-toast-queue" data-flash-toast-queue="true" hidden>
    <?php foreach ($normalizedFlashes as $flash): ?>
        <div data-flash-toast="true"
             data-flash-type="<?= e($flash['toastType']) ?>"
             data-flash-message="<?= e($flash['message']) ?>"></div>
    <?php endforeach; ?>
</div>
<noscript>
<div class="flash-stack">
    <?php foreach ($normalizedFlashes as $flash): ?>
        <?php $isAssertive = $flash['toastType'] === 'danger'; ?>
        <div class="alert alert-<?= e($flash['alertType']) ?> alert-dismissible"
             role="<?= $isAssertive ? 'alert' : 'status' ?>"
             aria-live="<?= $isAssertive ? 'assertive' : 'polite' ?>">
            <span><?= e($flash['message']) ?></span>
            <button type="button" class="alert-dismiss-btn" data-dismiss-alert="true" aria-label="<?= _e('common.close') ?>">
                <?= svg_icon('x') ?>
            </button>
        </div>
    <?php endforeach; ?>
</div>
</noscript>
<?php endif; ?>
<?php if ($errorModal !== null): ?>
<div class="sa-error-modal-trigger"
     data-error-modal="true"
     data-error-code="<?= e((string) $errorModal['code']) ?>"
     data-error-title="<?= e($errorModal['title']) ?>"
     data-error-message="<?= e($errorModal['message']) ?>"
     data-error-severity="<?= e($errorModal['severity']) ?>"
     hidden></div>
<?php endif; ?>
