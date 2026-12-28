<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class AddTicketCommentDto
{
    public function __construct(
        public int $ticketId,
        public int $authorId,
        public UserRole $authorRole,
        public string $body,
        public bool $isInternal,
        public ?UploadedFileDto $attachment,
        public string $ipAddress,
        public string $userAgent,
        public bool $isEmail = false,
        public ?int $emailId = null,
        public ?string $authorRoleSlug = null,
        public ?string $participantRole = null,
    ) {}
}
