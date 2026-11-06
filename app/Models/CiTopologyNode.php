<?php
declare(strict_types=1);

namespace App\Models;

final readonly class CiTopologyNode
{
    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public int $id,
        public string $ciNumber,
        public string $name,
        public string $type,
        public string $status,
        public ?string $ipAddress = null,
        public ?string $location = null,
        public bool $isRoot = false,
        public bool $hasDrift = false,
        public array $meta = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'        => $this->id,
            'ci_number' => $this->ciNumber,
            'name'      => $this->name,
            'type'      => $this->type,
            'status'    => $this->status,
            'ip_address'=> $this->ipAddress,
            'location'  => $this->location,
            'is_root'   => $this->isRoot,
            'has_drift' => $this->hasDrift,
            'meta'      => $this->meta,
        ];
    }
}

