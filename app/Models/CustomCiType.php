<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Translator;
use App\Core\View;
use App\Enums\CiType;

/**
 * Wert-Objekt für benutzerdefinierte CMDB-Gerätetypen (F-109).
 *
 * Bietet dieselbe öffentliche Oberfläche (`$value`, `label()`, `icon()`, `svg()`, `iconKey()`)
 * wie `App\Enums\CiType`, sodass alle Views, Services und Formatter nahtlos sowohl
 * mit den 6 eingebauten Standard-Typen als auch mit eigenen Gerätetypen arbeiten können.
 */
final class CustomCiType
{
    public const DEFAULT_ICON = 'layers';
    public const SLUG_PATTERN = '/^[a-z][a-z0-9_-]{1,39}$/';

    /** @var list<string> */
    public const RESERVED_SLUGS = [
        'create',
        'new',
        'edit',
        'update',
        'delete',
        'store',
        'all',
        'none',
        '_shared',
        'shared',
    ];

    /** @var list<string> */
    public const ALLOWED_ICONS = [
        'printer',
        'smartphone',
        'monitor',
        'tablet',
        'phone',
        'wifi',
        'hard-drive',
        'battery-charging',
        'server',
        'workstation',
        'network',
        'package',
        'cloud',
        'database',
        'cpu',
        'camera',
        'plug',
        'shield',
        'key',
        'globe',
        'layers',
        'tool',
        'sliders',
        'tag',
        'building',
        'zap',
        'terminal',
    ];

    /** @var array<string, array{label: ?string, icon: ?string}> */
    private static array $metadataCache = [];

    public function __construct(
        public readonly string $value,
        public readonly ?string $displayName = null,
        public readonly ?string $iconName = null,
    ) {}

    public static function registerMetadata(string $typeKey, ?string $label, ?string $icon): void
    {
        $key = strtolower(trim($typeKey));
        if ($key === '') {
            return;
        }
        $cleanLabel = $label !== null && trim($label) !== '' ? trim($label) : null;
        $cleanIcon = $icon !== null && self::isAllowedIcon(trim($icon)) ? trim($icon) : null;
        self::$metadataCache[$key] = [
            'label' => $cleanLabel,
            'icon'  => $cleanIcon,
        ];
    }

    /**
     * @return array{label: ?string, icon: ?string}|null
     */
    public static function lookupMetadata(string $typeKey): ?array
    {
        $key = strtolower(trim($typeKey));
        return self::$metadataCache[$key] ?? null;
    }

    public static function clearMetadataCache(): void
    {
        self::$metadataCache = [];
    }

    public static function resolve(string $value, ?string $displayName = null, ?string $iconName = null): CiType|self
    {
        $normalized = strtolower(trim($value));
        if ($normalized === '') {
            return CiType::SERVER;
        }

        $builtIn = CiType::tryFrom($normalized);
        if ($builtIn !== null) {
            return $builtIn;
        }

        $cleanLabel = $displayName !== null && trim($displayName) !== '' ? trim($displayName) : null;
        $cleanIcon = $iconName !== null && self::isAllowedIcon(trim($iconName)) ? trim($iconName) : null;

        if ($cleanLabel !== null || $cleanIcon !== null) {
            $cached = self::$metadataCache[$normalized] ?? ['label' => null, 'icon' => null];
            self::registerMetadata(
                $normalized,
                $cleanLabel ?? $cached['label'],
                $cleanIcon ?? $cached['icon'],
            );
        }

        return new self($normalized, $cleanLabel, $cleanIcon);
    }

    public static function resolveOptional(?string $value, ?string $displayName = null, ?string $iconName = null): CiType|self|null
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        return self::resolve($value, $displayName, $iconName);
    }

    public static function normalizeSlug(string $raw): string
    {
        $slug = strtr(trim($raw), [
            'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue',
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue',
            'ß' => 'ss',
        ]);
        $slug = strtolower($slug);
        $slug = (string) preg_replace('/[^a-z0-9_-]+/', '_', $slug);
        $slug = (string) preg_replace('/_+/', '_', $slug);
        $slug = trim($slug, '_-');
        if (strlen($slug) > 40) {
            $slug = trim(substr($slug, 0, 40), '_-');
        }
        return $slug;
    }

    public static function isValidSlug(string $slug): bool
    {
        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            return false;
        }
        return !in_array($slug, self::RESERVED_SLUGS, true);
    }

    public static function isAllowedIcon(string $icon): bool
    {
        return in_array($icon, self::ALLOWED_ICONS, true);
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public static function iconChoices(?string $locale = null): array
    {
        $choices = [];
        foreach (self::ALLOWED_ICONS as $iconKey) {
            $transKey = 'admin_templates.cmdb_templates.icons.' . str_replace('-', '_', $iconKey);
            $translated = Translator::trans($transKey, [], $locale);
            $choices[] = [
                'key'   => $iconKey,
                'label' => $translated !== $transKey ? $translated : ucwords(str_replace('-', ' ', $iconKey)),
            ];
        }
        return $choices;
    }

    public function label(?string $locale = null): string
    {
        if ($this->displayName !== null && trim($this->displayName) !== '') {
            return trim($this->displayName);
        }

        $cached = self::lookupMetadata($this->value);
        if ($cached !== null && $cached['label'] !== null && trim($cached['label']) !== '') {
            return trim($cached['label']);
        }

        return ucwords(str_replace(['_', '-'], ' ', $this->value));
    }

    public function iconKey(): string
    {
        if ($this->iconName !== null && self::isAllowedIcon(trim($this->iconName))) {
            return trim($this->iconName);
        }

        $cached = self::lookupMetadata($this->value);
        if ($cached !== null && $cached['icon'] !== null && self::isAllowedIcon($cached['icon'])) {
            return $cached['icon'];
        }

        return self::DEFAULT_ICON;
    }

    public function icon(): string
    {
        return View::svgIcon($this->iconKey());
    }

    public function svg(): string
    {
        return $this->icon();
    }

    public function equals(CiType|self|string $other): bool
    {
        $otherVal = is_string($other) ? strtolower(trim($other)) : $other->value;
        return $this->value === $otherVal;
    }
}
