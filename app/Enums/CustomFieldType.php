<?php
declare(strict_types=1);

namespace App\Enums;

enum CustomFieldType: string
{
    case TEXT           = 'text';
    case TEXTAREA       = 'textarea';
    case NUMBER         = 'number';
    case SELECT         = 'select';
    case DATE           = 'date';
    case CHECKBOX       = 'checkbox';
    case CMDB_CI        = 'cmdb_ci';
    case CMDB_ATTRIBUTE = 'cmdb_attribute';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.custom_field_type.label.' . $this->value, [], $locale);
    }

    public function inputType(): string
    {
        return match ($this) {
            self::TEXT           => 'text',
            self::TEXTAREA       => 'textarea',
            self::NUMBER         => 'number',
            self::SELECT         => 'select',
            self::DATE           => 'date',
            self::CHECKBOX       => 'checkbox',
            self::CMDB_CI        => 'select',
            self::CMDB_ATTRIBUTE => 'text',
        };
    }
}
