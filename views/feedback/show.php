<?php
/**
 * @var \App\Models\TicketFeedback $feedback
 * @var int $preselectedRating
 * @var string $token
 */
?>
<div class="card guest-feedback-card">
    <div class="text-center mb-md">
        <div class="guest-feedback-icon">
            <?= svg_icon('star', ['style' => 'width:28px;height:28px;']) ?>
        </div>
        <h1 class="guest-feedback-title"><?= _e('portal.feedback.heading') ?></h1>
        <p class="text-muted small mb-0">
            <?= _e('portal.feedback.ticket_prefix') ?> <strong><?= e($feedback->ticketNumber) ?></strong>: <?= e($feedback->ticketTitle) ?>
        </p>
        <?php if ($feedback->serviceCenterName !== null): ?>
            <div class="mt-xs">
                <span class="badge badge-neutral"><?= e($feedback->serviceCenterName) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <form method="post" action="/feedback/<?= e($token) ?>" id="csat-form" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <input type="hidden" name="rating" id="rating-input" value="<?= e($preselectedRating) ?>">

        <div class="form-group text-center mb-md">
            <label class="d-block fw-bold mb-sm">
                <?= _e('portal.feedback.question_label') ?>
            </label>

            <div class="csat-star-rating" role="radiogroup" aria-label="<?= _e('portal.feedback.rating_group_aria') ?>">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <button type="button"
                            class="star-btn<?= $i <= $preselectedRating ? ' is-active' : '' ?>"
                            data-value="<?= e($i) ?>"
                            title="<?= _e('portal.feedback.star_aria', ['n' => $i]) ?>"
                            aria-label="<?= _e('portal.feedback.star_aria', ['n' => $i]) ?>">
                        <?= svg_icon('star-filled', ['style' => 'width:38px;height:38px;pointer-events:none;']) ?>
                    </button>
                <?php endfor; ?>
            </div>

            <div id="rating-label" class="small mt-xs<?= isset([1 => true, 2 => true, 3 => true, 4 => true, 5 => true][$preselectedRating]) ? '' : ' text-muted' ?>">
                <?php
                $labels = [
                    1 => __('portal.feedback.rating_1'),
                    2 => __('portal.feedback.rating_2'),
                    3 => __('portal.feedback.rating_3'),
                    4 => __('portal.feedback.rating_4'),
                    5 => __('portal.feedback.rating_5'),
                ];
                echo isset($labels[$preselectedRating]) ? e($labels[$preselectedRating]) : _e('portal.feedback.rating_prompt');
                ?>
            </div>
        </div>

        <div class="form-group mb-md">
            <label for="comment">
                <?= _e('portal.feedback.comment_label') ?>
            </label>
            <textarea id="comment" name="comment" rows="4" class="form-control"
                      placeholder="<?= _e('portal.feedback.comment_ph') ?>"
                      maxlength="2000"></textarea>
            <small class="text-muted d-block mt-xs">
                <?= _e('portal.feedback.privacy_note') ?>
            </small>
        </div>

        <button type="submit" id="submit-btn" class="btn btn-primary btn-block">
            <?= _e('portal.feedback.submit_btn') ?>
        </button>
    </form>
</div>
