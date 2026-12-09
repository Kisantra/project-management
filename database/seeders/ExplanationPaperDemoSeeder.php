<?php

namespace Database\Seeders;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Department;
use App\Models\ClientDocument;
use App\Models\DataRequestPackage;
use App\Models\Project;
use App\Models\User;
use App\Services\Projects\CashTestPaper;
use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\EvidenceIndex;
use App\Services\Projects\EqualizationPaper;
use App\Services\Projects\ReconciliationPaper;
use App\Services\Projects\FinancialStatementsPaper;
use App\Services\Projects\InventoryPaper;
use App\Services\Projects\PenaltyPaper;
use App\Services\Projects\ResponsePaper;
use App\Services\Projects\RiskPaper;
use App\Services\Projects\ExecutiveSummaryPaper;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ExplanationPaperDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    public const EMAIL = 'contoh-niaga@example.invalid';

    public const PROJECT = 'SP2DK 2023 · PT Contoh Niaga';

    public function run(): void
    {
        $project = DB::transaction(function () {
            $client = Client::firstOrCreate(['email' => self::EMAIL], ['name' => 'PT Contoh Niaga', 'status' => 'Active']);
            $client = Client::lockForUpdate()->findOrFail($client->id);
            $project = Project::firstOrCreate(['client_id' => $client->id, 'name' => self::PROJECT], [
                'department_id' => Department::where('workspace_key', 'tax_audit')->sole()->id,
                'type' => 'single', 'status' => 'analysis', 'priority' => 'normal', 'due_date' => now()->addWeeks(2),
                'description' => 'Proyek contoh penjelasan selisih peredaran Desember dan ekualisasi objek PPh 23. Seluruh data dan lampiran bersifat simulasi.',
            ]);
            $step = null;
            if (! $project->workingPapers()->where('index_code', 'A-1')->exists()) {
                $step = $project->steps()->firstOrCreate(['name' => 'Analisis poin SP2DK'], ['order' => 1, 'status' => 'in_progress']);
                $step->tasks()->firstOrCreate(['title' => 'Telusuri bukti dan ajukan lembar A-1'], ['status' => 'in_progress']);
            }
            $this->seedWorkbook($project, $step?->id);

            return $project;
        });
        $this->command?->info(url('/projects/'.$project->id).'#kertas-kerja');
    }

    protected function seedWorkbook(Project $project, ?int $stepId = null, ?int $requestAuthor = null): void
    {
        $project->workingPapers()->firstOrCreate(['index_code' => 'B'], [
            'type' => 'evidence_index', 'title' => EvidenceIndex::TITLE, 'tax_year' => 2023,
        ]);
        $this->seedCoretax($project);
        $this->seedEqualization($project);
        $this->seedReconciliation($project);
        $this->seedFinancialStatements($project);
        $this->seedInventory($project);
        $this->seedCashTest($project);
        $this->seedPenalty($project);
        if (! $project->workingPapers()->where('index_code', 'A-1')->exists()) {
            $this->seedExplanation($project, $stepId);
        }
        $this->seedDataRequest($project, $requestAuthor);
        $this->seedResponse($project);
        $this->seedRisk($project);
        $summary = $project->workingPapers()->firstOrCreate(['index_code' => 'R-1'], [
            'type' => 'summary', 'title' => ExecutiveSummaryPaper::TITLE, 'tax_year' => 2023,
        ]);
        if ($summary->wasRecentlyCreated) {
            $summary->update(['content' => [
                'sources' => ExecutiveSummaryPaper::sourceIds($summary),
                'leadership_note' => 'Tanggal serah terima sembilan kargo dan invoice asal penggantian biaya masih perlu dikonfirmasi.',
                'decision' => 'Minta berita acara serah terima dan invoice asal dari klien sebelum menetapkan tanggapan.',
            ]]);
        }
    }

    private function seedExplanation(Project $project, ?int $stepId): void
    {
        $paper = $project->workingPapers()->create([
            'index_code' => 'A-1', 'type' => 'explanation', 'title' => 'Lembar Penjelasan Kasus',
            'tax_year' => 2023, 'project_step_id' => $stepId,
            'objective' => 'Menjelaskan perbedaan angka yang disebutkan dalam surat.',
            'procedures' => 'Bandingkan sumber per masa, telusuri bukti, lalu konfirmasikan data yang masih kurang.',
            'data_sources' => 'Lampiran SP2DK, SPT Masa PPN, rekap buku dan dokumen klien.',
            'content' => ['case_summary' => 'DJP meminta penjelasan atas selisih peredaran Desember 2023 dan ekualisasi objek PPh 23.'],
        ]);
        $points = [
            ['number' => 1, 'title' => 'Selisih peredaran Desember', 'amount_type' => 'turnover', 'disputed_amount' => '2140000000.00',
                'djp_question' => 'Mengapa DPP menurut SPT Masa PPN lebih tinggi daripada peredaran menurut buku?'],
            ['number' => 2, 'title' => 'Ekualisasi objek PPh 23', 'amount_type' => 'tax_base', 'disputed_amount' => '212000000.00',
                'djp_question' => 'Transaksi mana dalam selisih Rp212 juta yang merupakan objek pemotongan?'],
        ];
        $analyses = [
            ['facts' => 'Sembilan kargo dimuat pada 27–28 Desember 2023. Pembayaran uang muka masuk pada 29 Desember.',
                'source_note' => 'Bill of Lading B-1 dan rekening koran B-2.',
                'assumptions' => 'Serah terima diperkirakan terjadi pada Januari 2024.',
                'client_explanation' => 'Tanggal muat dan pembayaran sudah ditelusuri. Kami memerlukan tanggal penerimaan barang untuk menentukan periode pengakuan.',
                'preliminary_conclusion' => 'Selisih diduga berasal dari perbedaan waktu pengakuan.',
                'client_needs' => 'Berita acara serah terima sembilan kargo.',
                'supporting_table' => ['title' => 'Perbandingan masa Desember', 'columns' => ['Sumber', 'Nilai (Rp)'],
                    'rows' => [['Peredaran menurut buku', '1.900.000.000'], ['DPP menurut SPT Masa PPN', '4.040.000.000'], ['Selisih buku dikurangi SPT', '−2.140.000.000']]]],
            ['facts' => 'Rekap klien mengelompokkan Rp164 juta sebagai penggantian biaya dan Rp48 juta sebagai jasa.',
                'source_note' => 'Rekap invoice penggantian biaya, lampiran B-3.',
                'assumptions' => 'Penggantian biaya masih perlu dicocokkan dengan invoice asal.',
                'client_explanation' => 'Kami perlu memeriksa rincian biaya untuk menentukan bagian yang merupakan imbalan jasa.',
                'preliminary_conclusion' => 'Klasifikasi akan dikonfirmasi setelah invoice asal diterima.',
                'client_needs' => 'Salinan invoice yang mendasari rekap penggantian biaya.'],
        ];
        $files = [
            [1, 'Bill of Lading Desember 2023', 'Ringkasan BL-0912 sampai BL-0920. Sembilan kargo dimuat pada 27 dan 28 Desember 2023.'],
            [1, 'Rekening koran BCA Desember 2023', 'Mutasi masuk tanggal 29 Desember 2023. Uang muka sembilan kargo sebesar Rp2.140.000.000.'],
            [2, 'Rekap invoice penggantian biaya', 'Penggantian biaya Rp164.000.000 dan jasa Rp48.000.000. Total dalam permintaan penjelasan Rp212.000.000.'],
        ];
        $issues = [];
        foreach ($points as $i => $values) {
            $issue = CaseIssue::create($values + ['project_id' => $project->id]);
            $paper->explanations()->create($analyses[$i] + ['case_issue_id' => $issue->id]);
            $issues[$issue->number] = $issue;
        }
        foreach ($files as $i => [$number, $name, $description]) {
            $index = 'B-'.($i + 1);
            $path = "working-paper-examples/{$project->id}/{$index}.pdf";
            $html = '<h1>'.e($name).'</h1><p>PT Contoh Niaga | Tahun pajak 2023 | '.e($index).'</p><hr><p>'.e($description).'</p><p>Dokumen simulasi untuk proyek contoh Kisantra.</p>';
            if (! Storage::disk('public')->put($path, Pdf::loadHTML($html)->output())) {
                throw new RuntimeException('Berkas contoh gagal disimpan.');
            }
            $doc = ClientDocument::create(['client_id' => $project->client_id, 'file_path' => $path, 'original_filename' => $name.'.pdf', 'status' => 'valid']);
            $file = CaseEvidence::create([
                'project_id' => $project->id, 'index_code' => $index, 'name' => $name,
                'origin' => 'client', 'pages' => 1, 'proves' => $description, 'client_document_id' => $doc->id,
            ]);
            $issues[$number]->evidence()->attach($file->id);
        }
    }

    private function seedDataRequest(Project $project, ?int $author): void
    {
        $author ??= $project->pic_id ?? User::whereHas('roles', fn ($q) => $q->whereIn('name', ['super-admin', 'project-manager']))->orderBy('id')->value('id');
        if (! $author) {
            return;
        }
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'D-1'], [
            'type' => 'data_request', 'title' => DataRequestPaper::TITLE, 'tax_year' => 2023,
        ]);
        if (! $paper->wasRecentlyCreated) {
            return;
        }

        $group = DataRequestPaper::group($paper, $author);
        $group->update(['name' => 'SP2DK · Selisih peredaran usaha 2023', 'requested_at' => '2026-12-01',
            'due_date' => '2026-12-10', 'kpp_due_date' => '2026-12-17']);
        $package = DataRequestPackage::with('items')->where('code', 'sp2dk-peredaran')->first();
        $items = $package?->items->keyBy('name') ?? collect();
        $examples = [
            ['Surat SP2DK beserta lampiran data DJP', true, 'fulfilled', '2026-12-01', null],
            ['SPT Tahunan PPh Badan beserta lampiran (tahun dipersoalkan)', true, 'fulfilled', '2026-12-02', null],
            ['Rekening koran seluruh bank', true, 'partial', '2026-12-03', 'BCA lengkap. Rekening Mandiri Januari–Juni masih ditunggu.'],
            ['Kontrak/PO pelanggan utama', false, 'unavailable', null, 'Klien mengonfirmasi tidak ada kontrak tertulis.'],
            ['Bill of Lading / berita acara serah terima barang', false, 'pending', null, 'Menunggu berita acara serah terima sembilan kargo.'],
        ];
        foreach ($examples as [$name, $required, $state, $received, $note]) {
            $item = $items->get($name);
            $request = $group->requirements()->create(['package_item_id' => $item?->id, 'client_id' => $group->client_id,
                'created_by' => $author, 'name' => $name, 'is_required' => $item?->is_required ?? $required,
                'receipt_status' => $state, 'received_at' => $received, 'due_date' => $group->due_date, 'admin_notes' => $note,
                'description' => $state === 'partial' ? 'Mohon lengkapi rekening Mandiri periode Januari–Juni.' : $item?->description,
            ]);
            if ($state === 'partial') {
                $docId = CaseEvidence::where('project_id', $project->id)->where('index_code', 'B-2')->value('client_document_id');
                ClientDocument::where('client_id', $project->client_id)->whereKey($docId)
                    ->where('file_path', 'working-paper-examples/'.$project->id.'/B-2.pdf')->whereNull('requirement_id')
                    ->update(['requirement_id' => $request->id]);
            }
        }
        $group->letters()->create(['kind' => 'request', 'letter_number' => 'S-041/KSN/XII/2026', 'letter_date' => '2026-12-01']);
        $group->letters()->create(['kind' => 'reminder_1', 'letter_number' => 'S-047/KSN/XII/2026', 'letter_date' => '2026-12-04']);
        DataRequestPaper::refreshPortalAfterCommit($group);
    }

    private function seedResponse(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'T-1'], [
            'type' => 'response', 'title' => ResponsePaper::TITLE, 'tax_year' => 2023,
            'content' => ['opening' => 'Menanggapi permintaan penjelasan atas Tahun Pajak 2023, kami menyampaikan tanggapan atas poin-poin berikut.'],
        ]);
        if (! $paper->wasRecentlyCreated || ! ResponsePaper::source($paper)) {
            return;
        }
        ResponsePaper::pull($paper);
        foreach (ResponsePaper::responses($paper)->get() as $row) {
            $issue = $row->issue;
            if ($issue->number == 1 && $issue->title === 'Selisih peredaran Desember' && $issue->disputed_amount === '2140000000.00') {
                $row->update(['stance' => 'reject', 'accepted_amount' => '0.00', 'legal_basis' => 'Pasal 11 ayat (2) UU PPN.',
                    'argument' => 'Kami tidak sependapat dengan koreksi peredaran Desember. Lampiran B-1 dan B-2 menunjukkan tanggal muat serta penerimaan uang muka untuk sembilan kargo.',
                    'internal_note' => 'Konfirmasi tanggal serah terima dengan klien sebelum menyampaikan surat.']);
            } elseif ($issue->number == 2 && $issue->title === 'Ekualisasi objek PPh 23' && $issue->disputed_amount === '212000000.00') {
                $row->update(['stance' => 'partial', 'accepted_amount' => '48000000.00', 'legal_basis' => 'Pasal 23 ayat (1) UU PPh.',
                    'argument' => 'Dari Rp212.000.000 yang dipersoalkan, kami mengakui Rp48.000.000 sebagai imbalan jasa. Rekap pada Lampiran B-3 mencatat Rp164.000.000 sisanya sebagai penggantian biaya.',
                    'internal_note' => 'Cocokkan rekap penggantian biaya dengan invoice asal.']);
            }
        }
    }

    private function seedRisk(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'X-1'], [
            'type' => 'risk', 'title' => RiskPaper::TITLE, 'tax_year' => 2023,
        ]);
        if (! $paper->wasRecentlyCreated) {
            return;
        }
        $points = RiskPaper::points($paper)->keyBy('number');
        $examples = [
            [1, 'Selisih peredaran Desember', '235400000', '56496000', 'high', 'defend'],
            [2, 'Ekualisasi objek PPh 23', '4240000', '1017600', 'low', 'accept_and_amend'],
            [null, 'Biaya sewa kepada pihak berelasi', '30000000', '7200000', 'medium', 'negotiate'],
        ];
        foreach ($examples as [$number, $title, $principal, $penalty, $chance, $recommendation]) {
            $point = $points->get($number);
            if ($number !== null && ($point['title'] ?? null) !== $title) {
                continue;
            }
            $paper->riskItems()->create([
                'title' => $title, 'case_issue_id' => $point['id'] ?? null, 'potential_principal' => $principal,
                'potential_penalty' => $penalty, 'survival_chance' => $chance, 'recommendation' => $recommendation,
            ]);
        }
        RiskPaper::touchSummary($paper);
    }

    private function seedPenalty(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'S-1'], [
            'type' => 'penalty', 'title' => PenaltyPaper::TITLE, 'tax_year' => 2023,
        ]);
        if ($paper->wasRecentlyCreated) {
            $assessment = ['legal_basis' => 'pasal_13_2', 'tax_period' => '2023-12', 'basis_date' => '2024-01-01',
                'assumed_end_date' => '2026-12-31', 'monthly_rate' => '1.0000'];
            $paper->penaltyScenarios()->createMany([
                ['name' => 'Pembetulan sukarela PPN November', 'legal_basis' => 'pasal_8_2a', 'tax_period' => '2023-11',
                    'principal' => '1100000', 'basis_date' => '2024-01-02', 'assumed_end_date' => '2026-10-31', 'monthly_rate' => '0.6000'],
                ['name' => 'SKPKB atas seluruh poin 2', 'principal' => '4240000'] + $assessment,
                ['name' => 'SKPKB atas bagian yang diakui', 'principal' => '960000'] + $assessment,
            ]);
        }
    }

    private function seedCashTest(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'U-1'], [
            'type' => 'cash_test', 'title' => CashTestPaper::TITLE, 'tax_year' => 2023,
        ]);
        if (! $paper->wasRecentlyCreated) {
            return;
        }
        $paper->gridRows()->createMany([
            ['section' => 'rows', 'sort' => 1, 'cells' => ['bank' => 'BCA 123-456', 'inflow' => '18600000000.00', 'non_revenue' => '700000000.00', 'note' => 'Pinjaman pemegang saham.']],
            ['section' => 'rows', 'sort' => 2, 'cells' => ['bank' => 'Mandiri 987-654', 'inflow' => '5300000000.00', 'non_revenue' => '0.00', 'note' => null]],
            ['section' => 'rows', 'sort' => 3, 'cells' => ['bank' => 'BRI 555-111', 'inflow' => '820000000.00', 'non_revenue' => '820000000.00', 'note' => 'Transfer antar rekening sendiri.']],
        ]);
        $matches = CashTestPaper::positions(CashTestPaper::reconciliation($paper))->where('label', 'Pendapatan usaha');
        if ($matches->count() === 1) {
            $paper->update(['content' => ['revenue_position_id' => $matches->first()['id']]]);
        }
    }

    private function seedInventory(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'P-1'], [
            'type' => 'inventory_test', 'title' => InventoryPaper::TITLE, 'tax_year' => 2023,
        ]);
        if ($paper->wasRecentlyCreated) {
            $paper->gridRows()->createMany([
                ['section' => 'rows', 'sort' => 1, 'cells' => ['item' => 'Semen', 'unit' => 'sak', 'opening_qty' => '12000',
                    'purchases_qty' => '140000', 'closing_qty' => '9500', 'reported_sold_qty' => '141000']],
                ['section' => 'rows', 'sort' => 2, 'cells' => ['item' => 'Besi beton', 'unit' => 'batang', 'opening_qty' => '3000',
                    'purchases_qty' => '25000', 'closing_qty' => '2800', 'reported_sold_qty' => '25200']],
            ]);
        }
    }

    private function seedFinancialStatements(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'L-1'], [
            'type' => 'financial_statements', 'title' => FinancialStatementsPaper::TITLE, 'tax_year' => 2023,
            'content' => ['framework' => 'SAK Entitas Privat'],
        ]);
        if (! $paper->wasRecentlyCreated) {
            return;
        }
        FinancialStatementsPaper::initialize($paper);
        $steps = $paper->gridRows()->where('section', 'program')->get()->keyBy('row_key');
        $steps['s1']->update(['assignee_id' => $project->pic_id, 'cells' => ['status' => 'done', 'done_on' => '2026-09-10']]);
        $steps['s2']->update(['assignee_id' => $project->pic_id, 'cells' => ['status' => 'in_progress', 'note' => 'Bagan akun sedang disesuaikan dengan kegiatan usaha klien.']]);
        $evidence = $paper->gridRows()->where('section', 'evidence')->get()->keyBy('cells.name');
        foreach ([
            'Rekening koran seluruh bank, 12 bulan' => ['completeness' => 'complete', 'doc_count' => 24],
            'Dokumen pembelian dan biaya' => ['completeness' => 'partial_bank', 'doc_count' => 310, 'note' => 'Biaya Maret–April direkonstruksi dari mutasi bank.'],
            'Hasil stock opname atau kartu persediaan' => ['completeness' => 'none', 'doc_count' => 0, 'note' => 'Berita acara stock opname belum tersedia.'],
        ] as $name => $cells) {
            $evidence[$name]->update(['cells' => ['name' => $name] + $cells]);
        }
        foreach ([
            'Kas' => ['amount_a' => '15000000', 'amount_b' => '15000000'],
            'Bank' => ['amount_a' => '1250000000', 'amount_b' => '1262500000', 'note' => 'Bunga dan biaya administrasi belum dicatat.'],
            'Piutang usaha' => ['amount_a' => '3400000000', 'amount_b' => '3150000000', 'note' => 'Sebagian saldo belum dikonfirmasi pelanggan.'],
        ] as $label => $values) {
            $paper->comparisons()->where('section', 'balance')->where('label', $label)->update($values);
        }
    }

    private function seedReconciliation(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'K-1'], [
            'type' => 'spt_fs_reconciliation', 'title' => ReconciliationPaper::TITLE, 'tax_year' => 2023,
        ]);
        if (! $paper->wasRecentlyCreated) {
            return;
        }
        ReconciliationPaper::savePosition($paper, null, ['label' => 'Pendapatan usaha',
            'amount_a' => '23400000000', 'amount_b' => '23400000000']);
        ReconciliationPaper::savePosition($paper, null, ['label' => 'Beban penyusutan',
            'amount_a' => '310000000', 'amount_b' => '280000000',
            'note' => 'Perbedaan masa manfaat pada daftar penyusutan komersial dan fiskal.',
            'breakdowns' => [['cause' => 'temporary_difference', 'amount' => '30000000']]]);
        ReconciliationPaper::savePosition($paper, null, ['label' => 'Beban jamuan',
            'amount_a' => '45000000', 'amount_b' => '0',
            'note' => 'Pada SPT contoh, beban ini dikoreksi penuh dalam lampiran rekonsiliasi fiskal.',
            'breakdowns' => [['cause' => 'permanent_difference', 'amount' => '45000000']]]);
    }

    private function seedEqualization(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'E-1'], [
            'type' => 'equalization', 'title' => EqualizationPaper::TITLE, 'tax_year' => 2023,
        ]);
        if (! $paper->wasRecentlyCreated) {
            return;
        }
        EqualizationPaper::saveMonth($paper, 1, ['amount_a' => '1850000000', 'amount_b' => '1850000000']);
        EqualizationPaper::saveMonth($paper, 11, ['amount_a' => '2010000000', 'amount_b' => '1985000000',
            'breakdowns' => [
                ['cause' => 'return_discount', 'amount' => '15000000', 'note' => 'Nota retur NR-011 belum dibukukan.'],
                ['cause' => 'underreported', 'amount' => '10000000', 'note' => 'Penjualan tunai 14 November belum difakturkan.'],
            ]]);
        EqualizationPaper::saveMonth($paper, 12, ['amount_a' => '1900000000', 'amount_b' => '4040000000',
            'note' => 'Uang muka sembilan kargo diterima pada Desember.',
            'breakdowns' => [['cause' => 'advance_payment', 'amount' => '-2140000000', 'note' => 'Pendapatan diakui Januari 2024.']]]);
    }

    private function seedCoretax(Project $project): void
    {
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => 'C-1'], [
            'type' => 'coretax', 'title' => CoretaxPaper::TITLE, 'tax_year' => 2023,
        ]);
        if (! $paper->wasRecentlyCreated) {
            return;
        }
        $paper->coretaxMonths()->createMany([
            ['stream' => 'output_vat', 'month' => 11, 'doc_count' => 31, 'base_amount' => 1985000000, 'tax_amount' => 218350000,
                'reported_base' => 1985000000, 'reported_tax' => 218350000],
            ['stream' => 'output_vat', 'month' => 12, 'doc_count' => 37, 'base_amount' => 4040000000, 'tax_amount' => 444400000,
                'reported_base' => 4040000000, 'reported_tax' => 444400000],
            ['stream' => 'input_vat', 'month' => 12, 'doc_count' => 52, 'base_amount' => 2100000000, 'tax_amount' => 231000000,
                'creditable_amount' => 222200000, 'reported_tax' => 222200000],
            ['stream' => 'pph21', 'month' => 12, 'doc_count' => 48, 'base_amount' => 620000000, 'tax_amount' => 18600000, 'reported_tax' => 18600000],
            ['stream' => 'withholding_issued', 'month' => 12, 'tax_type' => 'PPh 23', 'doc_count' => 6, 'base_amount' => 150000000,
                'tax_amount' => 3000000, 'reported_tax' => 2000000, 'note' => 'Cocokkan kembali rincian pemotongan dengan SPT Desember.'],
        ]);
        $slip = ['month' => 12, 'tax_type' => 'PPh 23', 'slip_number' => '2312A0001', 'withholder_name' => 'PT Pelanggan Satu',
            'withholder_npwp' => '01.234.567.8-901.000', 'base_amount' => 50000000, 'rate' => 2, 'tax_amount' => 1000000];
        $paper->withholdingSlips()->createMany([$slip, $slip, ['month' => 11, 'tax_type' => 'PPh 22', 'withholder_name' => 'Bendahara Dinas PU',
            'base_amount' => 50000000, 'rate' => 1.5, 'tax_amount' => 750000]]);
        foreach (CoretaxPaper::STREAMS as $stream => $label) {
            $paper->sources()->create(['stream' => $stream, 'method' => 'manual', 'source_label' => "Rekap simulasi 2023 · $label", 'as_of_date' => '2026-09-10']);
            if ($stream !== 'withholding_received') {
                $paper->sources()->create(['stream' => $stream.'.reported', 'method' => 'manual', 'source_label' => "SPT Masa simulasi 2023 · $label", 'as_of_date' => '2026-09-10']);
            }
        }
    }
}
