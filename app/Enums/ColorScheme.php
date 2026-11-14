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

    public function label(): string
    {
        return match ($this) {
            self::BLUE    => 'ServiceAnker Blau (Standard)',
            self::TEAL    => 'Ozean & Petrol (Teal)',
            self::EMERALD => 'Smaragd & Natur (Emerald)',
            self::INDIGO  => 'Königlich Indigo (Indigo)',
            self::AMBER   => 'Bernstein & Kupfer (Amber)',
            self::SLATE   => 'Schiefer & Monochrom (Slate)',
            self::CUSTOM  => 'Eigenes Corporate-Design (Benutzerdefiniert)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::BLUE    => 'Standard-Blau',
            self::TEAL    => 'Ozean / Petrol',
            self::EMERALD => 'Smaragd',
            self::INDIGO  => 'Indigo',
            self::AMBER   => 'Bernstein / Kupfer',
            self::SLATE   => 'Schiefer / Neutral',
            self::CUSTOM  => 'Benutzerdefiniert',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::BLUE    => 'Klassisches, klares ITSM-Blau mit dunkelblauer Schiefer-Seitenleiste und kühler Schiefer-Typografie.',
            self::TEAL    => 'Ruhige, augenschonende Petrol- und Meeresblautöne mit tiefdunkler Ozean-Typografie für den Schichtbetrieb.',
            self::EMERALD => 'Souveränes Smaragdgrün mit tiefdunkler Wald-Seitenleiste und harmonisch abgestimmter Natur-Typografie.',
            self::INDIGO  => 'Modernes Indigo-Violett mit nachtblauer Seitenleiste und kontraststarker Indigo-Schiefer-Schrift.',
            self::AMBER   => 'Warme Kupfer- und Bernsteinausprägung mit Anthrazit-Seitenleiste und warmer Espresso-Steingrau-Schrift.',
            self::SLATE   => 'Zurückhaltendes, fast monochromes Graphit- und Schiefer-Schema für maximalen Inhaltsfokus.',
            self::CUSTOM  => 'Freie Wahl von Primär-, Sidebar- und Schriftfarben (Haupttext, Sidebar-Text, Button-Text) mit WCAG-Prüfung.',
        };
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
