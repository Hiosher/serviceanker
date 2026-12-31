<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\SubscribeBroadcastDto;
use App\Exceptions\ValidationException;
use App\Services\StatusPageService;
use Throwable;

/**
 * Öffentlicher und interner Web-Controller für die Status-Page (F-009).
 */
final readonly class StatusPageController
{
    public function __construct(
        private StatusPageService $statusPageService,
    ) {}

    public function index(Request $request): void
    {
        $isLoggedIn = Session::has('user_id');
        $allowedScIds = [];
        if ($isLoggedIn) {
            $userId = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $rawPerms = Session::get('permissions', []);
            $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
            $allowedScIds = $this->statusPageService->resolveAllowedServiceCenterIdsForUser(
                $userId,
                $roleSlug,
                $perms,
                Session::isReadOnlyRevisor()
            );
        }
        $overview = $this->statusPageService->getStatusOverview(
            publicOnly: !$isLoggedIn,
            allowedServiceCenterIds: $allowedScIds,
        );

        View::render('status/index', [
            'pageTitle'        => Translator::trans('portal.page_titles.status_page'),
            'services'         => $overview['services'],
            'activeBroadcasts' => $overview['activeBroadcasts'],
            'systemHealth'     => $overview['systemHealth'],
            'lastUpdated'      => $overview['lastUpdated'],
            'isLoggedIn'       => $isLoggedIn,
        ], $isLoggedIn ? 'layouts/app' : 'layouts/guest');
    }

    public function subscribe(Request $request): void
    {
        if (!Session::verifyCsrfToken((string) $request->input('_csrf_token', ''), null, true)) {
            Session::flash('error', Translator::trans('portal.messages.csrf_invalid_retry'));
            Response::redirect('/status');
            return;
        }

        // SA-M17: Rate-Limiting gegen E-Mail-Subscription-Spam & Broadcast-ID-Enumeration
        $rl = \App\Core\RateLimiter::attempt('status_subscribe', $request->ip(), 10, 300);
        if (!$rl['allowed']) {
            Session::flash('error', 'Zu viele Abo-Anfragen. Bitte warte einen Moment und versuche es erneut.');
            Response::redirect('/status');
            return;
        }

        $broadcastId = (int) $request->input('broadcast_id', 0);
        $email = trim((string) $request->input('email', ''));
        $userId = Session::has('user_id') ? (int) Session::get('user_id') : null;

        if ($userId !== null && $email === '') {
            $user = (array) Session::get('user', []);
            $email = (string) ($user['email'] ?? '');
        }

        try {
            $this->statusPageService->subscribe(new SubscribeBroadcastDto(
                broadcastId: $broadcastId,
                userId:      $userId,
                email:       $email,
            ));

            Session::flash('success', Translator::trans('portal.messages.status_subscribed'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('[StatusPageController::subscribe] ' . $e->getMessage());
            Session::flash('error', Translator::trans('errors.http.500_message'));
        }

        Response::redirect('/status');
    }
}
