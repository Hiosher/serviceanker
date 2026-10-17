<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\LlmConfigurationService;
use Throwable;

final readonly class LlmApiController
{
    public function __construct(
        private LlmConfigurationService $configService,
    ) {}

    public function testConnection(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $result = $this->configService->testConnection($userId);

            if ($result['success']) {
                Response::jsonSuccess([
                    'status'  => $result['status'],
                    'message' => $result['message'],
                ]);
            } else {
                Response::jsonError($result['message'], 400, [
                    'status' => $result['status'],
                ]);
            }
        } catch (Throwable $e) {
            Response::jsonError('Verbindungstest fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }
}
