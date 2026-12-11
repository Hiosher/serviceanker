<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\TablePreferencesDto;
use App\Exceptions\ValidationException;
use App\Services\ServiceCenterService;
use App\Services\UserUiPreferenceService;
use Throwable;

/**
 * JSON-API-Endpunkte zum Speichern und Zurücksetzen persönlicher Tabellen-Präferenzen
 * (Spaltensichtbarkeit & -reihenfolge, F-076).
 */
final readonly class UserUiPreferenceApiController
{
    public function __construct(
        private UserUiPreferenceService $uiPreferenceService,
        private ?ServiceCenterService $serviceCenterService = null,
    ) {}

    public function saveTable(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('portal.messages.unauthenticated'), 401);
            return;
        }

        $tableKey = trim((string) ($request->param('tableKey') ?? ''));
        $rawOrder = $request->input('order', []);
        $rawVisible = $request->input('visible', []);

        if (!is_array($rawOrder) || !is_array($rawVisible)) {
            Response::jsonError(Translator::trans('tickets.messages.columns_invalid_payload'), 422);
            return;
        }

        $order = array_values(array_filter(array_map(static fn($v): string => is_scalar($v) ? trim((string) $v) : '', $rawOrder), static fn(string $v): bool => $v !== ''));
        $visible = array_values(array_filter(array_map(static fn($v): string => is_scalar($v) ? trim((string) $v) : '', $rawVisible), static fn(string $v): bool => $v !== ''));

        try {
            $context = $this->resolveContext($userId, $tableKey);
            $saved = $this->uiPreferenceService->saveTablePreferences(
                $userId,
                new TablePreferencesDto($tableKey, $order, $visible),
                $context,
            );

            Response::jsonSuccess([
                'preferences' => $saved->toArray(),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable) {
            Response::jsonError(Translator::trans('tickets.messages.columns_save_error'), 500);
        }
    }

    public function resetTable(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('portal.messages.unauthenticated'), 401);
            return;
        }

        $tableKey = trim((string) ($request->param('tableKey') ?? ''));

        try {
            $context = $this->resolveContext($userId, $tableKey);
            $defaults = $this->uiPreferenceService->resetTablePreferences($userId, $tableKey, $context);

            Response::jsonSuccess([
                'preferences' => $defaults->toArray(),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable) {
            Response::jsonError(Translator::trans('tickets.messages.columns_save_error'), 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveContext(int $userId, string $tableKey): array
    {
        if ($tableKey !== UserUiPreferenceService::TABLE_TICKETS || $this->serviceCenterService === null) {
            return [];
        }

        $roleSlug = (string) Session::get('role_slug', '');
        $baseRole = (string) Session::get('base_role', '');
        $hasGlobalCenterView = Session::hasPermission('service_center.view_all')
            || in_array($baseRole, ['admin', 'revisor'], true)
            || in_array($roleSlug, ['admin', 'revisor'], true);

        $userCenters = $hasGlobalCenterView
            ? $this->serviceCenterService->listActiveCenters()
            : $this->serviceCenterService->getCentersForUser($userId);

        return [
            'has_multiple_centers' => count($userCenters) > 1,
        ];
    }
}
