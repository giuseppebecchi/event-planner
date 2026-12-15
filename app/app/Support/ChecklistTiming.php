<?php

namespace App\Support;

class ChecklistTiming
{
    public static function parse(?string $timing): ?array
    {
        if (! preg_match('/^([+-]?\d+)\s+(day|week|month)s?(?:\s+(before|after))?$/i', trim((string) $timing), $parts)) {
            return null;
        }

        $amount = (int) $parts[1];

        return [
            abs($amount),
            strtolower($parts[2]).'s',
            strtolower($parts[3] ?? ($amount < 0 ? 'after' : 'before')),
        ];
    }

    public static function fromForm(array $data): ?string
    {
        $amount = filter_var($data['anticipation_value'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $unit = $data['anticipation_unit'] ?? null;
        if ($amount === false || ! in_array($unit, ['days', 'weeks', 'months'], true)) {
            return null;
        }

        $label = $amount === 1 ? rtrim($unit, 's') : $unit;

        return $amount.' '.$label.(($data['anticipation_direction'] ?? null) === 'after' ? ' after' : '');
    }
}
