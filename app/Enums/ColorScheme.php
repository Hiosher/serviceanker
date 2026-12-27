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

    /**
     * Liefert vollständige Hell- und Dunkel-Kernfarben zur 1-Klick-Übernahme
     * als Startvorlage im Corporate-Design-Studio (F-116).
     *
     * @return array{
     *   dark_mood: string,
     *   light: array<string, string>,
     *   dark: array<string, string>
     * }
     */
    public function studioPreset(): array
    {
        return match ($this) {
            self::BLUE, self::CUSTOM => [
                'dark_mood' => DarkModeMood::SLATE->value,
                'light' => [
                    'primary'           => '#2563eb',
                    'text_on_primary'   => '#ffffff',
                    'bg_body'           => '#f1f5f9',
                    'bg_surface'        => '#ffffff',
                    'text_main'         => '#0f172a',
                    'bg_sidebar'        => '#0f172a',
                    'text_sidebar_main' => '#f8fafc',
                ],
                'dark' => [
                    'primary'           => '#3b82f6',
                    'text_on_primary'   => '#ffffff',
                    'bg_body'           => '#0f172a',
                    'bg_surface'        => '#1e293b',
                    'text_main'         => '#f1f5f9',
                    'bg_sidebar'        => '#090d16',
                    'text_sidebar_main' => '#f8fafc',
                ],
            ],
            self::TEAL => [
                'dark_mood' => DarkModeMood::TINTED->value,
                'light' => [
                    'primary'           => '#0d9488',
                    'text_on_primary'   => '#ffffff',
                    'bg_body'           => '#f0f7f7',
                    'bg_surface'        => '#ffffff',
                    'text_main'         => '#0c2427',
                    'bg_sidebar'        => '#0f292e',
                    'text_sidebar_main' => '#f0fdfa',
                ],
                'dark' => [
                    'primary'           => '#14b8a6',
                    'text_on_primary'   => '#042f2e',
                    'bg_body'           => '#0b181b',
                    'bg_surface'        => '#132529',
                    'text_main'         => '#ecfdfb',
                    'bg_sidebar'        => '#08181b',
                    'text_sidebar_main' => '#f0fdfa',
                ],
            ],
            self::EMERALD => [
                'dark_mood' => DarkModeMood::TINTED->value,
                'light' => [
                    'primary'           => '#059669',
                    'text_on_primary'   => '#ffffff',
                    'bg_body'           => '#f0f7f3',
                    'bg_surface'        => '#ffffff',
                    'text_main'         => '#09221a',
                    'bg_sidebar'        => '#0b241c',
                    'text_sidebar_main' => '#ecfdf5',
                ],
                'dark' => [
                    'primary'           => '#10b981',
                    'text_on_primary'   => '#022c22',
                    'bg_body'           => '#091712',
                    'bg_surface'        => '#12261f',
                    'text_main'         => '#ecfdf5',
                    'bg_sidebar'        => '#061611',
                    'text_sidebar_main' => '#ecfdf5',
                ],
            ],
            self::INDIGO => [
                'dark_mood' => DarkModeMood::TINTED->value,
                'light' => [
                    'primary'           => '#4f46e5',
                    'text_on_primary'   => '#ffffff',
                    'bg_body'           => '#f2f3fa',
                    'bg_surface'        => '#ffffff',
                    'text_main'         => '#121530',
                    'bg_sidebar'        => '#131633',
                    'text_sidebar_main' => '#f5f7ff',
                ],
                'dark' => [
                    'primary'           => '#6366f1',
                    'text_on_primary'   => '#ffffff',
                    'bg_body'           => '#0e1022',
                    'bg_surface'        => '#191d38',
                    'text_main'         => '#eef2ff',
                    'bg_sidebar'        => '#0a0c1d',
                    'text_sidebar_main' => '#f5f7ff',
                ],
            ],
            self::AMBER => [
                'dark_mood' => DarkModeMood::NEUTRAL->value,
                'light' => [
                    'primary'           => '#b45309',
                    'text_on_primary'   => '#ffffff',
                    'bg_body'           => '#f7f5f2',
                    'bg_surface'        => '#ffffff',
                    'text_main'         => '#1c1917',
                    'bg_sidebar'        => '#1c1917',
                    'text_sidebar_main' => '#fafaf9',
                ],
                'dark' => [
                    'primary'           => '#f59e0b',
                    'text_on_primary'   => '#1c1917',
                    'bg_body'           => '#141210',
                    'bg_surface'        => '#201d1a',
                    'text_main'         => '#f5f5f4',
                    'bg_sidebar'        => '#0f0d0c',
                    'text_sidebar_main' => '#fafaf9',
                ],
            ],
            self::SLATE => [
                'dark_mood' => DarkModeMood::NEUTRAL->value,
                'light' => [
                    'primary'           => '#334155',
                    'text_on_primary'   => '#ffffff',
                    'bg_body'           => '#f1f5f9',
                    'bg_surface'        => '#ffffff',
                    'text_main'         => '#0f172a',
                    'bg_sidebar'        => '#090d16',
                    'text_sidebar_main' => '#f8fafc',
                ],
                'dark' => [
                    'primary'           => '#94a3b8',
                    'text_on_primary'   => '#0f172a',
                    'bg_body'           => '#0e1117',
                    'bg_surface'        => '#181d26',
                    'text_main'         => '#f1f5f9',
                    'bg_sidebar'        => '#060911',
                    'text_sidebar_main' => '#f8fafc',
                ],
            ],
        };
    }
}
