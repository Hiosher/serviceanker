<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class HttpRedirectException extends RuntimeException
{
    public function __construct(
        public readonly string $url,
        public readonly int $statusCode = 302
    ) {
        parent::__construct("HTTP Redirect to: {$url}", $statusCode);
    }
}
