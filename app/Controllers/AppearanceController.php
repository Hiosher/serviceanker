<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\BrandingService;
use App\Services\ColorSchemeService;

/**
 * Liefert das generierte Corporate-Design-Stylesheet (`storage/appearance/custom-scheme.css`, F-062)
 * sowie hochgeladene White-Labeling-Assets (`storage/appearance/branding/*`, F-116)
 * CSP-konform, Read-Only-fähig und mit `realpath()`-Containment aus.
 */
final class AppearanceController
{
    private const ASSET_CACHE_MAX_AGE_SECONDS = 31536000;

    private ?ColorSchemeService $colorSchemeService;
    private ?BrandingService $brandingService;
    private string $customCssFilePath;

    public function __construct(
        ?ColorSchemeService $colorSchemeService = null,
        ?string $customCssFilePath = null,
        ?BrandingService $brandingService = null,
    ) {
        $this->colorSchemeService = $colorSchemeService;
        $this->brandingService    = $brandingService;
        $this->customCssFilePath  = $customCssFilePath
            ?? (dirname(__DIR__, 2) . '/' . ColorSchemeService::CUSTOM_CSS_RELATIVE_PATH);
    }

    private function colorSchemeService(): ColorSchemeService
    {
        return $this->colorSchemeService ??= new ColorSchemeService(
            customCssFilePath: $this->customCssFilePath,
        );
    }

    private function brandingService(): BrandingService
    {
        return $this->brandingService ??= new BrandingService();
    }

    /**
     * Liefert das aktive Custom-Farbschema-Stylesheet aus `storage/appearance/custom-scheme.css`.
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

        $maxAge = $request->query('v') !== null ? self::ASSET_CACHE_MAX_AGE_SECONDS : 300;
        Response::css($css, 200, $maxAge);
    }

    /**
     * Liefert das hochgeladene Markenlogo für helle Flächen (F-116).
     */
    public function serveBrandLogoLight(Request $request): void
    {
        $this->serveBrandAsset($request, 'logo_light');
    }

    /**
     * Liefert das hochgeladene Markenlogo für dunkle Flächen / Sidebar (F-116).
     */
    public function serveBrandLogoDark(Request $request): void
    {
        $this->serveBrandAsset($request, 'logo_dark');
    }

    /**
     * Liefert das hochgeladene Favicon (F-116).
     */
    public function serveFavicon(Request $request): void
    {
        $this->serveBrandAsset($request, 'favicon');
    }

    private function serveBrandAsset(Request $request, string $slot): void
    {
        $asset = $this->brandingService()->resolveAssetFile($slot);
        if ($asset === null) {
            Response::abort($request, 404, 'Branding-Datei nicht gefunden.');
        }

        $maxAge = $request->query('v') !== null ? self::ASSET_CACHE_MAX_AGE_SECONDS : 300;
        Response::inlineAsset(
            filePath:      $asset['path'],
            mimeType:      $asset['mime'],
            maxAgeSeconds: $maxAge,
            sandboxCsp:    $asset['isSvg'],
        );
    }
}
