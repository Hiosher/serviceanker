<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\UpdateLlmConfigDto;
use App\Enums\LlmProvider;
use App\Exceptions\ValidationException;
use App\Services\LlmConfigurationService;
use App\Services\TicketDeflectionService;
use Throwable;

final readonly class LlmController
{
    public function __construct(
        private LlmConfigurationService $configService,
        private TicketDeflectionService $deflectionService,
    ) {}

    public function index(Request $request): void
    {
        $config = $this->configService->getConfig();
        $stats = $this->deflectionService->getStats();

        View::render('admin/llm/index', [
            'pageTitle' => 'Smart Search & LLM / KI-Konfiguration – ServiceAnker ITSM',
            'config'    => $config,
            'stats'     => $stats,
            'providers' => LlmProvider::cases(),
        ]);
    }

    public function update(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $providerRaw = (string) $request->input('provider', LlmProvider::OLLAMA->value);
            $provider = LlmProvider::tryFrom($providerRaw) ?? LlmProvider::OLLAMA;

            $dto = new UpdateLlmConfigDto(
                isEnabled:      !empty($request->input('is_enabled')),
                provider:       $provider,
                apiUrl:         trim((string) $request->input('api_url', 'http://localhost:11434')),
                modelName:      trim((string) $request->input('model_name', 'llama3.2')),
                apiKey:         trim((string) $request->input('api_key', '')) ?: null,
                timeoutSeconds: max(1, min(30, (int) $request->input('timeout_seconds', 2))),
                temperature:    max(0.0, min(2.0, (float) $request->input('temperature', 0.10))),
                systemPrompt:   trim((string) $request->input('system_prompt', '')) ?: null,
            );

            $this->configService->updateConfig(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', 'LLM-Konfiguration für Smart Search erfolgreich gespeichert.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern der LLM-Konfiguration: ' . $e->getMessage());
        }

        Response::redirect('/admin/llm');
    }
}
