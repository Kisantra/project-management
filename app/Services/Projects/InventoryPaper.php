<?php

namespace App\Services\Projects;

use App\Models\WorkingPaper;
use Brick\Math\BigDecimal;

final class InventoryPaper
{
    public const TITLE = 'Uji Arus Barang';

    public const INPUTS = [
        'opening_qty' => 'Persediaan awal',
        'purchases_qty' => 'Pembelian / produksi',
        'closing_qty' => 'Persediaan akhir',
        'reported_sold_qty' => 'Dilaporkan terjual',
    ];

    public const COLUMNS = [
        'opening_qty' => 'Persediaan awal', 'purchases_qty' => 'Pembelian / produksi', 'closing_qty' => 'Persediaan akhir',
        'expected_sold_qty' => 'Seharusnya terjual', 'reported_sold_qty' => 'Dilaporkan terjual', 'difference' => 'Selisih',
    ];

    public static function contents(WorkingPaper $paper): array
    {
        $rows = $totals = [];
        $compared = $different = 0;
        foreach ($paper->gridRows()->where('section', 'rows')->orderBy('sort')->orderBy('id')->get() as $record) {
            $row = $record->cells + array_fill_keys(array_keys(self::INPUTS), null);
            $row['id'] = $record->id;
            $expected = isset($row['opening_qty'], $row['purchases_qty'], $row['closing_qty'])
                ? BigDecimal::of($row['opening_qty'])->plus($row['purchases_qty'])->minus($row['closing_qty']) : null;
            $row['expected_sold_qty'] = $expected === null ? null : (string) $expected;
            $row['difference'] = CoretaxPaper::difference($row, ['expected_sold_qty', 'reported_sold_qty']);
            $row['state'] = 'incomplete';
            if ($row['difference'] !== null) {
                $compared++;
                $matches = BigDecimal::of($row['difference'])->isZero();
                $row['state'] = $matches ? 'matched' : 'discrepancy';
                if (! $matches) {
                    $different++;
                }
                $unit = $row['unit'];
                foreach (array_keys(self::COLUMNS) as $key) {
                    $totals[$unit][$key] = (string) BigDecimal::of($totals[$unit][$key] ?? 0)->plus($row[$key]);
                }
            }
            $rows[] = $row;
        }

        return [
            'header' => ['tax_year' => $paper->tax_year], 'rows' => $rows,
            'compared' => $compared, 'different' => $different, 'totals' => $totals,
        ];
    }
}
