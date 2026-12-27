<?php
declare(strict_types=1);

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
        <p class="text-muted text-sm mb-none">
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

        <fieldset class="form-group text-center mb-md csat-star-fieldset">
            <legend class="text-bold mb-sm">
                <?= _e('portal.feedback.question_label') ?>
            </legend>

            <div class="csat-star-rating" role="radiogroup" aria-label="<?= _e('portal.feedback.rating_group_aria') ?>">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <input type="radio"
                           class="sr-only csat-star-radio"
                           name="rating"
                           id="csat-star-<?= e($i) ?>"
                           value="<?= e($i) ?>"
                           <?= $preselectedRating === $i ? 'checked' : '' ?>
                           required>
                    <label for="csat-star-<?= e($i) ?>"
                           class="star-btn csat-star-label<?= $i <= $preselectedRating ? ' is-active' : '' ?>"
                           data-value="<?= e($i) ?>"
                           title="<?= _e('portal.feedback.star_aria', ['n' => $i]) ?>">
                        <?= svg_icon('star-filled', ['style' => 'width:38px;height:38px;pointer-events:none;']) ?>
                        <span class="sr-only"><?= _e('portal.feedback.star_aria', ['n' => $i]) ?></span>
                    </label>
                <?php endfor; ?>
            </div>

            <div id="rating-label" class="text-sm mt-xs<?= isset([1 => true, 2 => true, 3 => true, 4 => true, 5 => true][$preselectedRating]) ? '' : ' text-muted' ?>" aria-live="polite">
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
        </fieldset>

        <div class="form-group mb-md">
            <label for="comment">
                <?= _e('portal.feedback.comment_label') ?>
            </label>
            <textarea id="comment" name="comment" rows="4" class="form-control"
                      placeholder="<?= _e('portal.feedback.comment_ph') ?>"
                      maxlength="2000"></textarea>
            <small class="form-text text-muted mt-xs">
                <?= _e('portal.feedback.privacy_note') ?>
            </small>
        </div>

        <button type="submit" id="submit-btn" class="btn btn-primary btn-block">
            <?= _e('portal.feedback.submit_btn') ?>
        </button>
    </form>
</div>
