<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisiertes Wert-Objekt für eine benutzerdefinierte Hell- oder Dunkel-Palette im Corporate-Design-Studio (F-116).
 *
 * Umfasst 7 direkt konfigurierbare Kernfarben sowie 20 optionale Feintuning-Overrides
 * (`null` = automatische harmonische Ableitung aus den Kernfarben).
 */
readonly class CustomModePaletteDto
{
    /** @var list<string> */
    public const CORE_KEYS = [
        'primary',
        'text_on_primary',
        'bg_body',
        'bg_surface',
        'text_main',
        'bg_sidebar',
        'text_sidebar_main',
    ];

    /** @var list<string> */
    public const OVERRIDE_KEYS = [
        // 1. Flächen & Tabellen
        'bg_surface_elevated',
        'bg_surface_hover',
        'bg_surface_stripe',
        // 2. Rahmen & Formulare
        'border_color',
        'bg_input',
        'border_input',
        'border_input_hover',
        // 3. Typografie-Nuancen
        'text_secondary',
        'text_muted',
        'text_sidebar_muted',
        // 4. Sidebar & Topbar
        'bg_sidebar_elevated',
        'border_sidebar',
        'bg_topbar',
        'border_topbar',
        'text_topbar',
        // 5. Primär-/Akzent-Nuancen
        'primary_hover',
        'primary_light',
        'primary_subtle',
        'primary_border',
        'primary_text_strong',
    ];

    /** @var array<string, list<string>> */
    public const OVERRIDE_GROUPS = [
        'surfaces'        => ['bg_surface_elevated', 'bg_surface_hover', 'bg_surface_stripe'],
        'borders_forms'   => ['border_color', 'bg_input', 'border_input', 'border_input_hover'],
        'typography'      => ['text_secondary', 'text_muted', 'text_sidebar_muted'],
        'navigation'      => ['bg_sidebar_elevated', 'border_sidebar', 'bg_topbar', 'border_topbar', 'text_topbar'],
        'primary_accents' => ['primary_hover', 'primary_light', 'primary_subtle', 'primary_border', 'primary_text_strong'],
    ];

    /** @var array<string, string> */
    public const TOKEN_TO_CSS_VAR = [
        'primary'             => '--primary',
        'text_on_primary'     => '--text-on-primary',
        'bg_body'             => '--bg-body',
        'bg_surface'          => '--bg-surface',
        'text_main'           => '--text-main',
        'bg_sidebar'          => '--bg-sidebar',
        'text_sidebar_main'   => '--text-sidebar-main',
        'bg_surface_elevated' => '--bg-surface-elevated',
        'bg_surface_hover'    => '--bg-surface-hover',
        'bg_surface_stripe'   => '--bg-surface-stripe',
        'border_color'        => '--border-color',
        'bg_input'            => '--bg-input',
        'border_input'        => '--border-input',
        'border_input_hover'  => '--border-input-hover',
        'text_secondary'      => '--text-secondary',
        'text_muted'          => '--text-muted',
        'text_sidebar_muted'  => '--text-sidebar-muted',
        'bg_sidebar_elevated' => '--bg-sidebar-elevated',
        'border_sidebar'      => '--border-sidebar',
        'bg_topbar'           => '--bg-topbar',
        'border_topbar'       => '--border-topbar',
        'text_topbar'         => '--text-topbar',
        'primary_hover'       => '--primary-hover',
        'primary_light'       => '--primary-light',
        'primary_subtle'      => '--primary-subtle',
        'primary_border'      => '--primary-border',
        'primary_text_strong' => '--primary-text-strong',
    ];

    /**
     * @param array<string, ?string> $overrides Schlüssel aus OVERRIDE_KEYS mit `#rrggbb` oder `null` (Auto)
     */
    public function __construct(
        public string $primary,
        public string $textOnPrimary,
        public string $bgBody,
        public string $bgSurface,
        public string $textMain,
        public string $bgSidebar,
        public string $textSidebarMain,
        public array $overrides = [],
    ) {
    }

    public static function defaultLight(): self
    {
        return new self(
            primary:         '#2563eb',
            textOnPrimary:   '#ffffff',
            bgBody:          '#f1f5f9',
            bgSurface:       '#ffffff',
            textMain:        '#0f172a',
            bgSidebar:       '#0f172a',
            textSidebarMain: '#f8fafc',
            overrides:       self::emptyOverrides(),
        );
    }

    public static function defaultDark(): self
    {
        return new self(
            primary:         '#3b82f6',
            textOnPrimary:   '#ffffff',
            bgBody:          '#0f172a',
            bgSurface:       '#1e293b',
            textMain:        '#f1f5f9',
            bgSidebar:       '#090d16',
            textSidebarMain: '#f8fafc',
            overrides:       self::emptyOverrides(),
        );
    }

    /**
     * @return array<string, null>
     */
    public static function emptyOverrides(): array
    {
        $map = [];
        foreach (self::OVERRIDE_KEYS as $key) {
            $map[$key] = null;
        }
        return $map;
    }

    public function override(string $key): ?string
    {
        $val = $this->overrides[$key] ?? null;
        return is_string($val) && $val !== '' ? $val : null;
    }

    /**
     * @return array<string, string>
     */
    public function coreMap(): array
    {
        return [
            'primary'           => $this->primary,
            'text_on_primary'   => $this->textOnPrimary,
            'bg_body'           => $this->bgBody,
            'bg_surface'        => $this->bgSurface,
            'text_main'         => $this->textMain,
            'bg_sidebar'        => $this->bgSidebar,
            'text_sidebar_main' => $this->textSidebarMain,
        ];
    }

    /**
     * @return array{core: array<string, string>, overrides: array<string, ?string>}
     */
    public function toArray(): array
    {
        $normalizedOverrides = self::emptyOverrides();
        foreach (self::OVERRIDE_KEYS as $key) {
            $val = $this->overrides[$key] ?? null;
            $normalizedOverrides[$key] = is_string($val) && $val !== '' ? strtolower($val) : null;
        }

        return [
            'core'      => $this->coreMap(),
            'overrides' => $normalizedOverrides,
        ];
    }

    public function activeOverrideCount(): int
    {
        $count = 0;
        foreach (self::OVERRIDE_KEYS as $key) {
            if ($this->override($key) !== null) {
                $count++;
            }
        }
        return $count;
    }
}
