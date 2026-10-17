<?php
declare(strict_types=1);

namespace App\Services\Llm;

use App\Enums\LlmProvider;
use App\Models\LlmConfiguration;
use Throwable;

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

                $response = $this->sendRequest('GET', $tagsUrl, $headers, null, max(1, $timeoutSeconds));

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

            $response = $this->sendRequest('GET', $modelsUrl, $headers, null, max(1, $timeoutSeconds));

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
     * Führt Freitextanalyse gegen das LLM aus.
     * Bei Fehlern, Timeouts oder ungültigem JSON wird graceful degradiert.
     *
     * @return array{intent: ?string, keywords: list<string>}
     */
    public function analyzeIntentAndKeywords(string $query, LlmConfiguration $config): array
    {
        $cleanQuery = trim($query);
        if ($cleanQuery === '' || !$config->isEnabled) {
            return ['intent' => null, 'keywords' => []];
        }

        $baseUrl = rtrim(trim($config->apiUrl), '/');
        $systemPrompt = $config->systemPrompt ?? 'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen und gib JSON im Format {"intent":"incident|service_request","keywords":["tag1","tag2"]} zurück.';

        try {
            if ($config->provider === LlmProvider::OLLAMA) {
                $url = $baseUrl . '/api/chat';
                $payload = json_encode([
                    'model'    => $config->modelName,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user',   'content' => $cleanQuery],
                    ],
                    'stream'   => false,
                    'format'   => 'json',
                    'options'  => [
                        'temperature' => $config->temperature,
                    ],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

                $headers = ['Content-Type: application/json', 'Accept: application/json'];
                if ($config->apiKey !== null && $config->apiKey !== '') {
                    $headers[] = 'Authorization: Bearer ' . $config->apiKey;
                }

                $res = $this->sendRequest('POST', $url, $headers, $payload, max(1, $config->timeoutSeconds));

                if ($res['code'] !== 200 || $res['error'] !== null) {
                    error_log("[ServiceAnker LLM] Ollama call failed (HTTP {$res['code']}): " . ($res['error'] ?? 'non-200'));
                    return ['intent' => null, 'keywords' => []];
                }

                $json = json_decode($res['body'], true);
                $content = $json['message']['content'] ?? '';

                return $this->parseJsonResponse((string) $content);
            }

            // OpenAI compatible: POST /v1/chat/completions
            $url = $baseUrl . (str_ends_with($baseUrl, '/v1') ? '/chat/completions' : '/v1/chat/completions');
            $payload = json_encode([
                'model'       => $config->modelName,
                'messages'    => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user',   'content' => $cleanQuery],
                ],
                'temperature' => $config->temperature,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            $headers = ['Content-Type: application/json', 'Accept: application/json'];
            if ($config->apiKey !== null && $config->apiKey !== '') {
                $headers[] = 'Authorization: Bearer ' . $config->apiKey;
            }

            $res = $this->sendRequest('POST', $url, $headers, $payload, max(1, $config->timeoutSeconds));

            if ($res['code'] !== 200 || $res['error'] !== null) {
                error_log("[ServiceAnker LLM] OpenAI compatible call failed (HTTP {$res['code']}): " . ($res['error'] ?? 'non-200'));
                return ['intent' => null, 'keywords' => []];
            }

            $json = json_decode($res['body'], true);
            $content = $json['choices'][0]['message']['content'] ?? '';

            return $this->parseJsonResponse((string) $content);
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
        $text = trim($rawContent);
        if ($text === '') {
            return ['intent' => null, 'keywords' => []];
        }

        // Markdown-Code-Fences entfernen falls vom LLM mitgeliefert (```json ... ```)
        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/s', $text, $matches)) {
            $text = trim($matches[1]);
        } elseif (preg_match('/\{.*?\}/s', $text, $matches)) {
            $text = trim($matches[0]);
        }

        $decoded = json_decode($text, true);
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
        int $timeoutSeconds
    ): array {
        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($method, $url, $headers, $payload, $timeoutSeconds);
        }

        if (!function_exists('curl_init')) {
            // Fallback via file_get_contents wenn kein curl vorhanden
            $opts = [
                'http' => [
                    'method'        => $method,
                    'header'        => implode("\r\n", $headers),
                    'content'       => $payload,
                    'timeout'       => $timeoutSeconds,
                    'ignore_errors' => true,
                ],
            ];
            $ctx = stream_context_create($opts);
            $body = @file_get_contents($url, false, $ctx);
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
