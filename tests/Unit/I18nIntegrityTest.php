<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\LocaleController;
use App\Core\Autoloader;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use ReflectionEnum;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Verifiziert die Integrität aller 94 Backed Enums, Sprach-Manifeste,
 * Path-Traversal-Abwehr und der CSP-konformen JS-Katalog-Auslieferung (F-074).
 */
final class I18nIntegrityTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        LocaleRegistry::setBaseDir(dirname(__DIR__, 2) . '/lang');
        LocaleContext::reset();

        $this->testManifestsAndRegistrySecurity();
        $this->testAll94EnumsTranslateCleanlyInDeAndEn();
        $this->testJsCatalogEndpointCspAndPathTraversalGuard();

        echo "[OK] I18nIntegrityTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testManifestsAndRegistrySecurity(): void
    {
        $all = LocaleRegistry::all();
        $this->assertTrue(isset($all['de']), 'Deutsch (de) Manifest vorhanden');
        $this->assertTrue(isset($all['en']), 'Englisch (en) Manifest vorhanden');

        $keys = array_keys($all);
        $this->assertSame('de', $keys[0], 'de wird zuerst priorisiert');
        $this->assertSame('en', $keys[1], 'en wird als zweite Sprache priorisiert');

        $this->assertSame('Deutsch', $all['de']->nativeName, 'de Eigenname');
        $this->assertSame('English', $all['en']->nativeName, 'en Eigenname');
        $this->assertSame('Y-m-d H:i', $all['en']->datetimeFormat, 'en nutzt eindeutiges 24h-ISO-Datum');

        // Path-Traversal & ungültige Codes müssen strikt abgewiesen werden
        foreach (['../etc', 'de/../../x', 'DE', 'english', '', 'de_DE', 'a', "de\0"] as $badCode) {
            $this->assertFalse(LocaleRegistry::isValidCode($badCode), "Ungültiger Code '{$badCode}' abgelehnt");
            $this->assertSame(null, LocaleRegistry::get($badCode), "LocaleRegistry::get('{$badCode}') liefert null");
            $this->assertSame([], LocaleRegistry::loadDomain($badCode, 'common'), "loadDomain('{$badCode}') liefert []");
        }

        // Gültige Regionalcodes bleiben zulässig
        $this->assertTrue(LocaleRegistry::isValidCode('de-AT'), 'Regionalcode de-AT zulässig');
        $this->assertTrue(LocaleRegistry::isValidCode('fr'), 'Zweistelliger Code fr zulässig');
    }

    private function testAll94EnumsTranslateCleanlyInDeAndEn(): void
    {
        $enumFiles = glob(dirname(__DIR__, 2) . '/app/Enums/*.php') ?: [];
        sort($enumFiles);
        $this->assertTrue(count($enumFiles) >= 94, 'Mindestens 94 Backed Enums vorhanden');

        $targetMethods = ['label', 'shortLabel', 'description', 'targetAudienceHint', 'categoryLabel'];

        foreach ($enumFiles as $file) {
            $short = basename($file, '.php');
            $cls   = 'App\\Enums\\' . $short;
            $rc    = new ReflectionEnum($cls);

            foreach ($targetMethods as $method) {
                if (!$rc->hasMethod($method) || $rc->getMethod($method)->getDeclaringClass()->getName() !== $cls) {
                    continue;
                }

                foreach ($cls::cases() as $case) {
                    $deVal = $case->$method('de');
                    $enVal = $case->$method('en');
                    $this->assertTrue(trim($deVal) !== '' && !str_starts_with($deVal, 'enums.'), "{$short}::{$case->name}->{$method}('de') aufgelöst");
                    $this->assertTrue(trim($enVal) !== '' && !str_starts_with($enVal, 'enums.'), "{$short}::{$case->name}->{$method}('en') aufgelöst");
                }
            }
        }
    }

    private function testJsCatalogEndpointCspAndPathTraversalGuard(): void
    {
        $captured = null;
        $prevHandler = Response::$javascriptHandler;
        $prevServer  = $_SERVER;
        $prevGet     = $_GET;

        Response::$javascriptHandler = static function (string $content, int $statusCode, int $maxAge) use (&$captured): never {
            $captured = ['content' => $content, 'status' => $statusCode, 'maxAge' => $maxAge];
            throw new RuntimeException('__JS_CAPTURED__');
        };

        $controller = new LocaleController();

        try {
            // 1. Gültiger Abruf /i18n/en.js?v=abc123
            $_SERVER['REQUEST_URI'] = '/i18n/en.js?v=abc123';
            $_GET = ['v' => 'abc123'];
            $reqEn = new Request();
            $reqEn->setRouteParams(['locale' => 'en']);
            try {
                $controller->serveJsCatalog($reqEn, 'en');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__JS_CAPTURED__') {
                    throw $e;
                }
            }

            $this->assertSame(200, $captured['status'], '/i18n/en.js liefert HTTP 200');
            $this->assertSame(31536000, $captured['maxAge'], '/i18n/en.js?v=... liefert immutable Cache-Dauer');
            $this->assertTrue(str_starts_with($captured['content'], 'export default '), '/i18n/en.js liefert ES6-Modul');
            $this->assertTrue(str_contains($captured['content'], '"locale":"en"'), 'JSON-Nutzlast enthält locale en');
            $this->assertTrue(str_contains($captured['content'], 'Confirm Deletion'), 'Englische Modal-Strings im JS-Katalog');

            // 2. Fail-Closed 404 bei unbekannter oder manipulierter Locale
            $captured = null;
            $_SERVER['REQUEST_URI'] = '/i18n/xx.js';
            $_GET = [];
            $reqBad = new Request();
            $reqBad->setRouteParams(['locale' => 'xx']);
            try {
                $controller->serveJsCatalog($reqBad, 'xx');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__JS_CAPTURED__') {
                    throw $e;
                }
            }

            $this->assertSame(404, $captured['status'], 'Unbekannte Locale liefert HTTP 404');
            $this->assertSame(0, $captured['maxAge'], '404 wird nicht gecacht');
        } finally {
            Response::$javascriptHandler = $prevHandler;
            $_SERVER = $prevServer;
            $_GET    = $prevGet;
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion fehlgeschlagen: %s (Erwartet: %s, Erhalten: %s)',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen (erwartet false): {$message}");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new I18nIntegrityTest())->runAll();
}
