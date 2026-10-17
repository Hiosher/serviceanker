<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(
        string $message = 'Validierungsfehler bei der Eingabe.',
        private readonly array $errors = [],
        int $code = 422
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
