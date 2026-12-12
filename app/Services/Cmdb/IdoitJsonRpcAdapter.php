<?php
declare(strict_types=1);

namespace App\Services\Cmdb;

use App\Core\Crypto;
use App\DTOs\ConnectionTestResultDto;
use App\DTOs\ExternalAssetDto;
use App\Models\CmdbExternalConnector;
use RuntimeException;
use Throwable;

/**
 * JSON-RPC-2.0-Adapter für die bidirektionale Anbindung einer externen i-doit CMDB (F-045).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Übersetzt i-doit-Objekttypen und CMDB-Status-IDs in die kanonischen ServiceAnker-Typen (`CiType`, `CiStatus`).
 * - Schreibt freigegebene Attributänderungen über `cmdb.category.save` (`C__CATG__GLOBAL`) zurück.
 * - Erzwingt bei direkten cURL-Aufrufen strikte Verbindungs- (5 s) und Ausführungs-Timeouts (15 s).
 */
class IdoitJsonRpcAdapter implements ExternalCmdbAdapterInterface
{
    public function __construct(
        protected CmdbExternalConnector $connector,
        /** @var (callable(string, string, array<string, string>, array<string, mixed>): array<string, mixed>)|null */
        protected $httpTransport = null,
    ) {}

    public function testConnection(): ConnectionTestResultDto
    {
        $start = microtime(true);
        try {
            $response = $this->callRpc('idoit.version', []);
            $ms = (int) round((microtime(true) - $start) * 1000);

            if (isset($response['result']) && is_array($response['result'])) {
                $ver = $response['result']['version'] ?? 'Unbekannt';
                return new ConnectionTestResultDto(
                    success: true,
                    message: "Verbindung zu i-doit erfolgreich hergestellt (Version {$ver}).",
                    responseTimeMs: $ms,
                    version: is_string($ver) ? $ver : null,
                    details: $response['result']
                );
            }

            $errMsg = $response['error']['message'] ?? 'Unerwartetes API-Format';
            return new ConnectionTestResultDto(
                success: false,
                message: "i-doit API-Fehler: {$errMsg}",
                responseTimeMs: $ms
            );
        } catch (Throwable $e) {
            $ms = (int) round((microtime(true) - $start) * 1000);
            return new ConnectionTestResultDto(
                success: false,
                message: "Verbindungsfehler zu {$this->connector->apiUrl}: " . $e->getMessage(),
                responseTimeMs: $ms
            );
        }
    }

    public function fetchAssets(array $criteria = []): array
    {
        $params = [];
        if (!empty($criteria['type'])) {
            $params['filter'] = ['type' => $criteria['type']];
        }

        $response = $this->callRpc('cmdb.objects.read', $params);
        if (!isset($response['result']) || !is_array($response['result'])) {
            return [];
        }

        $assets = [];
        foreach ($response['result'] as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }

            $title = (string) ($row['title'] ?? "i-doit Object #{$id}");
            $typeTitle = (string) ($row['type_title'] ?? 'server');
            $status = (string) ($row['status'] ?? 'operational');

            $mappedType = $this->mapIdoitTypeToCiType($typeTitle);

            $assets[] = new ExternalAssetDto(
                externalId: $id,
                name: $title,
                type: $mappedType,
                status: $this->mapIdoitStatusToCiStatus($status),
                ipAddress: isset($row['ip_address']) ? (string) $row['ip_address'] : null,
                location: isset($row['location']) ? (string) $row['location'] : null,
                assetTag: isset($row['sysid']) ? (string) $row['sysid'] : null,
                ownerEmail: isset($row['contact_mail']) ? (string) $row['contact_mail'] : null,
                externalUrl: $this->buildDeepLink($id),
                attributes: is_array($row) ? $row : [],
                updatedAt: isset($row['updated']) ? (string) $row['updated'] : null,
            );
        }

        return $assets;
    }

    public function fetchAssetDetails(string $externalId): ?ExternalAssetDto
    {
        $response = $this->callRpc('cmdb.object.read', ['id' => (int) $externalId]);
        if (!isset($response['result']) || !is_array($response['result'])) {
            return null;
        }

        $row = $response['result'];
        $title = (string) ($row['title'] ?? "Object #{$externalId}");
        $typeTitle = (string) ($row['type_title'] ?? 'server');

        return new ExternalAssetDto(
            externalId: $externalId,
            name: $title,
            type: $this->mapIdoitTypeToCiType($typeTitle),
            status: $this->mapIdoitStatusToCiStatus((string) ($row['status'] ?? 'operational')),
            ipAddress: isset($row['ip_address']) ? (string) $row['ip_address'] : null,
            location: isset($row['location']) ? (string) $row['location'] : null,
            assetTag: isset($row['sysid']) ? (string) $row['sysid'] : null,
            ownerEmail: isset($row['contact_mail']) ? (string) $row['contact_mail'] : null,
            externalUrl: $this->buildDeepLink($externalId),
            attributes: $row,
            updatedAt: isset($row['updated']) ? (string) $row['updated'] : null,
        );
    }

    public function pushAttributeChanges(string $externalId, array $attributes): bool
    {
        $idoitData = [];

        if (isset($attributes['name'])) {
            $idoitData['title'] = $attributes['name'];
        }
        if (isset($attributes['status'])) {
            $idoitData['status'] = $this->mapCiStatusToIdoitStatus((string) $attributes['status']);
        }
        if (isset($attributes['description'])) {
            $idoitData['description'] = $attributes['description'];
        }

        $params = [
            'objID'    => (int) $externalId,
            'category' => 'C__CATG__GLOBAL',
            'data'     => $idoitData,
        ];

        $res = $this->callRpc('cmdb.category.save', $params);

        return isset($res['result']) && !empty($res['result']);
    }

    public function buildDeepLink(string $externalId): string
    {
        $baseUrl = rtrim($this->connector->apiUrl, '/');
        // Falls apiUrl auf src/jsonrpc.php endet, zur Web-Oberfläche kürzen
        if (str_ends_with($baseUrl, '/src/jsonrpc.php')) {
            $baseUrl = substr($baseUrl, 0, -strlen('/src/jsonrpc.php'));
        }

        return "{$baseUrl}/?objID=" . urlencode($externalId);
    }

    /**
     * Führt einen JSON-RPC Aufruf aus.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function callRpc(string $method, array $params): array
    {
        $apiKey = $this->resolveApiKey();
        $payload = [
            'jsonrpc' => '2.0',
            'method'  => $method,
            'params'  => array_merge(['apikey' => $apiKey], $params),
            'id'      => 1,
        ];

        if ($this->httpTransport !== null) {
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($this->connector->apiUrl, allowPrivate: false, resolveDns: false, contextLabel: 'External-CMDB API-URL');
            $fn = $this->httpTransport;
            return $fn('POST', $this->connector->apiUrl, [
                'Content-Type: application/json',
                'X-RPC-Auth-API-Key: ' . $apiKey,
            ], $payload);
        }

        $validatedUrl = \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($this->connector->apiUrl, allowPrivate: false, resolveDns: true, contextLabel: 'External-CMDB API-URL', requireDnsResolution: true);

        $ch = curl_init($this->connector->apiUrl);
        if ($ch === false) {
            throw new RuntimeException('cURL konnte nicht initialisiert werden.');
        }

        $jsonPayload = json_encode($payload);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-RPC-Auth-API-Key: ' . $apiKey,
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        \App\Core\UrlSafetyValidator::applyCurlOptions($ch, $validatedUrl['host'], $validatedUrl['port'], $validatedUrl['resolved_ips']);

        $execResult = \App\Core\UrlSafetyValidator::execCurlBounded($ch, 10 * 1024 * 1024);
        curl_close($ch);

        $body   = $execResult['body'];
        $err    = $execResult['error'];
        $status = $execResult['http_code'];

        if ($execResult['truncated']) {
            throw new RuntimeException('Antwort von i-doit überschreitet die maximale zulässige Größe.');
        }

        if ($body === false || $err !== '') {
            throw new RuntimeException("cURL-Fehler: {$err}");
        }

        if ($status >= 400) {
            throw new RuntimeException("HTTP {$status} von i-doit erhalten: " . substr((string) $body, 0, 200));
        }

        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Ungültige JSON-Antwort von i-doit.');
        }

        return $decoded;
    }

    private function mapIdoitTypeToCiType(string $type): string
    {
        $t = strtolower($type);
        return match (true) {
            str_contains($t, 'server') || str_contains($t, 'host') => 'server',
            str_contains($t, 'client') || str_contains($t, 'workstation') || str_contains($t, 'laptop') => 'workstation',
            str_contains($t, 'switch') || str_contains($t, 'router') || str_contains($t, 'firewall') => 'network',
            str_contains($t, 'database') || str_contains($t, 'sql') => 'database',
            str_contains($t, 'software') || str_contains($t, 'application') => 'software',
            default => 'server',
        };
    }

    private function mapIdoitStatusToCiStatus(string $status): string
    {
        $s = strtolower($status);
        return match ($s) {
            '2', 'operational', 'in_betrieb' => 'operational',
            '3', 'maintenance', 'in_wartung' => 'maintenance',
            '4', 'degraded', 'gestört'       => 'degraded',
            '5', 'decommissioned', 'ausgemustert' => 'decommissioned',
            default => 'operational',
        };
    }

    private function mapCiStatusToIdoitStatus(string $ciStatus): string
    {
        return match ($ciStatus) {
            'operational'    => '2',
            'maintenance'    => '3',
            'degraded'       => '4',
            'decommissioned' => '5',
            default          => '2',
        };
    }

    private function resolveApiKey(): string
    {
        if ($this->connector->apiKeyEncrypted === '') {
            return '';
        }
        $decrypted = Crypto::decrypt($this->connector->apiKeyEncrypted);
        if ($decrypted === null) {
            error_log('IdoitJsonRpcAdapter: Entschlüsselung von api_key_encrypted fehlgeschlagen (APP_KEY prüfen).');
            throw new RuntimeException('i-doit API-Key konnte nicht entschlüsselt werden (APP_KEY prüfen).');
        }
        return $decrypted;
    }
}

