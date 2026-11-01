<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class ScimException extends RuntimeException
{
    public function __construct(
        string $message,
        int $statusCode = 400,
        private ?string $scimType = null
    ) {
        parent::__construct($message, $statusCode);
    }

    public function getScimType(): ?string
    {
        return $this->scimType;
    }

    /**
     * @return array<string, mixed>
     */
    public function toScimError(): array
    {
        $err = [
            'schemas' => ['urn:ietf:params:scim:api:messages:2.0:Error'],
            'status'  => (string) $this->getCode(),
            'detail'  => $this->getMessage(),
        ];
        if ($this->scimType !== null) {
            $err['scimType'] = $this->scimType;
        }
        return $err;
    }
}

