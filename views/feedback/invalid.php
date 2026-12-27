<?php
declare(strict_types=1);
/**
 * @var string $title
 * @var string $message
 * @var \App\Models\TicketFeedback|null $feedback
 */
?>
<div class="card guest-feedback-card guest-feedback-card-center">
    <div class="guest-feedback-icon guest-feedback-icon-danger">
        <?= svg_icon('info', ['style' => 'width:34px;height:34px;']) ?>
    </div>

    <h1 class="guest-feedback-title"><?= e($title) ?></h1>

    <p class="text-muted mb-md">
        <?= e($message) ?>
    </p>

    <?php if (isset($feedback) && $feedback->isSubmitted() && $feedback->rating !== null): ?>
        <div class="feedback-summary-box">
            <div class="text-sm text-muted mb-xs"><?= _e('portal.feedback.submitted_summary') ?></div>
            <div class="csat-star-rating">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <span class="<?= $i <= $feedback->rating ? 'star-icon-active' : 'star-icon-muted' ?>">
                        <?= svg_icon($i <= $feedback->rating ? 'star-filled' : 'star', ['style' => 'width:22px;height:22px;']) ?>
                    </span>
                <?php endfor; ?>
            </div>
            <?php if ($feedback->comment !== null && $feedback->comment !== ''): ?>
                <div class="text-sm text-muted mt-xs">
                    <em>&bdquo;<?= e($feedback->comment) ?>&ldquo;</em>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div>
        <a href="/" class="btn btn-outline btn-sm">
            <?= _e('portal.feedback.back_to_home') ?>
        </a>
    </div>
</div>
