<?php

namespace App\Services\Projects;

use App\Models\WorkingPaper;
use Illuminate\Support\Collection;

final class CashTestPaper
{
    public const TITLE = 'Uji Arus Kas & Bank';

    public const AMOUNTS = ['inflow' => 'Mutasi masuk', 'non_revenue' => 'Bukan omzet', 'turnover' => 'Indikasi omzet'];

    public static function reconciliation(WorkingPaper $paper): ?WorkingPaper
    {
        return WorkingPaper::where('project_id', $paper->project_id)->where('tax_year', $paper->tax_year)
            ->where('index_code', 'K-1')->where('type', 'spt_fs_reconciliation')->first();
    }

    public static function positions(?WorkingPaper $source): Collection
    {
        if (! $source) {
            return collect();
        }
        $revision = $source->visibleRevision(null);
        $rows = $revision ? $revision->snapshot['rows']
            : $source->comparisons()->where('section', ReconciliationPaper::SECTION)->orderBy('id')->get(['id', 'label', 'amount_a'])->toArray();

        return collect($rows)->keyBy('id');
    }

    public static function contents(WorkingPaper $paper): array
    {
        $rows = [];
        foreach ($paper->gridRows()->where('section', 'rows')->orderBy('sort')->orderBy('id')->get() as $record) {
            $row = $record->cells + ['inflow' => null, 'non_revenue' => null, 'note' => null];
            $row['turnover'] = CoretaxPaper::difference($row, ['inflow', 'non_revenue']);
            $rows[] = $row + ['id' => $record->id];
        }
        $totals = $counts = [];
        foreach (array_keys(self::AMOUNTS) as $key) {
            $values = array_filter(array_column($rows, $key), fn ($amount) => $amount !== null);
            $counts[$key] = count($values);
            $totals[$key] = count($values) === count($rows) ? CoretaxPaper::sum($values) : null;
        }

        $source = self::reconciliation($paper);
        $positions = self::positions($source);
        $positionId = $paper->content['revenue_position_id'] ?? null;
        $position = $positions->get($positionId);
        $comparison = [
            'source_id' => $source?->id, 'revision_number' => $source?->revision_number, 'has_positions' => $positions->isNotEmpty(),
            'position_id' => $positionId, 'label' => $position['label'] ?? null, 'revenue' => $position['amount_a'] ?? null,
        ];
        $comparison['difference'] = CoretaxPaper::difference($comparison + $totals, ['turnover', 'revenue']);

        return ['header' => ['tax_year' => $paper->tax_year], 'rows' => $rows, 'totals' => $totals,
            'counts' => $counts, 'comparison' => $comparison];
    }
}
