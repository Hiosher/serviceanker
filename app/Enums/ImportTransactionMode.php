<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportTransactionMode: string
{
    case ROLLBACK_ON_ERROR = 'rollback_on_error';
    case SKIP_ERRORS = 'skip_errors';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.import_transaction_mode.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.import_transaction_mode.description.' . $this->value, [], $locale);
    }
}
