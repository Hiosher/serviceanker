<?php
declare(strict_types=1);

namespace App\Enums;

enum WorkflowConditionOperator: string
{
    case EQUALS = 'equals';
    case NOT_EQUALS = 'not_equals';
    case IN = 'in';
    case IS_NOT_EMPTY = 'is_not_empty';

    public function label(): string
    {
        return match ($this) {
            self::EQUALS => 'Gleich (=)',
            self::NOT_EQUALS => 'Ungleich (!=)',
            self::IN => 'Enthalten in Liste',
            self::IS_NOT_EMPTY => 'Nicht leer',
        };
    }

    public function evaluate(mixed $actual, mixed $expected): bool
    {
        return match ($this) {
            self::EQUALS => $this->evaluateEquals($actual, $expected),
            self::NOT_EQUALS => !$this->evaluateEquals($actual, $expected),
            self::IN => $this->evaluateIn($actual, $expected),
            self::IS_NOT_EMPTY => $this->evaluateIsNotEmpty($actual),
        };
    }

    private function evaluateEquals(mixed $actual, mixed $expected): bool
    {
        if (is_bool($expected) || is_bool($actual)) {
            $toBool = function (mixed $val): bool {
                if (is_bool($val)) {
                    return $val;
                }
                $s = strtolower(trim((string) $val));
                return in_array($s, ['1', 'true', 'yes', 'on'], true);
            };
            return $toBool($actual) === $toBool($expected);
        }

        return (string) $actual === (string) $expected;
    }

    private function evaluateIn(mixed $actual, mixed $expected): bool
    {
        if (is_array($expected)) {
            $list = $expected;
        } else {
            $list = array_map('trim', explode(',', (string) $expected));
        }

        return in_array((string) $actual, array_map('strval', $list), true);
    }

    private function evaluateIsNotEmpty(mixed $actual): bool
    {
        if ($actual === null || $actual === '' || $actual === [] || $actual === false) {
            return false;
        }

        return true;
    }
}
