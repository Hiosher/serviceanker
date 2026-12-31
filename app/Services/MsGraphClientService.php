<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\InboundEmailAttachmentDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\MsGraphTokenResponseDto;
use App\Models\MailQueueItem;
use App\Services\Contracts\MsGraphClientInterface;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Konkrete cURL-Implementierung des Microsoft-Graph-Mail-Clients (OAuth2 Client Credentials Flow) (F-035).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Kommuniziert direkt über die Microsoft Graph REST API v1.0 ohne externe SDK-Abhängigkeiten (Zero-Dependency Core).
 * - Konvertiert eingehende HTML-Mails sicher in strukturierten Klartext und bewahrt die Graph-Nachrichten-ID
 *   (`x-graph-message-id`) für das anschließende Post-Processing (Mark-as-Read, Move-to-Folder, Delete).
 */
final class MsGraphClientService implements MsGraphClientInterface
{
    private const GRAPH_ENDPOINT              = 'https://graph.microsoft.com/v1.0';
    private const LOGIN_ENDPOINT              = 'https://login.microsoftonline.com';
    public const MAX_ATTACHMENTS_PER_EMAIL    = 20;
    public const MAX_SINGLE_ATTACHMENT_BYTES  = 26_214_400; // 25 MiB
    public const MAX_TOTAL_ATTACHMENTS_BYTES  = 26_214_400; // 25 MiB
    public const MAX_TEXT_BODY_BYTES          = 2_097_152;  // 2 MiB

    private DateTimeZone $utc;

    /**
     * @param Closure(string $method, string $url, array<string, string> $headers, ?string $body): array{status: int, body: string, headers: array<string, string>}|null $httpHandler
     */
    public function __construct(
        private ClockInterface $clock,
        private ?Closure $httpHandler = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. OAUTH2-TOKEN-ERWERB & EINGANGSPOSTFACH-OPERATIONEN (INBOUND)
    // =========================================================================

    public function acquireToken(string $tenantId, string $clientId, string $clientSecret): MsGraphTokenResponseDto
    {
        $tenantId = trim($tenantId);
        if ($tenantId === '' || trim($clientId) === '' || trim($clientSecret) === '') {
            throw new RuntimeException('Tenant-ID, Client-ID und Client-Secret dürfen nicht leer sein.');
        }

        $tokenUrl = sprintf('%s/%s/oauth2/v2.0/token', self::LOGIN_ENDPOINT, $this->encodePathSegment($tenantId, 'Tenant-ID'));
        $postFields = http_build_query([
            'client_id'     => trim($clientId),
            'client_secret' => trim($clientSecret),
            'grant_type'    => 'client_credentials',
            'scope'         => 'https://graph.microsoft.com/.default',
        ]);

        $response = $this->request('POST', $tokenUrl, [
            'Content-Type: application/x-www-form-urlencoded',
        ], $postFields);

        if ($response['status'] !== 200) {
            $errorJson = json_decode($response['body'], true);
            $errorDesc = $errorJson['error_description'] ?? $errorJson['error'] ?? $response['body'];
            throw new RuntimeException("OAuth2-Token-Abruf fehlgeschlagen (HTTP {$response['status']}): {$errorDesc}");
        }

        $data = json_decode($response['body'], true);
        if (!is_array($data) || empty($data['access_token'])) {
            throw new RuntimeException('Ungültige Antwort vom Microsoft Entra ID Token-Endpunkt erhalten.');
        }

        $expiresIn = isset($data['expires_in']) ? (int) $data['expires_in'] : 3600;
        $expiresAt = $this->clock->now()->modify("+{$expiresIn} seconds")->setTimezone($this->utc);

        return new MsGraphTokenResponseDto(
            accessToken:      (string) $data['access_token'],
            expiresInSeconds: $expiresIn,
            expiresAtUtc:     $expiresAt,
        );
    }

    public function fetchFolderInfo(string $accessToken, string $mailboxUpn, string $folder = 'Inbox'): array
    {
        $safeUpn    = $this->encodePathSegment($mailboxUpn, 'Postfach-UPN');
        $safeFolder = $this->encodePathSegment($folder !== '' ? $folder : 'Inbox', 'Ordner');
        $url        = sprintf('%s/users/%s/mailFolders/%s', self::GRAPH_ENDPOINT, $safeUpn, $safeFolder);

        $response = $this->request('GET', $url, [
            'Authorization: Bearer ' . trim($accessToken),
            'Accept: application/json',
        ]);

        if ($response['status'] !== 200) {
            $this->throwGraphError('Abruf der Postfach-Ordnerinformationen fehlgeschlagen', $response);
        }

        $data = json_decode($response['body'], true);
        if (!is_array($data)) {
            throw new RuntimeException('Ungültige Ordnerdaten von Microsoft Graph erhalten.');
        }

        return [
            'id'              => (string) ($data['id'] ?? ''),
            'displayName'     => (string) ($data['displayName'] ?? $folder),
            'totalItemCount'  => (int) ($data['totalItemCount'] ?? 0),
            'unreadItemCount' => (int) ($data['unreadItemCount'] ?? 0),
        ];
    }

    public function fetchUnreadMessages(string $accessToken, string $mailboxUpn, string $folder = 'Inbox', int $top = 25): array
    {
        $safeUpn    = $this->encodePathSegment($mailboxUpn, 'Postfach-UPN');
        $safeFolder = $this->encodePathSegment($folder !== '' ? $folder : 'Inbox', 'Ordner');
        $safeTop    = max(1, min(50, $top));

        $select = 'id,internetMessageId,subject,from,body,bodyPreview,receivedDateTime,hasAttachments,internetMessageHeaders';
        $filter = 'isRead eq false';

        $url = sprintf(
            '%s/users/%s/mailFolders/%s/messages?$filter=%s&$top=%d&$select=%s',
            self::GRAPH_ENDPOINT,
            $safeUpn,
            $safeFolder,
            urlencode($filter),
            $safeTop,
            urlencode($select)
        );

        $response = $this->request('GET', $url, [
            'Authorization: Bearer ' . trim($accessToken),
            'Accept: application/json',
        ]);

        if ($response['status'] !== 200) {
            $this->throwGraphError('Nachrichtenabruf über Microsoft Graph fehlgeschlagen', $response);
        }

        $data = json_decode($response['body'], true);
        if (!is_array($data) || !isset($data['value']) || !is_array($data['value'])) {
            return [];
        }

        $messages = [];
        foreach ($data['value'] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $rawId     = (string) ($item['id'] ?? '');
            $msgId     = (string) ($item['internetMessageId'] ?? ('<graph-' . $rawId . '@m365>'));
            $subject   = (string) ($item['subject'] ?? 'Ohne Betreff');
            $fromArray = $item['from']['emailAddress'] ?? [];
            $fromEmail = (string) ($fromArray['address'] ?? 'unknown@graph.local');
            $fromName  = (string) ($fromArray['name'] ?? $fromEmail);

            $bodyText = '';
            $bodyContentType = strtolower((string) ($item['body']['contentType'] ?? ''));
            $bodyContent     = substr((string) ($item['body']['content'] ?? ''), 0, self::MAX_TEXT_BODY_BYTES);

            if ($bodyContentType === 'html') {
                $bodyText = $this->convertHtmlToPlainText($bodyContent);
            } else {
                $bodyText = $bodyContent !== '' ? $bodyContent : (string) ($item['bodyPreview'] ?? '');
            }

            // Normalisierte Header parsen (inkl. geordneter Multi-Value-Liste für Authentication-Results, F-118)
            $normalizedHeaders = [];
            $headerLines       = [];
            $inReplyTo         = null;
            $references        = null;

            if (isset($item['internetMessageHeaders']) && is_array($item['internetMessageHeaders'])) {
                foreach ($item['internetMessageHeaders'] as $hdr) {
                    if (is_array($hdr) && isset($hdr['name'], $hdr['value'])) {
                        $hdrKey = strtolower(trim((string) $hdr['name']));
                        $hdrVal = trim((string) $hdr['value']);
                        $headerLines[$hdrKey][] = $hdrVal;
                        if (!isset($normalizedHeaders[$hdrKey])) {
                            $normalizedHeaders[$hdrKey] = $hdrVal;
                        }

                        if ($hdrKey === 'in-reply-to') {
                            $inReplyTo = $hdrVal;
                        } elseif ($hdrKey === 'references') {
                            $references = $hdrVal;
                        }
                    }
                }
            }

            $receivedAt = null;
            if (!empty($item['receivedDateTime'])) {
                try {
                    $receivedAt = new DateTimeImmutable((string) $item['receivedDateTime'], $this->utc);
                } catch (\Throwable) {
                    $receivedAt = $this->clock->now()->setTimezone($this->utc);
                }
            }

            // Optional: Anhänge nachladen, falls hasAttachments = true
            $attachments = [];
            if (!empty($item['hasAttachments']) && $rawId !== '') {
                try {
                    $attachments = $this->fetchAttachments($accessToken, $mailboxUpn, $rawId);
                } catch (\Throwable) {
                    $attachments = [];
                }
            }

            // rawId für spätere Post-Processing Aktionen in headers hinterlegen
            $normalizedHeaders['x-graph-message-id'] = $rawId;

            $messages[] = new InboundEmailDto(
                messageId:   $msgId,
                inReplyTo:   $inReplyTo,
                references:  $references,
                fromEmail:   $fromEmail,
                fromName:    $fromName,
                subject:     $subject,
                bodyText:    $bodyText,
                headers:     $normalizedHeaders,
                receivedAt:  $receivedAt,
                attachments: $attachments,
                headerLines: $headerLines,
            );
        }

        return $messages;
    }

    public function fetchAttachments(string $accessToken, string $mailboxUpn, string $messageId): array
    {
        $safeUpn = $this->encodePathSegment($mailboxUpn, 'Postfach-UPN');
        $safeId  = $this->encodePathSegment($messageId, 'Nachrichten-ID');
        $url     = sprintf('%s/users/%s/messages/%s/attachments', self::GRAPH_ENDPOINT, $safeUpn, $safeId);

        $response = $this->request('GET', $url, [
            'Authorization: Bearer ' . trim($accessToken),
            'Accept: application/json',
        ]);

        if ($response['status'] !== 200) {
            return [];
        }

        $data = json_decode($response['body'], true);
        if (!is_array($data) || !isset($data['value']) || !is_array($data['value'])) {
            return [];
        }

        $attachments = [];
        $totalBytes  = 0;
        $maxBase64Len = (int) ceil(self::MAX_SINGLE_ATTACHMENT_BYTES * 1.4) + 1024;
        foreach ($data['value'] as $att) {
            if (!is_array($att)) {
                continue;
            }
            if (count($attachments) >= self::MAX_ATTACHMENTS_PER_EMAIL || $totalBytes >= self::MAX_TOTAL_ATTACHMENTS_BYTES) {
                break;
            }

            $odataType = (string) ($att['@odata.type'] ?? '');
            if ($odataType !== '#microsoft.graph.fileAttachment' && !isset($att['contentBytes'])) {
                continue;
            }

            $declaredSize = isset($att['size']) ? (int) $att['size'] : 0;
            if ($declaredSize > self::MAX_SINGLE_ATTACHMENT_BYTES || ($declaredSize > 0 && ($totalBytes + $declaredSize) > self::MAX_TOTAL_ATTACHMENTS_BYTES)) {
                continue;
            }

            $fileName     = (string) ($att['name'] ?? 'anhang.dat');
            $mimeType     = (string) ($att['contentType'] ?? 'application/octet-stream');
            $rawBytesBase = (string) ($att['contentBytes'] ?? '');
            if ($rawBytesBase === '' || strlen($rawBytesBase) > $maxBase64Len) {
                continue;
            }

            $contentBytes = base64_decode($rawBytesBase, true);
            if ($contentBytes === false || $contentBytes === '') {
                continue;
            }

            $actualBytes = strlen($contentBytes);
            if ($actualBytes > self::MAX_SINGLE_ATTACHMENT_BYTES || ($totalBytes + $actualBytes) > self::MAX_TOTAL_ATTACHMENTS_BYTES) {
                continue;
            }

            $totalBytes += $actualBytes;
            $isInline = !empty($att['isInline']);

            $attachments[] = new InboundEmailAttachmentDto(
                fileName:     $fileName,
                mimeType:     $mimeType,
                contentBytes: $contentBytes,
                sizeBytes:    $actualBytes,
                isInline:     $isInline,
            );
        }

        return $attachments;
    }

    public function markAsRead(string $accessToken, string $mailboxUpn, string $messageId): void
    {
        $safeUpn = $this->encodePathSegment($mailboxUpn, 'Postfach-UPN');
        $safeId  = $this->encodePathSegment($messageId, 'Nachrichten-ID');
        $url     = sprintf('%s/users/%s/messages/%s', self::GRAPH_ENDPOINT, $safeUpn, $safeId);

        $response = $this->request('PATCH', $url, [
            'Authorization: Bearer ' . trim($accessToken),
            'Content-Type: application/json',
        ], json_encode(['isRead' => true]));

        if ($response['status'] !== 200 && $response['status'] !== 204) {
            $this->throwGraphError('Markieren als gelesen fehlgeschlagen', $response);
        }
    }

    public function moveToFolder(string $accessToken, string $mailboxUpn, string $messageId, string $destinationFolderIdOrName): void
    {
        $safeUpn = $this->encodePathSegment($mailboxUpn, 'Postfach-UPN');
        $safeId  = $this->encodePathSegment($messageId, 'Nachrichten-ID');
        $url     = sprintf('%s/users/%s/messages/%s/move', self::GRAPH_ENDPOINT, $safeUpn, $safeId);

        $payload = json_encode(['destinationId' => $destinationFolderIdOrName]);

        $response = $this->request('POST', $url, [
            'Authorization: Bearer ' . trim($accessToken),
            'Content-Type: application/json',
        ], $payload);

        if ($response['status'] !== 200 && $response['status'] !== 201) {
            $this->throwGraphError("Verschieben in Ordner '{$destinationFolderIdOrName}' fehlgeschlagen", $response);
        }
    }

    public function deleteMessage(string $accessToken, string $mailboxUpn, string $messageId): void
    {
        $safeUpn = $this->encodePathSegment($mailboxUpn, 'Postfach-UPN');
        $safeId  = $this->encodePathSegment($messageId, 'Nachrichten-ID');
        $url     = sprintf('%s/users/%s/messages/%s', self::GRAPH_ENDPOINT, $safeUpn, $safeId);

        $response = $this->request('DELETE', $url, [
            'Authorization: Bearer ' . trim($accessToken),
        ]);

        if ($response['status'] !== 204 && $response['status'] !== 200) {
            $this->throwGraphError('Löschen der Nachricht fehlgeschlagen', $response);
        }
    }

    // =========================================================================
    // 2. AUSGEHENDER E-MAIL-VERSAND (OUTBOUND) & INTERNE HTTP-HELFER
    // =========================================================================

    public function sendMail(string $accessToken, string $mailboxUpn, MailQueueItem $item, string $fromAddress, string $fromName): void
    {
        $this->sendRawMail(
            accessToken:  $accessToken,
            mailboxUpn:   $mailboxUpn,
            toEmail:      $item->recipientEmail,
            toName:       $item->recipientName,
            subject:      $item->subject,
            bodyText:     $item->bodyText,
            fromAddress:  $fromAddress,
            fromName:     $fromName,
            inReplyTo:    $item->inReplyToHeader,
            extraHeaders: [
                'Message-ID' => $item->messageIdHeader,
            ],
        );
    }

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
    ): void {
        $safeUpn = $this->encodePathSegment($mailboxUpn, 'Postfach-UPN');
        $url     = sprintf('%s/users/%s/sendMail', self::GRAPH_ENDPOINT, $safeUpn);

        $headersList = [
            ['name' => 'Auto-Submitted', 'value' => 'auto-generated'],
            ['name' => 'X-Auto-Response-Suppress', 'value' => 'All'],
            ['name' => 'Precedence', 'value' => 'bulk'],
        ];

        if ($inReplyTo !== null && trim($inReplyTo) !== '') {
            $headersList[] = ['name' => 'In-Reply-To', 'value' => trim($inReplyTo)];
            $headersList[] = ['name' => 'References', 'value' => trim($inReplyTo)];
        }

        foreach ($extraHeaders as $hk => $hv) {
            $headersList[] = ['name' => (string) $hk, 'value' => (string) $hv];
        }

        $payload = [
            'message' => [
                'subject' => $subject,
                'body' => [
                    'contentType' => 'Text',
                    'content'     => $bodyText,
                ],
                'from' => [
                    'emailAddress' => [
                        'address' => $fromAddress,
                        'name'    => $fromName,
                    ],
                ],
                'toRecipients' => [
                    [
                        'emailAddress' => [
                            'address' => $toEmail,
                            'name'    => $toName ?? $toEmail,
                        ],
                    ],
                ],
                'internetMessageHeaders' => $headersList,
            ],
            'saveToSentItems' => 'true',
        ];

        $jsonPayload = json_encode($payload, JSON_THROW_ON_ERROR);

        $response = $this->request('POST', $url, [
            'Authorization: Bearer ' . trim($accessToken),
            'Content-Type: application/json',
        ], $jsonPayload);

        if ($response['status'] !== 202 && $response['status'] !== 200) {
            $this->throwGraphError('E-Mail-Versand über Microsoft Graph fehlgeschlagen', $response);
        }
    }

    /**
     * Konvertiert HTML sauber und sicher in strukturierten Plaintext.
     */
    public function convertHtmlToPlainText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        // Scripts & Styles entfernen
        $text = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html) ?? $html;
        $text = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $text) ?? $text;

        // Zeilenumbrüche für typische Block-Elemente einfügen
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text) ?? $text;
        $text = preg_replace('/<\/(p|div|tr|li|h[1-6])>/i', "\n", $text) ?? $text;
        $text = preg_replace('/<(p|div|tr|li|h[1-6])\b[^>]*>/i', '', $text) ?? $text;

        // HTML-Tags strippen
        $text = strip_tags($text);

        // HTML-Entities dekodieren
        $text = html_entity_decode($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // Mehrfache Leerzeilen bereinigen
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Kodiert ein Microsoft-Graph-URL-Pfadsegment sicher per RFC 3986 (`rawurlencode`)
     * und blockiert Pfad-Traversal (`.`, `..`, `/`, `\`, Steuerzeichen; SA-AUD-L07).
     */
    private function encodePathSegment(string $raw, string $label): string
    {
        $trimmed = trim($raw);
        if (
            $trimmed === ''
            || $trimmed === '.'
            || $trimmed === '..'
            || strpbrk($trimmed, "/\\\r\n\0") !== false
        ) {
            throw new RuntimeException("Ungültiges Microsoft-Graph-Pfadsegment ({$label}).");
        }
        return rawurlencode($trimmed);
    }

    /**
     * @param array<int, string> $headers
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $safeHeaders = \App\Core\UrlSafetyValidator::assertSafeHttpHeaders($headers);

        if ($this->httpHandler !== null) {
            $hdrMap = [];
            foreach ($safeHeaders as $h) {
                if (str_contains($h, ':')) {
                    [$k, $v] = explode(':', $h, 2);
                    $hdrMap[strtolower(trim($k))] = trim($v);
                }
            }
            return ($this->httpHandler)($method, $url, $hdrMap, $body);
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP curl extension ist nicht installiert.');
        }

        $validatedUrl = \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($url, allowPrivate: false, resolveDns: true, contextLabel: 'Microsoft Graph API', requireDnsResolution: true);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $safeHeaders);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        \App\Core\UrlSafetyValidator::applyCurlOptions($ch, $validatedUrl['host'], $validatedUrl['port'], $validatedUrl['resolved_ips']);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $execResult = \App\Core\UrlSafetyValidator::execCurlBounded($ch, 25 * 1024 * 1024);
        curl_close($ch);

        if ($execResult['truncated']) {
            throw new RuntimeException('Antwort der Microsoft Graph API überschreitet die maximale Größe.');
        }

        if ($execResult['error'] !== '') {
            throw new RuntimeException("HTTP-Verbindung fehlgeschlagen: {$execResult['error']}");
        }

        return [
            'status'  => $execResult['http_code'],
            'body'    => is_string($execResult['body']) ? $execResult['body'] : '',
            'headers' => [],
        ];
    }

    /**
     * @param array{status: int, body: string, headers: array<string, string>} $response
     */
    private function throwGraphError(string $prefix, array $response): never
    {
        $errJson = json_decode($response['body'], true);
        $message = $errJson['error']['message'] ?? $errJson['message'] ?? $response['body'];
        $code    = $errJson['error']['code'] ?? 'HTTP_' . $response['status'];

        throw new RuntimeException("{$prefix} [{$code}]: {$message}");
    }
}
