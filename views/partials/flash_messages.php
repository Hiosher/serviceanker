<?php
declare(strict_types=1);

$flashes = \App\Core\Session::pullFlashes();
$errorModal = \App\Core\Session::pullErrorModal();
if ($flashes !== []):
?>
<div class="flash-stack">
    <?php foreach ($flashes as $flash): ?>
        <?php
        $type = (string) ($flash['type'] ?? 'info');
        $isAssertive = in_array($type, ['error', 'danger'], true);
        ?>
        <div class="alert alert-<?= e($type) ?> alert-dismissible"
             role="<?= $isAssertive ? 'alert' : 'status' ?>"
             aria-live="<?= $isAssertive ? 'assertive' : 'polite' ?>">
            <span><?= e((string) ($flash['message'] ?? '')) ?></span>
            <button type="button" class="alert-dismiss-btn" data-dismiss-alert="true" aria-label="<?= _e('common.close') ?>">
                <?= svg_icon('x') ?>
            </button>
        </div>
    <?php endforeach; ?>
</div>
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
