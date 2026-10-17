<?php
$flashes = \App\Core\Session::pullFlashes();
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
