<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Jobs\ExtractSp2dk;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Livewire\Projects\Components\Sp2dkIntakePanel;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
use App\Models\Sp2dkImport;
use App\Models\User;
use App\Services\AI\Sp2dkPdf;
use App\Services\Projects\WorkingPaperSetup;
use Dompdf\Cpdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Sp2dkWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private User $user;

    private string $bytes;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'broadcasting.default' => 'null', 'services.openai.key' => 'test-only',
            'services.openai.working_papers' => true, 'services.openai.model' => 'gpt-6.2-sol',
            'queue.default' => 'sync',
        ]);
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($this->user);
        $this->actingAs($this->user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'PT Contoh Niaga', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id, 'name' => 'Proyek SP2DK',
            'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->bytes = file_get_contents(base_path('docs/kertas-kerja/contoh-sp2dk.pdf'));
        $this->mock(Sp2dkPdf::class, function ($mock) {
            $mock->shouldReceive('pages')->with($this->bytes)->andReturn(2);
            $mock->shouldReceive('page')->with($this->bytes, 2)->andReturn('fake-png');
        });
    }

    private function stage(): Testable
    {
        return Livewire::test(Sp2dkIntakePanel::class, ['projectId' => $this->project->id])->call('open')
            ->set('pdf', UploadedFile::fake()->createWithContent('private-name.pdf', $this->bytes));
    }

    private function fake(array $overrides = []): void
    {
        $point = [
            'title' => 'Selisih DPP', 'page' => 1, 'detail_page' => 2, 'question' => 'Berapa selisih DPP?',
            'quote' => 'Selisih DPP Desember', 'tax' => 'PPN', 'period' => 'Desember', 'amount' => '150000000.50',
            'type' => 'tax_base', 'facts' => 'Lampiran surat', 'hypothesis' => 'Beda masa', 'procedure' => 'Cek tanggal',
            'risk' => 'Perbedaan data', 'documents' => ['Faktur', 'Buku besar'],
            'rows' => [['label' => 'Penjualan', 'value' => '1.250.000.000']],
        ];
        $data = array_replace_recursive([
            'valid' => true, 'number' => 'DEMO-017/2026', 'year' => 2023, 'date' => '2026-12-10',
            'taxpayer' => 'PT Contoh Niaga', 'summary' => 'Ringkasan kasus simulasi', 'warnings' => [],
            'points' => [$point, ['title' => 'PPh 23', 'type' => null, 'amount' => null, 'rows' => []] + $point],
        ], $overrides);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed', 'output' => [['type' => 'message', 'content' => [
                ['type' => 'output_text', 'text' => json_encode($data)],
            ]]],
        ])]);
    }

    public function test_pdf_can_be_staged_read_and_previewed_locally_without_poppler(): void
    {
        $this->app->forgetInstance(Sp2dkPdf::class);
        config(['services.openai.poppler_bin' => base_path('missing-poppler')]);
        $panel = $this->stage()->assertHasNoErrors()->assertSet('stage', 'ready');
        $draft = Sp2dkImport::findOrFail($panel->get('draftId'));
        $this->assertSame(2, $draft->pages);
        $response = $this->get(route('projects.sp2dk.page', [$this->project, $draft, 2]))
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(1600, getimagesizefromstring($response->getContent())[1]);
        $texts = app(Sp2dkPdf::class)->pageTexts($this->bytes);
        $this->assertCount(2, $texts);
        $this->assertStringContainsString('SIMULASI', $texts[0]);
        $this->assertSame('', $texts[1]);
        Http::assertNothingSent();
    }

    public function test_pdf_fallback_rejects_encrypted_damaged_and_oversized_documents(): void
    {
        config(['services.openai.poppler_bin' => base_path('missing-poppler')]);
        $encrypted = new Cpdf;
        $encrypted->setEncryption('private', 'owner');
        $long = new Cpdf;
        for ($i = 0; $i < Sp2dkPdf::MAX_PAGES; $i++) {
            $long->newPage();
        }
        foreach ([$encrypted->output(), $long->output(), '%PDF-broken', '%PDF-'.str_repeat('x', 10 * 1024 * 1024)] as $bytes) {
            try {
                (new Sp2dkPdf)->pages($bytes);
                $this->fail('Invalid PDF accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('pdf', $exception->errors());
            }
        }
        Http::assertNothingSent();
    }

    public function test_preview_then_analysis_then_confirm_creates_linked_drafts_only_once(): void
    {
        $this->fake();
        WorkingPaperSetup::initialize($this->project, 'A', 2026, $this->user->id);
        $panel = $this->stage()->assertHasNoErrors()->assertSet('stage', 'ready');
        $draft = Sp2dkImport::findOrFail($panel->get('draftId'));
        $url = route('projects.sp2dk.page', [$this->project, $draft, 2]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('projects.sp2dk.page', [$this->project, $draft, 3]))->assertNotFound();
        Http::assertNothingSent();
        $panel->call('analyze')->assertHasNoErrors()->assertSet('stage', 'review')->assertSet('requests', false);
        Http::assertSent(fn (Request $r) => $r['store'] === false && $r['model'] === 'gpt-6.2-sol'
            && $r['text']['format']['strict'] && $r['input'][0]['content'][0]['filename'] === 'surat.pdf'
            && $r['input'][0]['content'][0]['file_data'] === 'data:application/pdf;base64,'.base64_encode($this->bytes));
        $this->assertStringNotContainsString('Ringkasan kasus', $draft->refresh()->getRawOriginal('result'));
        $panel->call('goToStep', 1)->set('form.points.0.title', 'Judul hasil koreksi')->call('goToStep', 3)
            ->call('confirm')->assertHasErrors('reviewed');
        $this->assertSame(1, $this->project->workingPapers()->count());
        $this->assertFalse(CaseIssue::where('project_id', $this->project->id)->exists());
        $panel->set('reviewed', true)->call('confirm')->assertHasNoErrors()
            ->assertDispatched('sp2dk-imported')->assertSet('stage', 'upload');
        $papers = $this->project->workingPapers()->get()->keyBy('index_code');
        $this->assertEqualsCanonicalizing(['A-1', 'B', 'T-1', 'X-1'], $papers->keys()->all());
        $this->assertTrue($papers->every(fn ($p) => $p->is_listed && $p->tax_year == 2023 && $p->status === 'draft'));
        [$first, $second] = $papers['A-1']->explanations()->orderBy('id')->get();
        $this->assertSame('Judul hasil koreksi', $first->issue->title);
        $this->assertSame('150000000.50', $first->issue->disputed_amount);
        $this->assertSame('unspecified', $second->issue->amount_type);
        $this->assertNull($second->issue->disputed_amount);
        $this->assertSame([['Penjualan', '1.250.000.000']], $first->supporting_table['rows']);
        $this->assertStringContainsString('rincian hlm. 2', $first->source_note);
        $this->assertSame(2, $papers['T-1']->responses()->where('stance', 'under_review')->count());
        $this->assertSame(2, $papers['X-1']->riskItems()->whereNull('potential_principal')->count());
        $file = CaseEvidence::where('project_id', $this->project->id)->sole();
        $this->assertSame(2, $file->issues()->count());
        $this->assertSame($this->bytes, Storage::disk('local')->get($file->file_path));
        $this->assertNull($draft->refresh()->result);
        $this->get($url)->assertNotFound();
        $draft->discard();
        Storage::disk('local')->assertExists($file->file_path);
        $this->stage()->assertHasErrors('pdf');
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'T'])
            ->dispatch('sp2dk-imported', evidenceId: $file->id)->assertSet('sheet', 'A')
            ->assertSet('issueId', $first->issue->id)->assertSee('Judul hasil koreksi')->assertSee('2 poin SP2DK');
    }

    public function test_optional_requests_are_deduplicated_and_zero_stays_zero(): void
    {
        $this->fake();
        $this->stage()->call('analyze')->call('goToStep', 1)->set('form.points.0.amount', '0')
            ->call('goToStep', 3)->set('response', false)->set('risk', false)->set('requests', true)
            ->set('reviewed', true)->call('confirm')->assertHasNoErrors()->assertDispatched('sp2dk-imported');
        $papers = $this->project->workingPapers()->get()->keyBy('index_code');
        $this->assertEqualsCanonicalizing(['A-1', 'B', 'D-1'], $papers->keys()->all());
        $this->assertSame(2, $papers['D-1']->requestGroup->requirements()->count());
        $this->assertSame('0.00', $papers['A-1']->explanations()->first()->issue->disputed_amount);
    }

    public function test_rejects_bad_values_and_rolls_back_all_sheets_if_target_locked(): void
    {
        $this->fake();
        WorkingPaperSetup::initialize($this->project, 'X', 2023, $this->user->id)->forceFill(['status' => 'approved'])->save();
        $panel = $this->stage()->call('analyze')->call('goToStep', 1)->set('form.points.0.amount', '12.000.000')
            ->call('goToStep', 3)->set('reviewed', true)->call('confirm')->assertHasErrors('form.points.0.amount');
        $panel->set('form.points.0.amount', null)->call('goToStep', 3)->set('reviewed', true)
            ->call('confirm')->assertHasErrors('pdf');
        $this->assertSame(['X-1'], $this->project->workingPapers()->pluck('index_code')->all());
        $this->assertFalse(CaseEvidence::where('project_id', $this->project->id)->exists());
    }

    public function test_modified_worksheet_requires_new_review(): void
    {
        $this->fake();
        $paper = WorkingPaperSetup::initialize($this->project, 'A', 2023, $this->user->id);
        $panel = $this->stage()->call('analyze')->call('goToStep', 3)->set('reviewed', true);
        $paper->increment('lock_version');
        $panel->call('confirm')->assertHasErrors('pdf');
        $this->assertFalse($paper->explanations()->exists());
    }

    public function test_worker_checks_permission_before_sending_and_expired_previews_are_private(): void
    {
        Queue::fake();
        $panel = $this->stage()->call('analyze')->call('analyze')->assertSet('stage', 'queued');
        Queue::assertPushed(ExtractSp2dk::class, 1);
        $draft = Sp2dkImport::findOrFail($panel->get('draftId'));
        $url = route('projects.sp2dk.page', [$this->project, $draft, 2]);
        $this->project->update(['status' => 'completed']);
        app()->call([new ExtractSp2dk($draft->id), 'handle']);
        Http::assertNothingSent();
        $this->get($url)->assertForbidden();
        $this->assertSame('stale', $draft->refresh()->status);
        $this->project->update(['status' => 'analysis']);
        $draft->update(['expires_at' => now()->subMinute()]);
        $this->get($url)->assertNotFound();
        $draft->discard();
        Storage::disk('local')->assertMissing($draft->path());
    }

    public function test_invalid_references_do_not_reach_review(): void
    {
        $this->fake(['points' => [['detail_page' => 22]]]);
        $this->stage()->call('analyze')->assertSet('stage', 'failed')->call('discard')->assertSet('stage', 'upload');
        $this->assertFalse($this->project->workingPapers()->exists());
    }

    public function test_non_sp2dk_is_rejected_and_draft_removed(): void
    {
        $this->fake(['valid' => false]);
        $this->stage()->call('analyze')->assertSet('stage', 'invalid')->call('discard');
        $this->assertFalse(Sp2dkImport::where('project_id', $this->project->id)->exists());
    }

    public function test_missing_identity_can_be_corrected_and_existing_points_are_preserved(): void
    {
        $this->fake(['year' => null, 'taxpayer' => null, 'date' => null]);
        $paper = WorkingPaperSetup::initialize($this->project, 'A', 2023, $this->user->id, ['case_summary' => 'Ringkasan awal']);
        $old = CaseIssue::create(['project_id' => $this->project->id, 'number' => 7, 'title' => 'Lama', 'amount_type' => 'turnover']);
        $paper->explanations()->create(['case_issue_id' => $old->id]);
        $panel = $this->stage()->call('analyze')->assertSet('stage', 'review')->assertSee('Nama wajib pajak berbeda')
            ->call('goToStep', 3)->set('reviewed', true)->call('confirm')->assertHasErrors(['form.year', 'form.date'])
            ->assertSet('step', 0)->set('form.date', '2026-12-10')->set('form.taxpayer', 'PT Contoh Niaga')->set('form.year', 2024)
            ->call('goToStep', 3)->set('reviewed', true)->call('confirm')->assertHasErrors('form.year');
        $panel->set('form.year', 2023)->call('goToStep', 1)->call('editList', 'rows', 0)->call('editList', 'documents', 0)
            ->call('goToStep', 3)->set('reviewed', true)->call('confirm')->assertHasNoErrors()->assertDispatched('sp2dk-imported');
        $this->assertStringStartsWith('Ringkasan awal', $paper->refresh()->content['case_summary']);
        $this->assertSame([7, 8, 9], CaseIssue::where('project_id', $this->project->id)->orderBy('number')->pluck('number')->all());
        $this->assertSame('Lama', $old->refresh()->title);
    }

    public function test_another_member_cannot_view_the_preview_or_read_an_expired_draft(): void
    {
        $panel = $this->stage();
        $draft = Sp2dkImport::findOrFail($panel->get('draftId'));
        $url = route('projects.sp2dk.page', [$this->project, $draft, 1]);
        $other = User::factory()->create();
        $other->assignRole('super-admin');
        $this->enterFixtureWorkspace($other);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->actingAs($this->user);
        $draft->update(['expires_at' => now()->subMinute()]);
        $panel->call('analyze')->assertHasErrors('pdf')->assertSet('stage', 'upload');
        Http::assertNothingSent();
    }

    public function test_modified_pdf_is_not_sent_or_saved(): void
    {
        $panel = $this->stage();
        $draft = Sp2dkImport::findOrFail($panel->get('draftId'));
        Storage::disk('local')->put($draft->path(), 'changed');
        $panel->call('analyze')->assertSet('stage', 'failed')->call('discard');
        Http::assertNothingSent();
        $this->assertFalse($this->project->workingPapers()->exists());
    }
}
