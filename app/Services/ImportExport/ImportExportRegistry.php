<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Enums\ImportExportDomain;
use InvalidArgumentException;

/**
 * Zentrale Registry zur Verwaltung und Auflösung aller registrierten `DomainImportExportHandlerInterface`-Implementierungen (F-019).
 */
final class ImportExportRegistry
{
    /** @var array<string, DomainImportExportHandlerInterface> */
    private array $handlers = [];

    /**
     * @param list<DomainImportExportHandlerInterface> $handlers
     */
    public function __construct(array $handlers = [])
    {
        foreach ($handlers as $handler) {
            $this->registerHandler($handler);
        }
    }

    public function registerHandler(DomainImportExportHandlerInterface $handler): void
    {
        $this->handlers[$handler->getDomain()->value] = $handler;
    }

    public function getHandler(ImportExportDomain|string $domain): DomainImportExportHandlerInterface
    {
        $key = $domain instanceof ImportExportDomain ? $domain->value : $domain;

        if (!isset($this->handlers[$key])) {
            throw new InvalidArgumentException("Kein Import/Export-Handler für Bereich '{$key}' registriert.");
        }

        return $this->handlers[$key];
    }

    public function hasHandler(ImportExportDomain|string $domain): bool
    {
        $key = $domain instanceof ImportExportDomain ? $domain->value : $domain;
        return isset($this->handlers[$key]);
    }

    /**
     * @return array<string, DomainImportExportHandlerInterface>
     */
    public function getAllHandlers(): array
    {
        return $this->handlers;
    }

    /**
     * Liefert ausschließlich die aktuell in der Registry registrierten Fachbereiche (F-134).
     *
     * @return list<ImportExportDomain>
     */
    public function getRegisteredDomains(): array
    {
        $domains = [];
        foreach (ImportExportDomain::cases() as $domain) {
            if (isset($this->handlers[$domain->value])) {
                $domains[] = $domain;
            }
        }
        return $domains;
    }
}
