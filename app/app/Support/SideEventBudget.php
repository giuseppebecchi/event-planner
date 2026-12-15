<?php

namespace App\Support;

class SideEventBudget
{
    public const ESTIMATES = [
        'welcome_event_estimate' => 'Welcome event',
        'farewell_event_estimate' => 'Farewell event',
    ];

    public const INCLUSION_FIELDS = [
        'welcome_event_included_in_budget',
        'farewell_event_included_in_budget',
    ];

    public static function rows(array $data): array
    {
        $rows = [];

        foreach (self::ESTIMATES as $field => $label) {
            $included = (bool) ($data[str_replace('_estimate', '_included_in_budget', $field)] ?? false);
            $estimate = $data[$field] ?? null;
            $amount = is_numeric($estimate) && (float) $estimate >= 0 ? (float) $estimate : null;

            if ($included || $amount !== null) {
                $rows[$field] = ['label' => $label, 'included' => $included, 'amount' => $amount];
            }
        }

        return $rows;
    }

    public static function totals(float $baseTotal, array $rows): array
    {
        $included = $baseTotal;
        $outside = 0.0;

        foreach ($rows as $row) {
            if ($row['included']) {
                $included += $row['amount'] ?? 0;
            } else {
                $outside += $row['amount'] ?? 0;
            }
        }

        return [
            'included_total' => round($included, 2),
            'outside_total' => round($outside, 2),
            'grand_total' => round($included + $outside, 2),
        ];
    }
}
