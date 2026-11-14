<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\DTOs\InboundEmailAttachmentDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\MsGraphTokenResponseDto;
use App\Models\MailQueueItem;

/**
 * Vertrags-Schnittstelle für die Microsoft Graph REST API v1.0 und Entra ID OAuth 2.0 (F-035).
 *
 * Kapselt den Client-Credentials-Tokenabruf, das Auslesen und Nachbearbeiten eingehender
 * Exchange-Online-Nachrichten (inkl. Anhängen) sowie den ausgehenden Mailversand über `/sendMail`.
 */
interface MsGraphClientInterface
{
    /**
     * Fordert ein OAuth 2.0 Bearer-Token über Microsoft Entra ID an.
     */
    public function acquireToken(string $tenantId, string $clientId, string $clientSecret): MsGraphTokenResponseDto;

    /**
     * Liest Metadaten eines Postfach-Ordners aus (z. B. id, displayName, unreadItemCount).
     *
     * @return array{id: string, displayName: string, totalItemCount: int, unreadItemCount: int}
     */
    public function fetchFolderInfo(string $accessToken, string $mailboxUpn, string $folder = 'Inbox'): array;

    /**
     * Ruft ungelesene Nachrichten aus dem angegebenen Ordner ab.
     *
     * @return list<InboundEmailDto>
     */
    public function fetchUnreadMessages(string $accessToken, string $mailboxUpn, string $folder = 'Inbox', int $top = 25): array;

    /**
     * Ruft Dateianhänge für eine bestimmte Nachricht ab.
     *
     * @return list<InboundEmailAttachmentDto>
     */
    public function fetchAttachments(string $accessToken, string $mailboxUpn, string $messageId): array;

    /**
     * Markiert eine Nachricht als gelesen (isRead = true).
     */
    public function markAsRead(string $accessToken, string $mailboxUpn, string $messageId): void;

    /**
     * Verschiebt eine Nachricht in einen Zielordner (z. B. Archiv).
     */
    public function moveToFolder(string $accessToken, string $mailboxUpn, string $messageId, string $destinationFolderIdOrName): void;

    /**
     * Löscht eine Nachricht aus dem Postfach.
     */
    public function deleteMessage(string $accessToken, string $mailboxUpn, string $messageId): void;

    /**
     * Versendet eine Nachricht aus der mail_queue über die Microsoft Graph API (/sendMail).
     */
    public function sendMail(string $accessToken, string $mailboxUpn, MailQueueItem $item, string $fromAddress, string $fromName): void;

    /**
     * Versendet eine beliebige E-Mail (z. B. für Verbindungstests) über die Microsoft Graph API.
     *
     * @param array<string, string> $extraHeaders
     */
    public function sendRawMail(
        string $accessToken,
        string $mailboxUpn,
        string $toEmail,
        ?string $toName,
        string $subject,
        string $bodyText,
        string $fromAddress,
        string $fromName,
        ?string $inReplyTo = null,
        array $extraHeaders = [],
    ): void;
}
