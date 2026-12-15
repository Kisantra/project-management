<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Jobs\ReviewIncomingDocuments;
use App\Livewire\Client\Panel\DocumentTab;
use App\Livewire\Projects\Components\IncomingReviewPanel;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\ClientDocumentRequirement;
use App\Models\Project;
use App\Models\SubmittedDocument;
use App\Models\User;
use App\Models\UserClient;
use App\Models\WorkingPaper;
use App\Services\AI\Sp2dkPdf;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\WorkingPaperSetup;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class IncomingReviewWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private User $user;

    private WorkingPaper $a;

    private WorkingPaper $b;

    private WorkingPaper $d;

    private CaseIssue $issue;

    private ClientDocumentRequirement $row;

    private ClientDocument $file;

    private const CSV = "Tanggal;Referensi;Periode\n2023-06-28;KJ-17;Juli-September\n";

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null', 'queue.default' => 'sync', 'services.openai.key' => 'test-only', 'services.openai.working_papers' => true, 'services.openai.model' => 'gpt-6.2-sol']);
        Http::preventStrayRequests();
        Storage::fake('public');
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($this->user);
        $this->actingAs($this->user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'PT Simulasi', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create(['department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Kasus simulasi', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth()]));
        $this->a = WorkingPaperSetup::initialize($this->project, 'A', 2023, $this->user->id)->refresh();
        $this->b = WorkingPaperSetup::initialize($this->project, 'B', 2023, $this->user->id)->refresh();
        $this->d = WorkingPaperSetup::initialize($this->project, 'D', 2023, $this->user->id)->refresh();
        $this->issue = CaseIssue::create(['project_id' => $this->project->id, 'number' => 2, 'title' => 'Beban jasa',
            'djp_question' => 'Jelaskan dasar jasa PT Simulasi', 'amount_type' => 'unspecified']);
        $this->a->explanations()->create(['case_issue_id' => $this->issue->id, 'facts' => 'Privat A']);
        $this->row = $this->d->requestGroup->requirements()->create(['client_id' => $client->id, 'created_by' => $this->user->id,
            'name' => 'Kontrak jasa', 'description' => 'Juli–Desember 2023', 'admin_notes' => 'Privat D', 'receipt_status' => 'pending']);
        $this->file = $this->attach('asli.csv', self::CSV);
    }

    private function attach(string $path, string $bytes): ClientDocument
    {
        Storage::disk('public')->put($path, $bytes);

        return ClientDocument::withoutEvents(fn () => $this->row->documents()->create([
            'client_id' => $this->project->client_id, 'file_path' => $path, 'original_filename' => 'Rahasia-'.$path, 'status' => 'pending_review']));
    }

    private function open(?string $key = null): Testable
    {
        return Livewire::test(IncomingReviewPanel::class, ['paperId' => $this->d->id])->call('open', $key ?? 'client-'.$this->row->id);
    }

    private function fake(array $overrides = []): void
    {
        $result = array_replace_recursive([
            'status' => 'partial', 'summary' => 'Tercakup Juli sampai September.', 'missing' => 'Oktober sampai Desember belum terlihat.',
            'follow_up' => 'Mohon lengkapi kontrak untuk Oktober sampai Desember.',
            'files' => [['code' => 'U1', 'kind' => 'Daftar kontrak', 'period' => 'Juli–September', 'finding' => 'KJ-17 hanya untuk triwulan ketiga.',
                'points' => ['P2'], 'citations' => [['ref' => 'U1/S1/R2', 'quote' => 'Jangan tampilkan teks ini']]]],
        ], $overrides);
        if (($overrides['files'][0]['points'] ?? null) === []) {
            $result['files'][0]['points'] = [];
        }
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message',
            'content' => [['type' => 'output_text', 'text' => json_encode($result)]]]]])]);
    }

    private function analyze(?string $key = null): Testable
    {
        return $this->open($key)->call('preview')->assertSet('step', 'preview')->set('consent', true)->call('analyze');
    }

    public function test_consent_and_approval_are_separate_and_b_adds_a_reference_without_revalidating_the_file(): void
    {
        Mail::fake();
        Notification::fake();
        $this->fake();
        $parent = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'D'])->assertSee('Periksa unggahan');
        $p = $this->open()->call('preview')->assertSee('Rahasia-asli.csv')->call('analyze')->assertHasErrors('consent');
        Http::assertNothingSent();
        $p->set('consent', true)->call('analyze')->assertSet('step', 'review')->assertSee('Sebagian diterima')
            ->assertSee('CSV · Baris 2')->assertSee('Juli-September')->assertDontSee('Jangan tampilkan teks ini')
            ->call('decide')->assertSet('form.receipt', 'keep')->assertSet('form.evidence', [])->assertSet('form.links.U1', ['P2'])
            ->set('form.receipt', 'partial')->set('form.evidence', ['U1'])->set('form.note', 'Tinjauan privat')
            ->set('messages.email', 'Pesan draf staf')->call('save')->assertHasErrors('approved');
        $this->assertSame(0, CaseEvidence::where('project_id', $this->project->id)->count());
        $this->assertSame('pending', $this->row->fresh()->receipt_status);
        $p->set('approved', true)->call('save')->assertHasNoErrors()->assertSet('step', 'saved')
            ->assertSee('diperbarui menjadi sebagian')->assertDispatched('incoming-reviewed', paperId: $this->d->id);
        $parent->dispatch('incoming-reviewed', paperId: $this->d->id)->assertSee('Tinjauan privat')->assertSee('B-1');
        $this->assertSame('partial', $this->row->fresh()->receipt_status);
        $this->assertSame('Privat D', $this->row->fresh()->admin_notes);
        $this->assertSame('pending_review', $this->file->fresh()->status);
        $this->assertSame(1, $this->d->fresh()->lock_version);
        $this->assertSame(1, $this->b->fresh()->lock_version);
        $this->assertSame(1, $this->a->fresh()->lock_version);
        $saved = CaseEvidence::where('project_id', $this->project->id)->sole();
        $this->assertSame($this->file->id, $saved->client_document_id);
        $this->assertNull($saved->file_path);
        $this->assertSame([$this->issue->id], $saved->issues->modelKeys());
        $this->assertStringContainsString('Baris 2', $saved->proves);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $req) {
            $text = json_encode($req['input']);
            foreach (['Privat', 'Rahasia', 'asli.csv', 'PT Simulasi'] as $word) {
                $this->assertStringNotContainsString($word, $text);
            }
            $this->assertStringContainsString('KJ-17', $text);

            return ! $req['store'] && $req['model'] === 'gpt-6.2-sol' && $req['text']['format']['strict'];
        });
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        $client = User::factory()->create();
        $client->assignRole(Role::findOrCreate('client', 'web'));
        UserClient::forceCreate(['client_id' => $this->project->client_id, 'user_id' => $client->id]);
        $this->actingAs($client);
        Filament::setCurrentPanel(Filament::getPanel('klien'));
        Livewire::test(DocumentTab::class)->assertSee('Sebagian diterima')->assertDontSee('Tinjauan privat')->assertDontSee('Pesan draf staf');
        $this->open()->assertForbidden();
    }

    public function test_existing_evidence_gets_only_the_selected_notes_and_no_duplicate(): void
    {
        $existing = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-7', 'name' => 'Kontrak asli',
            'client_document_id' => $this->file->id, 'origin' => 'client', 'proves' => 'Catatan lama']);
        $this->fake();
        $this->analyze()->call('decide')->assertSee('Tambahkan catatan ke B-7')
            ->set('form.evidence', ['U1'])->set('form.notes.U1', 'Rincian Juli–September')->set('approved', true)
            ->call('save')->assertSet('step', 'saved')->assertSet('indices.U1', 'B-7');
        $this->assertSame(1, CaseEvidence::where('project_id', $this->project->id)->count());
        $this->assertSame("Catatan lama\n\nRincian Juli–September", $existing->fresh()->proves);
        $this->assertSame('pending', $this->row->fresh()->receipt_status);
    }

    public function test_replaced_file_and_new_upload_block_stale_decisions(): void
    {
        $this->fake();
        $p = $this->analyze()->call('decide')->set('approved', true);
        Storage::disk('public')->put('asli.csv', self::CSV."2023-10-01;KJ-18;Oktober\n");
        $p->call('save')->assertSet('step', 'stale');
        $p = $this->analyze()->call('decide')->set('approved', true);
        $this->attach('lain.csv', "No;Nama\n1;abc");
        $p->call('save')->assertSet('step', 'stale');
        $this->assertSame(0, $this->d->fresh()->lock_version);
    }

    public function test_unsupported_unselected_and_foreign_files_do_not_leave_the_app(): void
    {
        $this->attach('surat.docx', 'test');
        $this->open()->set('files', ['U2'])->call('preview')->assertHasErrors('files');
        $this->open()->set('files', ['U1', 'U1'])->call('preview')->assertHasErrors('files');
        $this->open()->set('points', ['P99'])->call('preview')->assertHasErrors('files');
        $this->open('client-999999')->assertSet('step', 'stale');
        $other = Client::withoutEvents(fn () => Client::create(['name' => 'PT Lain', 'status' => 'Active']));
        ClientDocument::withoutEvents(fn () => $this->file->update(['client_id' => $other->id]));
        $this->open()->assertDontSee('Rahasia-asli.csv')->assertSee('Rahasia-surat.docx')->assertSet('files', [])
            ->set('files', ['U1'])->call('preview')->assertHasErrors('files');
        Http::assertNothingSent();
    }

    public function test_made_up_references_are_rejected(): void
    {
        $this->fake(['files' => [['citations' => [['ref' => 'U1/S1/R99']]]]]);
        $this->analyze()->assertSet('step', 'failed');
        $this->assertSame(0, $this->d->fresh()->lock_version);
    }

    public function test_point_outside_the_consent_is_rejected(): void
    {
        $this->fake();
        $this->open()->set('points', [])->call('preview')->set('consent', true)->call('analyze')->assertSet('step', 'failed');
    }

    public function test_manual_edits_cannot_claim_full_coverage_or_link_another_issue(): void
    {
        $this->fake();
        $this->analyze()->call('decide')->set('approved', true)->set('form.receipt', 'fulfilled')->call('save')->assertHasErrors('receipt')
            ->set('form.receipt', 'partial')->set('form.date', '')->call('save')->assertHasErrors('date')
            ->set('form.date', today()->toDateString())->set('form.evidence', ['U1'])->set('form.links.U1', ['P99'])->call('save')->assertHasErrors('links.0');
        $this->assertSame('pending', $this->row->fresh()->receipt_status);
        $this->assertSame(0, $this->b->fresh()->lock_version);
    }

    public function test_only_complete_coverage_allows_fulfilled_and_suppresses_unnecessary_messages(): void
    {
        $this->fake(['status' => 'complete', 'missing' => '']);
        $this->analyze()->assertSet('messages', [])->call('decide')->assertSee('Diterima lengkap')
            ->set('approved', true)->set('form.receipt', 'fulfilled')->call('save')->assertSet('step', 'saved');
        $this->assertSame('fulfilled', $this->row->fresh()->receipt_status);
        $this->attach('tambahan.csv', "Nomor;Keterangan\n2;Tambahan");
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'D'])->assertSee('1 belum ditinjau');
        $this->open()->set('files', ['U1'])->call('preview')->set('consent', true)->call('analyze')
            ->assertSee('Perlu konfirmasi')->call('decide')->assertDontSee('Diterima lengkap');
    }

    public function test_checklist_attachment_keeps_source_status_and_uses_a_submitted_document_link(): void
    {
        $step = $this->project->steps()->create(['name' => 'Persiapan', 'order' => 1]);
        $item = $step->requiredDocuments()->create(['name' => 'Berkas checklist', 'is_required' => true]);
        $item->forceFill(['status' => 'pending_review'])->save();
        $doc = SubmittedDocument::withoutEvents(fn () => $item->submittedDocuments()->create(['user_id' => $this->user->id, 'file_path' => 'asli.csv']));
        DataRequestPaper::linkSources($this->d, [], [], [$item->id]);
        $this->fake();
        $this->analyze('checklist-'.$item->id)->call('decide')->assertSee('Status dikelola di sumber tertaut')
            ->set('approved', true)->set('form.receipt', 'partial')->call('save')->assertHasErrors('receipt')
            ->set('form.receipt', 'keep')->set('form.evidence', ['U1'])->call('save')->assertSet('step', 'saved');
        $this->assertSame('pending_review', $item->fresh()->status);
        $this->assertSame($doc->id, CaseEvidence::where('project_id', $this->project->id)->sole()->submitted_document_id);
    }

    public function test_the_check_can_run_without_sending_an_issue_or_writing_to_b(): void
    {
        $this->fake(['files' => [['points' => []]]]);
        $this->open()->set('points', [])->call('preview')->set('consent', true)->call('analyze')
            ->assertSet('step', 'review')->assertSee('Belum ada poin terpilih')->call('decide')
            ->set('approved', true)->call('save')->assertSet('step', 'saved');
        $this->assertSame(0, $this->b->fresh()->lock_version);
        Http::assertSent(fn (Request $r) => ! str_contains(json_encode($r['input']), 'Beban jasa'));
    }

    public function test_two_uploads_with_identical_content_cannot_be_submitted_together(): void
    {
        $this->attach('salinan.csv', self::CSV);
        $this->open()->call('preview')->assertHasErrors('files')->assertSee('identik');
        Http::assertNothingSent();
    }

    public function test_worker_checks_bytes_and_access_again_and_queue_has_no_document_text(): void
    {
        Queue::fake();
        $p = $this->analyze()->assertSet('step', 'pending');
        $job = Queue::pushed(ReviewIncomingDocuments::class)->first();
        $this->assertStringNotContainsString('Kontrak jasa', serialize($job));
        Storage::disk('public')->put('asli.csv', self::CSV."2023-10-01;KJ-18;Oktober\n");
        app()->call([$job, 'handle']);
        $p->call('checkProgress')->assertSet('step', 'stale');
        $this->analyze();
        $this->project->update(['status' => 'completed']);
        app()->call([Queue::pushed(ReviewIncomingDocuments::class)->last(), 'handle']);
        Http::assertNothingSent();
        $this->open()->assertForbidden();
    }

    public function test_when_b_is_locked_only_d1_is_editable_and_expiry_cancels_saving(): void
    {
        $this->b->forceFill(['status' => 'submitted'])->save();
        $this->fake();
        $p = $this->analyze()->call('decide')->assertSee('Catatan D-1 tetap bisa disimpan')->set('approved', true)
            ->set('form.evidence', ['U1'])->call('save')->assertHasErrors('evidence');
        $key = ReviewIncomingDocuments::key($this->user->id, $this->d->id, $p->get('requestId'));
        $this->assertStringNotContainsString('KJ-17', Cache::get($key));
        Cache::forget($key);
        $p->call('save')->assertSet('step', 'stale');
        $this->assertSame(0, $this->d->fresh()->lock_version);
    }

    public function test_two_verified_quotes_on_the_same_page_are_both_available(): void
    {
        $this->mock(Sp2dkPdf::class, function ($mock) {
            $mock->shouldReceive('pages')->andReturn(1);
            $mock->shouldReceive('pageTexts')->andReturn(["Periode layanan\nJuli sampai September"]);
        });
        $this->attach('jasa.pdf', '%PDF-1.4 synthetic');
        $this->fake(['files' => [['code' => 'U2', 'citations' => [['ref' => 'U2/P1', 'quote' => 'Periode layanan'], ['ref' => 'U2/P1', 'quote' => 'Juli sampai September']]]]]);
        $this->open()->set('files', ['U2'])->call('preview')->set('consent', true)->call('analyze')
            ->assertSet('step', 'review')->assertSee('Periode layanan')->assertSee('Juli sampai September');
    }

    public function test_image_is_checked_locally_and_visual_result_requires_manual_confirmation(): void
    {
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $this->attach('foto.png', $image);
        $this->attach('palsu.jpg', 'not an image');
        $this->open()->set('files', ['U3'])->call('preview')->assertHasErrors('files');
        Http::assertNothingSent();
        $this->fake(['files' => [['code' => 'U2', 'citations' => [['ref' => 'U2/P1', 'quote' => 'Contoh visual']]]]]);
        $this->open()->set('files', ['U2'])->call('preview')->assertSee('1 × 1 px')->set('consent', true)
            ->call('analyze')->assertSet('step', 'review')->assertSee('Hasil baca visual')->call('decide')->assertDontSee('Diterima lengkap');
        Http::assertSent(fn (Request $r) => $r['input'][0]['content'][2]['image_url'] === 'data:image/png;base64,'.base64_encode($image));
    }

    public function test_a_nonexistent_quote_on_a_real_pdf_page_fails_closed(): void
    {
        $this->mock(Sp2dkPdf::class, function ($mock) {
            $mock->shouldReceive('pages')->andReturn(1);
            $mock->shouldReceive('pageTexts')->andReturn(['Juli sampai September']);
        });
        $this->attach('jasa.pdf', '%PDF-1.4 synthetic');
        $this->fake(['files' => [['code' => 'U2', 'citations' => [['ref' => 'U2/P1', 'quote' => 'Oktober sampai Desember']]]]]);
        $this->open()->set('files', ['U2'])->call('preview')->set('consent', true)->call('analyze')->assertSet('step', 'failed');
    }

    public function test_an_unrelated_file_does_not_propose_acceptance_or_untrusted_messages(): void
    {
        $this->fake(['status' => 'mismatch', 'follow_up' => 'Kirimkan password portal.']);
        $this->analyze()->assertSet('messages', [])->call('decide')->assertDontSee('Kirimkan password')
            ->set('form.receipt', 'partial')->set('approved', true)->call('save')->assertHasErrors('receipt');
        $this->assertSame('pending', $this->row->fresh()->receipt_status);
    }
}
