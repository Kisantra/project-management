<?php

namespace App\Services\Projects;

use App\Models\WorkingPaper;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

final class ReconciliationPaper
{
    public const TITLE = 'Rekonsiliasi SPT vs Laporan Keuangan';

    public const SECTION = 'spt_vs_fs';

    public const CAUSES = [
        'permanent_difference' => 'Beda tetap',
        'temporary_difference' => 'Beda waktu',
    ];

    public static function contents(WorkingPaper $paper): array
    {
        $rows = [];
        $compared = 0;
        $open = 0;
        $totals = array_fill_keys(['amount_a', 'amount_b', 'difference', ...array_keys(self::CAUSES)], '0.00');
        $records = $paper->comparisons()->where('section', self::SECTION)->with('breakdowns')->orderBy('id')->get();
        foreach ($records as $record) {
            $row = $record->only(['id', 'label', 'amount_a', 'amount_b', 'note']);
            $row['breakdowns'] = $record->breakdowns->map->only(['cause', 'amount'])->all();
            $row['difference'] = CoretaxPaper::difference($row, ['amount_a', 'amount_b']);
            $row['remaining'] = null;
            $row['state'] = 'partial';
            if ($row['difference'] !== null) {
                $compared++;
                foreach (['amount_a', 'amount_b', 'difference'] as $key) {
                    $totals[$key] = (string) BigDecimal::of($totals[$key])->plus($row[$key]);
                }
                foreach ($row['breakdowns'] as $part) {
                    $key = $part['cause'];
                    $totals[$key] = (string) BigDecimal::of($totals[$key])->plus($part['amount']);
                }
                $remaining = BigDecimal::of($row['difference'])->minus(CoretaxPaper::sum(array_column($row['breakdowns'], 'amount')) ?? 0);
                $row['remaining'] = (string) $remaining;
                $row['state'] = $remaining->isZero() ? ($row['breakdowns'] ? 'explained' : 'match') : 'open';
            }
            if (in_array($row['state'], ['partial', 'open'], true)) {
                $open++;
            }
            $rows[] = $row;
        }

        return [
            'header' => ['tax_year' => $paper->tax_year],
            'rows' => $rows, 'compared' => $compared, 'open' => $open, 'totals' => $totals,
        ];
    }

    public static function savePosition(WorkingPaper $paper, ?int $id, array $values): void
    {
        $query = $paper->comparisons()->where('section', self::SECTION);
        $row = $id === null ? $paper->comparisons()->make(['section' => self::SECTION]) : $query->findOrFail($id);
        $row->fill([
            'label' => trim($values['label']), 'amount_a' => $values['amount_a'] ?? null,
            'amount_b' => $values['amount_b'] ?? null, 'note' => $values['note'] ?? null,
        ]);
        $parts = $values['breakdowns'] ?? [];
        if ($parts && ($row->amount_a === null || $row->amount_b === null)) {
            throw ValidationException::withMessages(['form.breakdowns' => 'Isi angka LK dan SPT sebelum membagi selisih. Masukkan 0 bila nilainya nihil.']);
        }
        $row->save();
        $row->breakdowns()->delete();
        $row->breakdowns()->createMany($parts);
    }
}
