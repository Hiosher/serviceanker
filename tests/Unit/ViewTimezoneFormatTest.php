<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Env;
use App\Core\View;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

final class ViewTimezoneFormatTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testFormatLocalConvertsUtcToEuropeBerlinInWinter();
        $this->testFormatLocalConvertsUtcToEuropeBerlinInSummerDst();
        $this->testFormatLocalWithNullReturnsFallback();
        $this->testGlobalHelperFunctionFormatLocal();
        $this->testCustomFormats();

        echo "[OK] ViewTimezoneFormatTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testFormatLocalConvertsUtcToEuropeBerlinInWinter(): void
    {
        // 15.01.2026 12:00:00 UTC -> Europe/Berlin ist UTC+1 (Winterzeit) -> 15.01.2026 13:00:00
        $utc = new DateTimeImmutable('2026-01-15 12:00:00', new DateTimeZone('UTC'));
        $formatted = View::formatLocal($utc, 'd.m.Y H:i:s');
        $this->assertSame('15.01.2026 13:00:00', $formatted, 'Format in Winterzeit (UTC+1)');
    }

    private function testFormatLocalConvertsUtcToEuropeBerlinInSummerDst(): void
    {
        // 15.07.2026 12:00:00 UTC -> Europe/Berlin ist UTC+2 (Sommerzeit/CEST) -> 15.07.2026 14:00:00
        $utc = new DateTimeImmutable('2026-07-15 12:00:00', new DateTimeZone('UTC'));
        $formatted = View::formatLocal($utc, 'd.m.Y H:i:s');
        $this->assertSame('15.07.2026 14:00:00', $formatted, 'Format in Sommerzeit (UTC+2)');
    }

    private function testFormatLocalWithNullReturnsFallback(): void
    {
        $defaultEmpty = View::formatLocal(null);
        $this->assertSame('', $defaultEmpty, 'Null date returns empty string by default');

        $defaultCustom = View::formatLocal(null, 'd.m.Y H:i', '–');
        $this->assertSame('–', $defaultCustom, 'Null date returns custom fallback');
    }

    private function testGlobalHelperFunctionFormatLocal(): void
    {
        $this->assertTrue(function_exists('format_local'), 'Global helper function format_local exists');

        $utc = new DateTimeImmutable('2026-10-24 10:30:00', new DateTimeZone('UTC'));
        // 24.10. ist CEST (UTC+2) -> 12:30:00
        $formatted = format_local($utc, 'd.m.Y H:i');
        $this->assertSame('24.10.2026 12:30', $formatted, 'Helper format_local formats correctly');

        $this->assertSame('Nie', format_local(null, 'd.m.Y', 'Nie'), 'Helper format_local handles null');
    }

    private function testCustomFormats(): void
    {
        $utc = new DateTimeImmutable('2026-05-10 08:15:00', new DateTimeZone('UTC'));
        // CEST is UTC+2 -> 10:15
        $dateOnly = View::formatLocal($utc, 'd.m.Y');
        $this->assertSame('10.05.2026', $dateOnly, 'Date only format');

        $htmlInputFormat = View::formatLocal($utc, 'Y-m-d\TH:i');
        $this->assertSame('2026-05-10T10:15', $htmlInputFormat, 'HTML datetime-local format');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet: %s, Erhalten: %s)",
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
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ViewTimezoneFormatTest())->runAll();
}
