<?php

namespace App\Exports\WorkingPapers;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueExplanation;
use App\Models\WorkingPaperIssueResponse;
use App\Models\WorkingPaperRevision;
use App\Services\Projects\CashTestPaper;
use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\EqualizationPaper;
use App\Services\Projects\FinancialStatementsPaper;
use App\Services\Projects\InventoryPaper;
use App\Services\Projects\PenaltyPaper;
use App\Services\Projects\ReconciliationPaper;
use App\Services\Projects\RiskPaper;
use App\Support\TaxPeriod;
use DOMDocument;

final class PaperSections
{
    private const MONEY = [
        'amount', 'amount_a', 'amount_b', 'total_a', 'total_b', 'correction', 'difference', 'remaining', 'net',
        'base_amount', 'tax_amount', 'reported_base', 'reported_tax', 'creditable_amount', 'permanent_difference', 'temporary_difference',
        'disputed', 'accepted', 'denied', 'disputed_amount', 'accepted_amount', 'denied_amount', 'potential_principal',
        'potential_penalty', 'exposure', 'principal', 'interest', 'total', 'inflow', 'non_revenue', 'turnover', 'revenue',
    ];

    private const COUNTS = [
        'number', 'revision', 'revision_number', 'pages', 'documents', 'uncovered', 'count', 'doc_count', 'compared', 'open', 'different',
        'complete', 'days_left', 'required_open', 'pending', 'mismatch', 'missing', 'assessed', 'finished', 'assessed_risks', 'risk_count', 'months',
    ];

    private const DATES = ['as_of_date', 'requested_at', 'due_date', 'kpp_due_date', 'received_at', 'letter_date', 'done_on', 'basis_date', 'start_date', 'assumed_end_date'];

    private array $sections = [];

    public function __construct(private WorkingPaper $paper, private ?WorkingPaperRevision $revision) {}

    public function build(string $code, array $data): array
    {
        match ($code) {
            'A' => $this->explanation($data),
            'B' => $this->evidenceIndex($data),
            'C' => $this->coretax($data),
            'D' => $this->requests($data),
            'E', 'K' => $this->comparison($data, $code),
            'L' => $this->financialStatements($data),
            'P' => $this->inventory($data),
            'R' => $this->summary($data),
            'S' => $this->penalty($data),
            'T' => $this->response($data),
            'U' => $this->cash($data),
            'X' => $this->risk($data),
        };

        $history = [];
        foreach ($this->paper->revisions as $revision) {
            $history[] = ['revision' => $revision->revision_number, 'action' => 'Diajukan', 'acted_at' => $revision->submitted_at];
            foreach ($revision->reviews as $review) {
                $history[] = ['revision' => $revision->revision_number, 'action' => WorkingPaper::STATUSES[$review->action] ?? $review->action,
                    'reviewer' => $review->reviewer?->name, 'acted_at' => $review->acted_at, 'note' => $review->note];
            }
        }
        if ($history) {
            $this->table('Riwayat review', ['revision' => 'Revisi', 'action' => 'Tindakan', 'acted_at' => 'Waktu', 'reviewer' => 'Reviewer', 'note' => 'Catatan'], $history);
        }

        return $this->sections;
    }

    private function table(string $title, array $columns, iterable $rows): void
    {
        $this->sections[] = ['layout' => 'table', 'title' => $title, 'columns' => $columns, 'rows' => collect($rows)->values()->all()];
    }

    private function details(string $title, array $columns, array $values): void
    {
        $this->sections[] = ['layout' => 'details', 'title' => $title, 'columns' => $columns, 'rows' => [$values]];
    }

    private function fileName(array $file, string $route, array $parameters): string|array
    {
        $name = $file['name'] ?? '';
        if (empty($file['id']) || ! ($file['has_file'] ?? true) || ($this->revision && empty($file['archive']['path']))) {
            return $name;
        }

        return ['text' => $name, 'url' => route($route, $parameters + ['project' => $this->paper->project_id, 'revision' => $this->revision?->id])];
    }

    private function analysisLinks(array $point): array
    {
        $links = [];
        foreach ($point['analysis_markup'] ?? [] as $field => $html) {
            if (! $html || ! str_contains($html, '<a ')) {
                continue;
            }
            $document = new DOMDocument();
            $document->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach ($document->getElementsByTagName('a') as $anchor) {
                $url = $anchor->getAttribute('href');
                if (preg_match('~^(https?://|mailto:)~i', $url)) {
                    $links[] = ['field' => WorkingPaperIssueExplanation::FIELDS[$field] ?? $field, 'name' => $anchor->textContent,
                        'external_url' => $url];
                }
            }
        }

        return $links;
    }

    private function explanation(array $d): void
    {
        $this->details('Gambaran kasus', ['case_summary' => 'Ringkasan kasus', 'objective' => 'Tujuan', 'procedures' => 'Prosedur',
            'data_sources' => 'Sumber data', 'conclusion' => 'Kesimpulan'], $d['header'] ?? []);
        $points = $d['points'] ?? [];
        $this->table('Daftar poin DJP', ['number' => 'Poin', 'title' => 'Pokok permasalahan', 'amount_type' => 'Jenis nilai', 'disputed_amount' => 'Nilai DJP (Rp)'], $points);
        foreach ($points as $point) {
            $title = 'Poin '.$point['number'];
            $this->details($title.' · '.$point['title'], ['djp_question' => 'Pertanyaan DJP'] + WorkingPaperIssueExplanation::FIELDS, $point);
            $links = $this->analysisLinks($point);
            if ($links) {
                $this->table($title.' · Tautan analisis', ['field' => 'Bagian', 'name' => 'Teks tautan', 'external_url' => 'Alamat'], $links);
            }
            $table = $point['supporting_table'] ?? [];
            if (! empty($table['columns'])) {
                $this->table($title.' · '.(($table['title'] ?? '') ?: 'Tabel pendukung'), $table['columns'], $table['rows'] ?? []);
            }
            $files = [];
            foreach ($point['evidence'] ?? [] as $file) {
                $file['name'] = $this->fileName($file, 'projects.explanation.file', ['point' => $point['id'], 'evidence' => $file['id']]);
                $files[] = $file;
            }
            if ($files) {
                $this->table($title.' · Bukti pendukung', ['index_code' => 'Indeks', 'name' => 'Dokumen', 'proves' => 'Yang dibuktikan', 'origin' => 'Sumber', 'pages' => 'Halaman'], $files);
            }
        }
    }

    private function evidenceIndex(array $d): void
    {
        $issues = collect($d['issues'] ?? [])->keyBy('id');
        $index = $documents = [];
        foreach ($d['items'] ?? [] as $file) {
            $labels = [];
            foreach ($file['issue_ids'] ?? [] as $id) {
                if ($issue = $issues->get($id)) {
                    $labels[] = 'Poin '.$issue['number'];
                    $index[$id][] = $file['index_code'];
                }
            }
            $file['points'] = implode(', ', $labels);
            $file['name'] = $this->fileName($file, 'projects.evidence.file', ['evidence' => $file['id']]);
            $documents[] = $file;
        }
        $this->details('Ikhtisar lampiran', ['documents' => 'Jumlah dokumen', 'pages' => 'Total halaman tercatat', 'uncovered' => 'Poin tanpa bukti'],
            ['documents' => count($documents), 'pages' => array_sum(array_column($documents, 'pages')), 'uncovered' => $issues->count() - count($index)]);
        $this->table('Indeks lampiran', ['index_code' => 'Indeks', 'name' => 'Dokumen', 'origin' => 'Sumber', 'pages' => 'Halaman', 'points' => 'Poin terkait', 'proves' => 'Yang dibuktikan'], $documents);
        $this->table('Kebutuhan data per poin', ['number' => 'Poin', 'title' => 'Pokok permasalahan', 'client_needs' => 'Data yang masih dibutuhkan', 'indices' => 'Bukti terkait'],
            $issues->map(fn ($issue) => $issue + ['indices' => implode(', ', $index[$issue['id']] ?? []) ?: 'Belum ada bukti']));
    }

    private function coretax(array $d): void
    {
        $months = collect($d['months'] ?? [])->groupBy('stream');
        $slips = collect($d['slips'] ?? []);
        $overview = [];
        foreach (CoretaxPaper::STREAMS as $stream => $label) {
            $coverage = $stream === 'withholding_received' ? $slips->count().' bupot'
                : $months->get($stream, collect())->pluck('month')->unique()->count().' dari 12 masa';
            $overview[] = ['stream' => $label, 'coverage' => $coverage] + ($d['totals'][$stream] ?? []);
        }
        $this->table('Ikhtisar tahun pajak', ['stream' => 'Kelompok data', 'coverage' => 'Cakupan', 'tax_amount' => 'Pajak tercatat', 'reported_tax' => 'Menurut SPT'], $overview);
        $checks = [];
        foreach ($d['checks'] ?? [] as $label => $check) {
            $checks[] = ['check' => $label] + $check;
        }
        $this->table('Pengujian silang', ['check' => 'Pengujian', 'compared' => 'Dibandingkan', 'pending' => 'Belum diuji', 'mismatch' => 'Berbeda', 'net' => 'Selisih bersih (Rp)'], $checks);
        $this->details('Pemeriksaan bukti potong', ['duplicates' => 'Nomor bupot ganda', 'missing' => 'Bupot tanpa nomor / NPWP'],
            ['duplicates' => $slips->isEmpty() ? 'Belum diuji' : (implode("\n", $d['duplicate'] ?? []) ?: 'Tidak ada'),
                'missing' => $slips->isEmpty() ? 'Belum diuji' : ($d['missing'] ?? null)]);
        foreach (CoretaxPaper::STREAMS as $stream => $label) {
            $columns = ['month' => 'Masa'];
            $rows = $months->get($stream, collect());
            if ($stream === 'withholding_received') {
                $rows = $slips;
                $columns += ['tax_type' => 'Jenis pajak', 'slip_number' => 'Nomor bupot', 'withholder_name' => 'Pemotong', 'withholder_npwp' => 'NPWP pemotong'];
            } elseif ($stream === 'withholding_issued') {
                $columns['tax_type'] = 'Jenis pajak';
            }
            $columns += CoretaxPaper::COLUMNS[$stream];
            foreach (CoretaxPaper::CHECKS[$stream] ?? [] as $test => $pair) {
                $key = 'selisih_'.$test;
                $columns[$key] = 'Selisih '.$test;
                $rows = $rows->map(fn ($row) => $row + [$key => CoretaxPaper::difference($row, $pair)]);
            }
            $columns['source_label'] = 'Sumber data';
            if ($stream !== 'withholding_received') {
                $columns['note'] = 'Catatan';
            }
            $rows = $rows->values();
            if ($rows->isNotEmpty()) {
                $total = ['month' => 'Total'] + ($d['totals'][$stream] ?? []);
                foreach (array_keys(CoretaxPaper::CHECKS[$stream] ?? []) as $test) {
                    $total['selisih_'.$test] = $d['checks'][$test]['net'] ?? null;
                }
                $rows->push($total);
            }
            $this->table($label, $columns, $rows);
        }
        $sources = [];
        foreach ($d['sources'] ?? [] as $key => $source) {
            [$stream, $variant] = array_pad(explode('.', $key, 2), 2, null);
            $sources[] = ['stream' => (CoretaxPaper::STREAMS[$stream] ?? $stream).($variant === 'reported' ? ' · SPT' : '')] + $source;
        }
        $this->table('Asal data', ['stream' => 'Arus data', 'source_label' => 'Sumber', 'method' => 'Metode', 'as_of_date' => 'Per tanggal', 'document' => 'Dokumen'], $sources);
    }

    private function requests(array $d): void
    {
        $this->details('Permintaan data klien', ['name' => 'Nama permintaan', 'requested_at' => 'Tanggal permintaan', 'due_date' => 'Tenggat klien', 'kpp_due_date' => 'Tenggat KPP',
            'days_left' => 'Sisa hari ke tenggat', 'complete' => 'Permintaan diterima', 'percent' => 'Kemajuan', 'required_open' => 'Wajib belum lengkap',
            'packages' => 'Paket dokumen', 'groups' => 'Grup tertaut'], ($d['group'] ?? []) + [
                'packages' => implode("\n", $d['packages'] ?? []), 'groups' => implode("\n", $d['linked_groups'] ?? [])] + $d);
        $rows = $files = [];
        foreach ($d['rows'] ?? [] as $row) {
            $row['source'] = $row['source'] ?? 'Lembar D';
            $rows[] = $row;
            foreach ($row['files'] ?? [] as $file) {
                $files[] = ['request' => $row['name'], 'index_code' => $file['index'] ?? null,
                    'name' => $this->fileName($file, 'projects.requests.file', ['source' => isset($row['step_id']) ? 'checklist' : 'client', 'document' => $file['id'] ?? null])];
            }
        }
        $this->table('Daftar permintaan', ['name' => 'Dokumen yang diminta', 'is_required' => 'Sifat', 'receipt' => 'Status', 'received_at' => 'Tanggal diterima',
            'source' => 'Sumber permintaan', 'description' => 'Keterangan', 'admin_notes' => 'Catatan internal'], $rows);
        $this->table('Berkas yang diterima', ['request' => 'Permintaan', 'name' => 'Berkas', 'index_code' => 'Indeks bukti'], $files);
        $this->table('Surat dan pengingat', ['letter_number' => 'Nomor surat', 'kind' => 'Jenis surat', 'letter_date' => 'Tanggal', 'external_url' => 'Tautan surat'], $d['letters'] ?? []);
    }

    private function comparison(array $d, string $code): void
    {
        $monthly = $code === 'E';
        $dimension = $monthly ? ['month' => 'Masa'] : ['label' => 'Pos laporan'];
        $a = $monthly ? ($d['header']['label_a'] ?? EqualizationPaper::LABEL_A) : 'Menurut LK';
        $b = $monthly ? ($d['header']['label_b'] ?? EqualizationPaper::LABEL_B) : 'Menurut SPT';
        $amounts = ['amount_a' => $a, 'amount_b' => $b, 'difference' => 'Selisih'];
        $summary = ['compared' => 'Jumlah dibandingkan', 'open' => 'Perlu ditelusuri'];
        $summary += $monthly ? ['total_a' => $a, 'total_b' => $b, 'difference' => 'Selisih', 'correction' => 'Berpotensi koreksi']
            : $amounts + ReconciliationPaper::CAUSES;
        $this->details('Ikhtisar perbandingan', $summary, $d + ($d['totals'] ?? []));
        $columns = $dimension + $amounts + ['state' => 'Status', 'remaining' => 'Belum teralokasi'];
        if ($monthly) {
            $columns += ['source_a' => 'Sumber buku', 'source_b' => 'Sumber pembanding'];
        }
        $this->table($monthly ? 'Ekualisasi per masa' : 'Rekonsiliasi per pos', $columns + ['note' => 'Catatan'], $d['rows'] ?? []);
        $breakdowns = [];
        foreach ($d['rows'] ?? [] as $row) {
            foreach ($row['breakdowns'] ?? [] as $part) {
                $breakdowns[] = $part + array_intersect_key($row, $dimension);
            }
        }
        $this->table('Rincian penyebab', $dimension + ['cause' => 'Penyebab', 'amount' => 'Nilai (Rp)'] + ($monthly ? ['note' => 'Penjelasan'] : []), $breakdowns);
        if ($monthly && ! empty($d['causes'])) {
            $this->table('Rekap per penyebab', ['cause' => 'Penyebab', 'amount' => 'Nilai (Rp)'], collect($d['causes'])->map(fn ($amount, $cause) => compact('cause', 'amount')));
        }
    }

    private function financialStatements(array $d): void
    {
        $this->details('Dasar penyusunan dan kemajuan', ['framework' => 'Dasar penyusunan', 'finished' => 'Langkah selesai',
            'assessed' => 'Jenis bukti dinilai', 'compared' => 'Pos dibandingkan', 'different' => 'Pos berselisih'], ($d['header'] ?? []) + $d);
        $this->table('Program kerja', ['label' => 'Langkah kerja', 'status' => 'Status', 'assignee' => 'Pelaksana', 'done_on' => 'Tanggal', 'note' => 'Catatan'], $d['program'] ?? []);
        $this->table('Kelengkapan bukti', ['name' => 'Jenis bukti', 'completeness' => 'Kelengkapan dan perlakuan', 'doc_count' => 'Jumlah dokumen', 'note' => 'Catatan'], $d['evidence'] ?? []);
        $this->table('Rekap kelengkapan', ['completeness' => 'Kelengkapan', 'count' => 'Jenis bukti'], collect($d['counts'] ?? [])->map(fn ($count, $completeness) => compact('count', 'completeness')));
        $this->table('Rekonsiliasi pos', ['label' => 'Pos', 'amount_a' => 'Saldo buku', 'amount_b' => 'Saldo sumber luar', 'difference' => 'Selisih', 'note' => 'Penjelasan'], $d['balances'] ?? []);
    }

    private function inventory(array $d): void
    {
        $this->details('Pengujian barang', ['compared' => 'Barang dibandingkan', 'different' => 'Barang berselisih'], $d);
        $this->table('Arus per barang', ['item' => 'Jenis barang', 'unit' => 'Satuan'] + InventoryPaper::COLUMNS + ['state' => 'Status'], $d['rows'] ?? []);
        $this->table('Total per satuan', ['unit' => 'Satuan'] + InventoryPaper::COLUMNS,
            collect($d['totals'] ?? [])->map(fn ($values, $unit) => ['unit' => $unit] + $values));
    }

    private function summary(array $d): void
    {
        $this->details('Ringkasan dan keputusan', ['disputed' => 'Total nilai DJP', 'accepted' => 'Total diakui', 'exposure' => 'Total eksposur',
            'assessed_risks' => 'Risiko dinilai', 'risk_count' => 'Jumlah risiko', 'leadership_note' => 'Catatan pimpinan', 'decision' => 'Keputusan'], $d);
        $this->table('Ringkasan per poin', ['number' => 'Poin', 'title' => 'Pokok permasalahan', 'amount_type' => 'Jenis nilai', 'disputed_amount' => 'Nilai DJP',
            'data_complete' => 'Kelengkapan data', 'stance' => 'Sikap kantor', 'accepted_amount' => 'Diakui'],
            collect($d['points'] ?? [])->map(fn ($p) => $p + ['data_complete' => ($p['complete'] ?? false) ? 'Dokumen lengkap' : 'Masih berasumsi']));
        $sources = [];
        foreach (['explanation' => 'Penjelasan kasus', 'response' => 'Tanggapan', 'risk' => 'Peta risiko'] as $type => $label) {
            $sources[] = ['source' => $label] + ($d['sources'][$type] ?? ['status' => 'Belum dipilih']);
        }
        $this->table('Lembar sumber', ['source' => 'Sumber', 'index_code' => 'Indeks', 'status' => 'Status', 'revision_number' => 'Revisi'], $sources);
    }

    private function penalty(array $d): void
    {
        $rows = $d['scenarios'] ?? [];
        $this->table('Simulasi per skenario', ['name' => 'Skenario', 'tax_period' => 'Masa pajak', 'principal' => 'Pokok kurang bayar', 'monthly_rate' => 'Tarif per bulan',
            'months' => 'Jumlah bulan', 'interest' => 'Bunga', 'total' => 'Total per skenario'], $rows);
        $this->table('Dasar dan asumsi', ['name' => 'Skenario', 'legal_basis' => 'Dasar sanksi', 'basis_date' => 'Tanggal acuan', 'start_date' => 'Awal perhitungan',
            'assumed_end_date' => 'Asumsi tanggal akhir', 'rate_reference' => 'Referensi tarif', 'rate_url' => 'Tautan sumber'],
            collect($rows)->map(fn ($row) => array_replace($row, ['legal_basis' => PenaltyPaper::BASES[$row['legal_basis']] ?? $row['legal_basis'],
                'rate_reference' => $row['rate_reference'] ?? 'Asumsi manual'])));
    }

    private function response(array $d): void
    {
        $this->details('Ikhtisar tanggapan', ['opening' => 'Kalimat pengantar', 'source' => 'Lembar sumber', 'missing' => 'Poin belum ditarik', 'disputed' => 'Total nilai DJP',
            'accepted' => 'Total diakui', 'denied' => 'Total dibantah'], $d + ['source' => isset($d['source_id']) ? 'A-1 · Penjelasan kasus' : null]);
        $rows = $d['responses'] ?? [];
        $this->table('Tanggapan per poin', ['number' => 'Poin', 'title' => 'Pokok permasalahan', 'amount_type' => 'Jenis nilai', 'stance' => 'Sikap kantor',
            'disputed_amount' => 'Nilai DJP', 'accepted_amount' => 'Diakui', 'denied_amount' => 'Dibantah', 'needs_confirmation' => 'Perlu konfirmasi'], $rows);
        foreach ($rows as $row) {
            $this->details('Poin '.$row['number'].' · '.$row['title'], ['legal_basis' => 'Dasar hukum', 'argument' => 'Argumentasi ke DJP', 'internal_note' => 'Catatan internal'], $row);
        }
    }

    private function cash(array $d): void
    {
        $coverage = [];
        foreach (CashTestPaper::AMOUNTS as $key => $label) {
            $coverage[] = ['label' => $label, 'amount' => $d['totals'][$key] ?? null, 'coverage' => ($d['counts'][$key] ?? 0).' dari '.count($d['rows'] ?? []).' rekening'];
        }
        $this->table('Total arus kas dan bank', ['label' => 'Komponen', 'amount' => 'Total', 'coverage' => 'Cakupan'], $coverage);
        $this->table('Mutasi per rekening', ['bank' => 'Rekening / bank'] + CashTestPaper::AMOUNTS + ['note' => 'Penjelasan pengurang'], $d['rows'] ?? []);
        $comparison = $d['comparison'] ?? [];
        $this->details('Perbandingan dengan rekonsiliasi SPT', ['source' => 'Lembar sumber', 'revision_number' => 'Revisi sumber',
            'label' => 'Pos pendapatan', 'revenue' => 'Pendapatan menurut LK', 'difference' => 'Selisih terhadap indikasi omzet'],
            $comparison + ['source' => isset($comparison['source_id']) ? 'K-1 · Rekonsiliasi SPT' : null]);
    }

    private function risk(array $d): void
    {
        $amounts = ['potential_principal' => 'Potensi pokok', 'potential_penalty' => 'Potensi sanksi', 'exposure' => 'Eksposur'];
        $this->details('Eksposur proyek', $amounts + ['assessed_risks' => 'Risiko dinilai', 'risk_count' => 'Jumlah risiko'], $d['totals'] ?? []);
        $this->table('Risiko per isu', ['title' => 'Isu', 'number' => 'Poin terkait'] + $amounts + ['survival_chance' => 'Peluang bertahan', 'recommendation' => 'Rekomendasi'], $d['items'] ?? []);
    }

    public static function valueType(string $type, int|string $key): string
    {
        if (is_int($key)) {
            return 'text'; // Free-form supporting tables can contain invoice numbers or mixed units.
        }
        if ($type === 'inventory_test' && (str_ends_with($key, '_qty') || $key === 'difference')) {
            return 'quantity';
        }
        if (in_array($key, self::MONEY, true) || ($type === 'coretax' && str_starts_with($key, 'selisih_'))) {
            return 'money';
        }

        return match (true) {
            in_array($key, self::COUNTS, true) => 'count',
            in_array($key, self::DATES, true) => 'date',
            $key === 'acted_at' => 'datetime',
            in_array($key, ['rate', 'monthly_rate', 'percent'], true) => 'percent',
            default => 'text',
        };
    }

    public static function displayValue(string|int $key, mixed $value): mixed
    {
        if ($value === null || $value === '' || is_array($value) || is_int($key)) {
            return $value;
        }

        if (in_array($key, ['rate_url', 'external_url'], true) && preg_match('~^(https?://|mailto:)~i', $value)) {
            return ['text' => $value, 'url' => $value];
        }

        $labels = match ($key) {
            'month' => TaxPeriod::NAMES, 'amount_type' => CaseIssue::AMOUNTS, 'origin' => CaseEvidence::ORIGINS,
            'cause' => EqualizationPaper::CAUSES + ReconciliationPaper::CAUSES,
            'status' => WorkingPaper::STATUSES + FinancialStatementsPaper::STATUSES,
            'completeness' => FinancialStatementsPaper::COMPLETENESS, 'stance' => WorkingPaperIssueResponse::STANCES,
            'survival_chance' => RiskPaper::CHANCES, 'recommendation' => RiskPaper::RECOMMENDATIONS,
            'receipt' => DataRequestPaper::RECEIPTS + ['waived' => 'Dikecualikan', 'expired' => 'Kedaluwarsa', 'review' => 'Menunggu review', 'rejected' => 'Ditolak', 'approved_without_document' => 'Disetujui tanpa berkas'],
            'kind' => DataRequestPaper::LETTERS, 'method' => ['manual' => 'Manual', 'import' => 'Impor', 'system' => 'Sistem'],
            'state' => ['empty' => 'Belum diisi', 'partial' => 'Belum lengkap', 'open' => 'Perlu ditelusuri', 'match' => 'Cocok', 'explained' => 'Terjelaskan',
                'incomplete' => 'Belum lengkap', 'matched' => 'Cocok', 'discrepancy' => 'Berselisih'],
            'is_required' => [0 => 'Opsional', 1 => 'Wajib'], 'needs_confirmation' => [0 => 'Tidak', 1 => 'Ya'],
            default => [],
        };

        return $labels ? ($labels[$value] ?? $value) : $value;
    }
}
