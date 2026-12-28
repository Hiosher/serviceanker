<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use App\DTOs\MonitoringAlertDto;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Services\MonitoringIngestService;
use Throwable;

/**
 * REST-API-Endpunkt für Inbound-Monitoring-Alarmierungen (F-011).
 * Unterstützt z. B. Zabbix, Checkmk, Prometheus Alertmanager, Grafana.
 * Authentifizierung erfolgt per API-Key via Header X-API-Key oder Authorization: Bearer <token>.
 */
final readonly class MonitoringAlertApiController
{
    public function __construct(
        private MonitoringIngestService $monitoringService,
    ) {}

    public function handle(Request $request): void
    {
        $rate = RateLimiter::attempt('monitoring_alert_ingest', $request->ip(), maxAttempts: 60, windowSeconds: 60, failClosed: true);
        if (!$rate['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . (string) $rate['retry_after']);
            }
            Response::jsonError(Translator::trans('auth.controller.rate_limit_exceeded'), 429);
            return;
        }

        // API-Schlüssel ausschließlich über HTTP-Header akzeptieren (kein URL-Query-Leak in Access-Logs, MED-14)
        $rawKey = $request->header('X-API-Key')
            ?? $request->header('Authorization')
            ?? '';

        try {
            $token = $this->monitoringService->authenticateToken((string) $rawKey);

            $alertId = (string) ($request->input('alert_id')
                ?? $request->input('event_id')
                ?? $request->input('fingerprint')
                ?? $request->input('id', ''));

            $title = (string) ($request->input('title')
                ?? $request->input('alarm_name')
                ?? $request->input('summary')
                ?? $request->input('name', ''));

            $description = (string) ($request->input('description')
                ?? $request->input('message')
                ?? $request->input('details', ''));

            $severity = (string) ($request->input('severity')
                ?? $request->input('priority')
                ?? 'critical');

            $host = $request->input('host') ?? $request->input('hostname') ?? $request->input('ci_number');
            $ipAddress = $request->input('ip_address') ?? $request->input('ip');
            $scIdRaw = $request->input('service_center_id');
            $serviceCenterId = !empty($scIdRaw) ? (int) $scIdRaw : null;
            $status = (string) ($request->input('status') ?? 'problem');

            $dto = new MonitoringAlertDto(
                alertId:         $alertId,
                title:           $title,
                description:     $description,
                severity:        $severity,
                host:            $host !== null ? (string) $host : null,
                ipAddress:       $ipAddress !== null ? (string) $ipAddress : null,
                serviceCenterId: $serviceCenterId,
                status:          $status,
                rawPayload:      $request->all(),
            );

            $result = $this->monitoringService->ingest($dto, $token);
            $statusCode = ($result['action'] === 'created') ? 201 : 200;

            Response::jsonSuccess($result, $statusCode);
        } catch (AuthorizationException $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : 403;
            Response::jsonError($e->getMessage(), $code);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422, $e->getErrors());
        } catch (Throwable) {
            Response::jsonError(Translator::trans('admin.services.api.monitoring_internal_err'), 500);
        }
    }
}
