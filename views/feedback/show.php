<?php
/**
 * @var \App\Models\TicketFeedback $feedback
 * @var int $preselectedRating
 * @var string $token
 */
?>
<div class="card" style="max-width:560px;margin:3rem auto;padding:2rem;box-shadow:0 10px 25px rgba(0,0,0,0.08);border-radius:12px;">
    <div style="text-align:center;margin-bottom:1.5rem;">
        <div style="display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:50%;background:rgba(30,58,138,0.1);color:var(--primary,#1e3a8a);margin-bottom:0.75rem;">
            <?= svg_icon('star', ['style' => 'width:28px;height:28px;']) ?>
        </div>
        <h2 style="margin:0 0 0.5rem 0;font-size:1.4rem;">Ihre Zufriedenheit</h2>
        <p class="text-muted" style="margin:0;font-size:0.9rem;">
            Vorgang <strong><?= e($feedback->ticketNumber) ?></strong>: <?= e($feedback->ticketTitle) ?>
        </p>
        <?php if ($feedback->serviceCenterName !== null): ?>
            <div style="margin-top:0.25rem;">
                <span class="badge badge-neutral"><?= e($feedback->serviceCenterName) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <form method="post" action="/feedback/<?= e($token) ?>" id="csat-form" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <input type="hidden" name="rating" id="rating-input" value="<?= e($preselectedRating) ?>">

        <div class="form-group" style="text-align:center;margin-bottom:1.5rem;">
            <label style="display:block;font-weight:600;margin-bottom:0.75rem;font-size:1rem;">
                Wie zufrieden waren Sie mit der Bearbeitung? *
            </label>

            <div class="csat-star-rating" style="display:inline-flex;gap:0.5rem;justify-content:center;cursor:pointer;" role="radiogroup" aria-label="Bewertung von 1 bis 5 Sternen">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <button type="button" class="star-btn" data-value="<?= $i ?>"
                            style="background:none;border:none;cursor:pointer;padding:0.25rem;color:<?= $i <= $preselectedRating ? '#f59e0b' : '#cbd5e1' ?>;transition:color 0.15s ease, transform 0.15s ease;"
                            title="<?= $i ?> von 5 Sternen" aria-label="<?= $i ?> von 5 Sternen">
                        <?= svg_icon('star-filled', ['style' => 'width:38px;height:38px;pointer-events:none;']) ?>
                    </button>
                <?php endfor; ?>
            </div>

            <div id="rating-label" class="text-muted" style="font-size:0.85rem;margin-top:0.5rem;min-height:1.2rem;font-weight:500;">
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

        <div class="form-group" style="margin-bottom:1.5rem;">
            <label for="comment" style="font-weight:600;display:block;margin-bottom:0.4rem;">
                Ihr Kommentar (optional)
            </label>
            <textarea id="comment" name="comment" rows="4" class="form-control"
                      placeholder="Was lief besonders gut oder was können wir künftig besser machen?"
                      maxlength="2000" style="resize:vertical;"></textarea>
            <small class="text-muted" style="display:block;margin-top:0.25rem;font-size:0.75rem;">
                Hinweis zum Datenschutz: Bitte keine sensiblen Passwörter eingeben. Freitextkommentare werden nach Ablauf der Aufbewahrungsfrist datenschutzkonform pseudonymisiert.
            </small>
        </div>

        <button type="submit" id="submit-btn" class="btn btn-primary btn-block" style="padding:0.75rem;font-size:1rem;font-weight:600;">
            Bewertung absenden
        </button>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const starBtns = document.querySelectorAll('.star-btn');
    const ratingInput = document.getElementById('rating-input');
    const ratingLabel = document.getElementById('rating-label');
    const form = document.getElementById('csat-form');

    const descriptions = {
        1: 'Sehr unzufrieden',
        2: 'Unzufrieden',
        3: 'Neutral / Zufriedenstellend',
        4: 'Zufrieden',
        5: 'Sehr zufrieden'
    };

    function updateStars(val) {
        starBtns.forEach(btn => {
            const btnVal = parseInt(btn.getAttribute('data-value'), 10);
            if (btnVal <= val) {
                btn.style.color = '#f59e0b';
                btn.style.transform = 'scale(1.08)';
            } else {
                btn.style.color = '#cbd5e1';
                btn.style.transform = 'scale(1)';
            }
        });
        if (descriptions[val]) {
            ratingLabel.textContent = descriptions[val];
            ratingLabel.style.color = 'var(--text-color, #1e293b)';
        } else {
            ratingLabel.textContent = 'Bitte Sterne anklicken';
            ratingLabel.style.color = 'var(--text-muted, #64748b)';
        }
    }

    starBtns.forEach(btn => {
        btn.addEventListener('mouseenter', () => {
            const hoverVal = parseInt(btn.getAttribute('data-value'), 10);
            updateStars(hoverVal);
        });

        btn.addEventListener('mouseleave', () => {
            const currentVal = parseInt(ratingInput.value, 10) || 0;
            updateStars(currentVal);
        });

        btn.addEventListener('click', () => {
            const val = parseInt(btn.getAttribute('data-value'), 10);
            ratingInput.value = val;
            updateStars(val);
        });
    });

    form.addEventListener('submit', (e) => {
        const val = parseInt(ratingInput.value, 10);
        if (!val || val < 1 || val > 5) {
            e.preventDefault();
            if (window.ServiceAnker?.toast?.warning) {
                window.ServiceAnker.toast.warning('Bitte wählen Sie vor dem Absenden eine Bewertung von 1 bis 5 Sternen aus.');
            } else {
                alert('Bitte wählen Sie vor dem Absenden eine Bewertung von 1 bis 5 Sternen aus.');
            }
        }
    });

    // Init
    const initialVal = parseInt(ratingInput.value, 10) || 0;
    if (initialVal > 0) {
        updateStars(initialVal);
    }
});
</script>
