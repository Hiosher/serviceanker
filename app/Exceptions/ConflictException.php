<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class ConflictException extends RuntimeException
{
    public function __construct(
        string $message = 'Bearbeitungskonflikt (Optimistic Locking): Das Ticket wurde zwischenzeitlich von einem anderen Benutzer geändert.',
        int $code = 409
    ) {
        parent::__construct($message, $code);
    }
}
