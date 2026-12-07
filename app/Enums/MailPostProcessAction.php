<?php

declare(strict_types=1);

namespace App\Enums;

enum MailPostProcessAction: string
{
    case MARK_READ       = 'mark_read';
    case MOVE_TO_ARCHIVE = 'move_to_archive';
    case DELETE          = 'delete';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.mail_post_process_action.label.' . $this->value, [], $locale);
    }
}
