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
            self::BLUE    => 'Klassisches, klares ITSM-Blau mit dunkelblauer Schiefer-Seitenleiste für hohe visuelle Orientierung.',
            self::TEAL    => 'Ruhige, augenschonende Petrol- und Meeresblautöne für lange Schicht- und Leitstand-Einsätze.',
            self::EMERALD => 'Souveränes Smaragdgrün mit tiefdunkler Wald-Seitenleiste – beliebt im Umwelt-, Gesundheits- und Kommunalsektor.',
            self::INDIGO  => 'Modernes Indigo-Violett mit nachtblauer Seitenleiste für technologie- und entwicklungsorientierte Teams.',
            self::AMBER   => 'Warme Kupfer- und Bernsteinausprägung mit kontraststarker Anthrazit-Seitenleiste.',
            self::SLATE   => 'Zurückhaltendes, fast monochromes Graphit- und Schiefer-Schema für maximalen Inhaltsfokus.',
            self::CUSTOM  => 'Freie Wahl von Primär-/Akzentfarbe und Sidebar-Hintergrundfarbe mit automatischer WCAG-Nuancen-Ableitung.',
        };
    }

    public function isCustom(): bool
    {
        return $this === self::CUSTOM;
    }

    /**
     * Liefert die repräsentativen Basis-Farbwerte (Primärfarbe Hell, Primärfarbe Dunkel, Sidebar-Hintergrund) der Palette.
     *
     * @return array{primary_light: string, primary_dark: string, sidebar_bg: string}
     */
    public function defaultColors(): array
    {
        return match ($this) {
            self::BLUE => [
                'primary_light' => '#2563eb',
                'primary_dark'  => '#3b82f6',
                'sidebar_bg'    => '#0f172a',
            ],
            self::TEAL => [
                'primary_light' => '#0d9488',
                'primary_dark'  => '#14b8a6',
                'sidebar_bg'    => '#0f292e',
            ],
            self::EMERALD => [
                'primary_light' => '#059669',
                'primary_dark'  => '#10b981',
                'sidebar_bg'    => '#0b241c',
            ],
            self::INDIGO => [
                'primary_light' => '#4f46e5',
                'primary_dark'  => '#6366f1',
                'sidebar_bg'    => '#131633',
            ],
            self::AMBER => [
                'primary_light' => '#b45309',
                'primary_dark'  => '#f59e0b',
                'sidebar_bg'    => '#1c1917',
            ],
            self::SLATE => [
                'primary_light' => '#334155',
                'primary_dark'  => '#94a3b8',
                'sidebar_bg'    => '#090d16',
            ],
            self::CUSTOM => [
                'primary_light' => '#2563eb',
                'primary_dark'  => '#3b82f6',
                'sidebar_bg'    => '#0f172a',
            ],
        };
    }
}
