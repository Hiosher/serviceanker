<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use DateTimeImmutable;

final readonly class TicketComment
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public ?int $authorId,
        public string $authorName,
        public UserRole $authorRole,
        public string $body,
        public bool $isInternal,
        public DateTimeImmutable $createdAt,
        public bool $isEmail = false,
        public ?int $emailId = null,
        public ?TicketEmail $email = null,
    ) {}

    public function isSystem(): bool
    {
        return $this->authorId === null;
    }
}
