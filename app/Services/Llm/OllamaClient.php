<?php
declare(strict_types=1);

namespace App\Services\Llm;

use App\Core\Translator;
use App\DTOs\AiModelDto;
use App\DTOs\AiTaskExecutionResultDto;
use App\Enums\LlmProvider;
use App\Models\LlmConfiguration;
use Throwable;

/**
 * HTTP-Client für lokale Ollama-Instanzen und OpenAI-kompatible LLM-Endpunkte (F-017 / F-025 / F-046).
 *
 * KI- & Sicherheits-Leitplanken (`docs/ai_guidelines.md`):
 * - Leitplanke 3 (On-Premise / Ollama-First): Primäre Anbindung an lokale/selbstgehostete LLM-Instanzen.
 * - Leitplanke 4 (Prompt-Injection-Schutz): Kapselt freie Benutzersucheingaben in `<user_search_query>`-XML-Delimitern.
 * - Leitplanke 5 (Resilienz & Timeouts): Erzwingt strikte Verbindungs-/Ausführungs-Timeouts und degradiert bei
 *   Netzwerk-, Timeout- oder JSON-Fehlern unterbrechungsfrei (Graceful Degradation ohne Request-Abbruch).
 */
final class OllamaClient
{
    /** @var (callable(string, string, array<string, string>, ?string, int): array{code: int, body: string, error: ?string})|null */
    private $httpTransport = null;

    /**
     * @param (callable(string, string, array<string, string>, ?string, int): array{code: int, body: string, error: ?string})|null $httpTransport
     */
    public function __construct(?callable $httpTransport = null)
    {
        $this->httpTransport = $httpTransport;
    }

    // =========================================================================
    // 1. VERBINDUNGSTEST, MODELLABFRAGE & GENERISCHE PROMPT-AUSFÜHRUNG
    // =========================================================================

    /**
     * Pingt den LLM-Provider an und prüft Verfügbarkeit und Modell.
     *
     * @return array{success: bool, status: string, message: string}
     */
    public function testConnection(
        string $apiUrl,
        string $modelName,
        ?string $apiKey = null,
        int $timeoutSeconds = 2,
        LlmProvider $provider = LlmProvider::OLLAMA
    ): array {
        $baseUrl = rtrim(trim($apiUrl), '/');
        if ($baseUrl === '') {
            return [
                'success' => false,
                'status'  => 'connection_failed',
                'message' => 'Die API-URL darf nicht leer sein.',
            ];
        }

        try {
            if ($provider === LlmProvider::OLLAMA) {
                // Ollama: GET /api/tags listet installierte Modelle
                $tagsUrl = $baseUrl . '/api/tags';
                $headers = ['Accept: application/json'];
                if ($apiKey !== null && $apiKey !== '') {
                    $headers[] = 'Authorization: Bearer ' . $apiKey;
                }

                $response = $this->sendRequest('GET', $tagsUrl, $headers, null, max(1, $timeoutSeconds), true);

                if ($response['error'] !== null || $response['code'] === 0) {
                    $err = $response['error'] ?? 'Verbindung verweigert oder Timeout';
                    return [
                        'success' => false,
                        'status'  => str_contains(strtolower((string) $err), 'timed out') ? 'timeout' : 'connection_failed',
                        'message' => "Verbindung zu Ollama fehlgeschlagen: {$err}",
                    ];
                }

                if ($response['code'] !== 200) {
                    return [
                        'success' => false,
                        'status'  => 'connection_failed',
                        'message' => "Ollama antwortete mit HTTP-Status {$response['code']}.",
                    ];
                }

                $data = json_decode($response['body'], true);
                if (!is_array($data) || !isset($data['models']) || !is_array($data['models'])) {
                    return [
                        'success' => false,
                        'status'  => 'connection_failed',
                        'message' => 'Ungültiges Antwortformat von Ollama /api/tags.',
                    ];
                }

                $availableModels = [];
                $modelFound = false;
                $cleanTarget = strtolower(trim($modelName));

                foreach ($data['models'] as $m) {
                    $mName = (string) ($m['name'] ?? $m['model'] ?? '');
                    if ($mName !== '') {
                        $availableModels[] = $mName;
                        $lowerM = strtolower($mName);
                        // Exakt oder mit :latest
                        if ($lowerM === $cleanTarget || $lowerM === ($cleanTarget . ':latest') || explode(':', $lowerM)[0] === $cleanTarget) {
                            $modelFound = true;
                        }
                    }
                }

                if (!$modelFound) {
                    $list = !empty($availableModels) ? implode(', ', $availableModels) : 'keine';
                    return [
                        'success' => false,
                        'status'  => 'model_not_found',
                        'message' => "Modell '{$modelName}' nicht gefunden. Verfügbare Modelle: {$list}.",
                    ];
                }

                return [
                    'success' => true,
                    'status'  => 'success',
                    'message' => "Verbindung zu Ollama erfolgreich. Modell '{$modelName}' ist einsatzbereit.",
                ];
            }

            // OpenAI kompatibler Endpunkt: GET /models
            $modelsUrl = $baseUrl . (str_ends_with($baseUrl, '/v1') ? '/models' : '/v1/models');
            $headers = ['Accept: application/json'];
            if ($apiKey !== null && $apiKey !== '') {
                $headers[] = 'Authorization: Bearer ' . $apiKey;
            }

            $response = $this->sendRequest('GET', $modelsUrl, $headers, null, max(1, $timeoutSeconds), $provider === LlmProvider::OLLAMA);

            if ($response['error'] !== null || $response['code'] === 0) {
                return [
                    'success' => false,
                    'status'  => 'connection_failed',
                    'message' => 'Verbindung zur OpenAI-kompatiblen API fehlgeschlagen: ' . ($response['error'] ?? 'Fehler'),
                ];
            }

            if ($response['code'] >= 200 && $response['code'] < 300) {
                return [
                    'success' => true,
                    'status'  => 'success',
                    'message' => "Verbindung erfolgreich hergestellt (HTTP {$response['code']}).",
                ];
            }

            return [
                'success' => false,
                'status'  => 'connection_failed',
                'message' => "API antwortete mit HTTP {$response['code']}: " . substr($response['body'], 0, 120),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'status'  => 'connection_failed',
                'message' => 'Ausnahmefehler beim Verbindungstest: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Ruft die Liste der verfügbaren Modelle vom LLM-Provider ab.
     *
     * @return list<AiModelDto>
     */
    public function listAvailableModels(
        string $apiUrl,
        ?string $apiKey = null,
        int $timeoutSeconds = 3,
        LlmProvider $provider = LlmProvider::OLLAMA
    ): array {
        $baseUrl = rtrim(trim($apiUrl), '/');
        if ($baseUrl === '') {
            return [];
        }

        try {
            if ($provider === LlmProvider::OLLAMA) {
                $url = $baseUrl . '/api/tags';
                $headers = ['Accept: application/json'];
                if ($apiKey !== null && $apiKey !== '') {
                    $headers[] = 'Authorization: Bearer ' . $apiKey;
                }

                $res = $this->sendRequest('GET', $url, $headers, null, max(1, $timeoutSeconds), true);
                if ($res['code'] !== 200 || $res['error'] !== null) {
                    return [];
                }

                $data = json_decode($res['body'], true);
                if (!is_array($data) || !isset($data['models']) || !is_array($data['models'])) {
                    return [];
                }

                $models = [];
                foreach ($data['models'] as $m) {
                    $name = (string) ($m['name'] ?? $m['model'] ?? '');
                    if ($name === '') {
                        continue;
                    }
                    $size = null;
                    if (isset($m['size']) && is_numeric($m['size'])) {
                        $bytes = (float) $m['size'];
                        if ($bytes >= 1073741824) {
                            $size = number_format($bytes / 1073741824, 1) . ' GB';
                        } elseif ($bytes >= 1048576) {
                            $size = number_format($bytes / 1048576, 1) . ' MB';
                        }
                    }
                    $modified = isset($m['modified_at']) ? (string) $m['modified_at'] : null;
                    $models[] = new AiModelDto($name, $size, $modified);
                }
                return $models;
            }

            // OpenAI compatible
            $modelsUrl = $baseUrl . (str_ends_with($baseUrl, '/v1') ? '/models' : '/v1/models');
            $headers = ['Accept: application/json'];
            if ($apiKey !== null && $apiKey !== '') {
                $headers[] = 'Authorization: Bearer ' . $apiKey;
            }

            $res = $this->sendRequest('GET', $modelsUrl, $headers, null, max(1, $timeoutSeconds), $provider === LlmProvider::OLLAMA);
            if ($res['code'] !== 200 || $res['error'] !== null) {
                return [];
            }

            $data = json_decode($res['body'], true);
            if (!is_array($data) || !isset($data['data']) || !is_array($data['data'])) {
                return [];
            }

            $models = [];
            foreach ($data['data'] as $m) {
                $id = (string) ($m['id'] ?? '');
                if ($id !== '') {
                    $models[] = new AiModelDto($id);
                }
            }
            return $models;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Führt einen anpassbaren Task-Prompt gegen das LLM aus.
     */
    public function executePrompt(
        string $apiUrl,
        string $modelName,
        string $systemPrompt,
        string $userPrompt,
        float $temperature = 0.2,
        int $maxTokens = 500,
        int $timeoutSeconds = 5,
        ?string $apiKey = null,
        LlmProvider $provider = LlmProvider::OLLAMA,
        bool $jsonFormat = false
    ): AiTaskExecutionResultDto {
        $startTime = microtime(true);
        $baseUrl = rtrim(trim($apiUrl), '/');
        if ($baseUrl === '') {
            return new AiTaskExecutionResultDto(
                success: false,
                textResult: null,
                structuredData: null,
                modelUsed: $modelName,
                durationMs: 0,
                error: 'Die API-Adresse darf nicht leer sein.'
            );
        }

        try {
            $headers = ['Content-Type: application/json', 'Accept: application/json'];
            if ($apiKey !== null && $apiKey !== '') {
                $headers[] = 'Authorization: Bearer ' . $apiKey;
            }

            if ($provider === LlmProvider::OLLAMA) {
                $url = $baseUrl . '/api/chat';
                $payloadArray = [
                    'model'    => $modelName,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user',   'content' => $userPrompt],
                    ],
                    'stream'   => false,
                    'options'  => [
                        'temperature' => $temperature,
                        'num_predict' => $maxTokens,
                    ],
                ];
                if ($jsonFormat) {
                    $payloadArray['format'] = 'json';
                }

                $res = $this->sendRequest('POST', $url, $headers, json_encode($payloadArray, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), max(1, $timeoutSeconds), true);
                $durationMs = (int) round((microtime(true) - $startTime) * 1000);

                if ($res['error'] !== null || $res['code'] !== 200) {
                    $errorMsg = $res['error'];
                    if ($errorMsg === null && $res['body'] !== '') {
                        $parsed = json_decode($res['body'], true);
                        if (is_array($parsed) && isset($parsed['error'])) {
                            $errorMsg = is_string($parsed['error']) ? $parsed['error'] : ($parsed['error']['message'] ?? json_encode($parsed['error']));
                        }
                    }
                    return new AiTaskExecutionResultDto(
                        success: false,
                        textResult: null,
                        structuredData: null,
                        modelUsed: $modelName,
                        durationMs: $durationMs,
                        error: $errorMsg ?? "HTTP {$res['code']}"
                    );
                }

                $data = json_decode($res['body'], true);
                if (!is_array($data)) {
                    return new AiTaskExecutionResultDto(
                        success: false,
                        textResult: null,
                        structuredData: null,
                        modelUsed: $modelName,
                        durationMs: $durationMs,
                        error: Translator::trans('ai.errors.invalid_llm_response')
                    );
                }

                $rawContent = isset($data['message']['content']) && is_string($data['message']['content'])
                    ? $data['message']['content']
                    : '';
                $content = AiPromptSanitizer::stripThinkingBlocks($rawContent);

                if ($content === '') {
                    $hasThinking = (isset($data['message']['thinking']) && is_string($data['message']['thinking']) && trim($data['message']['thinking']) !== '')
                        || preg_match('/<(?:think|thinking|reasoning)\b/i', $rawContent) === 1;
                    $doneReason = (string) ($data['done_reason'] ?? '');
                    return new AiTaskExecutionResultDto(
                        success: false,
                        textResult: null,
                        structuredData: null,
                        modelUsed: $modelName,
                        durationMs: $durationMs,
                        error: ($hasThinking && $doneReason === 'length')
                            ? Translator::trans('ai.errors.thinking_token_limit')
                            : Translator::trans('ai.errors.no_llm_response')
                    );
                }

                $structured = $jsonFormat ? AiPromptSanitizer::extractJsonObject($rawContent) : null;

                return new AiTaskExecutionResultDto(
                    success: true,
                    textResult: $content,
                    structuredData: $structured,
                    modelUsed: $modelName,
                    durationMs: $durationMs,
                );
            }

            // OpenAI compatible
            $url = $baseUrl . (str_ends_with($baseUrl, '/v1') ? '/chat/completions' : '/v1/chat/completions');
            $payloadArray = [
                'model'       => $modelName,
                'messages'    => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user',   'content' => $userPrompt],
                ],
                'temperature' => $temperature,
                'max_tokens'  => $maxTokens,
            ];
            if ($jsonFormat) {
                $payloadArray['response_format'] = ['type' => 'json_object'];
            }

            $res = $this->sendRequest('POST', $url, $headers, json_encode($payloadArray, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), max(1, $timeoutSeconds), $provider === LlmProvider::OLLAMA);
            $durationMs = (int) round((microtime(true) - $startTime) * 1000);

            if ($res['error'] !== null || $res['code'] !== 200) {
                $errorMsg = $res['error'];
                if ($errorMsg === null && $res['body'] !== '') {
                    $parsed = json_decode($res['body'], true);
                    if (is_array($parsed) && isset($parsed['error'])) {
                        $errorMsg = is_string($parsed['error']) ? $parsed['error'] : ($parsed['error']['message'] ?? json_encode($parsed['error']));
                    }
                }
                return new AiTaskExecutionResultDto(
                    success: false,
                    textResult: null,
                    structuredData: null,
                    modelUsed: $modelName,
                    durationMs: $durationMs,
                    error: $errorMsg ?? "HTTP {$res['code']}"
                );
            }

            $data = json_decode($res['body'], true);
            if (!is_array($data)) {
                return new AiTaskExecutionResultDto(
                    success: false,
                    textResult: null,
                    structuredData: null,
                    modelUsed: $modelName,
                    durationMs: $durationMs,
                    error: Translator::trans('ai.errors.invalid_llm_response')
                );
            }

            $choice = is_array($data['choices'][0] ?? null) ? $data['choices'][0] : [];
            $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
            $rawContent = isset($message['content']) && is_string($message['content']) ? $message['content'] : '';
            $content = AiPromptSanitizer::stripThinkingBlocks($rawContent);

            if ($content === '') {
                $hasReasoning = (isset($message['reasoning']) && is_string($message['reasoning']) && trim($message['reasoning']) !== '')
                    || (isset($message['reasoning_content']) && is_string($message['reasoning_content']) && trim($message['reasoning_content']) !== '')
                    || preg_match('/<(?:think|thinking|reasoning)\b/i', $rawContent) === 1;
                $finishReason = (string) ($choice['finish_reason'] ?? '');
                return new AiTaskExecutionResultDto(
                    success: false,
                    textResult: null,
                    structuredData: null,
                    modelUsed: $modelName,
                    durationMs: $durationMs,
                    error: ($hasReasoning && $finishReason === 'length')
                        ? Translator::trans('ai.errors.thinking_token_limit')
                        : Translator::trans('ai.errors.no_llm_response')
                );
            }

            $structured = $jsonFormat ? AiPromptSanitizer::extractJsonObject($rawContent) : null;

            return new AiTaskExecutionResultDto(
                success: true,
                textResult: $content,
                structuredData: $structured,
                modelUsed: $modelName,
                durationMs: $durationMs,
            );
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startTime) * 1000);
            return new AiTaskExecutionResultDto(
                success: false,
                textResult: null,
                structuredData: null,
                modelUsed: $modelName,
                durationMs: $durationMs,
                error: $e->getMessage()
            );
        }
    }

    // =========================================================================
    // 2. FREITEXT-KLASSIFIKATION, JSON-PARSING & HTTP-TRANSPORT
    // =========================================================================

    /**
     * Führt Freitextanalyse gegen das LLM aus.
     * Bei Fehlern, Timeouts oder ungültigem JSON wird graceful degradiert.
     *
     * @return array{intent: ?string, keywords: list<string>}
     */
    public function analyzeIntentAndKeywords(string $query, LlmConfiguration $config, int $maxTokens = 200): array
    {
        $cleanQuery = trim($query);
        if ($cleanQuery === '' || !$config->isEnabled) {
            return ['intent' => null, 'keywords' => []];
        }

        $baseUrl = rtrim(trim($config->apiUrl), '/');
        $systemPrompt = $config->systemPrompt ?? 'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen und gib JSON im Format {"intent":"incident|service_request","keywords":["tag1","tag2"]} zurück.';

        // Leitplanke 2 & 4: Bei externen Providern PII maskieren; XML-Tags immer neutralisieren
        $sanitizedQuery = AiPromptSanitizer::sanitizeUntrustedInput(
            text:            $cleanQuery,
            maskPii:         $config->provider !== LlmProvider::OLLAMA,
            stripAllXmlTags: true,
        );
        $isolatedUserPrompt = "<user_search_query>\n" . $sanitizedQuery . "\n</user_search_query>";
        $effectiveMaxTokens = max(50, $maxTokens);

        try {
            if ($config->provider === LlmProvider::OLLAMA) {
                $url = $baseUrl . '/api/chat';
                $payload = json_encode([
                    'model'    => $config->modelName,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user',   'content' => $isolatedUserPrompt],
                    ],
                    'stream'   => false,
                    'format'   => 'json',
                    'options'  => [
                        'temperature' => $config->temperature,
                        'num_predict' => $effectiveMaxTokens,
                    ],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

                $headers = ['Content-Type: application/json', 'Accept: application/json'];
                if ($config->apiKey !== null && $config->apiKey !== '') {
                    $headers[] = 'Authorization: Bearer ' . $config->apiKey;
                }

                $res = $this->sendRequest('POST', $url, $headers, $payload, max(1, $config->timeoutSeconds), true);

                if ($res['code'] !== 200 || $res['error'] !== null) {
                    error_log("[ServiceAnker LLM] Ollama call failed (HTTP {$res['code']}): " . ($res['error'] ?? 'non-200'));
                    return ['intent' => null, 'keywords' => []];
                }

                $json = json_decode($res['body'], true);
                $content = is_array($json) && is_string($json['message']['content'] ?? null) ? $json['message']['content'] : '';

                return $this->parseJsonResponse($content);
            }

            // OpenAI compatible: POST /v1/chat/completions
            $url = $baseUrl . (str_ends_with($baseUrl, '/v1') ? '/chat/completions' : '/v1/chat/completions');
            $payload = json_encode([
                'model'           => $config->modelName,
                'messages'        => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user',   'content' => $isolatedUserPrompt],
                ],
                'temperature'     => $config->temperature,
                'max_tokens'      => $effectiveMaxTokens,
                'response_format' => ['type' => 'json_object'],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            $headers = ['Content-Type: application/json', 'Accept: application/json'];
            if ($config->apiKey !== null && $config->apiKey !== '') {
                $headers[] = 'Authorization: Bearer ' . $config->apiKey;
            }

            $res = $this->sendRequest('POST', $url, $headers, $payload, max(1, $config->timeoutSeconds), $config->provider === LlmProvider::OLLAMA);

            if ($res['code'] !== 200 || $res['error'] !== null) {
                error_log("[ServiceAnker LLM] OpenAI compatible call failed (HTTP {$res['code']}): " . ($res['error'] ?? 'non-200'));
                return ['intent' => null, 'keywords' => []];
            }

            $json = json_decode($res['body'], true);
            $content = is_array($json) && is_string($json['choices'][0]['message']['content'] ?? null)
                ? $json['choices'][0]['message']['content']
                : '';

            return $this->parseJsonResponse($content);
        } catch (Throwable $e) {
            // Graceful degradation gemäß Spezifikation: niemals den Anwender-Request crashen lassen
            error_log('[ServiceAnker LLM] Exception during analyze: ' . $e->getMessage());
            return ['intent' => null, 'keywords' => []];
        }
    }

    /**
     * Parst die rohe Textantwort des LLM auf intent und keywords.
     *
     * @return array{intent: ?string, keywords: list<string>}
     */
    public function parseJsonResponse(string $rawContent): array
    {
        $decoded = AiPromptSanitizer::extractJsonObject($rawContent);
        if (!is_array($decoded)) {
            return ['intent' => null, 'keywords' => []];
        }

        $intent = null;
        if (isset($decoded['intent']) && is_string($decoded['intent'])) {
            $candidate = strtolower(trim($decoded['intent']));
            if (in_array($candidate, ['incident', 'service_request'], true)) {
                $intent = $candidate;
            }
        }

        $keywords = [];
        if (isset($decoded['keywords']) && is_array($decoded['keywords'])) {
            foreach ($decoded['keywords'] as $kw) {
                if (is_string($kw)) {
                    $cleaned = function_exists('mb_strtolower') ? mb_strtolower(trim($kw)) : strtolower(trim($kw));
                    $len = function_exists('mb_strlen') ? mb_strlen($cleaned) : strlen($cleaned);
                    if ($len >= 2 && !in_array($cleaned, $keywords, true)) {
                        $keywords[] = $cleaned;
                    }
                }
            }
        }

        return [
            'intent'   => $intent,
            'keywords' => $keywords,
        ];
    }

    /**
     * Führt den HTTP-Aufruf durch (entweder via injizierten Mock-Transport oder cURL).
     *
     * @param list<string> $headers
     * @return array{code: int, body: string, error: ?string}
     */
    private function sendRequest(
        string $method,
        string $url,
        array $headers,
        ?string $payload,
        int $timeoutSeconds,
        bool $allowPrivate = false,
    ): array {
        if ($this->httpTransport !== null) {
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($url, allowPrivate: $allowPrivate, resolveDns: false, contextLabel: 'LLM API-URL');
            return ($this->httpTransport)($method, $url, $headers, $payload, $timeoutSeconds);
        }

        $validatedUrl = \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($url, allowPrivate: $allowPrivate, resolveDns: true, contextLabel: 'LLM API-URL');

        if (!function_exists('curl_init')) {
            // Fallback via file_get_contents wenn kein curl vorhanden (ohne Redirects wegen SSRF-Schutz)
            $opts = [
                'http' => [
                    'method'          => $method,
                    'header'          => implode("\r\n", $headers),
                    'content'         => $payload,
                    'timeout'         => $timeoutSeconds,
                    'ignore_errors'   => true,
                    'follow_location' => 0,
                    'max_redirects'   => 0,
                ],
                'ssl' => [
                    'verify_peer'      => true,
                    'verify_peer_name' => true,
                ],
            ];
            $ctx = stream_context_create($opts);
            $body = @file_get_contents($url, false, $ctx, 0, 2 * 1024 * 1024);
            $code = 0;
            if (isset($http_response_header) && isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $http_response_header[0], $m)) {
                $code = (int) $m[1];
            }
            return [
                'code'  => $code,
                'body'  => is_string($body) ? $body : '',
                'error' => $body === false ? 'Stream connection failed' : null,
            ];
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSeconds);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(2, $timeoutSeconds));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        \App\Core\UrlSafetyValidator::applyCurlOptions($ch, $validatedUrl['host'], $validatedUrl['port'], $validatedUrl['resolved_ips']);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($payload !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }
        } elseif ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        }

        $body = curl_exec($ch);
        $errNo = curl_errno($ch);
        $errMsg = $errNo !== 0 ? curl_error($ch) : null;
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'code'  => $httpCode,
            'body'  => is_string($body) ? $body : '',
            'error' => $errMsg,
        ];
    }
}
