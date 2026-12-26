<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CiPolicyRuleType;
use App\Enums\CiPolicySeverity;
use App\Enums\CiStatus;
use DateTimeImmutable;

final readonly class CiPolicyRule
{
    /**
     * @param array<string, mixed>|null $parameters
     * @param list<string> $filterCiTypes
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $description,
        public CiPolicySeverity $severity,
        public ?string $filterCiType,
        public CiPolicyRuleType $ruleType,
        public ?array $parameters,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public int $violationCount = 0,
        public array $filterCiTypes = [],
        public ?CiStatus $filterCiStatus = null,
        public bool $isSystem = false,
        public ?DateTimeImmutable $updatedAt = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $rawParams = $data['parameters'] ?? null;
        $params = null;
        if (is_string($rawParams) && trim($rawParams) !== '') {
            $decoded = json_decode($rawParams, true);
            if (is_array($decoded)) {
                $params = $decoded;
            }
        } elseif (is_array($rawParams)) {
            $params = $rawParams;
        }

        $rawFilterType = isset($data['filter_ci_type']) ? trim((string) $data['filter_ci_type']) : '';
        $parsedTypes = self::parseFilterCiTypes($rawFilterType !== '' ? $rawFilterType : null);

        $rawFilterStatus = isset($data['filter_ci_status']) ? trim((string) $data['filter_ci_status']) : '';
        $filterStatus = $rawFilterStatus !== '' ? CiStatus::tryFrom($rawFilterStatus) : null;
        if ($filterStatus === CiStatus::DECOMMISSIONED) {
            $filterStatus = null;
        }

        $createdAt = new DateTimeImmutable((string) ($data['created_at'] ?? 'now'));
        $updatedAt = !empty($data['updated_at'])
            ? new DateTimeImmutable((string) $data['updated_at'])
            : $createdAt;

        return new self(
            id:             (int) $data['id'],
            code:           (string) $data['code'],
            name:           (string) $data['name'],
            description:    (string) ($data['description'] ?? ''),
            severity:       CiPolicySeverity::tryFrom((string) ($data['severity'] ?? 'warning')) ?? CiPolicySeverity::WARNING,
            filterCiType:   $rawFilterType !== '' ? $rawFilterType : null,
            ruleType:       CiPolicyRuleType::from((string) $data['rule_type']),
            parameters:     $params,
            isActive:       (bool) (int) ($data['is_active'] ?? 1),
            createdAt:      $createdAt,
            violationCount: isset($data['violation_count']) ? (int) $data['violation_count'] : 0,
            filterCiTypes:  $parsedTypes,
            filterCiStatus: $filterStatus,
            isSystem:       (bool) (int) ($data['is_system'] ?? 0),
            updatedAt:      $updatedAt,
        );
    }

    /**
     * Parst sowohl JSON-Arrays (`["server","network"]`) als auch Alt-Einzelstrings (`server`).
     *
     * @return list<string>
     */
    public static function parseFilterCiTypes(?string $raw): array
    {
        if ($raw === null) {
            return [];
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $normalized = [];
                foreach ($decoded as $item) {
                    $key = strtolower(trim((string) $item));
                    if ($key !== '' && !in_array($key, $normalized, true)) {
                        $normalized[] = $key;
                    }
                }
                return $normalized;
            }
        }

        return [strtolower($trimmed)];
    }

    /**
     * @param list<string> $types
     */
    public static function encodeFilterCiTypes(array $types): ?string
    {
        $normalized = [];
        foreach ($types as $t) {
            $key = strtolower(trim((string) $t));
            if ($key !== '' && !in_array($key, $normalized, true)) {
                $normalized[] = $key;
            }
        }

        if ($normalized === []) {
            return null;
        }

        $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE);
        return is_string($encoded) ? $encoded : null;
    }

    /**
     * @return list<string>
     */
    public function effectiveFilterCiTypes(): array
    {
        if ($this->filterCiTypes !== []) {
            return $this->filterCiTypes;
        }
        return self::parseFilterCiTypes($this->filterCiType);
    }

    public function matchesCiType(string $ciTypeKey): bool
    {
        $types = $this->effectiveFilterCiTypes();
        if ($types === []) {
            return true;
        }
        return in_array(strtolower(trim($ciTypeKey)), $types, true);
    }

    public function matchesCiStatus(CiStatus $status): bool
    {
        // Ausgemusterte CIs sind grundsätzlich von Policy-Prüfungen ausgenommen (F-113)
        if ($status === CiStatus::DECOMMISSIONED) {
            return false;
        }
        if ($this->filterCiStatus === null) {
            return true;
        }
        return $status === $this->filterCiStatus;
    }

    public function getParameterInt(string $key, int $default): int
    {
        if (!is_array($this->parameters) || !isset($this->parameters[$key])) {
            return $default;
        }
        return (int) $this->parameters[$key];
    }

    public function getParameterString(string $key, string $default = ''): string
    {
        if (!is_array($this->parameters) || !isset($this->parameters[$key])) {
            return $default;
        }
        return trim((string) $this->parameters[$key]);
    }

    /**
     * @param list<string> $default
     * @return list<string>
     */
    public function getParameterStringList(string $key, array $default = []): array
    {
        if (!is_array($this->parameters) || !array_key_exists($key, $this->parameters)) {
            return $default;
        }
        $raw = $this->parameters[$key];
        if (!is_array($raw)) {
            return $default;
        }
        $out = [];
        foreach ($raw as $item) {
            $val = trim((string) $item);
            if ($val !== '' && !in_array($val, $out, true)) {
                $out[] = $val;
            }
        }
        return $out;
    }
}
