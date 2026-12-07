<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Kuratierte Enterprise-Farbpaletten sowie benutzerdefinierter Corporate-Design-Modus (F-062).
 */
enum ColorScheme: string
{
    case BLUE    = 'blue';
    case TEAL    = 'teal';
    case EMERALD = 'emerald';
    case INDIGO  = 'indigo';
    case AMBER   = 'amber';
    case SLATE   = 'slate';
    case CUSTOM  = 'custom';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.color_scheme.label.' . $this->value, [], $locale);
    }

    public function shortLabel(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.color_scheme.short_label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.color_scheme.description.' . $this->value, [], $locale);
    }

    public function isCustom(): bool
    {
        return $this === self::CUSTOM;
    }

    /**
     * Liefert die repräsentativen Basis- und Schriftfarben der Palette.
     *
     * @return array{
     *   primary_light: string,
     *   primary_dark: string,
     *   sidebar_bg: string,
     *   text_main: string,
     *   text_sidebar: string,
     *   text_on_primary: string
     * }
     */
    public function defaultColors(): array
    {
        return match ($this) {
            self::BLUE => [
                'primary_light'   => '#2563eb',
                'primary_dark'    => '#3b82f6',
                'sidebar_bg'      => '#0f172a',
                'text_main'       => '#0f172a',
                'text_sidebar'    => '#f8fafc',
                'text_on_primary' => '#ffffff',
            ],
            self::TEAL => [
                'primary_light'   => '#0d9488',
                'primary_dark'    => '#14b8a6',
                'sidebar_bg'      => '#0f292e',
                'text_main'       => '#0c2427',
                'text_sidebar'    => '#f0fdfa',
                'text_on_primary' => '#ffffff',
            ],
            self::EMERALD => [
                'primary_light'   => '#059669',
                'primary_dark'    => '#10b981',
                'sidebar_bg'      => '#0b241c',
                'text_main'       => '#09221a',
                'text_sidebar'    => '#ecfdf5',
                'text_on_primary' => '#ffffff',
            ],
            self::INDIGO => [
                'primary_light'   => '#4f46e5',
                'primary_dark'    => '#6366f1',
                'sidebar_bg'      => '#131633',
                'text_main'       => '#121530',
                'text_sidebar'    => '#f5f7ff',
                'text_on_primary' => '#ffffff',
            ],
            self::AMBER => [
                'primary_light'   => '#b45309',
                'primary_dark'    => '#f59e0b',
                'sidebar_bg'      => '#1c1917',
                'text_main'       => '#1c1917',
                'text_sidebar'    => '#fafaf9',
                'text_on_primary' => '#ffffff',
            ],
            self::SLATE => [
                'primary_light'   => '#334155',
                'primary_dark'    => '#94a3b8',
                'sidebar_bg'      => '#090d16',
                'text_main'       => '#0f172a',
                'text_sidebar'    => '#f8fafc',
                'text_on_primary' => '#ffffff',
            ],
            self::CUSTOM => [
                'primary_light'   => '#2563eb',
                'primary_dark'    => '#3b82f6',
                'sidebar_bg'      => '#0f172a',
                'text_main'       => '#0f172a',
                'text_sidebar'    => '#f8fafc',
                'text_on_primary' => '#ffffff',
            ],
        };
    }
}
