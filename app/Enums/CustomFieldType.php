<?php
declare(strict_types=1);

namespace App\Enums;

enum CustomFieldType: string
{
    case TEXT     = 'text';
    case TEXTAREA = 'textarea';
    case NUMBER   = 'number';
    case SELECT   = 'select';
    case DATE     = 'date';
    case CHECKBOX = 'checkbox';

    public function label(): string
    {
        return match ($this) {
            self::TEXT     => 'Einzeiliger Text (Text)',
            self::TEXTAREA => 'Mehrzeiliger Text (Textarea)',
            self::NUMBER   => 'Zahlenwert (Number)',
            self::SELECT   => 'Auswahlfeld (Dropdown)',
            self::DATE     => 'Datum (Date)',
            self::CHECKBOX => 'Kontrollkästchen (Checkbox)',
        };
    }

    public function inputType(): string
    {
        return match ($this) {
            self::TEXT     => 'text',
            self::TEXTAREA => 'textarea',
            self::NUMBER   => 'number',
            self::SELECT   => 'select',
            self::DATE     => 'date',
            self::CHECKBOX => 'checkbox',
        };
    }
}
