<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Support-Ebene eines Service-Centers im ESM / Incident Management (F-127).
 *
 * - `first_level`: Erstkontakt – für Endanwender bei manueller Störungserfassung sichtbar.
 * - `second_level`: Fachgruppe – für interne Weiterleitung/Eskalation sowie direktes CI-Routing
 *   (wenn am CI kein 1st-Level gepflegt ist).
 */
enum ServiceCenterSupportLevel: string
{
    case FIRST_LEVEL  = 'first_level';
    case SECOND_LEVEL = 'second_level';

    public static function fromNullable(?string $value): self
    {
        if ($value === null) {
            return self::FIRST_LEVEL;
        }
        return self::tryFrom(strtolower(trim($value))) ?? self::FIRST_LEVEL;
    }

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.service_center_support_level.label.' . $this->value, [], $locale);
    }

    public function shortLabel(?string $locale = null): string
    {
        return Translator::trans('enums.service_center_support_level.short.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::FIRST_LEVEL  => 'badge-info',
            self::SECOND_LEVEL => 'badge-neutral',
        };
    }

    public function isFirstLevel(): bool
    {
        return $this === self::FIRST_LEVEL;
    }

    public function isSecondLevel(): bool
    {
        return $this === self::SECOND_LEVEL;
    }
}
