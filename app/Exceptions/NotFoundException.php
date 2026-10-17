<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class NotFoundException extends RuntimeException
{
    public function __construct(
        string $message = 'Die angeforderte Ressource wurde nicht gefunden.',
        int $code = 404
    ) {
        parent::__construct($message, $code);
    }
}
