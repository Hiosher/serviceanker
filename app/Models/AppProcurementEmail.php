<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use DateTimeImmutable;

/**
 * Reines Domänenmodell für eine ausgehende oder eingehende E-Mail in einer Beschaffungsakte (F-072).
 */
final readonly class AppProcurementEmail
{
    public function __construct(
        public int $id,
        public int $procurementId,
        public ?int $gateInstanceId,
        public EmailDirection $direction,
        public EmailRecipientType $recipientType,
        public string $actionType,
        public string $fromEmail,
        public ?string $fromName,
        public string $toEmail,
        public ?string $toName,
        public ?string $ccEmails,
        public string $subject,
        public string $bodyText,
        public ?string $messageId,
        public ?string $inReplyTo,
        public ?string $referencesHeader,
        public ?int $replyToEmailId,
        public ?int $sentByUserId,
        public ?string $sentByUserName,
        public ?int $mailAccountId,
        public DateTimeImmutable $createdAt,
        public ?string $gateTitle = null,
        public bool $isInternal = false,
    ) {}

    public function actionLabel(): string
    {
        if ($this->direction === EmailDirection::INBOUND) {
            return 'Eingang';
        }

        return match ($this->actionType) {
            'reply'   => 'Antwort',
            'forward' => 'Weiterleitung',
            default   => 'Ausgang',
        };
    }

    public function formattedSender(): string
    {
        if ($this->fromName !== null && trim($this->fromName) !== '' && strtolower(trim($this->fromName)) !== strtolower(trim($this->fromEmail))) {
            return trim($this->fromName) . ' <' . $this->fromEmail . '>';
        }

        return $this->fromEmail;
    }

    public function formattedRecipient(): string
    {
        if ($this->toName !== null && trim($this->toName) !== '' && strtolower(trim($this->toName)) !== strtolower(trim($this->toEmail))) {
            return trim($this->toName) . ' <' . $this->toEmail . '>';
        }

        return $this->toEmail;
    }
}
