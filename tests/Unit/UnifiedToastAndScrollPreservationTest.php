<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Session;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Unit- & Integrations-Tests für F-111:
 * Einheitliches Toast-Benachrichtigungssystem, Zero-FOUC-Flash-Übergabe,
 * globale Scroll-Wiederherstellung, Altlast-Bereinigung & GUI-Richtlinien-Durchsetzung.
 */
final class UnifiedToastAndScrollPreservationTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testFlashPartialRendersZeroFoucQueueAndNoscriptFallback();
        $this->testFlashPartialIgnoresEmptyAndSecretKeys();
        $this->testFlashPartialRendersEmptyWhenNoFlashesQueued();
        $this->testModalJsImplementsUnifiedToastContract();
        $this->testScrollPreservationModuleAndWiring();
        $this->testLayoutsAndCssToastStandards();
        $this->testExternalCmdbControllerCleanedUp();
        $this->testI18nKeysPresentInDeAndEn();

        echo "[OK] UnifiedToastAndScrollPreservationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                sprintf(
                    'Assertion fehlgeschlagen (%s): Erwartet %s, erhalten %s',
                    $message,
                    var_export($expected, true),
                    var_export($actual, true)
                )
            );
        }
    }

    private function renderFlashPartial(): string
    {
        ob_start();
        require $this->rootDir . '/views/partials/flash_messages.php';
        return (string) ob_get_clean();
    }

    private function testFlashPartialRendersZeroFoucQueueAndNoscriptFallback(): void
    {
        $_SESSION = [];
        Session::flash('success', 'Ticket gespeichert');
        Session::flash('info', 'Hinweis "A" & <B>');
        Session::flash('warning', 'Frist pausiert');
        Session::flash('error', 'Validierung <script>alert(1)</script> fehlgeschlagen');

        $html = $this->renderFlashPartial();

        $this->assertTrue(str_contains($html, 'data-flash-toast-queue="true" hidden'), 'Queue muss flackerfrei hidden gerendert werden');
        $this->assertTrue(str_contains($html, 'data-flash-toast="true"'), 'Deklarative Toast-Marker müssen vorhanden sein');
        $this->assertTrue(str_contains($html, 'data-flash-type="success"'), 'Erfolgstyp muss erhalten bleiben');
        $this->assertTrue(str_contains($html, 'data-flash-type="info"'), 'Infotyp muss erhalten bleiben');
        $this->assertTrue(str_contains($html, 'data-flash-type="warning"'), 'Warntyp muss erhalten bleiben');
        $this->assertTrue(str_contains($html, 'data-flash-type="danger"'), 'Fehlertyp error muss auf danger normalisiert werden');
        $this->assertTrue(
            str_contains($html, 'Validierung &lt;script&gt;alert(1)&lt;/script&gt; fehlgeschlagen'),
            'Flash-Nachrichten müssen XSS-sicher escaped werden'
        );
        $this->assertTrue(!str_contains($html, '<script>alert(1)</script>'), 'Kein unescaped Script-Tag in Ausgabe');

        // <noscript>-Fallback inkl. ARIA-Semantik
        $this->assertTrue(str_contains($html, '<noscript>'), 'No-JS-Fallback muss in <noscript> liegen');
        $this->assertTrue(str_contains($html, 'class="flash-stack"'), 'No-JS-Fallback rendert .flash-stack');
        $this->assertTrue(str_contains($html, 'role="alert"'), 'Fehlermeldung im Fallback nutzt role="alert"');
        $this->assertTrue(str_contains($html, 'aria-live="assertive"'), 'Fehlermeldung im Fallback nutzt aria-live="assertive"');
        $this->assertTrue(str_contains($html, 'role="status"'), 'Erfolgsmeldung im Fallback nutzt role="status"');
        $this->assertTrue(str_contains($html, 'data-dismiss-alert="true"'), 'No-JS-Fallback behält Schließen-Button');

        // Atomar konsumiert
        $this->assertSame([], Session::pullFlashes(), 'Flashes müssen nach dem Rendern atomar geleert sein');
    }

    private function testFlashPartialIgnoresEmptyAndSecretKeys(): void
    {
        $_SESSION = [];
        Session::flash('success', '   ');
        Session::flash('new_api_key', 'sa_secret_should_never_toast');
        Session::flash('new_scim_token', 'scim_secret_should_never_toast');

        $html = trim($this->renderFlashPartial());

        $this->assertTrue(!str_contains($html, 'sa_secret_should_never_toast'), 'Einmal-API-Key darf niemals in einen Toast geraten');
        $this->assertTrue(!str_contains($html, 'scim_secret_should_never_toast'), 'SCIM-Token darf niemals in einen Toast geraten');
        $this->assertTrue(!str_contains($html, 'data-flash-toast-queue'), 'Leere oder gefilterte Flashes erzeugen keine Queue');
    }

    private function testFlashPartialRendersEmptyWhenNoFlashesQueued(): void
    {
        $_SESSION = [];
        $html = trim($this->renderFlashPartial());
        $this->assertSame('', $html, 'Ohne Flashes und ohne Error-Modal darf das Partial kein Markup ausgeben');
    }

    private function testModalJsImplementsUnifiedToastContract(): void
    {
        $modalJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/modal.js');

        $this->assertTrue(str_contains($modalJs, 'success: 4500'), 'Erfolgs-Toast Standarddauer 4500 ms');
        $this->assertTrue(str_contains($modalJs, 'info: 5000'), 'Info-Toast Standarddauer 5000 ms');
        $this->assertTrue(str_contains($modalJs, 'warning: 8000'), 'Warn-Toast Standarddauer 8000 ms');
        $this->assertTrue(str_contains($modalJs, 'danger: 0'), 'Fehler-Toast ist standardmäßig persistent (0 ms)');
        $this->assertTrue(str_contains($modalJs, 'TOAST_MAX_VISIBLE = 5'), 'Stack-Limit auf 5 sichtbare Toasts');
        $this->assertTrue(str_contains($modalJs, 'TOAST_DISMISS_ALL_THRESHOLD = 3'), 'Alle-schließen-Schwelle ab 3 Toasts');
        $this->assertTrue(str_contains($modalJs, "typeof options === 'string'"), 'String-Kurzform toast(msg, type) wird unterstützt');
        $this->assertTrue(str_contains($modalJs, 'export function initServerFlashToasts()'), 'Server-Flash-Initializer exportiert');
        $this->assertTrue(str_contains($modalJs, 'export function dismissAllToasts()'), 'dismissAllToasts exportiert');
        $this->assertTrue(str_contains($modalJs, 'toast.dismissAll = dismissAllToasts'), 'toast.dismissAll gebunden');
        $this->assertTrue(str_contains($modalJs, "t('modal.dismiss_all'"), 'Alle-schließen-Button ist lokalisiert');
        $this->assertTrue(str_contains($modalJs, "addEventListener('focusin'"), 'Tastaturfokus pausiert Toast-Countdown');
        $this->assertTrue(str_contains($modalJs, "addEventListener('focusout'"), 'Fokusverlust setzt Toast-Countdown fort');
        $this->assertTrue(str_contains($modalJs, 'sa-toast-progress-bar'), 'Ablauf-Fortschrittsbalken vorhanden');
        $this->assertTrue(str_contains($modalJs, "isAssertive ? 'alert' : 'status'"), 'WCAG Live-Region-Rolle je Schweregrad');
        $this->assertTrue(str_contains($modalJs, "isAssertive ? 'assertive' : 'polite'"), 'WCAG aria-live je Schweregrad');
        $this->assertTrue(str_contains($modalJs, 'prefers-reduced-motion: reduce'), 'Reduced-Motion wird respektiert');
        $this->assertTrue(str_contains($modalJs, 'preserveScroll()'), 'data-confirm-Interception sichert Scroll-Position');
    }

    private function testScrollPreservationModuleAndWiring(): void
    {
        $scrollJsPath = $this->rootDir . '/public/assets/js/modules/scroll_preservation.js';
        $scrollEnginePath = $this->rootDir . '/public/assets/js/modules/scroll_restoration.js';
        $this->assertTrue(is_file($scrollJsPath), 'scroll_preservation.js muss existieren');
        $this->assertTrue(is_file($scrollEnginePath), 'scroll_restoration.js muss existieren');
        $scrollFacadeJs = (string) file_get_contents($scrollJsPath);
        $scrollJs = (string) file_get_contents($scrollEnginePath);

        $this->assertTrue(str_contains($scrollFacadeJs, "from './scroll_restoration.js';"), 'scroll_preservation.js delegiert an scroll_restoration.js');
        $this->assertTrue(str_contains($scrollFacadeJs, 'normalizeScrollUrlKey'), 'scroll_preservation.js re-exportiert normalizeScrollUrlKey');
        $this->assertTrue(str_contains($scrollFacadeJs, 'preserveScroll'), 'scroll_preservation.js re-exportiert preserveScroll');
        $this->assertTrue(str_contains($scrollFacadeJs, 'restorePreservedScroll'), 'scroll_preservation.js re-exportiert restorePreservedScroll');
        $this->assertTrue(str_contains($scrollFacadeJs, 'initScrollPreservation'), 'scroll_preservation.js re-exportiert initScrollPreservation');

        $this->assertTrue(str_contains($scrollJs, 'export function normalizeScrollUrlKey('), 'normalizeScrollUrlKey exportiert');
        $this->assertTrue(str_contains($scrollJs, 'export function preserveScroll('), 'preserveScroll exportiert');
        $this->assertTrue(str_contains($scrollJs, 'export function restorePreservedScroll('), 'restorePreservedScroll exportiert');
        $this->assertTrue(str_contains($scrollJs, 'export function initScrollPreservation('), 'initScrollPreservation exportiert');
        $this->assertTrue(str_contains($scrollJs, "new Set(['edit', 'modal'])"), 'Temporäre Dialog-Parameter edit/modal werden toleriert');
        $this->assertTrue(str_contains($scrollJs, 'RESTORE_TTL_MS = 15000'), '15-Sekunden-TTL gesetzt');
        $this->assertTrue(str_contains($scrollJs, '.app-scroll-area'), 'Haupt-Scroll-Container .app-scroll-area wird erfasst');
        $this->assertTrue(str_contains($scrollJs, '.table-responsive'), 'Horizontale/vertikale Tabellen-Scroll-Container werden erfasst');
        $this->assertTrue(str_contains($scrollJs, 'window.location.hash'), 'Explizite #hash-Anker haben Vorrang');
        $this->assertTrue(str_contains($scrollJs, 'data-scroll-reset'), 'Opt-out data-scroll-reset wird unterstützt');
        $this->assertTrue(str_contains($scrollJs, "window.addEventListener('submit'"), 'Submit-Listener läuft in der Bubble-Phase auf window');

        // app.js Reihenfolge: initScrollPreservation() VOR await initI18n(), initServerFlashToasts() DANACH
        $appJs = (string) file_get_contents($this->rootDir . '/public/assets/js/app.js');
        $posScroll = strpos($appJs, 'initScrollPreservation();');
        $posI18n = strpos($appJs, 'await initI18n();');
        $posFlash = strpos($appJs, 'initServerFlashToasts();');
        $this->assertTrue($posScroll !== false && $posI18n !== false && $posScroll < $posI18n, 'Scroll-Wiederherstellung läuft synchron vor await initI18n()');
        $this->assertTrue($posFlash !== false && $posFlash > $posI18n, 'Server-Flash-Toasts starten erst nach initI18n()');
        $this->assertTrue(str_contains($appJs, 'preserveScroll,'), 'preserveScroll wird auf window.ServiceAnker bereitgestellt');

        // Alle JS-Reload-Stellen sichern Scroll-Position vor window.location.reload()
        foreach ([
            'public/assets/js/modules/forms.js',
            'public/assets/js/modules/procurement.js',
            'public/assets/js/modules/admin_mail.js',
            'public/assets/js/modules/admin_settings.js',
            'public/assets/js/ticket-ai-assistant.js',
        ] as $relJs) {
            $content = (string) file_get_contents($this->rootDir . '/' . $relJs);
            $reloadCount = substr_count($content, 'window.location.reload()');
            $preserveCount = substr_count($content, 'preserveScroll');
            $this->assertTrue(
                $reloadCount > 0 && $preserveCount >= $reloadCount,
                "$relJs: Jede window.location.reload()-Stelle ($reloadCount) muss preserveScroll() aufrufen"
            );
        }
    }

    private function testLayoutsAndCssToastStandards(): void
    {
        $appLayout = (string) file_get_contents($this->rootDir . '/views/layouts/app.php');
        $guestLayout = (string) file_get_contents($this->rootDir . '/views/layouts/guest.php');
        $this->assertTrue(str_contains($appLayout, "partials/flash_messages.php"), 'app.php bindet flash_messages.php ein');
        $this->assertTrue(str_contains($guestLayout, "partials/flash_messages.php"), 'guest.php bindet flash_messages.php ein');
        $this->assertTrue(str_contains($guestLayout, '/public/assets/js/modules/*.js'), 'guest.php berücksichtigt Modul-mtimes für Cache-Busting');

        $css = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $start = strpos($css, '/* Einheitliches Toast-Benachrichtigungssystem (F-041 / F-111) */');
        $end = strpos($css, '/* =========================================================================' . "\n" . '   Modal-Größenvarianten');
        $this->assertTrue($start !== false && $end !== false && $end > $start, 'Toast-CSS-Abschnitt existiert in components.css');

        $toastCss = substr($css, (int) $start, (int) $end - (int) $start);
        $this->assertTrue(!preg_match('/#[0-9a-fA-F]{3,8}\b/', $toastCss), 'Toast-CSS enthält keine direkten #hex-Farbliterale');
        $this->assertTrue(str_contains($toastCss, '.sa-toast-toolbar'), 'Toast-Toolbar-Styling vorhanden');
        $this->assertTrue(str_contains($toastCss, '.sa-toast-dismiss-all'), 'Alle-schließen-Button-Styling vorhanden');
        $this->assertTrue(str_contains($toastCss, '.sa-toast-progress-bar'), 'Fortschrittsbalken-Styling vorhanden');
        $this->assertTrue(str_contains($toastCss, 'linear-gradient(var(--danger-subtle), var(--danger-subtle))'), 'Fehler-Toast ist im Hell- und Dark-Mode blickdicht getönt');
        $this->assertTrue(str_contains($toastCss, '@media (max-width: 768px)'), 'Mobiles Toast-Layout (<= 768px) vorhanden');
        $this->assertTrue(str_contains($toastCss, '@media (prefers-reduced-motion: reduce)'), 'Reduced-Motion-Media-Query vorhanden');
        $this->assertTrue(str_contains($toastCss, '@media print'), 'Toasts werden im Druck ausgeblendet');
    }

    private function testExternalCmdbControllerCleanedUp(): void
    {
        $ctrl = (string) file_get_contents($this->rootDir . '/app/Controllers/Admin/ExternalCmdbController.php');
        $this->assertTrue(!str_contains($ctrl, 'Session::setFlash('), 'ExternalCmdbController nutzt kein ungültiges Session::setFlash() mehr');
        $this->assertTrue(!str_contains($ctrl, 'Session::getFlash('), 'ExternalCmdbController konsumiert keine Flashes mehr manuell');
        $this->assertTrue(substr_count($ctrl, 'Session::flash(') >= 14, 'ExternalCmdbController nutzt durchgängig Session::flash()');
    }

    private function testI18nKeysPresentInDeAndEn(): void
    {
        /** @var array<string, mixed> $de */
        $de = require $this->rootDir . '/lang/de/js.php';
        /** @var array<string, mixed> $en */
        $en = require $this->rootDir . '/lang/en/js.php';

        $this->assertTrue(is_string($de['modal']['dismiss_all'] ?? null) && trim($de['modal']['dismiss_all']) !== '', 'DE-Key modal.dismiss_all vorhanden');
        $this->assertTrue(is_string($en['modal']['dismiss_all'] ?? null) && trim($en['modal']['dismiss_all']) !== '', 'EN-Key modal.dismiss_all vorhanden');
    }
}
