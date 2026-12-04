<?php

namespace Database\Seeders;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\DataRequestPackage;
use App\Models\Project;
use App\Models\User;
use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\EvidenceIndex;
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
                'type' => 'single', 'status' => 'analysis', 'priority' => 'normal', 'due_date' => now()->addWeeks(2),
                'description' => 'Proyek contoh penjelasan selisih peredaran Desember dan ekualisasi objek PPh 23. Seluruh data dan lampiran bersifat simulasi.',
            ]);
            $project->workingPapers()->firstOrCreate(['index_code' => 'B'], [
                'type' => 'evidence_index', 'title' => EvidenceIndex::TITLE, 'tax_year' => 2023,
            ]);
            $this->seedCoretax($project);
            if ($project->workingPapers()->where('index_code', 'A-1')->exists()) {
                return $project;
            }

            $step = $project->steps()->firstOrCreate(['name' => 'Analisis poin SP2DK'], ['order' => 1, 'status' => 'in_progress']);
            $step->tasks()->firstOrCreate(['title' => 'Telusuri bukti dan ajukan lembar A-1'], ['status' => 'in_progress']);
            $paper = $project->workingPapers()->create([
                'index_code' => 'A-1', 'type' => 'explanation', 'title' => 'Lembar Penjelasan Kasus',
                'tax_year' => 2023, 'project_step_id' => $step->id,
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
                $doc = ClientDocument::create(['client_id' => $client->id, 'file_path' => $path, 'original_filename' => $name.'.pdf', 'status' => 'valid']);
                $file = CaseEvidence::create([
                    'project_id' => $project->id, 'index_code' => $index, 'name' => $name,
                    'origin' => 'client', 'pages' => 1, 'proves' => $description, 'client_document_id' => $doc->id,
                ]);
                $issues[$number]->evidence()->attach($file->id);
            }

            return $project;
        });

        DB::transaction(fn () => $this->seedDataRequest($project));
        $this->command?->info(url('/projects/'.$project->id).'#kertas-kerja');
    }

    private function seedDataRequest(Project $project): void
    {
        $author = $project->pic_id ?? User::whereHas('roles', fn ($q) => $q->whereIn('name', ['super-admin', 'project-manager']))->orderBy('id')->value('id');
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
        $package = DataRequestPackage::where('code', 'sp2dk-peredaran')->firstOrFail();
        $items = $package->items->keyBy('name');
        $examples = [
            ['Surat SP2DK beserta lampiran data DJP', 'fulfilled', '2026-12-01', null],
            ['SPT Tahunan PPh Badan beserta lampiran (tahun dipersoalkan)', 'fulfilled', '2026-12-02', null],
            ['Rekening koran seluruh bank', 'partial', '2026-12-03', 'BCA lengkap. Rekening Mandiri Januari–Juni masih ditunggu.'],
            ['Kontrak/PO pelanggan utama', 'unavailable', null, 'Klien mengonfirmasi tidak ada kontrak tertulis.'],
            ['Bill of Lading / berita acara serah terima barang', 'pending', null, 'Menunggu berita acara serah terima sembilan kargo.'],
        ];
        foreach ($examples as [$name, $state, $received, $note]) {
            $item = $items->get($name);
            $request = $group->requirements()->create(['package_item_id' => $item->id, 'client_id' => $group->client_id,
                'created_by' => $author, 'name' => $item->name, 'is_required' => $item->is_required,
                'receipt_status' => $state, 'received_at' => $received, 'due_date' => $group->due_date, 'admin_notes' => $note,
                'description' => $state === 'partial' ? 'Mohon lengkapi rekening Mandiri periode Januari–Juni.' : $item->description,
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
