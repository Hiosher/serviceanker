<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum ScannerProviderType: string
{
    case GENERIC_JSON = 'generic_json';
    case SARIF        = 'sarif';
    case CSV_CUSTOM   = 'csv_custom';
    case OPENVAS      = 'openvas';
    case TENABLE      = 'tenable';
    case DEFENDER_TVM = 'defender_tvm';
    case QUALYS       = 'qualys';
    case WAZUH        = 'wazuh';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.scanner_provider_type.label.' . $this->value, [], $locale);
    }

    public function supportsPull(): bool
    {
        return match ($this) {
            self::OPENVAS, self::TENABLE, self::DEFENDER_TVM, self::QUALYS, self::WAZUH => true,
            default => false,
        };
    }

    public function supportsPush(): bool
    {
        return match ($this) {
            self::GENERIC_JSON, self::SARIF, self::WAZUH => true,
            default => false,
        };
    }

    public function supportsFileUpload(): bool
    {
        return match ($this) {
            self::GENERIC_JSON, self::SARIF, self::CSV_CUSTOM, self::OPENVAS, self::TENABLE, self::QUALYS => true,
            default => false,
        };
    }
}
