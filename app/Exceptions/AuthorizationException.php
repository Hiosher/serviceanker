<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class AuthorizationException extends RuntimeException
{
    public function __construct(
        string $message = 'Zugriff verweigert: Unzureichende Berechtigungen.',
        int $code = 403
    ) {
        parent::__construct($message, $code);
    }
}
