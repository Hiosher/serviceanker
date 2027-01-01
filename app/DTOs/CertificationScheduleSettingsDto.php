<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CertificationScheduleSettingsDto
{
    public function __construct(
        public int $defaultDeadlineDays = 14,
        public int $sollIstReminderDays = 14,
        public int $snapshotFreshnessDays = 14,
        public int $deadlineWarningDays = 3,
        public bool $allowBusinessOwnerSelfGrant = false,
    ) {}
}
