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
        <h1 class="guest-feedback-title">Deine Zufriedenheit</h1>
        <p class="text-muted small mb-0">
            Vorgang <strong><?= e($feedback->ticketNumber) ?></strong>: <?= e($feedback->ticketTitle) ?>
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
                Wie zufrieden warst du mit der Bearbeitung? *
            </label>

            <div class="csat-star-rating" role="radiogroup" aria-label="Bewertung von 1 bis 5 Sternen">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <button type="button"
                            class="star-btn<?= $i <= $preselectedRating ? ' is-active' : '' ?>"
                            data-value="<?= e($i) ?>"
                            title="<?= e($i) ?> von 5 Sternen"
                            aria-label="<?= e($i) ?> von 5 Sternen">
                        <?= svg_icon('star-filled', ['style' => 'width:38px;height:38px;pointer-events:none;']) ?>
                    </button>
                <?php endfor; ?>
            </div>

            <div id="rating-label" class="small mt-xs<?= isset([1 => true, 2 => true, 3 => true, 4 => true, 5 => true][$preselectedRating]) ? '' : ' text-muted' ?>">
                <?php
                $labels = [
                    1 => 'Sehr unzufrieden',
                    2 => 'Unzufrieden',
                    3 => 'Neutral / Zufriedenstellend',
                    4 => 'Zufrieden',
                    5 => 'Sehr zufrieden',
                ];
                echo isset($labels[$preselectedRating]) ? e($labels[$preselectedRating]) : 'Bitte Sterne anklicken';
                ?>
            </div>
        </div>

        <div class="form-group mb-md">
            <label for="comment">
                Dein Kommentar (optional)
            </label>
            <textarea id="comment" name="comment" rows="4" class="form-control"
                      placeholder="Was lief besonders gut oder was können wir künftig besser machen?"
                      maxlength="2000"></textarea>
            <small class="text-muted d-block mt-xs">
                Hinweis zum Datenschutz: Bitte keine sensiblen Passwörter eingeben. Freitextkommentare werden nach Ablauf der Aufbewahrungsfrist datenschutzkonform pseudonymisiert.
            </small>
        </div>

        <button type="submit" id="submit-btn" class="btn btn-primary btn-block">
            Bewertung absenden
        </button>
    </form>
</div>
