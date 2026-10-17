<?php

declare(strict_types=1);

namespace App\Enums;

enum MailProviderType: string
{
    case MS_GRAPH  = 'ms_graph';
    case IMAP_SMTP = 'imap_smtp';

    public function label(): string
    {
        return match ($this) {
            self::MS_GRAPH  => 'Microsoft Graph (OAuth 2.0)',
            self::IMAP_SMTP => 'Klassisch (IMAP / SMTP)',
        };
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
