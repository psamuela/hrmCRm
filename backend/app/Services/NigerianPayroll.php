<?php

namespace App\Services;

/**
 * One month's deductions for one employee: pension, NHF and PAYE.
 * PAYE follows the Nigeria Tax Act 2025 (Fourth Schedule), in force from 1 January 2026: tax bands on the
 * year's income after pension, NHF and rent relief (20% of rent paid, at most ₦500,000). Nobody on the
 * national minimum wage or less pays PAYE.
 */
class NigerianPayroll
{
    /** [band width a year, rate]; the last band has no ceiling. */
    private const BANDS = [
        [800_000, 0.00], [2_200_000, 0.15], [9_000_000, 0.18], [13_000_000, 0.21], [25_000_000, 0.23], [PHP_FLOAT_MAX, 0.25],
    ];

    private const MONTHLY_MINIMUM_WAGE = 70_000;

    /** @param  array<string, mixed>  $settings  the company's own rates (Settings → Tax & Statutory Deductions) */
    public static function month(float $basic, float $gross, float $annualRent = 0, array $settings = []): array
    {
        $rate = fn (string $key, float $default) => (float) ($settings[$key] ?? $default) / 100;
        $pension = round($gross * $rate('pension_rate_employee', 8), 2);
        $nhf = round($basic * $rate('nhf_rate', 2.5), 2);
        $paye = self::paye($gross, $pension + $nhf, $annualRent);

        return [
            'pension_employee' => $pension,
            'pension_employer' => round($gross * $rate('pension_rate_employer', 10), 2),
            'nhf_deduction' => $nhf,
            'tax_paye' => $paye,
            'net_salary' => round($gross - $pension - $nhf - $paye, 2),
        ];
    }

    private static function paye(float $gross, float $deductions, float $annualRent): float
    {
        if ($gross <= self::MONTHLY_MINIMUM_WAGE) {
            return 0.0;
        }
        $left = max(0, ($gross - $deductions) * 12 - min($annualRent * 0.20, 500_000));
        $tax = 0.0;
        foreach (self::BANDS as [$width, $rate]) {
            $part = min($left, $width);
            $tax += $part * $rate;
            $left -= $part;
        }

        return round($tax / 12, 2);
    }
}
