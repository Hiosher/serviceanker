<?php
/**
 * @var string $title
 * @var string $message
 */
?>
<div class="card" style="max-width:520px;margin:3rem auto;padding:2.5rem;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.08);border-radius:12px;">
    <div style="display:inline-flex;align-items:center;justify-content:center;width:64px;height:64px;border-radius:50%;background:#fef2f2;color:var(--danger);margin-bottom:1.25rem;">
        <?= svg_icon('warning', ['style' => 'width:36px;height:36px;']) ?>
    </div>

    <h2 style="margin:0 0 0.5rem 0;font-size:1.35rem;"><?= e($title) ?></h2>

    <p class="text-muted" style="margin:0 0 1.5rem 0;font-size:0.95rem;line-height:1.5;">
        <?= e($message) ?>
    </p>

    <div style="display: flex; gap: 0.75rem; justify-content: center; flex-wrap: wrap;">
        <a href="/password-reset" class="btn btn-primary btn-sm">
            Neuen Reset-Link anfordern
        </a>
        <a href="/login" class="btn btn-outline btn-sm">
            Zurück zur Anmeldung
        </a>
    </div>
</div>
