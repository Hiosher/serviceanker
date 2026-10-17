<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class InvalidStateTransitionException extends RuntimeException
{
    public function __construct(
        string $message = 'Ungültiger Statusübergang für das Ticket.',
        int $code = 422
    ) {
        parent::__construct($message, $code);
    }
}
