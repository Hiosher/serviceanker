<?php
declare(strict_types=1);

namespace App\Services\Cmdb;

use App\Enums\CmdbProviderType;
use App\Models\CmdbExternalConnector;
use InvalidArgumentException;

class ExternalCmdbAdapterFactory
{
    /**
     * @param (callable(string, string, array<string, string>, array<string, mixed>): array<string, mixed>)|null $httpTransport
     */
    public function create(CmdbExternalConnector $connector, ?callable $httpTransport = null): ExternalCmdbAdapterInterface
    {
        return match ($connector->provider) {
            CmdbProviderType::IDOIT => new IdoitJsonRpcAdapter($connector, $httpTransport),
            default => throw new InvalidArgumentException("Der Provider '{$connector->provider->value}' wird derzeit nicht unterstützt."),
        };
    }
}

