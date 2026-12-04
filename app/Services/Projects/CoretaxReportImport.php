<?php

namespace App\Services\Projects;

use App\Models\TaxReport;
use App\Models\WorkingPaper;
use App\Services\TaxReport\PpnBreakdown;
use App\Support\TaxPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class CoretaxReportImport
{
    public static function reports(WorkingPaper $paper): Builder
    {
        return TaxReport::where('client_id', $paper->project->client_id)
            ->where(fn ($query) => $query->where('year', $paper->tax_year)
                ->orWhere(fn ($legacy) => $legacy->whereNull('year')->whereYear('created_at', $paper->tax_year)));
    }

    /** Called inside the locked worksheet transaction. Only previously empty transaction values are copied. */
    public static function copy(WorkingPaper $paper, string $stream, int $reportId): int
    {
        $report = self::reports($paper)->findOrFail($reportId);
        $month = TaxPeriod::index($report->month);
        if (! $month) {
            throw ValidationException::withMessages(['form.report_id' => 'Masa laporan ini tidak dikenali.']);
        }
        $label = 'Laporan pajak #'.$report->id.' · '.TaxPeriod::label($month, $paper->tax_year).' · Disalin '.TaxPeriod::date(today());
        $added = 0;
        if ($stream === 'withholding_received') {
            foreach ($report->bupots()->where('bupot_type', 'Bupot Masukan')->get() as $bupot) {
                $rate = str_replace([',', '%'], ['.', ''], trim($bupot->bupot_percentage));
                $slip = $paper->withholdingSlips()->firstOrCreate(['bupot_id' => $bupot->id], [
                    'month' => TaxPeriod::index($bupot->tax_period) ?: $month, 'tax_type' => $bupot->pph_type, 'withholder_name' => $bupot->company_name,
                    'withholder_npwp' => $bupot->npwp, 'base_amount' => $bupot->dpp, 'tax_amount' => $bupot->bupot_amount,
                    'rate' => is_numeric($rate) && $rate >= 0 && $rate <= 100 ? $rate : null, 'source_label' => $label,
                ]);
                $added += (int) $slip->wasRecentlyCreated;
            }
        } else {
            foreach (self::monthlyValues($report, $stream) as $type => $values) {
                $row = $paper->coretaxMonths()->firstOrNew(['stream' => $stream, 'month' => $month, 'tax_type' => $type]);
                // Keep a manually entered transaction side intact, even if only partially filled.
                if (collect(array_keys($values))->contains(fn ($key) => $row->$key !== null)) {
                    continue;
                }
                $row->fill($values + ['source_label' => $label])->save();
                $added++;
            }
        }
        if ($added) {
            $source = $paper->sources()->firstOrNew(['stream' => $stream]);
            if (! $source->exists || $source->method === 'system') {
                $source->fill(['method' => 'system', 'source_label' => 'Arsip laporan pajak klien', 'as_of_date' => today()->toDateString()])->save();
            }
        }

        return $added;
    }

    private static function monthlyValues(TaxReport $report, string $stream): array
    {
        if (in_array($stream, ['output_vat', 'input_vat'], true)) {
            $ppn = PpnBreakdown::for($report);
            $output = $stream === 'output_vat';
            $rows = $output ? $ppn->keluar : $ppn->allMasuk;
            $count = $rows->count() + ($output ? $ppn->excludedKeluar : 0);
            if (! $count) {
                return [];
            }
            $values = ['doc_count' => $count, 'base_amount' => CoretaxPaper::sum($rows->pluck('dpp')) ?? 0,
                'tax_amount' => CoretaxPaper::sum($rows->pluck('ppn')) ?? 0];
            if (! $output) {
                $values['creditable_amount'] = CoretaxPaper::sum($ppn->masuk->pluck('ppn')) ?? 0;
            }

            return ['' => $values];
        }
        if ($stream === 'pph21') {
            $rows = $report->incomeTaxs()->where('jenis_pajak', 'Pasal 21')->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'PEMBATALAN'))->get();
            $recipients = $rows->unique(fn ($row) => $row->employee_id ? 'employee-'.$row->employee_id : ($row->npwp ?: ($row->nama ?: 'row-'.$row->id)));

            return $rows->isEmpty() ? [] : ['' => ['doc_count' => $recipients->count(),
                'base_amount' => CoretaxPaper::sum($rows->pluck('dasar_pengenaan_pajak')), 'tax_amount' => CoretaxPaper::sum($rows->pluck('pajak_penghasilan'))]];
        }

        return $report->bupots()->where('bupot_type', 'Bupot Keluaran')->get()->groupBy('pph_type')
            ->map(fn ($rows) => ['doc_count' => $rows->count(), 'base_amount' => CoretaxPaper::sum($rows->pluck('dpp')),
                'tax_amount' => CoretaxPaper::sum($rows->pluck('bupot_amount'))])->all();
    }
}
