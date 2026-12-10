<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ColorSchemeService;

/**
 * Liefert das generierte Corporate-Design-Stylesheet (`storage/appearance/custom-scheme.css`)
 * CSP-konform und Read-Only-fähig über `/appearance/custom-scheme.css` aus (F-062).
 */
final class AppearanceController
{
    private const CSS_CACHE_MAX_AGE_SECONDS = 31536000;

    private ?ColorSchemeService $colorSchemeService;
    private string $customCssFilePath;

    public function __construct(
        ?ColorSchemeService $colorSchemeService = null,
        ?string $customCssFilePath = null,
    ) {
        $this->colorSchemeService = $colorSchemeService;
        $this->customCssFilePath  = $customCssFilePath
            ?? (dirname(__DIR__, 2) . '/' . ColorSchemeService::CUSTOM_CSS_RELATIVE_PATH);
    }

    private function colorSchemeService(): ColorSchemeService
    {
        return $this->colorSchemeService ??= new ColorSchemeService(
            customCssFilePath: $this->customCssFilePath,
        );
    }

    /**
     * Liefert das aktive Custom-Farbschema-Stylesheet aus `storage/appearance/custom-scheme.css`
     * (mit automatischer Fallback-Generierung, falls noch nicht vorhanden oder schreibgeschützt).
     */
    public function serveCustomSchemeCss(Request $request): void
    {
        $css = null;

        // Hot-Path ohne DB-Verbindung: bereits generiertes Stylesheet direkt aus storage/appearance/ lesen
        if ($this->colorSchemeService === null && is_file($this->customCssFilePath) && is_readable($this->customCssFilePath)) {
            $content = @file_get_contents($this->customCssFilePath);
            if (is_string($content) && trim($content) !== '') {
                $css = $content;
            }
        }

        if ($css === null) {
            $css = $this->colorSchemeService()->getCustomSchemeCss();
        }

        $maxAge = $request->query('v') !== null ? self::CSS_CACHE_MAX_AGE_SECONDS : 300;
        Response::css($css, 200, $maxAge);
    }
}
