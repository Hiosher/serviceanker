<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * Ergebnis der RFC-8601-Authentication-Results-Auswertung für eingehende E-Mails (F-118).
 */
final readonly class EmailAuthEvaluationDto
{
    public const STATUS_NOT_CHECKED    = 'not_checked';
    public const STATUS_PASS           = 'pass';
    public const STATUS_FAIL           = 'fail';
    public const STATUS_MISSING        = 'missing';
    public const STATUS_UNTRUSTED_SERV = 'untrusted_serv';

    public function __construct(
        public string $status,
        public ?string $dmarcResult = null,
        public ?string $dkimResult = null,
        public ?string $spfResult = null,
        public ?string $authservId = null,
        public ?string $detailNote = null,
    ) {}

    public function isPassing(): bool
    {
        return $this->status === self::STATUS_PASS;
    }

    public function isExplicitFailure(): bool
    {
        return $this->status === self::STATUS_FAIL;
    }

    public function isRejectedInStrictMode(): bool
    {
        return in_array($this->status, [self::STATUS_FAIL, self::STATUS_MISSING, self::STATUS_UNTRUSTED_SERV], true);
    }
}
