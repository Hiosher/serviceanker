<?php
$flashes = \App\Core\Session::pullFlashes();
$errorModal = \App\Core\Session::pullErrorModal();
if ($flashes !== []):
?>
<div class="flash-stack" role="status" aria-live="polite">
    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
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
