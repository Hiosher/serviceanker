<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CustomFieldType;
use InvalidArgumentException;

final readonly class CustomFieldDefinitionDto
{
    /**
     * @param list<string> $options
     * @param array{field: string, operator: string, value: mixed}|null $dependsOn
     */
    public function __construct(
        public string $key,
        public string $label,
        public CustomFieldType $type,
        public bool $required = false,
        public array $options = [],
        public ?string $placeholder = null,
        public ?array $dependsOn = null,
        public ?string $ciType = null,
        public ?string $sourceField = null,
        public ?string $ciAttribute = null,
        public bool $readOnly = false,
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

        $dependsOn = isset($data['depends_on']) && is_array($data['depends_on'])
            ? $data['depends_on']
            : (isset($data['dependsOn']) && is_array($data['dependsOn']) ? $data['dependsOn'] : null);

        $ciType = isset($data['ci_type']) && trim((string) $data['ci_type']) !== ''
            ? trim((string) $data['ci_type'])
            : (isset($data['ciType']) && trim((string) $data['ciType']) !== '' ? trim((string) $data['ciType']) : null);

        $sourceField = isset($data['source_field']) && trim((string) $data['source_field']) !== ''
            ? trim((string) $data['source_field'])
            : (isset($data['sourceField']) && trim((string) $data['sourceField']) !== '' ? trim((string) $data['sourceField']) : null);

        $ciAttribute = isset($data['ci_attribute']) && trim((string) $data['ci_attribute']) !== ''
            ? trim((string) $data['ci_attribute'])
            : (isset($data['ciAttribute']) && trim((string) $data['ciAttribute']) !== '' ? trim((string) $data['ciAttribute']) : null);

        $readOnly = !empty($data['read_only'] ?? $data['readOnly'] ?? false);

        return new self(
            key:         $key,
            label:       $label !== '' ? $label : $key,
            type:        $type,
            required:    $required,
            options:     $options,
            placeholder: $placeholder,
            dependsOn:   $dependsOn,
            ciType:      $ciType,
            sourceField: $sourceField,
            ciAttribute: $ciAttribute,
            readOnly:    $readOnly,
        );
    }

    /**
     * @return array{
     *     name: string,
     *     key: string,
     *     label: string,
     *     type: string,
     *     required: bool,
     *     options?: list<string>,
     *     placeholder?: string,
     *     depends_on?: array{field: string, operator: string, value: mixed},
     *     ci_type?: string,
     *     source_field?: string,
     *     ci_attribute?: string,
     *     read_only?: bool
     * }
     */
    public function toArray(): array
    {
        $arr = [
            'name'     => $this->key,
            'key'      => $this->key,
            'label'    => $this->label,
            'type'     => $this->type->value,
            'required' => $this->required,
        ];

        if ($this->options !== []) {
            $arr['options'] = $this->options;
        }

        if ($this->placeholder !== null) {
            $arr['placeholder'] = $this->placeholder;
        }

        if ($this->dependsOn !== null) {
            $arr['depends_on'] = $this->dependsOn;
        }

        if ($this->ciType !== null) {
            $arr['ci_type'] = $this->ciType;
        }

        if ($this->sourceField !== null) {
            $arr['source_field'] = $this->sourceField;
        }

        if ($this->ciAttribute !== null) {
            $arr['ci_attribute'] = $this->ciAttribute;
        }

        if ($this->readOnly) {
            $arr['read_only'] = true;
        }

        return $arr;
    }
}
