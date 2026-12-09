<?php

namespace Database\Seeders;

use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\Sop;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\ExplanationPaper;
use App\Services\Projects\ResponsePaper;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Seed the standalone example with php artisan db:seed --class=Sp2dkProjectDemoSeeder. */
class Sp2dkProjectDemoSeeder extends ExplanationPaperDemoSeeder
{
    public const EMAIL = 'sp2dk-2023@contoh-niaga.example.invalid';
    public const PROJECT = 'SP2DK 2023 · PT Contoh Niaga (Demo)';

    public function run(): void
    {
        $createdDirectories = [];
        $createdProjectId = null;
        try {
            $project = DB::transaction(function () use (&$createdDirectories, &$createdProjectId) {
                // The unique demo email serializes runs without locking a gap in the projects table.
                DB::table('clients')->upsert([[
                    'email' => static::EMAIL, 'name' => 'PT Contoh Niaga (Demo)', 'status' => 'Active',
                    'created_at' => now(), 'updated_at' => now(),
                ]], ['email'], ['email']);
                $client = Client::where('email', static::EMAIL)->firstOrFail();
                $project = $client->projects()->firstOrCreate(['name' => static::PROJECT], [
                    'department_id' => Department::where('workspace_key', 'tax_audit')->sole()->id,
                    'type' => 'single', 'status' => 'analysis', 'priority' => 'normal', 'due_date' => '2026-12-17',
                    'description' => 'Contoh penjelasan selisih peredaran Desember dan ekualisasi objek PPh 23. Seluruh data, lampiran, dan review merupakan simulasi.',
                ]);
                if (! $project->wasRecentlyCreated) {
                    return $project;
                }
                $createdProjectId = $project->id;

                // The database rolls back on failure. Remove only directories owned by this new sample.
                foreach (['public' => "working-paper-examples/{$project->id}", 'local' => "working-papers/{$project->id}/archive"] as $disk => $path) {
                    if (! Storage::disk($disk)->directoryExists($path)) {
                        $createdDirectories[$disk] = $path;
                    }
                }

                $author = $this->demoUser('penyusun', 'Penyusun');
                $reviewer = $this->demoUser('reviewer', 'Reviewer');
                $project->users()->attach([$author->id, $reviewer->id]);
                $this->seedChecklist($project, $author);
                $this->seedWorkbook($project, requestAuthor: $author->id);
                $this->seedCaseHistory($project, $author, $reviewer);

                return $project;
            });
        } catch (Throwable $e) {
            if ($createdProjectId && ! Project::whereKey($createdProjectId)->exists()) {
                foreach ($createdDirectories as $disk => $path) {
                    Storage::disk($disk)->deleteDirectory($path);
                }
            }
            throw $e;
        }

        $this->command?->info($project->workingPapers()->where('is_listed', true)->count().' kertas kerja · '.url('/projects/'.$project->id).'#kertas-kerja');
    }

    private function demoUser(string $key, string $label): User
    {
        return User::firstOrCreate(['email' => "sp2dk-{$key}@contoh-niaga.example.invalid"], [
            'name' => $label.' Demo SP2DK', 'status' => 'inactive', 'password' => Str::random(64),
        ]);
    }

    private function seedChecklist(Project $project, User $author): void
    {
        $sop = Sop::where('name', 'LAPOR PPH 21')->orderBy('id')->first()
            ?? Sop::firstOrCreate(['name' => 'LAPOR PPH 21 (Demo)']);
        $project->sop()->associate($sop)->save();
        $checklist = [
            'BILLING PPH 21' => ['BILLING PPH 21'],
            'LAPOR PPH 21' => ['SPT PPH 21', 'BPE PPH 21'],
        ];
        $order = 0;
        foreach ($checklist as $name => $documents) {
            $order++;
            $billing = $order === 1;
            $step = $project->steps()->create(['name' => $name, 'order' => $order, 'status' => $billing ? 'completed' : 'pending', 'priority' => 'low']);
            if ($sop->wasRecentlyCreated) {
                $template = $sop->steps()->create(['name' => $name, 'order' => $order]);
                foreach ($documents as $document) {
                    $template->requiredDocuments()->create(['name' => $document]);
                }
            }
            foreach ($documents as $document) {
                $required = $step->requiredDocuments()->create(['name' => $document, 'is_required' => true, 'status' => $billing ? 'approved' : 'draft']);
                if ($billing) {
                    $path = "working-paper-examples/{$project->id}/billing-pph-21.pdf";
                    $pdf = Pdf::loadHTML('<h1>Billing PPh 21</h1><p>PT Contoh Niaga | Desember 2023</p><p>Dokumen simulasi untuk checklist proyek. Tahap billing telah diperiksa.</p>');
                    if (! Storage::disk('public')->put($path, $pdf->output())) {
                        throw new RuntimeException('Gagal menyimpan contoh billing PPh 21.');
                    }
                    $required->submittedDocuments()->create(['user_id' => $author->id, 'file_path' => $path, 'status' => 'approved']);
                }
            }
        }
    }

    private function seedCaseHistory(Project $project, User $author, User $reviewer): void
    {
        $paper = $project->workingPapers()->where('index_code', 'A-1')->sole();
        $paper->update(['prepared_by' => $author->id]);
        $firstSnapshot = ExplanationPaper::contents($paper, archive: true);
        $this->revision($paper, 1, $firstSnapshot, $author, '14:37:19', [
            [$reviewer, 'returned', 'Lengkapi rujukan bukti dan konfirmasi tanggal serah terima.', '14:40:48'],
        ]);
        $this->revision($paper, 2, $firstSnapshot, $author, '14:40:50', [
            [$reviewer, 'reviewed', 'Rincian dan rujukan bukti telah diperiksa.', '14:40:54'],
            [$reviewer, 'approved', null, '14:40:57'],
        ]);

        $issue = CaseIssue::create(['project_id' => $project->id, 'number' => 3, 'title' => 'Staff Akuntansi & Pajak',
            'amount_type' => 'turnover', 'disputed_amount' => '5000000.00',
            'djp_question' => 'Mohon jelaskan selisih Rp5.000.000 pada rekap peredaran Desember.']);
        $paper->explanations()->create(['case_issue_id' => $issue->id,
            'facts' => 'Ada selisih Rp5.000.000 pada rekap yang masih perlu ditelusuri oleh staf akuntansi dan pajak.',
            'source_note' => 'Rekap peredaran Desember dari klien.', 'assumptions' => 'Jenis transaksi belum terkonfirmasi.',
            'client_explanation' => 'Klien sedang menelusuri transaksi terkait.', 'preliminary_conclusion' => 'Menunggu dokumen pendukung.',
            'client_needs' => 'Rincian transaksi dan bukti jurnal Desember.',
            'supporting_table' => ['title' => 'Data Desember', 'columns' => ['Uraian', 'Nilai (Rp)'], 'rows' => [['Selisih dalam penelaahan', '5.000.000']]],
        ]);
        $this->revision($paper, 3, ExplanationPaper::contents($paper->fresh(), archive: true), $author, '15:06:55', [
            [$reviewer, 'returned', 'Tambahkan dokumen pendukung untuk poin ketiga.', '15:07:07'],
        ]);

        $first = $paper->explanations()->whereHas('issue', fn ($q) => $q->where('number', 1))->sole();
        $first->update(['analysis_markup' => ['facts' => '<ul><li>Sembilan kargo dimuat pada 27–28 Desember 2023.</li><li>Pembayaran uang muka masuk pada 29 Desember.</li></ul>']]);
        $paper->forceFill(['status' => 'returned', 'revision_number' => 4, 'lock_version' => 10])->save();
        ResponsePaper::pull($project->workingPapers()->where('index_code', 'T-1')->sole());
    }

    private function revision(WorkingPaper $paper, int $number, array $snapshot, User $author, string $time, array $reviews): void
    {
        $revision = $paper->revisions()->create(['revision_number' => $number, 'snapshot' => $snapshot,
            'submitted_by' => $author->id, 'submitted_at' => '2026-12-04 '.$time]);
        foreach ($reviews as $index => [$user, $action, $note, $actedAt]) {
            $revision->reviews()->create(['step_number' => $index + 1, 'reviewer_id' => $user->id,
                'action' => $action, 'note' => $note, 'acted_at' => '2026-12-04 '.$actedAt]);
        }
    }
}
