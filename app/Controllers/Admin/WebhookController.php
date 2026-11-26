<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateMonitoringTokenDto;
use App\DTOs\CreateWebhookSubscriptionDto;
use App\DTOs\UpdateWebhookSubscriptionDto;
use App\Enums\WebhookPayloadFormat;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ServiceCenterRepository;
use App\Services\MonitoringIngestService;
use App\Services\WebhookQueueService;
use Throwable;

final readonly class WebhookController
{
    public function __construct(
        private WebhookQueueService $webhookService,
        private MonitoringIngestService $monitoringService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $statusFilter = (string) $request->input('queue_status', '');
        $serviceCenters = $this->serviceCenterRepository?->findAllActive() ?? [];

        View::render('admin/webhooks', [
            'pageTitle'      => 'Webhooks & Monitoring-Schnittstellen – ServiceAnker',
            'subscriptions'  => $this->webhookService->getAllSubscriptions(),
            'tokens'         => $this->monitoringService->getAllTokens(),
            'queueItems'     => $this->webhookService->getRecentQueueItems(50, $statusFilter !== '' ? $statusFilter : null),
            'serviceCenters' => $serviceCenters,
            'queueFilter'    => $statusFilter,
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $name = trim((string) $request->input('name', ''));
        $targetUrl = trim((string) $request->input('target_url', ''));
        $httpMethod = trim((string) $request->input('http_method', 'POST'));
        $secretToken = trim((string) $request->input('secret_token', ''));
        $formatRaw = (string) $request->input('payload_format', 'generic_json');
        $format = WebhookPayloadFormat::tryFrom($formatRaw) ?? WebhookPayloadFormat::GENERIC_JSON;
        $centerIdRaw = $request->input('filter_service_center_id');
        $centerId = !empty($centerIdRaw) ? (int) $centerIdRaw : null;
        $eventsRaw = $request->input('subscribed_events', []);
        $events = is_array($eventsRaw) && !empty($eventsRaw) ? array_map('strval', $eventsRaw) : ['*'];

        try {
            $this->webhookService->createSubscription(
                new CreateWebhookSubscriptionDto(
                    name:                  $name,
                    targetUrl:             $targetUrl,
                    httpMethod:            $httpMethod,
                    secretToken:           $secretToken !== '' ? $secretToken : null,
                    subscribedEvents:      $events,
                    filterServiceCenterId: $centerId,
                    payloadFormat:         $format,
                    isActive:              true,
                ),
                actorUserId: $userId
            );

            Session::flash('success', "Webhook-Abonnement '{$name}' erfolgreich angelegt.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Anlegen: ' . $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function update(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        $name = trim((string) $request->input('name', ''));
        $targetUrl = trim((string) $request->input('target_url', ''));
        $httpMethod = trim((string) $request->input('http_method', 'POST'));
        $secretToken = trim((string) $request->input('secret_token', ''));
        $formatRaw = (string) $request->input('payload_format', 'generic_json');
        $format = WebhookPayloadFormat::tryFrom($formatRaw) ?? WebhookPayloadFormat::GENERIC_JSON;
        $centerIdRaw = $request->input('filter_service_center_id');
        $centerId = !empty($centerIdRaw) ? (int) $centerIdRaw : null;
        $eventsRaw = $request->input('subscribed_events', []);
        $events = is_array($eventsRaw) && !empty($eventsRaw) ? array_map('strval', $eventsRaw) : ['*'];

        try {
            $this->webhookService->updateSubscription(
                new UpdateWebhookSubscriptionDto(
                    id:                    $id,
                    name:                  $name,
                    targetUrl:             $targetUrl,
                    httpMethod:            $httpMethod,
                    secretToken:           $secretToken !== '' ? $secretToken : null,
                    subscribedEvents:      $events,
                    filterServiceCenterId: $centerId,
                    payloadFormat:         $format,
                    isActive:              filter_var($request->input('is_active', '0'), FILTER_VALIDATE_BOOL),
                ),
                actorUserId: $userId
            );

            Session::flash('success', "Webhook-Abonnement '{$name}' erfolgreich aktualisiert.");
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aktualisieren: ' . $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function toggle(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->webhookService->toggleSubscription($id, $userId);
            Session::flash('success', 'Status des Webhook-Abonnements erfolgreich geändert.');
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function delete(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->webhookService->deleteSubscription($id, $userId);
            Session::flash('success', 'Webhook-Abonnement erfolgreich gelöscht.');
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function test(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $result = $this->webhookService->testSubscription($id, actorUserId: $userId);

            if ($request->wantsJson()) {
                Response::jsonSuccess($result);
                return;
            }

            if ($result['success']) {
                Session::flash('success', "Testaufruf erfolgreich! Zielserver antwortete mit HTTP {$result['http_code']}.");
            } else {
                Session::flash('error', "Testaufruf fehlgeschlagen: " . ($result['error'] ?? 'Unbekannter Fehler') . ($result['http_code'] ? " (HTTP {$result['http_code']})" : ''));
            }
        } catch (NotFoundException $e) {
            if ($request->wantsJson()) {
                Response::jsonError($e->getMessage(), 404);
                return;
            }
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            if ($request->wantsJson()) {
                Response::jsonError($e->getMessage(), 500);
                return;
            }
            Session::flash('error', 'Fehler beim Testaufruf: ' . $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function storeToken(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $name = trim((string) $request->input('name', ''));
        $centerIdRaw = $request->input('default_service_center_id');
        $centerId = !empty($centerIdRaw) ? (int) $centerIdRaw : null;

        try {
            $result = $this->monitoringService->createToken(
                new CreateMonitoringTokenDto(
                    name:                   $name,
                    defaultServiceCenterId: $centerId,
                    isActive:               true,
                ),
                actorUserId: $userId
            );

            Session::flash('success', "Inbound-Monitoring-Token '{$name}' erfolgreich generiert.");
            Session::flash('new_monitoring_token', $result['token']);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler bei der Generierung: ' . $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function toggleToken(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->monitoringService->toggleToken($id, $userId);
            Session::flash('success', 'Status des Monitoring-Tokens geändert.');
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function deleteToken(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->monitoringService->deleteToken($id, $userId);
            Session::flash('success', 'Monitoring-Token erfolgreich gelöscht.');
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function retryQueue(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->webhookService->retryQueueItem($id, $userId);
            Session::flash('success', "Queue-Eintrag #{$id} wurde zur sofortigen Wiederholung vorgemerkt.");
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks?queue_status=queued');
    }
}
