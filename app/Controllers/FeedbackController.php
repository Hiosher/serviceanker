<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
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
        $token = trim($token);
        $feedback = $this->csatService->getFeedbackByToken($token);

        if ($feedback === null) {
            View::render('feedback/invalid', [
                'pageTitle' => 'Feedback-Link ungültig – ServiceAnker',
                'title'     => 'Ungültiger Feedback-Link',
                'message'   => 'Die angeforderte Feedback-Umfrage wurde nicht gefunden oder das Token ist ungültig.',
            ], 'layouts/guest');
            return;
        }

        $now = $this->clock->now();

        if ($feedback->isSubmitted()) {
            View::render('feedback/invalid', [
                'pageTitle' => 'Bereits bewertet – ServiceAnker',
                'title'     => 'Bewertung bereits abgegeben',
                'message'   => 'Du hast dieses Ticket bereits bewertet. Vielen Dank für deine Rückmeldung!',
                'feedback'  => $feedback,
            ], 'layouts/guest');
            return;
        }

        if ($feedback->isExpired($now)) {
            View::render('feedback/invalid', [
                'pageTitle' => 'Link abgelaufen – ServiceAnker',
                'title'     => 'Feedback-Link abgelaufen',
                'message'   => 'Dieser Einmal-Feedback-Link ist leider abgelaufen.',
                'feedback'  => $feedback,
            ], 'layouts/guest');
            return;
        }

        $preselectedRating = (int) $request->input('rating', 0);
        if ($preselectedRating < 1 || $preselectedRating > 5) {
            $preselectedRating = 0;
        }

        View::render('feedback/show', [
            'pageTitle'         => "Zufriedenheitsbewertung zu Ticket #{$feedback->ticketNumber}",
            'feedback'          => $feedback,
            'preselectedRating' => $preselectedRating,
            'token'             => $token,
        ], 'layouts/guest');
    }

    public function submit(Request $request, string $token): void
    {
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
                'pageTitle' => 'Vielen Dank für deine Bewertung! – ServiceAnker',
                'rating'    => $rating,
            ], 'layouts/guest');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/feedback/{$token}?rating={$rating}");
        } catch (ConflictException $e) {
            View::render('feedback/invalid', [
                'pageTitle' => 'Bereits bewertet – ServiceAnker',
                'title'     => 'Bewertung bereits abgegeben',
                'message'   => $e->getMessage(),
            ], 'layouts/guest');
        } catch (NotFoundException $e) {
            View::render('feedback/invalid', [
                'pageTitle' => 'Ungültiges Token – ServiceAnker',
                'title'     => 'Ungültiges Feedback-Token',
                'message'   => $e->getMessage(),
            ], 'layouts/guest');
        } catch (Throwable $e) {
            View::render('feedback/invalid', [
                'pageTitle' => 'Fehler – ServiceAnker',
                'title'     => 'Übertragungsfehler',
                'message'   => 'Beim Speichern deiner Bewertung ist ein unerwarteter Fehler aufgetreten: ' . $e->getMessage(),
            ], 'layouts/guest');
        }
    }
}
