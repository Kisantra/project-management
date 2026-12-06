<?php

namespace App\Services\Projects;

use App\Models\WorkingPaper;
use App\Services\TaxReport\PpnBreakdown;
use App\Support\TaxPeriod;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

final class EqualizationPaper
{
    public const TITLE = 'Ekualisasi PPN dan Peredaran Usaha';

    public const LABEL_A = 'Peredaran buku besar';
    public const LABEL_B = 'DPP pembanding';

    public const CAUSES = [
        'timing_cutoff' => 'Beda waktu', 'advance_payment' => 'Uang muka',
        'return_discount' => 'Retur & potongan', 'non_object' => 'Bukan objek',
        'underreported' => 'Kurang lapor', 'input_error' => 'Salah input', 'untraced' => 'Belum ditelusuri',
    ];

    /** Use the same 12-month representation for the draft and the review snapshot. */
    public static function contents(WorkingPaper $paper): array
    {
        $records = $paper->comparisons()->with('breakdowns')->get()->keyBy('month');
        $rows = $causes = [];
        $compared = $open = 0;
        foreach (array_keys(TaxPeriod::NAMES) as $month) {
            $record = $records->get($month);
            $parts = $record?->breakdowns->map->only(['cause', 'amount', 'note'])->all() ?? [];
            $a = $record?->amount_a;
            $b = $record?->amount_b;
            $difference = isset($a, $b) ? BigDecimal::of($a)->minus($b) : null;
            $remaining = $difference?->minus(CoretaxPaper::sum(array_column($parts, 'amount')) ?? 0);
            $state = 'empty';
            if ($difference !== null) {
                $compared++;
                foreach ($parts as $part) {
                    $cause = $part['cause'];
                    $causes[$cause] = (string) BigDecimal::of($causes[$cause] ?? 0)->plus($part['amount']);
                }
                if (! $remaining->isZero() || in_array('untraced', array_column($parts, 'cause'), true)) {
                    $state = 'open';
                    $open++;
                } else {
                    $state = $difference->isZero() ? 'match' : 'explained';
                }
            } elseif (isset($a) || isset($b)) {
                $state = 'partial';
            }
            $rows[$month] = ['month' => $month, 'amount_a' => $a, 'amount_b' => $b, 'source_a' => $record?->source_a,
                'source_b' => $record?->source_b, 'note' => $record?->note, 'breakdowns' => $parts, 'state' => $state,
                'difference' => $difference === null ? null : (string) $difference,
                'remaining' => $remaining === null ? null : (string) $remaining];
        }

        return [
            'header' => ['tax_year' => $paper->tax_year, 'label_a' => $paper->content['label_a'] ?? self::LABEL_A,
                'label_b' => $paper->content['label_b'] ?? self::LABEL_B],
            'rows' => $rows, 'causes' => $causes, 'compared' => $compared, 'open' => $open,
            'correction' => $causes['underreported'] ?? '0',
            'total_a' => CoretaxPaper::sum(array_column($rows, 'amount_a')), 'total_b' => CoretaxPaper::sum(array_column($rows, 'amount_b')),
            'difference' => CoretaxPaper::sum(array_column($rows, 'difference')),
        ];
    }

    public static function saveMonth(WorkingPaper $paper, int $month, array $values): void
    {
        $row = $paper->comparisons()->firstOrNew(['month' => $month]);
        foreach (['a', 'b'] as $side) {
            $key = 'amount_'.$side;
            $amount = $values[$key] ?? null;
            if ($amount === null || $row->$key === null || ! BigDecimal::of($amount)->isEqualTo($row->$key)) {
                $row->{'source_'.$side} = $amount === null ? null : ($side === 'a' ? 'Buku besar · manual' : 'SPT Masa PPN · manual');
            }
            $row->$key = $amount;
        }
        $parts = $values['breakdowns'] ?? [];
        if ($parts && ($row->amount_a === null || $row->amount_b === null)) {
            throw ValidationException::withMessages(['form.breakdowns' => 'Lengkapi kedua angka sebelum mencatat rincian selisih.']);
        }
        $row->note = $values['note'] ?? null;
        $row->save();
        $row->breakdowns()->delete();
        $row->breakdowns()->createMany($parts);
    }

    /** Imports run under the worksheet lock and never overwrite a populated cell. */
    public static function import(WorkingPaper $paper, string $source, ?int $reportId, ?string $csvPath): int
    {
        $side = $source === 'ledger' ? 'a' : 'b';
        if ($source === 'ledger') {
            $amounts = self::ledgerAmounts($csvPath);
            $label = 'Buku besar · CSV';
        } elseif ($source === 'invoices') {
            $report = CoretaxReportImport::reports($paper)->find($reportId);
            if (! $report) {
                throw ValidationException::withMessages(['form.report_id' => 'Pilih laporan yang tersedia untuk klien dan tahun pajak ini.']);
            }
            $month = TaxPeriod::index($report->month);
            $ppn = PpnBreakdown::for($report);
            if (! $month || ($ppn->keluar->isEmpty() && ! $ppn->excludedKeluar)) {
                throw ValidationException::withMessages(['form.report_id' => 'Laporan ini belum memiliki faktur keluaran untuk masa yang dapat dikenali.']);
            }
            $amounts = [$month => CoretaxPaper::sum($ppn->keluar->pluck('dpp')) ?? '0'];
            $label = 'Faktur keluaran · Tax Report #'.$report->id;
        } else {
            $c = $paper->project->workingPapers()->where('index_code', 'C-1')->where('type', 'coretax')->where('tax_year', $paper->tax_year)->first();
            $snapshot = $c?->visibleRevision(null);
            $months = $snapshot ? collect($snapshot->snapshot['months']) : ($c?->coretaxMonths()->where('stream', 'output_vat')->get() ?? collect());
            $amounts = $months->where('stream', 'output_vat')->whereNotNull('reported_base')->pluck('reported_base', 'month')->all();
            if (! $amounts) {
                throw ValidationException::withMessages(['form.source' => 'Belum ada DPP menurut SPT di Faktur keluaran C-1 untuk tahun ini.']);
            }
            $label = 'SPT Masa PPN · C-1 revisi '.$c->revision_number;
        }

        $count = 0;
        foreach ($amounts as $month => $value) {
            $row = $paper->comparisons()->firstOrNew(['month' => $month]);
            if ($row->{'amount_'.$side} !== null) {
                continue;
            }
            if (BigDecimal::of($value)->abs()->isGreaterThan('9999999999999999.99')) {
                throw ValidationException::withMessages(['form.source' => 'Angka masa '.TaxPeriod::NAMES[$month].' melebihi kapasitas kolom rupiah.']);
            }
            $row->fill(['amount_'.$side => $value, 'source_'.$side => $label])->save();
            $count++;
        }

        return $count;
    }

    private static function ledgerAmounts(string $path): array
    {
        $file = new \SplFileObject($path);
        $header = trim(ltrim($file->fgets(), "\xEF\xBB\xBF"));
        $separator = str_contains($header, ';') ? ';' : ',';
        if (array_map('trim', explode($separator, strtolower($header))) !== ['masa', 'peredaran']) {
            throw ValidationException::withMessages(['form.csv' => 'Gunakan dua kolom CSV dengan judul masa dan peredaran.']);
        }
        $amounts = [];
        while (! $file->eof()) {
            $line = $file->fgetcsv($separator, '"', '');
            if ($line === false || $line === [null]) {
                continue;
            }
            $month = TaxPeriod::index(trim($line[0]));
            $amount = trim($line[1] ?? '');
            if (count($line) !== 2 || ! $month || isset($amounts[$month]) || ! preg_match('/^-?\d{1,16}(?:[.,]\d{1,2})?$/D', $amount)) {
                throw ValidationException::withMessages(['form.csv' => 'Periksa baris '.$file->key().'. Isi satu masa unik dan satu angka tanpa pemisah ribuan per baris.']);
            }
            $amounts[$month] = str_replace(',', '.', $amount);
        }
        if (! $amounts) {
            throw ValidationException::withMessages(['form.csv' => 'CSV belum berisi peredaran per masa.']);
        }

        return $amounts;
    }
}
