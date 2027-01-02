<?php
declare(strict_types=1);

namespace App\Enums;

enum DataPackageFormat: string
{
    case ZIP  = 'zip';
    case JSON = 'json';

    public function label(?string $locale = null): string
    {
        return match ($this) {
            self::ZIP  => \App\Core\Translator::trans('enums.data_package_format.label.zip', [], $locale),
            self::JSON => \App\Core\Translator::trans('enums.data_package_format.label.json', [], $locale),
        };
    }

    public function fileExtension(): string
    {
        return $this->value;
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::ZIP  => 'application/zip',
            self::JSON => 'application/json; charset=UTF-8',
        };
    }
}
