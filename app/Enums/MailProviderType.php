<?php

declare(strict_types=1);

namespace App\Enums;

enum MailProviderType: string
{
    case MS_GRAPH  = 'ms_graph';
    case IMAP_SMTP = 'imap_smtp';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.mail_provider_type.label.' . $this->value, [], $locale);
    }

    public function isMsGraph(): bool
    {
        return $this === self::MS_GRAPH;
    }

    public function isImapSmtp(): bool
    {
        return $this === self::IMAP_SMTP;
    }
}
