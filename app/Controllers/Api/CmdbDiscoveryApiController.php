<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Services\CmdbDiscoveryService;
use Throwable;

/**
 * REST API Endpunkt für automatisierte Discovery- & Ingest-Scanner (F-010).
 * Unterstützt z.B. Lansweeper, Intune, OCS Inventory.
 * Authentifizierung erfolgt per API-Key via Header X-API-Key oder Authorization: Bearer <key>.
 */
final readonly class CmdbDiscoveryApiController
{
    public function __construct(
        private CmdbDiscoveryService $discoveryService,
    ) {}

    public function ingest(Request $request): void
    {
        // SA-M11 / M-01: Fail-Closed-Rate-Limiting gegen API-Key-Brute-Force und Ingest-DoS
        $rl = RateLimiter::attempt('cmdb_discovery_ingest', $request->ip(), 60, 60, failClosed: true);
        if (!$rl['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . (string) max(1, $rl['retry_after']));
            }
            Response::jsonError('Zu viele Discovery-Anfragen. Bitte warte einen Moment und versuche es erneut.', 429);
            return;
        }

        // API-Schlüssel ausschließlich über HTTP-Header akzeptieren (kein URL-Query-Leak in Access-Logs, MED-14)
        $rawKey = $request->header('X-API-Key')
            ?? $request->header('Authorization')
            ?? '';

        try {
            $apiKey = $this->discoveryService->authenticateApiKey($rawKey);

            $payload = $request->all();
            $result = $this->discoveryService->ingest($payload, $apiKey);

            Response::jsonSuccess($result, 200);
        } catch (AuthorizationException $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : 403;
            Response::jsonError($e->getMessage(), $code);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422, $e->getErrors());
        } catch (Throwable) {
            Response::jsonError(Translator::trans('cmdb.messages.api_discovery_internal_error'), 500);
        }
    }
}
