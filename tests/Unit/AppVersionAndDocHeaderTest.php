<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\AppVersion;
use App\Core\Autoloader;
use App\Core\DocumentationHeaderValidator;
use App\Services\SystemHealthService;
use RuntimeException;

/**
 * Unit-Tests für zentrale Projektversionierung (`AppVersion`), einheitliche
 * Dokumentations-Kopfbereiche (`DocumentationHeaderValidator`) sowie UI-Härtung.
 */
final class AppVersionAndDocHeaderTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        require_once $this->rootDir . '/app/Core/Autoloader.php';
        Autoloader::register($this->rootDir);
    }

    public function runAll(): void
    {
        $this->testSemVerValidation();
        $this->testReadFromFileAndFallback();
        $this->testChangelogVersionExtraction();
        $this->testHeaderValidationAndSync();
        $this->testSystemHealthAndFooterHardening();

        echo "[OK] AppVersionAndDocHeaderTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $cond, string $message): void
    {
        if (!$cond) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
        $this->assertions++;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion fehlgeschlagen ({$message}): erwartet " . var_export($expected, true)
                . ", erhalten " . var_export($actual, true)
            );
        }
        $this->assertions++;
    }

    private function testSemVerValidation(): void
    {
        $this->assertTrue(AppVersion::isValidSemVer('1.1.0'), '1.1.0 ist gültiges SemVer');
        $this->assertTrue(AppVersion::isValidSemVer('2.0.0-rc.1'), 'Prerelease SemVer ist gültig');
        $this->assertTrue(!AppVersion::isValidSemVer('v1.1.0'), 'v-Präfix ist kein reines SemVer');
        $this->assertTrue(!AppVersion::isValidSemVer('1.1'), 'Minor-only ist kein vollständiges SemVer');
        $this->assertTrue(!AppVersion::isValidSemVer('1.0 Enterprise Edition'), 'Editions-Zusatz unzulässig');
        $this->assertTrue(!AppVersion::isValidSemVer(''), 'Leerer String unzulässig');
    }

    private function testReadFromFileAndFallback(): void
    {
        AppVersion::resetCache();
        $realVersion = AppVersion::readFromFile(AppVersion::versionFilePath($this->rootDir));
        $this->assertTrue($realVersion !== null && AppVersion::isValidSemVer($realVersion), 'Root-VERSION liefert gültiges SemVer');
        $this->assertSame($realVersion, AppVersion::current(), 'AppVersion::current() entspricht VERSION');
        $this->assertSame('v' . $realVersion, AppVersion::prefixed(), 'AppVersion::prefixed() hat führendes v');

        $tmpDir = sys_get_temp_dir() . '/serviceanker_version_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0700, true);
        try {
            // Fehlende VERSION-Datei -> sicherer Fallback
            $this->assertSame(null, AppVersion::readFromFile($tmpDir . '/VERSION'), 'Fehlende VERSION gibt null zurück');
            $this->assertSame(AppVersion::FALLBACK_VERSION, AppVersion::current($tmpDir), 'Fallback bei fehlender VERSION');

            // Ungültige/mehrzeilige VERSION-Datei -> abgelehnt
            file_put_contents($tmpDir . '/VERSION', "1.2.0\n1.3.0\n");
            $this->assertSame(null, AppVersion::readFromFile($tmpDir . '/VERSION'), 'Mehrzeilige VERSION abgelehnt');

            // Gültige temporäre VERSION-Datei
            file_put_contents($tmpDir . '/VERSION', "2.4.1\n");
            $this->assertSame('2.4.1', AppVersion::current($tmpDir), 'Gültige temporäre VERSION wird gelesen');
            $this->assertSame('v2.4.1', AppVersion::prefixed($tmpDir), 'Prefixed temporäre VERSION');
        } finally {
            @unlink($tmpDir . '/VERSION');
            @rmdir($tmpDir);
        }
    }

    private function testChangelogVersionExtraction(): void
    {
        $sample = "# Changelog\n\n## [Unreleased]\n\n- Neuer Eintrag\n\n## [1.2.3] – 2026-12-20\n\n## [1.1.0] – 2026-12-10\n";
        $this->assertSame(
            '1.2.3',
            DocumentationHeaderValidator::extractLatestChangelogVersion($sample),
            'Ignoriert [Unreleased] und extrahiert oberstes Release'
        );

        $onlyUnreleased = "# Changelog\n\n## [Unreleased]\n\n- WIP\n";
        $this->assertSame(
            null,
            DocumentationHeaderValidator::extractLatestChangelogVersion($onlyUnreleased),
            'Gibt null zurück ohne veröffentlichtes SemVer-Release'
        );
        $this->assertTrue(
            DocumentationHeaderValidator::hasUnreleasedChangelogSection($sample),
            'Erkennt Abschnitt ## [Unreleased] in CHANGELOG.md'
        );
        $this->assertTrue(
            !DocumentationHeaderValidator::hasUnreleasedChangelogSection("# Changelog\n\n## [1.1.0] – 2026-12-10\n"),
            'Meldet fehlenden Abschnitt ## [Unreleased]'
        );
        $realChangelog = (string) file_get_contents($this->rootDir . '/CHANGELOG.md');
        $this->assertTrue(
            DocumentationHeaderValidator::hasUnreleasedChangelogSection($realChangelog),
            'Projekt-CHANGELOG.md enthält dauerhaft ## [Unreleased]'
        );
    }

    private function testHeaderValidationAndSync(): void
    {
        $tmpDir = sys_get_temp_dir() . '/serviceanker_doc_header_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/docs/en', 0700, true);

        try {
            file_put_contents($tmpDir . '/docs/TARGET.md', "# Ziel\n");
            file_put_contents($tmpDir . '/docs/en/TARGET.md', "# Target\n");

            $validDe = "# Test-Handbuch\n\n"
                . "> **Version:** 1.1.0  \n"
                . "> **Zielgruppe:** Administratoren  \n"
                . "> **Gültigkeitsbereich:** Testbereich  \n"
                . "> **Verwandte Dokumente:** [Zieldokument](TARGET.md)\n\n"
                . "---\n\nInhalt.\n";
            file_put_contents($tmpDir . '/docs/VALID.md', $validDe);
            $this->assertSame(
                [],
                DocumentationHeaderValidator::validateDocument($tmpDir, 'docs/VALID.md', 'de', '1.1.0'),
                'Gültiger DE-Kopfbereich hat 0 Verstöße'
            );

            // Sync auf neue Version
            $synced = DocumentationHeaderValidator::syncDocumentVersion($validDe, '1.2.0');
            $this->assertTrue($synced !== null && str_contains($synced, "> **Version:** 1.2.0  \n"), 'syncDocumentVersion aktualisiert Zeile 3 exakt');
            file_put_contents($tmpDir . '/docs/VALID.md', (string) $synced);
            $this->assertSame(
                [],
                DocumentationHeaderValidator::validateDocument($tmpDir, 'docs/VALID.md', 'de', '1.2.0'),
                'Synchronisiertes Dokument besteht Validierung mit neuer Version'
            );

            // Versions-Abweichung erkennen
            $mismatch = DocumentationHeaderValidator::validateDocument($tmpDir, 'docs/VALID.md', 'de', '1.1.0');
            $this->assertTrue($mismatch !== [], 'Versionsabweichung wird erkannt');

            // 5. Blockquote-Zeile ablehnen
            $fiveLines = "# Fünf Zeilen\n\n"
                . "> **Version:** 1.1.0  \n"
                . "> **Zielgruppe:** Admins  \n"
                . "> **Gültigkeitsbereich:** Test  \n"
                . "> **Verwandte Dokumente:** [Ziel](TARGET.md)  \n"
                . "> **Status:** Produktiv\n\n"
                . "---\n";
            file_put_contents($tmpDir . '/docs/FIVE.md', $fiveLines);
            $this->assertTrue(
                DocumentationHeaderValidator::validateDocument($tmpDir, 'docs/FIVE.md', 'de', '1.1.0') !== [],
                'Zusätzliche 5. Header-Zeile wird abgelehnt'
            );

            // Verbotener Cross-Locale-Link in EN-Dokument (zeigt auf DE-Ziel)
            $crossLocaleEn = "# English Guide\n\n"
                . "> **Version:** 1.1.0  \n"
                . "> **Target Audience:** Admins  \n"
                . "> **Scope:** Test  \n"
                . "> **Related Documents:** [German Target](../TARGET.md)\n\n"
                . "---\n";
            file_put_contents($tmpDir . '/docs/en/CROSS.md', $crossLocaleEn);
            $this->assertTrue(
                DocumentationHeaderValidator::validateDocument($tmpDir, 'docs/en/CROSS.md', 'en', '1.1.0') !== [],
                'Cross-Locale-Link in EN-Kopfbereich wird abgelehnt'
            );

            // Defekter Link und Backtick-Label ablehnen
            $brokenLinks = "# Broken\n\n"
                . "> **Version:** 1.1.0  \n"
                . "> **Zielgruppe:** Admins  \n"
                . "> **Gültigkeitsbereich:** Test  \n"
                . "> **Verwandte Dokumente:** [`Fehlt`](DOES_NOT_EXIST.md)\n\n"
                . "---\n";
            file_put_contents($tmpDir . '/docs/BROKEN.md', $brokenLinks);
            $brokenErrors = DocumentationHeaderValidator::validateDocument($tmpDir, 'docs/BROKEN.md', 'de', '1.1.0');
            $this->assertTrue(count($brokenErrors) >= 2, 'Backtick-Label und fehlendes Link-Ziel werden beide gemeldet');
        } finally {
            foreach (['docs/VALID.md', 'docs/FIVE.md', 'docs/BROKEN.md', 'docs/TARGET.md', 'docs/en/CROSS.md', 'docs/en/TARGET.md'] as $f) {
                @unlink($tmpDir . '/' . $f);
            }
            @rmdir($tmpDir . '/docs/en');
            @rmdir($tmpDir . '/docs');
            @rmdir($tmpDir);
        }
    }

    private function testSystemHealthAndFooterHardening(): void
    {
        $healthService = new SystemHealthService(null, $this->rootDir);
        $health = $healthService->getSystemHealth();
        $this->assertSame(
            AppVersion::current($this->rootDir),
            $health['app_version'] ?? null,
            'SystemHealthService liefert zentrale app_version aus VERSION'
        );

        // Angemeldeter App-Footer zeigt AppVersion::prefixed() (optional verlinkt aufs In-App-Changelog);
        // öffentlicher Guest-Footer bleibt gehärtet ohne AppVersion und ohne Changelog-Link
        $appLayout = (string) file_get_contents($this->rootDir . '/views/layouts/app.php');
        $guestLayout = (string) file_get_contents($this->rootDir . '/views/layouts/guest.php');
        $this->assertTrue(str_contains($appLayout, 'AppVersion::prefixed()'), 'App-Footer zeigt zentrale Projektversion');
        $this->assertTrue(str_contains($appLayout, '$safeFooterChangelogUrl'), 'App-Footer verlinkt Versionsnummer rollenabhängig aufs Changelog');
        $this->assertTrue(str_contains($appLayout, "common.footer.changelog_title"), 'App-Footer nutzt lokalisierten Changelog-Link-Titel');
        $this->assertTrue(!str_contains($guestLayout, 'AppVersion'), 'Guest-/Login-Footer legt keine Projektversion offen (Härtung)');
        $this->assertTrue(!str_contains($guestLayout, 'footerChangelogUrl'), 'Guest-/Login-Footer enthält keinen Changelog-Link (Härtung)');
    }
}
