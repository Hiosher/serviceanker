<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CustomFieldType;
use InvalidArgumentException;

final readonly class CustomFieldDefinitionDto
{
    /**
     * @param list<string> $options
     */
    public function __construct(
        public string $key,
        public string $label,
        public CustomFieldType $type,
        public bool $required = false,
        public array $options = [],
        public ?string $placeholder = null,
    ) {
        if (trim($this->key) === '') {
            throw new InvalidArgumentException('Der Feld-Schlüssel (Key) darf nicht leer sein.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $key = (string) ($data['key'] ?? $data['name'] ?? '');
        $label = (string) ($data['label'] ?? $key);
        $rawType = (string) ($data['type'] ?? 'text');
        $type = CustomFieldType::tryFrom($rawType) ?? CustomFieldType::TEXT;
        $required = !empty($data['required']);

        $options = [];
        if (isset($data['options'])) {
            if (is_array($data['options'])) {
                $options = array_values(array_filter(array_map('trim', array_map('strval', $data['options'])), fn(string $v): bool => $v !== ''));
            } elseif (is_string($data['options'])) {
                $options = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $data['options']) ?: []), fn(string $v): bool => $v !== ''));
            }
        }

        $placeholder = isset($data['placeholder']) && trim((string) $data['placeholder']) !== ''
            ? trim((string) $data['placeholder'])
            : null;

        return new self(
            key:         $key,
            label:       $label !== '' ? $label : $key,
            type:        $type,
            required:    $required,
            options:     $options,
            placeholder: $placeholder,
        );
    }

    /**
     * @return array{
     *     name: string,
     *     key: string,
     *     label: string,
     *     type: string,
     *     required: bool,
     *     options: list<string>,
     *     placeholder: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'name'        => $this->key,
            'key'         => $this->key,
            'label'       => $this->label,
            'type'        => $this->type->value,
            'required'    => $this->required,
            'options'     => $this->options,
            'placeholder' => $this->placeholder,
        ];
    }
}
