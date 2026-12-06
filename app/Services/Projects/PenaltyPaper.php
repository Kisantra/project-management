<?php

namespace App\Services\Projects;

use App\Models\TaxInterestRate;
use App\Models\WorkingPaper;
use App\Support\TaxPeriod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class PenaltyPaper
{
    public const TITLE = 'Simulasi Sanksi';

    public const BASES = [
        'pasal_8_2a' => 'Pasal 8 ayat (2a) · Pembetulan SPT Masa',
        'pasal_8_2' => 'Pasal 8 ayat (2) · Pembetulan SPT Tahunan',
        'pasal_13_2' => 'Pasal 13 ayat (2) · SKPKB',
    ];

    public static function periods(int $year, ?string $basis): array
    {
        $periods = $basis === 'pasal_8_2a' ? [] : [$year => 'Tahun pajak '.$year];
        if ($basis !== 'pasal_8_2') {
            foreach (TaxPeriod::NAMES as $month => $label) {
                $periods[sprintf('%d-%02d', $year, $month)] = $label.' '.$year;
            }
        }

        return $periods;
    }

    /** For a correction the due date itself is still on time. An SKPKB uses the entered first day of interest. */
    private static function start(string $basis, string $date): CarbonImmutable
    {
        $day = CarbonImmutable::parse($date)->startOfDay();

        return $basis === 'pasal_13_2' ? $day : $day->addDay();
    }

    public static function rate(string $basis, string $date): ?TaxInterestRate
    {
        return TaxInterestRate::where('legal_basis', $basis)
            ->where('month_start', self::start($basis, $date)->startOfMonth()->toDateString())->first();
    }

    public static function calculation(array $scenario): array
    {
        $start = self::start($scenario['legal_basis'], $scenario['basis_date']);
        $end = CarbonImmutable::parse($scenario['assumed_end_date'])->startOfDay();
        $months = 0;
        if ($end >= $start) {
            // Monthly periods include their first day and end immediately before the next anniversary.
            $months = ($end->year - $start->year) * 12 + $end->month - $start->month;
            if ($end->day >= $start->day) {
                $months++;
            }
            $months = min(24, $months);
        }

        $principal = BigDecimal::of($scenario['principal']);
        $interest = $principal->multipliedBy($scenario['monthly_rate'])->multipliedBy($months)
            ->dividedBy(100, 0, RoundingMode::HALF_UP);

        return [
            'start_date' => $start->toDateString(), 'months' => $months,
            'interest' => (string) $interest, 'total' => (string) $principal->plus($interest),
        ];
    }

    public static function contents(WorkingPaper $paper): array
    {
        $rows = [];
        foreach ($paper->penaltyScenarios()->with('interestRate:id,reference,source_url')->orderBy('id')->get() as $scenario) {
            $row = $scenario->attributesToArray();
            $rows[] = $row + self::calculation($row) + ['rate_reference' => $scenario->interestRate?->reference,
                'rate_url' => $scenario->interestRate?->source_url];
        }

        return ['header' => ['tax_year' => $paper->tax_year], 'scenarios' => $rows];
    }
}
