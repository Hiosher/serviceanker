<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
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
        $overview = $this->statusPageService->getStatusOverview(publicOnly: !$isLoggedIn);

        View::render('status/index', [
            'pageTitle'        => 'Systemstatus & Wartungsfenster – ServiceAnker',
            'services'         => $overview['services'],
            'activeBroadcasts' => $overview['activeBroadcasts'],
            'systemHealth'     => $overview['systemHealth'],
            'lastUpdated'      => $overview['lastUpdated'],
            'isLoggedIn'       => $isLoggedIn,
        ], $isLoggedIn ? 'layouts/app' : 'layouts/guest');
    }

    public function subscribe(Request $request): void
    {
        if (!Session::verifyCsrfToken((string) $request->input('_csrf_token', ''))) {
            Session::flash('error', 'Ungültiges Sicherheitstoken (CSRF). Bitte versuche es erneut.');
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

            Session::flash('success', 'Du wurdest erfolgreich registriert. Wir benachrichtigen dich per E-Mail, sobald die Störung behoben ist.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Abonnieren der Statusbenachrichtigung: ' . $e->getMessage());
        }

        Response::redirect('/status');
    }
}
