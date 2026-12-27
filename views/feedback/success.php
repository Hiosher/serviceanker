<?php
declare(strict_types=1);
/**
 * @var int $rating
 */
?>
<div class="card guest-feedback-card guest-feedback-card-center">
    <div class="guest-feedback-icon guest-feedback-icon-success">
        <?= svg_icon('check-circle', ['style' => 'width:34px;height:34px;']) ?>
    </div>

    <h1 class="guest-feedback-title"><?= _e('portal.feedback.success_title') ?></h1>

    <div class="csat-star-rating mt-sm mb-sm">
        <?php for ($i = 1; $i <= 5; $i++): ?>
            <span class="<?= $i <= $rating ? 'star-icon-active' : 'star-icon-muted' ?>">
                <?= svg_icon($i <= $rating ? 'star-filled' : 'star', ['style' => 'width:28px;height:28px;']) ?>
            </span>
        <?php endfor; ?>
    </div>

    <p class="text-muted mb-md">
        <?= _e('portal.feedback.success_body') ?>
    </p>

    <a href="/" class="btn btn-outline btn-sm">
        <?= _e('portal.feedback.back_to_portal') ?>
    </a>
</div>
