<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum LogSeverity: string
{
    case ERROR   = 'error';
    case WARNING = 'warning';
    case NOTICE  = 'notice';
    case INFO    = 'info';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.log_severity.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ERROR   => 'badge-danger',
            self::WARNING => 'badge-warning',
            self::NOTICE  => 'badge-info',
            self::INFO    => 'badge-neutral',
        };
    }

    public static function tryFromInput(?string $value): ?self
    {
        if ($value === null) {
            return null;
        }
        $normalized = strtolower(trim($value));
        if ($normalized === '' || $normalized === 'all') {
            return null;
        }

        return self::tryFrom($normalized);
    }
}
