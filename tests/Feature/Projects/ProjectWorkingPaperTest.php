<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectClientLegal;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\Project;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProjectWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $this->project = Project::withoutEvents(function () {
            $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien simulasi', 'status' => 'Active']));

            return Project::create(['department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id, 'name' => 'Simulasi', 'status' => 'analysis', 'type' => 'single', 'due_date' => now()->addWeek()]);
        });
        Storage::fake('local');
    }

    public function test_point_edit_review_return_and_frozen_evidence(): void
    {
        $file = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1', 'name' => 'Lampiran', 'origin' => 'office', 'file_path' => 'example.txt']);
        Storage::disk('local')->put('example.txt', 'versi pertama');
        $page = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])
            ->call('createPaper')->set('form.tax_year', 2023)->call('saveHeader')->assertHasNoErrors()
            ->call('editPoint')->set('form.title', 'Peredaran')->set('form.djp_question', 'Kapan diakui?')
            ->set('form.disputed_amount', '2.140.000.000,00')->set('form.evidence', [$file->id])
            ->set('form.supporting_table', ['title' => '', 'columns' => ['Sumber', 'Nilai'], 'rows' => [['Buku', '100']]])->call('savePoint')->assertHasNoErrors()
            ->assertSee('Rp2.140.000.000')->call('download', $file->id)->assertFileDownloaded('Lampiran.txt');
        $point = CaseIssue::where('project_id', $this->project->id)->firstOrFail();
        $stale = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])->call('editPoint', $point->id);
        $page->call('submit')->assertHasNoErrors()->assertSee('Menunggu verifikasi');
        $stale->set('form.title', 'Draf lama')->call('savePoint')->assertHasErrors('paper');
        $page->call('editReview', true)->assertSet('editor', 'return')->call('review', true)->assertHasErrors('reviewNote')
            ->set('reviewNote', 'Periksa tanggal')->call('review', true)->assertSee('Dikembalikan')
            ->call('editPoint', $point->id)->set('form.facts', 'Tanggal dikonfirmasi')->call('savePoint')->assertHasNoErrors()
            ->call('submit')->call('editReview')->call('review')->call('editReview')->call('review')->assertHasNoErrors()->assertSee('Disetujui', false);
        $paper = $this->project->workingPapers()->firstOrFail();
        $this->assertSame('approved', $paper->status);
        $this->assertSame(2, $paper->revisions()->count());
        $rev = $paper->revisions()->first();
        Storage::disk('local')->put('example.txt', 'versi baru');
        $this->assertSame('versi pertama', Storage::disk('local')->get($rev->snapshot['points'][0]['evidence'][0]['archive']['path']));
        $source = route('projects.explanation.file', [$this->project, $point->id, $file->id]);
        $this->assertSame('versi pertama', $this->get($source)->assertOk()->baseResponse->getFile()->getContent());
        $page->call('revise')->call('showRevision', $rev->id)->call('download', $file->id)->assertFileDownloaded('Lampiran.txt');
        $page->assertSee($source.'/'.$rev->id)->assertSee('Pratinjau B-1 · Lampiran');
        $this->assertSame('versi baru', $this->get($source)->assertOk()->baseResponse->getFile()->getContent());
        $point->evidence()->detach($file->id);
        $this->get($source)->assertNotFound();
        $this->assertSame('versi pertama', $this->get($source.'/'.$rev->id)->assertOk()->baseResponse->getFile()->getContent());
        $this->get(route('projects.explanation.file', [$this->project, $point->id + 1, $file->id, $rev->id]))->assertNotFound();
        $page->call('editPoint', $point->id)->assertForbidden();
    }

    public function test_submission_can_be_retried_after_an_archive_write_failure(): void
    {
        $disk = Storage::disk('local');
        $disk->put('example.txt', 'salinan asli');
        $evidence = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1',
            'name' => 'Lampiran', 'origin' => 'office', 'file_path' => 'example.txt']);
        $page = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])
            ->call('createPaper')->call('saveHeader')
            ->call('editPoint')->set('form.title', 'Pembuktian')->set('form.djp_question', 'Apa buktinya?')
            ->set('form.evidence', [$evidence->id])->call('savePoint')->assertHasNoErrors();
        $paper = $this->project->workingPapers()->sole();
        $directory = "working-papers/{$this->project->id}/archive";
        // A file in place of the directory makes writing fail even when CI runs as root.
        $disk->put($directory, 'penghalang');

        $page->call('submit')->assertHasErrors('paper')->assertSee('Pengajuan belum tersimpan');
        $this->assertSame('draft', $paper->fresh()->status);
        $this->assertSame(0, $paper->revisions()->count());
        $this->assertSame('salinan asli', $disk->get('example.txt'));

        $disk->delete($directory);
        $page->call('submit')->assertHasNoErrors()->assertSee('Menunggu verifikasi');
        $archived = $paper->revisions()->sole()->snapshot['points'][0]['evidence'][0]['archive'];
        $this->assertSame($directory.'/'.hash('sha256', 'salinan asli'), $archived['path']);
        $this->assertSame('salinan asli', $disk->get($archived['path']));
        $this->assertSame([$archived['path']], $disk->files($directory));
    }

    public function test_modal_validates_the_grid_and_round_trips_rupiah_without_losing_cents(): void
    {
        $table = ['title' => 'Perbandingan', 'columns' => ['Sumber', 'Nilai'], 'rows' => [['Buku | revisi', '1.250,75']]];
        $page = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])
            ->call('createPaper')->assertDispatched('open-modal')->call('saveHeader')
            ->call('editPoint')->set('form.title', 'Perbandingan')->set('form.djp_question', 'Berapa selisihnya?')
            ->set('form.disputed_amount', '1.250,75')->set('form.supporting_table', $table)
            ->set('form.supporting_table.rows', [['Buku']])->call('savePoint')
            ->assertHasErrors('form.supporting_table')->assertSet('editor', 'point')
            ->set('form.supporting_table.rows', $table['rows'])->call('savePoint')
            ->assertHasNoErrors()->assertDispatched('close-modal')->assertSee('Rp1.250,75');
        $paper = $this->project->workingPapers()->firstOrFail();
        $point = $paper->explanations()->firstOrFail();
        $this->assertEquals($table, $point->supporting_table);
        $this->assertSame('1250.75', $point->issue->disputed_amount);

        $page->call('editPoint', $point->case_issue_id)->assertSet('form.disputed_amount', '1250,75')
            ->set('form.title', 'Belum disimpan')->call('dismiss')->assertDontSee('Belum disimpan')
            ->call('editPoint', $point->case_issue_id)->set('form.disputed_amount', '0')->call('savePoint')
            ->assertHasNoErrors()->assertSee('Rp0')
            ->call('editPoint', $point->case_issue_id)->set('form.disputed_amount', '')->set('form.supporting_table', null)
            ->call('savePoint')->assertHasNoErrors()->assertSee('Belum disebutkan');
        $this->assertNull($point->fresh()->supporting_table);
        $this->assertNull($point->issue->fresh()->disputed_amount);
    }

    public function test_rich_analysis_preserves_formatting_in_revisions_and_reads_older_plain_notes_literally(): void
    {
        $page = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])
            ->call('createPaper')->call('saveHeader')->call('editPoint')
            ->set('form.title', 'Dokumen transaksi')->set('form.djp_question', 'Apa dokumen sumbernya?')
            ->call('savePoint')->assertHasNoErrors();
        $paper = $this->project->workingPapers()->firstOrFail();
        $note = $paper->explanations()->firstOrFail();
        $note->update(['facts' => "Jumlah < 5 & > 1\nLabel <b>asli</b>"]);
        $page->call('editPoint', $note->case_issue_id)
            ->assertSet('form.facts', 'Jumlah &lt; 5 &amp; &gt; 1<br>Label &lt;b&gt;asli&lt;/b&gt;')
            ->set('form.assumptions', str_repeat('a', 15001))->call('savePoint')->assertHasErrors('form.assumptions')
            ->set('form.assumptions', '<p>&nbsp;<br></p>')
            ->set('form.preliminary_conclusion', '<p><strong data-note="discard">Sesuai</strong> dengan <em>sumber</em>.</p><ol><li>Buku</li><li>Invoice</li></ol>')
            ->set('form.source_note', '<a href="https://example.com/bukti">Referensi</a>')
            ->set('form.client_needs', '<p><br></p>')->call('savePoint')->assertHasNoErrors();
        $note->refresh();
        $this->assertSame("Jumlah < 5 & > 1\nLabel <b>asli</b>", $note->facts);
        $this->assertSame("Sesuai dengan sumber.\nBuku\nInvoice", $note->preliminary_conclusion);
        $this->assertNull($note->assumptions);
        $this->assertNull($note->client_needs);
        $this->assertStringContainsString('<strong>Sesuai</strong>', $note->analysis_markup['preliminary_conclusion']);
        $this->assertStringNotContainsString('data-note', $note->analysis_markup['preliminary_conclusion']);
        $page->call('submit')->assertHasNoErrors()
            ->assertSee('<strong>Sesuai</strong>', false)->assertSee('<ol><li>Buku</li><li>Invoice</li></ol>', false)
            ->assertSee('href="https://example.com/bukti"', false);
        $revision = $paper->revisions()->firstOrFail();
        $note->update(['preliminary_conclusion' => 'Berubah', 'analysis_markup' => null]);
        $page->call('showRevision', $revision->id)->assertSee('<em>sumber</em>', false);
        $snapshot = $revision->snapshot;
        unset($snapshot['points'][0]['analysis_markup']);
        $revision->update(['snapshot' => $snapshot]);
        $page->call('showRevision', $revision->id)->assertSee('Label &lt;b&gt;asli&lt;/b&gt;', false)
            ->assertDontSee('<b>asli</b>', false);
    }

    public function test_register_reuses_documents_counts_each_once_and_archives_links_and_bytes(): void
    {
        $a = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])
            ->call('createPaper')->call('saveHeader');
        foreach (['Pendapatan', 'Pemotongan'] as $title) {
            $a->call('editPoint')->set('form.title', $title)->set('form.djp_question', 'Apa selisihnya?')
                ->set('form.client_needs', $title === 'Pendapatan' ? '<ul><li>Bukti transfer</li><li>Invoice</li></ul>' : null)
                ->call('savePoint')->assertHasNoErrors();
        }
        $ids = CaseIssue::where('project_id', $this->project->id)->orderBy('number')->pluck('id')->all();
        Storage::fake('public');
        Storage::disk('public')->put('bukti/surat.txt', 'versi diajukan');
        $document = ClientDocument::withoutEvents(fn () => ClientDocument::create([
            'client_id' => $this->project->client_id, 'file_path' => 'bukti/surat.txt',
            'original_filename' => 'Lampiran surat.txt', 'status' => 'valid',
        ]));
        $a->call('editPoint', $ids[0]);
        $b = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'B'])
            ->call('createPaper')->call('createPaper')->assertSee('Poin tanpa bukti')
            ->assertSee('<ul><li>Bukti transfer</li><li>Invoice</li></ul>', false)->assertDontSee('@endif')
            ->call('editEvidence')->set('form.source', 'client:'.$document->id)->set('form.origin', 'djp')
            ->set('form.pages', 2)->set('form.issue_ids', $ids)->call('saveEvidence')->assertHasNoErrors()
            ->assertSee('Lampiran surat.txt')->assertDontSee('Poin tanpa bukti');
        $file = CaseEvidence::where('project_id', $this->project->id)->sole();
        $this->assertSame('B-1', $file->index_code);
        $this->assertSame($document->id, $file->client_document_id);
        $this->assertNull($file->file_path);
        $this->assertSame($ids, $file->issues->modelKeys());
        $this->assertSame(1, $this->project->workingPapers()->where('type', 'evidence_index')->count());
        $a->call('savePoint')->assertHasErrors('paper')->call('reloadPaper')->assertSee('Lampiran surat.txt');
        $b->call('editEvidence')->set('form.source', 'client:'.$document->id)->set('form.origin', 'client')
            ->call('saveEvidence')->assertHasErrors('form.source')->call('dismiss');
        $b->call('editEvidence', $file->id)->set('form.issue_ids', [$ids[0]])->call('saveEvidence')
            ->assertHasNoErrors()->assertSee('Poin tanpa bukti')->set('filterIssue', $ids[1])
            ->assertSee('Belum ada bukti yang mendukung poin ini.')->set('filterIssue', null)
            ->call('submit')->call('review')->call('review')->assertHasNoErrors()->assertSee('Disetujui');

        $paper = $this->project->workingPapers()->where('index_code', 'B')->sole();
        $revision = $paper->revisions()->sole();
        $this->assertCount(1, $revision->snapshot['items']);
        $this->assertEquals(2, $revision->snapshot['items'][0]['pages']);
        $this->assertSame([$ids[0]], $revision->snapshot['items'][0]['issue_ids']);
        Storage::disk('public')->put('bukti/surat.txt', 'versi baru');
        $this->assertSame('versi diajukan', Storage::disk('local')->get($revision->snapshot['items'][0]['archive']['path']));
        $preview = route('projects.evidence.file', ['project' => $this->project, 'evidence' => $file->id]);
        $frozen = $this->get($preview)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertSame('versi diajukan', $frozen->baseResponse->getFile()->getContent());
        $b->call('revise')->call('editEvidence', $file->id)->set('form.name', 'Nama baru')
            ->call('saveEvidence')->assertHasNoErrors()->assertSee('Nama baru')
            ->call('showRevision', $revision->id)->assertSee('Lampiran surat.txt')->assertDontSee('Nama baru')
            ->call('download', $file->id)->assertFileDownloaded('Lampiran surat.txt')
            ->call('editEvidence', $file->id)->assertForbidden();
        $this->assertSame('versi baru', $this->get($preview)->assertOk()->baseResponse->getFile()->getContent());
        $archived = $this->get($preview.'/'.$revision->id)->assertOk();
        $this->assertSame('versi diajukan', $archived->baseResponse->getFile()->getContent());
        $snapshot = $revision->snapshot;
        unset($snapshot['issues'][0]['analysis_markup']);
        $snapshot['issues'][0]['client_needs'] = "Invoice <lama>\nBukti lain";
        $revision->update(['snapshot' => $snapshot]);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'B'])
            ->call('showRevision', $revision->id)->assertSee('Invoice &lt;lama&gt;<br>Bukti lain', false);
    }

    public function test_document_preview_serves_registered_files_and_falls_back_to_download(): void
    {
        $file = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1',
            'name' => 'Berita acara', 'origin' => 'client', 'file_path' => 'bukti.pdf']);
        $url = route('projects.evidence.file', ['project' => $this->project, 'evidence' => $file->id]);
        Storage::disk('local')->put('bukti.pdf', "%PDF-1.4\nContoh\n%%EOF");
        $preview = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
        $this->head($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($url, ['Range' => 'bytes=0-4'])->assertStatus(206);

        Storage::disk('local')->put('bukti.pdf', '<html><body>Dokumen HTML</body></html>');
        $this->get($url)->assertStatus(415);
        $this->get($url.'?download=1')->assertDownload('Berita acara.pdf');
        Storage::disk('local')->delete('bukti.pdf');
        $this->get($url)->assertNotFound();
    }

    public function test_preview_requires_project_access_and_a_revision_of_its_own_register(): void
    {
        $file = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1',
            'name' => 'Lampiran', 'origin' => 'office', 'file_path' => 'laporan.txt']);
        Storage::disk('local')->put('laporan.txt', 'Isi lampiran');
        $url = route('projects.evidence.file', ['project' => $this->project, 'evidence' => $file->id]);
        $other = Project::withoutEvents(fn () => Project::create(['department_id' => $this->workspaceFixture()->department_id, 'client_id' => $this->project->client_id, 'name' => 'Proyek lain',
            'status' => 'analysis', 'type' => 'single', 'due_date' => now()->addWeek()]));
        $this->get(route('projects.evidence.file', ['project' => $other, 'evidence' => $file->id]))->assertNotFound();
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'B'])->call('createPaper');
        $a = $this->project->workingPapers()->create(['index_code' => 'A-1', 'type' => 'explanation',
            'title' => 'Penjelasan', 'tax_year' => 2023]);
        $revision = $a->revisions()->create(['revision_number' => 1, 'snapshot' => ['points' => []], 'submitted_at' => now()]);
        $this->get($url.'/'.$revision->id)->assertNotFound();

        $viewer = User::factory()->create();
        $this->actingAs($viewer)->get($url)->assertForbidden();
        $viewer->assignRole(Role::findOrCreate('client', 'web'));
        $this->get($url.'?download=1')->assertForbidden();
        auth()->logout();
        $this->getJson($url)->assertUnauthorized();
        $this->get($url)->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_register_upload_is_private_and_issue_links_are_project_scoped(): void
    {
        $b = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'B'])
            ->call('createPaper')->call('editEvidence')->set('form.binding', 'upload')
            ->set('form.origin', 'office')->call('saveEvidence')->assertHasErrors('form.attachment')
            ->set('form.attachment', [UploadedFile::fake()->createWithContent('berita.txt', 'Dokumen uji')])
            ->call('saveEvidence')->assertHasNoErrors();
        $file = CaseEvidence::where('project_id', $this->project->id)->sole();
        Storage::disk('local')->assertExists($file->file_path);
        $this->assertStringStartsWith('working-papers/'.$this->project->id.'/uploads/', $file->file_path);
        $b->call('editEvidence', $file->id)->set('form.issue_ids', [999999999])->call('saveEvidence')->assertForbidden();
        $this->assertSame(0, $file->issues()->count());
    }

    public function test_register_rejects_foreign_documents_and_shows_existing_evidence_before_creation(): void
    {
        $file = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1',
            'name' => 'Bukti awal', 'origin' => 'office', 'file_path' => 'awal.txt']);
        Storage::disk('local')->put('awal.txt', 'isi');
        $other = Client::withoutEvents(fn () => Client::create(['name' => 'Klien lain', 'status' => 'Active']));
        $document = ClientDocument::withoutEvents(fn () => ClientDocument::create([
            'client_id' => $other->id, 'file_path' => 'milik-klien-lain.pdf', 'status' => 'valid',
        ]));
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'B'])
            ->assertSee('Bukti awal')->call('download', $file->id)->assertFileDownloaded('Bukti awal.txt')
            ->call('createPaper')->call('editEvidence')->set('form.source', 'client:'.$document->id)->set('form.origin', 'client')
            ->call('saveEvidence')->assertHasErrors('form.source');
        $this->assertSame(1, CaseEvidence::where('project_id', $this->project->id)->count());
    }

    public function test_project_page_can_open_with_system_generated_evidence(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        ClientDocument::withoutEvents(fn () => ClientDocument::create([
            'client_id' => $this->project->client_id, 'file_path' => 'sample.pdf',
            'original_filename' => 'Bukti simulasi.pdf', 'status' => 'valid', 'user_id' => null,
        ]));
        $this->get(route('filament.admin.resources.projects.view', $this->project))
            ->assertOk()->assertSee('Kertas Kerja')->assertSeeLivewire(ProjectClientLegal::class);
        Livewire::test(ProjectClientLegal::class, ['project' => $this->project])
            ->set('section', 'files')->assertSee('Bukti simulasi.pdf')->assertSee('Diunggah oleh Sistem');
    }

    public function test_client_and_unassigned_staff_cannot_write(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('client', 'web'));
        $this->actingAs($user);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])->assertForbidden();

        $department = \App\Models\Department::create(['name' => 'Analisis']);
        $this->project->update(['department_id' => $department->id]);
        $user->update(['department_id' => $department->id]);
        $user->syncRoles([Role::findOrCreate('staff', 'web')]);
        $this->enterFixtureWorkspace($user, $department);
        $permission = Permission::create(['name' => 'wp-test-'.$this->project->id, 'guard_name' => 'web', 'http_path' => 'projects/'.$this->project->id]);
        $user->givePermissionTo($permission);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])->call('createPaper')->assertForbidden();
    }
}
