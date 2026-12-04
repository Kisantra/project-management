<?php

namespace App\Services\Projects;

use App\Models\WorkingPaper;
use Brick\Math\BigDecimal;

final class CoretaxPaper
{
    public const TITLE = 'Pengolahan Data Coretax';

    public const STREAMS = [
        'output_vat' => 'Faktur keluaran', 'input_vat' => 'Faktur masukan', 'pph21' => 'PPh 21',
        'withholding_issued' => 'Bupot diterbitkan', 'withholding_received' => 'Bupot diterima',
    ];

    public const COLUMNS = [
        'output_vat' => ['doc_count' => 'Jumlah faktur sumber', 'base_amount' => 'DPP diperhitungkan', 'tax_amount' => 'PPN diperhitungkan', 'reported_base' => 'DPP di SPT', 'reported_tax' => 'PPN di SPT'],
        'input_vat' => ['doc_count' => 'Jumlah faktur sumber', 'base_amount' => 'DPP masukan', 'tax_amount' => 'PPN masukan', 'creditable_amount' => 'Dapat dikreditkan', 'reported_tax' => 'Dikreditkan di SPT'],
        'pph21' => ['doc_count' => 'Jumlah penerima', 'base_amount' => 'Penghasilan bruto', 'tax_amount' => 'PPh dipotong', 'reported_tax' => 'PPh di SPT'],
        'withholding_issued' => ['doc_count' => 'Jumlah bupot', 'base_amount' => 'Dasar pemotongan', 'tax_amount' => 'PPh dipotong', 'reported_tax' => 'PPh di SPT'],
        'withholding_received' => ['base_amount' => 'Dasar pemotongan', 'rate' => 'Tarif (%)', 'tax_amount' => 'PPh dipotong'],
    ];

    public const CHECKS = [
        'output_vat' => [
            'DPP keluaran' => ['base_amount', 'reported_base'],
            'PPN keluaran' => ['tax_amount', 'reported_tax'],
        ],
        'input_vat' => ['PPN masukan dapat dikreditkan' => ['creditable_amount', 'reported_tax']],
        'pph21' => ['PPh 21 dipotong' => ['tax_amount', 'reported_tax']],
        'withholding_issued' => ['PPh bukti potong diterbitkan' => ['tax_amount', 'reported_tax']],
    ];

    public static function number(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $value), 2, '');
        $part = rtrim($fraction, '0');

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).($part === '' ? '' : ','.$part);
    }

    public static function sum(iterable $values): ?string
    {
        $total = null;
        foreach ($values as $value) {
            if ($value !== null) {
                $total = ($total ?? BigDecimal::zero())->plus($value);
            }
        }

        return $total === null ? null : (string) $total;
    }

    public static function difference(array $row, array $pair): ?string
    {
        [$left, $right] = $pair;
        if (! isset($row[$left], $row[$right])) {
            return null;
        }

        return (string) BigDecimal::of($row[$left])->minus($row[$right]);
    }

    public static function contents(WorkingPaper $paper, bool $archive = false): array
    {
        $months = $paper->coretaxMonths()->orderBy('month')->orderBy('tax_type')->get()->toArray();
        $slips = $paper->withholdingSlips()->orderBy('month')->orderBy('id')->get()->toArray();
        $sources = $items = [];
        foreach ($paper->sources()->with('evidence')->get() as $source) {
            $file = $source->evidence;
            $sources[$source->stream] = $source->only(['source_label', 'method', 'as_of_date', 'case_evidence_id'])
                + ['document' => $file ? $file->index_code.' · '.$file->name : null];
            if ($file && ! isset($items[$file->id])) {
                $items[$file->id] = $file->only(['id', 'name']);
                if ($archive) {
                    $items[$file->id]['archive'] = ExplanationPaper::archive($paper, $file);
                }
            }
        }
        $checks = [];
        $totals = [];
        foreach (self::STREAMS as $stream => $label) {
            $rows = $stream === 'withholding_received' ? collect($slips) : collect($months)->where('stream', $stream);
            foreach (array_diff(array_keys(self::COLUMNS[$stream]), ['rate']) as $field) {
                $totals[$stream][$field] = self::sum($rows->pluck($field));
            }
            foreach (self::CHECKS[$stream] ?? [] as $name => $pair) {
                $tested = $rows->map(fn ($row) => self::difference($row, $pair))->filter(fn ($d) => $d !== null);
                $mismatch = $tested->filter(fn ($d) => ! BigDecimal::of($d)->isZero())->count();
                $checks[$name] = [
                    'stream' => $stream, 'compared' => $tested->count(), 'pending' => $rows->count() - $tested->count(),
                    'mismatch' => $mismatch, 'net' => self::sum($tested),
                ];
            }
        }
        $numbers = collect($slips)->map(fn ($row) => mb_strtoupper(trim($row['slip_number'] ?? '')))->filter(fn ($n) => $n !== '')->countBy();
        $duplicate = $numbers->filter(fn ($count) => $count > 1)->keys()->map(fn ($key) => (string) $key)->all();
        $missing = collect($slips)->filter(fn ($row) => blank($row['slip_number']) || blank($row['withholder_npwp']))->count();

        return [
            'header' => ['tax_year' => $paper->tax_year, 'client' => $paper->project->client?->name],
            'months' => $months, 'slips' => $slips, 'sources' => $sources, 'items' => array_values($items),
            'checks' => $checks, 'totals' => $totals, 'duplicate' => $duplicate, 'missing' => $missing,
        ];
    }
}
