<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Enums\CiType;
use App\Enums\ProcurementDocumentCategory;
use App\Models\AppProcurementBlueprint;
use App\Models\ServiceCenter;
use DateTimeImmutable;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für F-063:
 * Blueprint-Designer: Farbkodierte Phasen-/Gate-Karten, Einklappbarkeit & Sticky Strukturübersicht.
 */
final class BlueprintDesignerNavigationAndColorCodingTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testBlueprintFormViewRendersOutlineSplitAndAnchors();
        $this->testBlueprintFormViewCompliesWithGuiGuidelines();
        $this->testComponentsCssDefinesColorCodingAndStickyOutlineTokens();
        $this->testDesignerJsImplementsOutlineBordersCollapseAndScrollspy();

        echo "[OK] BlueprintDesignerNavigationAndColorCodingTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function renderDesignerView(bool $isEdit, ?AppProcurementBlueprint $blueprint): string
    {
        $_SESSION['csrf_token'] = 'test-csrf-token-f063';
        $defaultGovernanceSchema = [];
        $serviceCenters = [
            new ServiceCenter(1, 'it-service', 'IT', 'IT-Service-Center', 'Zentrale IT', isConfidential: false),
        ];
        $roles = [];
        $users = [];
        $positions = [];
        $documentCategories = ProcurementDocumentCategory::cases();
        $ciTypes = CiType::cases();
        $slaProfiles = [];

        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/procurement_blueprints/form.php';
        return (string) ob_get_clean();
    }

    private function testBlueprintFormViewRendersOutlineSplitAndAnchors(): void
    {
        $createHtml = $this->renderDesignerView(false, null);

        foreach (['bp-section-1', 'bp-section-2', 'bp-section-3', 'bp-section-4', 'bp-section-5'] as $secId) {
            $this->assert(str_contains($createHtml, 'id="' . $secId . '"'), "Section-Anker {$secId} muss gerendert werden");
        }

        $this->assert(str_contains($createHtml, 'id="bp-designer-split"'), 'Split-Container #bp-designer-split muss gerendert werden');
        $this->assert(str_contains($createHtml, 'id="bp-outline-sidebar"'), 'Rechte Übersicht #bp-outline-sidebar muss gerendert werden');
        $this->assert(str_contains($createHtml, 'id="bp-outline-list"'), 'Navigationsliste #bp-outline-list muss gerendert werden');
        $this->assert(str_contains($createHtml, 'id="btn-stages-toggle-all"'), 'Alle-ein/ausklappen Button im Phasen-Header muss vorhanden sein');
        $this->assert(str_contains($createHtml, 'id="btn-outline-toggle-all"'), 'Alle-ein/ausklappen Button in der Übersicht muss vorhanden sein');
        $this->assert(str_contains($createHtml, 'id="btn-outline-save"'), 'Sekundärer Speichern-Button in der Übersicht muss vorhanden sein');
        $this->assert(str_contains($createHtml, 'id="btn-outline-mobile-toggle"'), 'Responsiver Einklapp-Schalter der Übersicht muss vorhanden sein');
        $this->assert(str_contains($createHtml, 'id="bp-section-2-body"'), 'Einklappbarer Inhaltsbereich für Schritt 2 muss vorhanden sein');
        $this->assert(str_contains($createHtml, 'id="bp-section-3-body"'), 'Einklappbarer Inhaltsbereich für Schritt 3 muss vorhanden sein');
        $this->assert(str_contains($createHtml, 'id="bp-section-2-count"'), 'Mengenzähler-Badge für Schritt 2 muss vorhanden sein');
        $this->assert(str_contains($createHtml, 'id="bp-section-3-count"'), 'Mengenzähler-Badge für Schritt 3 muss vorhanden sein');
        $this->assert(str_contains($createHtml, 'btn-toggle-section-collapse'), 'Einklapp-Schalter für Schritte 2 und 3 müssen vorhanden sein');
        $this->assert(str_contains($createHtml, 'bp-section-header-trigger'), 'Klickbare Überschriften für Schritte 2 und 3 müssen vorhanden sein');
        $this->assert(substr_count($createHtml, 'btn-primary') === 1, 'Pro Formular darf maximal ein .btn-primary existieren');

        $blueprint = new AppProcurementBlueprint(
            id: 42,
            name: 'Standard Enterprise SaaS',
            slug: 'enterprise-saas',
            description: 'Testbeschreibung',
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
            createdByUserId: 1,
            createdAt: new DateTimeImmutable('2026-11-25 06:00:00'),
            updatedAt: new DateTimeImmutable('2026-11-25 06:00:00'),
        );
        $editHtml = $this->renderDesignerView(true, $blueprint);
        $this->assert(str_contains($editHtml, 'Standard Enterprise SaaS'), 'Edit-Modus muss Blueprint-Namen rendern');
        $this->assert(str_contains($editHtml, 'id="bp-outline-sidebar"'), 'Edit-Modus muss Strukturübersicht rendern');
    }

    private function testBlueprintFormViewCompliesWithGuiGuidelines(): void
    {
        $viewPath = dirname(__DIR__, 2) . '/views/admin/procurement_blueprints/form.php';
        $content = (string) file_get_contents($viewPath);

        $this->assert(!preg_match('/<script\b/i', $content), 'form.php darf kein <script>-Tag enthalten');
        $this->assert(!preg_match('/<style\b/i', $content), 'form.php darf kein <style>-Tag enthalten');
        $this->assert(!preg_match('/\bon(?:click|change|submit|input)\s*=/i', $content), 'form.php darf keine Inline-Event-Handler enthalten');
        $this->assert(!preg_match('/\bstyle\s*=/i', $content), 'form.php darf keine Inline-style-Attribute enthalten');
    }

    private function testComponentsCssDefinesColorCodingAndStickyOutlineTokens(): void
    {
        $cssPath = dirname(__DIR__, 2) . '/public/assets/css/components.css';
        $css = (string) file_get_contents($cssPath);

        $requiredSelectors = [
            '.bp-section-collapsible',
            '.bp-section-card.is-collapsed > .bp-section-body',
            '.bp-section-header-trigger',
            '.bp-stage-accent-0',
            '.bp-stage-accent-1',
            '.bp-stage-accent-2',
            '.bp-stage-accent-3',
            '.bp-gate-card',
            '.bp-gate-even',
            '.bp-gate-odd',
            '.bp-gate-header',
            '.bp-designer-split',
            '.bp-outline-sidebar',
            '.bp-outline-stage',
            '.bp-outline-gate',
            '.bp-outline-footer',
            '.bp-jump-highlight',
            '@media (min-width: 1201px)',
            '@media (max-width: 1200px)',
        ];

        foreach ($requiredSelectors as $selector) {
            $this->assert(str_contains($css, $selector), "components.css muss '{$selector}' definieren");
        }

        $f063Start = strpos($css, 'F-063: Blueprint-Designer Strukturübersicht');
        $this->assert($f063Start !== false, 'F-063 CSS-Abschnitt muss in components.css vorhanden sein');
        if ($f063Start !== false) {
            $f063Block = substr($css, $f063Start);
            $this->assert(!preg_match('/#[0-9a-fA-F]{3,8}\b/', $f063Block), 'F-063 CSS-Block darf keine direkten Hex-Farbliterale enthalten');
        }
    }

    private function testDesignerJsImplementsOutlineBordersCollapseAndScrollspy(): void
    {
        $jsPath = dirname(__DIR__, 2) . '/public/assets/js/modules/procurement_blueprint_designer.js';
        $js = (string) file_get_contents($jsPath);

        $requiredSnippets = [
            'COLLAPSIBLE_SECTION_IDS',
            'collapsedSectionIds',
            'setSectionCollapsed',
            'updateSectionCountBadges',
            'btn-toggle-section-collapse',
            'bp-section-header-trigger',
            'collapsedStageObjs',
            'collapsedGateObjs',
            'bp-stage-accent-',
            'bp-gate-even',
            'bp-gate-odd',
            'renderOutline',
            'computeScrollspyState',
            'applyOutlineActiveState',
            'scheduleScrollspyUpdate',
            'bp-designer-split',
            'btn-stages-toggle-all',
            'btn-outline-toggle-all',
            'btn-outline-mobile-toggle',
            'btn-toggle-stage-collapse',
            'btn-toggle-gate-collapse',
            'bp-gate-header-trigger',
            'data-jump-target',
            'bp-jump-highlight',
            '.app-scroll-area',
            'focusin',
        ];

        foreach ($requiredSnippets as $snippet) {
            $this->assert(str_contains($js, $snippet), "procurement_blueprint_designer.js muss '{$snippet}' enthalten");
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new BlueprintDesignerNavigationAndColorCodingTest())->runAll();
}
