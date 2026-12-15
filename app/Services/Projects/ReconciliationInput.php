<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Services\AI\EvidenceTable;
use Illuminate\Validation\ValidationException;

final class ReconciliationInput
{
    public const FIELDS = [
        'ref' => 'Nomor transaksi', 'date' => 'Tanggal / masa', 'party' => 'Lawan transaksi',
        'label' => 'Nama pos', 'amount' => 'Nilai utama', 'subtract' => 'Kurangi dengan',
    ];

    private const ALIASES = [
        'ref' => ['nomor faktur pajak', 'no faktur pajak', 'nomor faktur', 'no faktur', 'nomor invoice', 'no invoice', 'invoice number', 'invoice no', 'nomor dokumen', 'no bukti', 'nomor bukti', 'nomor transaksi', 'invoice', 'referensi', 'reference', 'ref', 'faktur', 'nomor'],
        'date' => ['masa pajak', 'masa', 'periode', 'tanggal faktur', 'tanggal transaksi', 'tanggal', 'tgl faktur', 'tgl', 'date', 'bulan', 'posting date'],
        'party' => ['lawan transaksi', 'nama pembeli', 'nama pelanggan', 'pelanggan', 'customer', 'pihak', 'nama', 'pembeli', 'vendor', 'mitra', 'counterparty'],
        'label' => ['nama pos', 'pos', 'pos laporan', 'nama akun', 'akun', 'keterangan', 'uraian', 'account name', 'account', 'deskripsi'],
        'amount' => ['dpp', 'dasar pengenaan pajak', 'peredaran usaha', 'peredaran', 'penjualan bersih', 'penjualan', 'nilai transaksi', 'nilai lk', 'nilai spt', 'nominal', 'jumlah', 'nilai', 'amount', 'saldo', 'total', 'kredit', 'credit', 'debit', 'debet'],
        'subtract' => ['debit', 'debet'],
    ];

    public static function fields(bool $annual): array
    {
        return array_intersect_key(self::FIELDS, array_flip($annual
            ? ['label', 'amount', 'subtract'] : ['ref', 'date', 'party', 'amount', 'subtract']));
    }

    /** Group by physical worksheet. Each source keeps its original line numbers. */
    public static function parse(array $files): array
    {
        $tables = $hashes = [];
        $reader = new EvidenceTable(10000, 4000000, true);
        $lines = $size = 0;
        foreach ($files as $i => $file) {
            $hash = hash('sha256', $file['bytes']);
            if (isset($hashes[$hash])) {
                throw ValidationException::withMessages(['files' => 'Ada dua berkas identik. Periksa kembali pilihan sumber agar transaksi tidak dihitung ganda.']);
            }
            $hashes[$hash] = true;
            $rows = $reader->read($file['bytes'], $file['format'], $file['name']);
            $lines += count($rows);
            $size += strlen(json_encode($rows, JSON_THROW_ON_ERROR));
            if ($lines > 10000 || $size > 5000000) {
                throw ValidationException::withMessages(['files' => 'Gabungan data terlalu besar. Pilih paling banyak 10.000 baris dan kurangi kolom yang tidak dipakai.']);
            }
            foreach ($rows as $row) {
                $key = $i.'|'.$row['sheet'];
                $tables[$key] ??= ['name' => $file['name'], 'sheet' => $row['sheet'], 'side' => $file['side'], 'rows' => []];
                $tables[$key]['rows'][$row['row']] = ['cells' => $row['cells'], 'numeric' => $row['numeric'] ?? []];
            }
        }
        if (count($tables) > 16) {
            throw ValidationException::withMessages(['files' => 'Pilih maksimal 16 lembar sumber.']);
        }

        return array_values($tables);
    }

    public static function guess(array $table, bool $annual, ?int $header = null): array
    {
        $score = -1;
        $best = [];
        $candidates = $header === null ? array_slice($table['rows'], 0, 15, true) : array_intersect_key($table['rows'], [$header => true]);
        foreach ($candidates as $line => $row) {
            $map = [];
            $headers = array_map(fn ($text) => trim(preg_replace('/\b(rp|idr)\b|[^a-z0-9]+/', ' ', strtolower($text))), $row['cells']);
            foreach (self::fields($annual) as $field => $label) {
                $map[$field] = '';
                foreach (self::ALIASES[$field] as $alias) {
                    $column = array_search($alias, $headers, true);
                    if ($column !== false && ! in_array($column, $map, true)) {
                        $map[$field] = $column;
                        break;
                    }
                }
            }
            if (! in_array($headers[$map['amount']] ?? '', ['kredit', 'credit'], true)) {
                $map['subtract'] = '';
            }
            $rank = count(array_filter($map)) + (int) filled($map['amount']);
            if ($rank > $score) {
                $score = $rank;
                $best = ['enabled' => true, 'header' => $line] + $map;
            }
        }

        return $best;
    }

    public static function validate(array $tables, array $maps, bool $annual): array
    {
        $valid = [];
        $sides = [];
        foreach ($tables as $i => $table) {
            $map = $maps[$i] ?? [];
            if (! ($map['enabled'] ?? false)) {
                continue;
            }
            $header = $map['header'] ?? null;
            $name = $table['name'].' · '.$table['sheet'];
            if (! is_int($header) || ! isset($table['rows'][$header]) || $header >= array_key_last($table['rows'])) {
                throw ValidationException::withMessages(['maps' => "Periksa baris judul dan data di $name."]);
            }
            $columns = $table['rows'][$header]['cells'];
            $choice = [];
            foreach (self::fields($annual) as $field => $label) {
                $column = $map[$field] ?? '';
                if ($column === '' && in_array($field, ['party', 'ref', 'subtract'], true)) {
                    $choice[$field] = '';

                    continue;
                }
                if (! is_string($column) || ! isset($columns[$column]) || in_array($column, $choice, true)) {
                    throw ValidationException::withMessages(['maps' => "Periksa kolom $label di $name. Pilih satu kolom berbeda untuk setiap isian."]);
                }
                $choice[$field] = $column;
            }
            if (! $annual && ! $choice['ref'] && ! $choice['party']) {
                throw ValidationException::withMessages(['maps' => "Pilih nomor transaksi atau lawan transaksi di $name."]);
            }
            $valid[$i] = ['header' => (int) $header, 'enabled' => true] + $choice;
            $sides[$table['side']] = true;
        }
        if (count($sides) !== 2) {
            throw ValidationException::withMessages(['maps' => 'Aktifkan minimal satu tabel di setiap sisi.']);
        }

        return $valid;
    }

    /** Local training data. No client files or database records are used. */
    public static function example(bool $annual, int $year): array
    {
        if ($annual) {
            $a = "Nama akun;Nilai LK\nPenjualan;1250000000\nBeban penyusutan;310000000\nBiaya promosi;27500000\nBeban angkut;50000000\n";
            $b = "Uraian;Nilai SPT\nPenjualan;1250000000\nBeban penyusutan;280000000\nBeban angkut;50000000\nPendapatan lainnya;12000000\n";
        } else {
            $a = "Nomor invoice;Tanggal;Pelanggan;Penjualan\nINV-118;29/11/$year;PT Niaga;100000000\nINV-119;02/12/$year;PT Pesisir;45000000\nINV-120;04/12/$year;PT Sumber;25000000\nINV-121;09/12/$year;PT Timur;30000000\nINV-122;15/12/$year;PT Selatan;12000000\nINV-122;15/12/$year;PT Selatan;12000000\nINV-123;18/12/$year;PT Utama;85000000\n";
            $b = "Masa pajak;No. Faktur;Nama pembeli;DPP (Rp)\n12/$year;INV118;PT Niaga;100000000\n12/$year;INV-119;PT Pesisir;40000000\n12/$year;INV-121;PT Timur;30000000\n12/$year;INV-122;PT Selatan;12000000\n12/$year;INV-123;PT Utama;85000000\n11/$year;INV-124;PT Rimba;15000000\n";
        }

        return [
            ['name' => $annual ? 'Laporan keuangan.csv' : 'Buku besar.csv', 'side' => 'a', 'format' => 'csv', 'bytes' => $a],
            ['name' => $annual ? 'SPT Tahunan.csv' : 'Faktur keluaran.csv', 'side' => 'b', 'format' => 'csv', 'bytes' => $b],
        ];
    }
}
