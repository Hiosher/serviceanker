<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class Permission
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $module,
        public string $description,
        public DateTimeImmutable $createdAt,
        public bool $requiresDualControl = false,
    ) {}
}
