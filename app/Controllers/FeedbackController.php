<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\Csat\SubmitFeedbackDto;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\CsatService;
use Throwable;

/**
 * Öffentlicher Web-Controller für Melder-Feedback (F-008).
 * Keine Login-Pflicht: Die Authentifizierung erfolgt ausschließlich über das Einmal-Token.
 */
final readonly class FeedbackController
{
    public function __construct(
        private CsatService $csatService,
        private ClockInterface $clock,
    ) {}

    public function show(Request $request, string $token): void
    {
        // SA-L09: Rate-Limiting auf öffentlichem Feedback-Endpunkt
        $rl = \App\Core\RateLimiter::attempt('csat_feedback', $request->ip(), 20, 300);
        if (!$rl['allowed']) {
            http_response_code(429);
            View::render('feedback/invalid', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_error'),
                'title'     => Translator::trans('portal.messages.feedback_error_title'),
                'message'   => Translator::trans('auth.controller.rate_limited'),
            ], 'layouts/guest');
            return;
        }

        $token = trim($token);
        $feedback = $this->csatService->getFeedbackByToken($token);

        if ($feedback === null) {
            View::render('feedback/invalid', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_invalid'),
                'title'     => Translator::trans('portal.messages.feedback_invalid_title'),
                'message'   => Translator::trans('portal.messages.feedback_invalid_msg'),
            ], 'layouts/guest');
            return;
        }

        $now = $this->clock->now();

        if ($feedback->isSubmitted()) {
            View::render('feedback/invalid', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_already'),
                'title'     => Translator::trans('portal.messages.feedback_already_title'),
                'message'   => Translator::trans('portal.messages.feedback_already_msg'),
                'feedback'  => $feedback,
            ], 'layouts/guest');
            return;
        }

        if ($feedback->isExpired($now)) {
            View::render('feedback/invalid', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_expired'),
                'title'     => Translator::trans('portal.messages.feedback_expired_title'),
                'message'   => Translator::trans('portal.messages.feedback_expired_msg'),
                'feedback'  => $feedback,
            ], 'layouts/guest');
            return;
        }

        $preselectedRating = (int) $request->input('rating', 0);
        if ($preselectedRating < 1 || $preselectedRating > 5) {
            $preselectedRating = 0;
        }

        View::render('feedback/show', [
            'pageTitle'         => Translator::trans('portal.page_titles.feedback_show', ['number' => $feedback->ticketNumber]),
            'feedback'          => $feedback,
            'preselectedRating' => $preselectedRating,
            'token'             => $token,
        ], 'layouts/guest');
    }

    public function submit(Request $request, string $token): void
    {
        // SA-L09: Rate-Limiting auf öffentlichem Feedback-Submit
        $rl = \App\Core\RateLimiter::attempt('csat_feedback_submit', $request->ip(), 15, 300);
        if (!$rl['allowed']) {
            http_response_code(429);
            View::render('feedback/invalid', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_error'),
                'title'     => Translator::trans('portal.messages.feedback_error_title'),
                'message'   => Translator::trans('auth.controller.rate_limited'),
            ], 'layouts/guest');
            return;
        }

        $token = trim($token);
        $rating = (int) $request->input('rating', 0);
        $comment = $request->input('comment');

        try {
            $dto = new SubmitFeedbackDto(
                token:     $token,
                rating:    $rating,
                comment:   is_string($comment) ? $comment : null,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );

            $this->csatService->submitFeedback($dto, $this->clock->now());

            View::render('feedback/success', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_success'),
                'rating'    => $rating,
            ], 'layouts/guest');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/feedback/{$token}?rating={$rating}");
        } catch (ConflictException $e) {
            View::render('feedback/invalid', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_already'),
                'title'     => Translator::trans('portal.messages.feedback_already_title'),
                'message'   => $e->getMessage(),
            ], 'layouts/guest');
        } catch (NotFoundException $e) {
            View::render('feedback/invalid', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_invalid_token'),
                'title'     => Translator::trans('portal.messages.feedback_invalid_token_title'),
                'message'   => $e->getMessage(),
            ], 'layouts/guest');
        } catch (Throwable $e) {
            error_log('[FeedbackController::submit] ' . $e->getMessage());
            View::render('feedback/invalid', [
                'pageTitle' => Translator::trans('portal.page_titles.feedback_error'),
                'title'     => Translator::trans('portal.messages.feedback_error_title'),
                'message'   => Translator::trans('errors.http.500_message'),
            ], 'layouts/guest');
        }
    }
}
