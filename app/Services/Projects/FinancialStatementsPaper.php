<?php

namespace App\Services\Projects;

use App\Models\WorkingPaper;
use Brick\Math\BigDecimal;

final class FinancialStatementsPaper
{
    public const TITLE = 'Penyusunan Laporan Keuangan';

    public const FRAMEWORKS = ['SAK Entitas Privat', 'SAK Umum (PSAK)', 'SAK EMKM'];

    public const PROGRAM = [
        's1' => 'Inventarisasi bukti dan nilai kelengkapannya',
        's2' => 'Susun bagan akun sesuai bidang usaha klien',
        's3' => 'Catat transaksi ke jurnal berpasangan',
        's4' => 'Susun neraca saldo sebelum penyesuaian',
        's5' => 'Buat jurnal penyesuaian',
        's6' => 'Susun neraca lajur',
        's7' => 'Rekonsiliasi kas dan bank',
        's8' => 'Rekonsiliasi piutang, utang, dan persediaan',
        's9' => 'Rekonsiliasi aset tetap dan penyusutannya',
        's10' => 'Susun laporan laba rugi dan neraca',
        's11' => 'Tulis catatan atas laporan keuangan',
        's12' => 'Finalkan laporan versi internal',
        's13' => 'Susun rekonsiliasi fiskal dan pemetaan SPT',
    ];

    public const STATUSES = [
        'not_started' => 'Belum dimulai', 'in_progress' => 'Dalam proses',
        'done' => 'Selesai', 'not_applicable' => 'Tidak relevan',
    ];

    public const COMPLETENESS = [
        'complete' => 'Lengkap', 'partial_bank' => 'Sebagian · mutasi bank',
        'partial_client' => 'Sebagian · keterangan klien', 'none' => 'Tidak ada',
        'not_applicable' => 'Tidak relevan',
    ];

    private const EVIDENCE = [
        'Rekening koran seluruh bank, 12 bulan', 'Dokumen penjualan dan faktur keluaran',
        'Dokumen pembelian dan biaya', 'Daftar aset tetap dan bukti perolehan',
        'Hasil stock opname atau kartu persediaan', 'Daftar piutang dan utang akhir tahun',
        'Rekap gaji dan daftar karyawan', 'Perjanjian pinjaman, sewa, dan kontrak penting',
        'Bukti setor dan bukti potong pajak', 'Neraca awal atau laporan keuangan tahun sebelumnya',
    ];

    private const BALANCES = ['Kas', 'Bank', 'Piutang usaha', 'Persediaan', 'Aset tetap', 'Utang usaha', 'Utang bank', 'Utang pajak', 'Modal dan laba ditahan'];

    /** Called once, in the transaction that creates the worksheet. */
    public static function initialize(WorkingPaper $paper): void
    {
        $sort = 0;
        foreach (array_keys(self::PROGRAM) as $key) {
            $paper->gridRows()->create(['section' => 'program', 'row_key' => $key, 'sort' => ++$sort,
                'cells' => ['status' => 'not_started']]);
        }
        foreach (self::EVIDENCE as $index => $name) {
            $paper->gridRows()->create(['section' => 'evidence', 'sort' => $index + 1, 'cells' => ['name' => $name]]);
        }
        foreach (self::BALANCES as $label) {
            $paper->comparisons()->create(['section' => 'balance', 'label' => $label]);
        }
    }

    public static function contents(WorkingPaper $paper): array
    {
        $program = $evidence = $balances = [];
        $finished = $assessed = $compared = $different = 0;
        $counts = array_fill_keys(array_keys(self::COMPLETENESS), 0);
        foreach ($paper->gridRows()->with('assignee:id,name')->orderBy('sort')->orderBy('id')->get() as $row) {
            $entry = ['id' => $row->id] + $row->cells;
            if ($row->section === 'program') {
                $program[] = $entry + ['label' => self::PROGRAM[$row->row_key], 'assignee' => $row->assignee?->name,
                    'done_on' => null, 'note' => null];
                if (in_array($entry['status'], ['done', 'not_applicable'], true)) {
                    $finished++;
                }
            } elseif ($row->section === 'evidence') {
                $evidence[] = $entry + ['completeness' => null, 'doc_count' => null, 'note' => null];
                if (isset($entry['completeness'])) {
                    $counts[$entry['completeness']]++;
                    $assessed++;
                }
            }
        }
        foreach ($paper->comparisons()->where('section', 'balance')->orderBy('id')->get() as $row) {
            $entry = $row->only(['id', 'label', 'amount_a', 'amount_b', 'note']);
            $difference = CoretaxPaper::difference($entry, ['amount_a', 'amount_b']);
            $balances[] = $entry + ['difference' => $difference];
            if ($difference !== null) {
                $compared++;
                if (! BigDecimal::of($difference)->isZero()) {
                    $different++;
                }
            }
        }

        return [
            'header' => ['tax_year' => $paper->tax_year, 'framework' => $paper->content['framework'] ?? null],
            'program' => $program, 'evidence' => $evidence, 'balances' => $balances, 'finished' => $finished,
            'assessed' => $assessed, 'counts' => $counts, 'compared' => $compared, 'different' => $different,
        ];
    }
}
