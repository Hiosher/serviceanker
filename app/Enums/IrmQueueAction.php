<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmQueueAction: string
{
    case GRANT  = 'grant';
    case REVOKE = 'revoke';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_queue_action.label.' . $this->value, [], $locale);
    }
}
