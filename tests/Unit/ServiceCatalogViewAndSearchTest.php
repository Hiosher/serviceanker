<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\View;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Models\ServiceCatalogItem;
use DateTimeImmutable;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

final class ServiceCatalogViewAndSearchTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testCatalogOverviewRendersWhenNoItemSelected();
        $this->testCatalogOverviewContainsSearchToolbarAndCategories();
        $this->testCatalogOverviewServerSideFiltersWhenSearchQueryPresent();
        $this->testRequestFormRendersWhenItemIsSelected();
        $this->testRequestFormContainsBackToCatalogLinks();
        $this->testRequestFormRendersCustomFieldsWhenDefined();

        echo "[OK] ServiceCatalogViewAndSearchTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function createSampleCatalogItem(
        int $id,
        string $name,
        string $category,
        string $description,
        bool $requiresApproval = false,
        array $formSchema = []
    ): ServiceCatalogItem {
        return new ServiceCatalogItem(
            id:                         $id,
            slug:                       'item-' . $id,
            name:                       $name,
            category:                   $category,
            description:                $description,
            formSchema:                 $formSchema,
            defaultImpact:              Impact::LOW,
            defaultUrgency:             Urgency::LOW,
            defaultPriority:            Priority::P4_LOW,
            requiresApproval:           $requiresApproval,
            isActive:                   true,
            createdAt:                  new DateTimeImmutable('2026-01-01 00:00:00'),
            updatedAt:                  new DateTimeImmutable('2026-01-01 00:00:00'),
            templateType:               TicketType::SERVICE_REQUEST,
            defaultTitlePrefix:         $name . ': ',
            defaultDescriptionTemplate: 'Begründung für ' . $name,
            isPublic:                   true,
            sortOrder:                  10,
            defaultServiceCenterId:     null,
            keywords:                   'hardware, it, request',
            isCsatEnabled:              false
        );
    }

    private function renderCreateRequestView(array $data): string
    {
        $viewFile = dirname(__DIR__, 2) . '/views/tickets/create_request.php';
        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        return (string) ob_get_clean();
    }

    private function testCatalogOverviewRendersWhenNoItemSelected(): void
    {
        $item1 = $this->createSampleCatalogItem(1, 'Laptop bestellen', 'Hardware', 'Neuer Standard-Laptop für Mitarbeiter', requiresApproval: true);
        $item2 = $this->createSampleCatalogItem(2, 'VPN-Zugang', 'Netzwerk', 'VPN für mobiles Arbeiten');

        $html = $this->renderCreateRequestView([
            'catalogItems'      => [$item1, $item2],
            'selectedCatalogId' => null,
            'activeItem'        => null,
            'urgencies'         => Urgency::cases(),
            'serviceCenters'    => [],
            'categories'        => ['Hardware', 'Netzwerk'],
            'searchQuery'       => '',
            'selectedCategory'  => '',
        ]);

        $this->assertStringNotContains('<h2>Servicekatalog</h2>', $html, 'Keine redundante Servicekatalog-Überschrift');
        $this->assertStringContains('id="catalog-search-input"', $html, 'Suchfeld vorhanden');
        $this->assertStringContains('id="catalog-grid"', $html, 'Katalog-Grid vorhanden');
        $this->assertStringContains('Laptop bestellen', $html, 'Item 1 Titel gerendert');
        $this->assertStringContains('VPN-Zugang', $html, 'Item 2 Titel gerendert');
        $this->assertStringNotContains('Genehmigung', $html, 'Keine Genehmigungs-Pille in der Servicekatalog-Übersicht');
        $this->assertStringNotContains('Workflow', $html, 'Keine Workflow-Pille in der Servicekatalog-Übersicht');
        $this->assertStringContains('/tickets/create-request?catalog_item_id=1', $html, 'Auswahl-Link für Item 1 vorhanden');
        $this->assertStringContains('/tickets/create-request?catalog_item_id=2', $html, 'Auswahl-Link für Item 2 vorhanden');
        $this->assertStringNotContains('<form method="post" action="/tickets/request"', $html, 'Kein Erfassungsformular im Katalog-Modus');
    }

    private function testCatalogOverviewContainsSearchToolbarAndCategories(): void
    {
        $item1 = $this->createSampleCatalogItem(1, 'Laptop bestellen', 'Hardware', 'Laptop');
        $html = $this->renderCreateRequestView([
            'catalogItems'      => [$item1],
            'selectedCatalogId' => null,
            'activeItem'        => null,
            'urgencies'         => Urgency::cases(),
            'serviceCenters'    => [],
            'categories'        => ['Hardware', 'Software', 'Zugänge'],
            'searchQuery'       => '',
            'selectedCategory'  => '',
        ]);

        $this->assertStringContains('catalog-toolbar', $html, 'Toolbar vorhanden');
        $this->assertStringContains('catalog-categories', $html, 'Kategorieleiste vorhanden');
        $this->assertStringContains('data-category="all"', $html, 'Alle-Kategorien-Button vorhanden');
        $this->assertStringContains('data-category="Hardware"', $html, 'Hardware-Filter vorhanden');
        $this->assertStringContains('data-category="Software"', $html, 'Software-Filter vorhanden');
        $this->assertStringContains('data-category="Zugänge"', $html, 'Zugänge-Filter vorhanden');
        $this->assertStringContains('id="catalog-count-badge"', $html, 'Zähler-Badge vorhanden');
        $this->assertStringContains('id="catalog-empty-state"', $html, 'Leerzustand-Container vorhanden');
    }

    private function testCatalogOverviewServerSideFiltersWhenSearchQueryPresent(): void
    {
        $item1 = $this->createSampleCatalogItem(1, 'Laptop bestellen', 'Hardware', 'Neuer Standard-Laptop');
        $item2 = $this->createSampleCatalogItem(2, 'VPN-Zugang', 'Netzwerk', 'VPN für Remote-Arbeit');

        $html = $this->renderCreateRequestView([
            'catalogItems'      => [$item1, $item2],
            'selectedCatalogId' => null,
            'activeItem'        => null,
            'urgencies'         => Urgency::cases(),
            'serviceCenters'    => [],
            'categories'        => ['Hardware', 'Netzwerk'],
            'searchQuery'       => 'vpn',
            'selectedCategory'  => '',
        ]);

        $this->assertStringContains('value="vpn"', $html, 'Suchwert im Input eingetragen');
        $this->assertStringContains('data-id="1"', $html, 'Item 1 im DOM vorhanden');
        $this->assertStringContains('data-id="2"', $html, 'Item 2 im DOM vorhanden');
    }

    private function testRequestFormRendersWhenItemIsSelected(): void
    {
        $item = $this->createSampleCatalogItem(5, 'Software-Lizenz', 'Software', 'Lizenz für Entwicklungstools', requiresApproval: true);

        $html = $this->renderCreateRequestView([
            'catalogItems'      => [$item],
            'selectedCatalogId' => 5,
            'activeItem'        => $item,
            'urgencies'         => Urgency::cases(),
            'serviceCenters'    => [],
            'categories'        => ['Software'],
            'searchQuery'       => '',
            'selectedCategory'  => '',
        ]);

        $this->assertStringNotContains('<h2>Anfrage stellen</h2>', $html, 'Keine redundante Anfrage-stellen-Überschrift');
        $this->assertStringContains('Software-Lizenz', $html, 'Aktiver Leistungstitel vorhanden');
        $this->assertStringContains('Workflow', $html, 'Workflow-Hinweis im Erfassungsformular vorhanden');
        $this->assertStringContains('badge-info', $html, 'Workflow-Badge nutzt semantische Info-Klasse');
        $this->assertStringNotContains('Genehmigung', $html, 'Kein Genehmigung-Badge mehr im Erfassungsformular');
        $this->assertStringContains('<form method="post" action="/tickets/request"', $html, 'Formular für Ticketerstellung vorhanden');
        $this->assertStringContains('name="catalog_item_id" value="5"', $html, 'Hidden field für catalog_item_id korrekt');
        $this->assertStringNotContains('id="catalog-grid"', $html, 'Kein Katalog-Grid im Formular-Modus');
    }

    private function testRequestFormContainsBackToCatalogLinks(): void
    {
        $item = $this->createSampleCatalogItem(1, 'Laptop bestellen', 'Hardware', 'Laptop');

        $html = $this->renderCreateRequestView([
            'catalogItems'      => [$item],
            'selectedCatalogId' => 1,
            'activeItem'        => $item,
            'urgencies'         => Urgency::cases(),
            'serviceCenters'    => [],
            'categories'        => ['Hardware'],
            'searchQuery'       => '',
            'selectedCategory'  => '',
        ]);

        $this->assertStringContains('href="/tickets/create-request"', $html, 'Link zurück zum Servicekatalog vorhanden');
        $this->assertStringContains('Zurück zum Katalog', $html, 'Button Zurück zum Katalog beschriftet');
        $this->assertStringContains('Andere Leistung', $html, 'Button Andere Leistung vorhanden');
    }

    private function testRequestFormRendersCustomFieldsWhenDefined(): void
    {
        $item = $this->createSampleCatalogItem(3, 'Monitor anfordern', 'Hardware', '27 Zoll Monitor', false, [
            [
                'name'     => 'display_size',
                'label'    => 'Bildschirmdiagonale',
                'type'     => 'select',
                'required' => true,
                'options'  => ['24 Zoll', '27 Zoll', '32 Zoll'],
            ],
            [
                'name'        => 'justification',
                'label'       => 'Begründung Monitor',
                'type'        => 'textarea',
                'required'    => true,
                'placeholder' => 'Warum wird ein Zusatzmonitor benötigt?',
            ],
        ]);

        $html = $this->renderCreateRequestView([
            'catalogItems'      => [$item],
            'selectedCatalogId' => 3,
            'activeItem'        => $item,
            'urgencies'         => Urgency::cases(),
            'serviceCenters'    => [],
            'categories'        => ['Hardware'],
            'searchQuery'       => '',
            'selectedCategory'  => '',
        ]);

        $this->assertStringContains('name="custom_fields[display_size]"', $html, 'Custom select field vorhanden');
        $this->assertStringContains('27 Zoll', $html, 'Option 27 Zoll vorhanden');
        $this->assertStringContains('name="custom_fields[justification]"', $html, 'Custom textarea field vorhanden');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                $message . ' - Expected: ' . var_export($expected, true) . ', Actual: ' . var_export($actual, true)
            );
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException(
                $message . ' - String does NOT contain: ' . var_export($needle, true)
            );
        }
    }

    private function assertStringNotContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            throw new RuntimeException(
                $message . ' - String DOES unexpectedly contain: ' . var_export($needle, true)
            );
        }
    }
}
