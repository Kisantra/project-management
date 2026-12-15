<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Jobs\ComposeResponseDraft;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Livewire\Projects\Components\ResponseDraftPanel;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueResponse;
use App\Services\AI\ResponseDraftContext;
use App\Services\Projects\EqualizationPaper;
use App\Services\Projects\ReconciliationPaper;
use App\Services\Projects\ResponsePaper;
use App\Services\Projects\WorkingPaperSetup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class ResponseDraftWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private User $user;

    private WorkingPaper $paper;

    private WorkingPaper $explanation;

    private WorkingPaper $monthly;

    private WorkingPaper $annual;

    private WorkingPaper $evidence;

    private CaseIssue $issue;

    private CaseIssue $other;

    private CaseEvidence $proof;

    private WorkingPaperIssueResponse $response;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null', 'services.openai.key' => 'test-only', 'services.openai.working_papers' => true,
            'services.openai.model' => 'gpt-6.2-sol', 'queue.default' => 'sync']);
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($this->user);
        $this->actingAs($this->user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'PT Contoh', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id, 'name' => 'Tanggapan simulasi',
            'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        foreach (['A' => 'explanation', 'B' => 'evidence', 'E' => 'monthly', 'K' => 'annual', 'T' => 'paper'] as $code => $property) {
            $this->{$property} = WorkingPaperSetup::initialize($this->project, $code, 2023, $this->user->id)->refresh();
        }
        $this->issue = CaseIssue::create(['project_id' => $this->project->id, 'number' => 1, 'title' => 'Perbedaan DPP',
            'djp_question' => 'Jelaskan selisih DPP.', 'amount_type' => 'tax_base', 'disputed_amount' => '150000000.15']);
        $this->other = CaseIssue::create(['project_id' => $this->project->id, 'number' => 2, 'title' => 'Jasa lain',
            'djp_question' => 'Jelaskan beban jasa.', 'amount_type' => 'unspecified']);
        $this->explanation->explanations()->create(['case_issue_id' => $this->issue->id, 'facts' => 'PT Contoh membukukan penjualan. staf@contoh.test']);
        $this->explanation->explanations()->create(['case_issue_id' => $this->other->id, 'facts' => 'Fakta lain']);
        $this->proof = $this->file('B-1', 'Kartu penjualan', $this->issue);
        $this->file('B-2', 'Retur penjualan', $this->issue);
        $this->file('B-3', 'Hanya untuk jasa', $this->other);
        EqualizationPaper::saveMonth($this->monthly, 12, ['amount_a' => '250000000.15', 'amount_b' => '100000000', 'note' => 'Periksa masa']);
        ReconciliationPaper::savePosition($this->annual, null, ['label' => 'Pendapatan', 'amount_a' => '300', 'amount_b' => '200']);
        ResponsePaper::pull($this->paper);
        $this->response = $this->paper->responses()->where('case_issue_id', $this->issue->id)->sole();
        $this->response->update(['internal_note' => 'Rahasia internal', 'legal_basis' => 'Dasar tersimpan']);
    }

    private function file(string $code, string $note, CaseIssue $issue): CaseEvidence
    {
        $file = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => $code, 'name' => 'File privat.pdf', 'origin' => 'client', 'proves' => $note]);
        $file->issues()->attach($issue->id);

        return $file;
    }

    private function open(?WorkingPaper $paper = null): Testable
    {
        return Livewire::test(ResponseDraftPanel::class, ['paperId' => ($paper ?? $this->paper)->id])->call('open');
    }

    private function fake(string $draft = 'Kami sedang menelaah selisih [[DJP]].', array $refs = ['A-1', 'T-1']): void
    {
        $data = [
            'draft' => ['text' => $draft, 'sources' => $refs],
            'analysis' => ['text' => 'Perlu menelusuri transaksi.', 'sources' => ['A-1']],
            'gaps' => ['text' => 'Lengkapi daftar transaksi.', 'sources' => ['A-1']],
            'internal' => ['text' => 'Periksa kelengkapan sebelum dikirim.', 'sources' => ['T-1']],
        ];
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($data)]]]],
        ])]);
    }

    public function test_choosing_evidence_counts_only_confirmed_amounts_and_saves_the_edited_draft(): void
    {
        $this->fake('Nilai [[DJP]] masih diperiksa. Sisa [[SISA]].', ['A-1', 'T-1', 'B-1', 'B-2', 'E-1/12']);
        $this->response->update(['stance' => 'partial', 'accepted_amount' => '8500.45']);
        $p = $this->open()->assertSee('Kartu penjualan')->assertDontSee('Hanya untuk jasa')
            ->set('codes', ['B-1', 'B-2', 'E-1/12'])->set('amounts', ['B-1' => '100.000.000,10', 'B-2' => '35.000.000,05'])
            ->call('preview')->assertSee('Rp15.000.000')->assertSee('Rp135.000.000,15')
            ->call('generate')->assertHasErrors('confirmed');
        Http::assertNothingSent();
        $p->set('confirmed', true)->call('generate')->assertSet('step', 'ready')
            ->assertSet('argument', 'Nilai Rp150.000.000,15 masih diperiksa. Sisa Rp15.000.000.')
            ->call('save')->assertHasErrors('reviewed');
        $this->assertNull($this->response->refresh()->argument);
        Http::assertSent(function (Request $req) {
            $payload = $req['input'][0]['content'][0]['text'];
            $input = json_decode($payload, true);
            $this->assertSame(['A-1', 'T-1', 'B-1', 'B-2', 'E-1/12'], array_keys($input['sumber']));
            foreach (['Dasar tersimpan', 'Rahasia internal', 'PT Contoh', 'staf@contoh', 'File privat', 'Hanya untuk jasa', 'Pendapatan'] as $private) {
                $this->assertStringNotContainsString($private, $payload);
            }
            $this->assertSame('Rp8.500,45', $input['angka']['[[DIAKUI]]']);

            return $req['store'] === false && $req['text']['format']['strict'] && $req['model'] === 'gpt-6.2-sol';
        });
        $p->set('argument', 'Redaksi hasil pemeriksaan.')->set('reviewed', true)->call('save')
            ->assertDispatched('response-draft-saved', paperId: $this->paper->id)->assertSet('step', 'closed');
        $r = $this->response->refresh();
        $this->assertSame('Redaksi hasil pemeriksaan.', $r->argument);
        $this->assertSame('Rahasia internal', $r->internal_note);
        $this->assertSame('Dasar tersimpan', $r->legal_basis);
        $this->assertSame('partial', $r->stance);
        $this->assertSame('8500.45', $r->accepted_amount);
        $this->assertSame(1, $this->paper->refresh()->lock_version);
        $this->assertNull($this->paper->responses()->where('case_issue_id', $this->other->id)->sole()->argument);
    }

    public function test_source_selection_cannot_cross_points_or_double_count_reconciliation(): void
    {
        $this->open()->set('codes', ['B-3'])->call('preview')->assertHasErrors('selection')
            ->set('codes', ['B-1', 'B-1'])->call('preview')->assertHasErrors('selection')
            ->set('codes', ['E-1/12'])->set('amounts', ['E-1/12' => '100'])->call('preview')->assertHasErrors('selection')
            ->set('codes', ['B-1'])->set('amounts', ['B-1' => '150000000.16'])->call('preview')->assertHasErrors('selection')
            ->set('amounts', ['B-1' => '-1'])->call('preview')->assertHasErrors('selection')
            ->set('amounts', ['B-1' => '150000000.15'])->call('preview')->assertSee('Rp0')
            ->call('back')->call('choose', $this->other->id)->assertSet('codes', [])->assertSet('amounts', [])
            ->assertSee('Hanya untuk jasa')->assertDontSee('Kartu penjualan')
            ->set('codes', ['B-3'])->set('amounts', ['B-3' => '12'])->call('preview')->assertHasErrors('selection');
        $this->open()->call('choose', 99999999)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_empty_amount_and_no_selected_evidence_keep_totals_unknown_and_stance_open(): void
    {
        $this->fake('Kami masih memeriksa rincian beban jasa.');
        $this->open()->call('choose', $this->other->id)->call('preview')->assertSee('Sisa belum dihitung')
            ->set('confirmed', true)->call('generate')->assertSet('step', 'ready')->set('reviewed', true)->call('save')->assertHasNoErrors();
        $row = $this->paper->responses()->where('case_issue_id', $this->other->id)->sole();
        $this->assertNull($row->accepted_amount);
        $this->assertSame('under_review', $row->stance);
        Http::assertSent(fn (Request $r) => json_decode($r['input'][0]['content'][0]['text'], true)['angka'] === ['[[TAHUN]]' => '2023']);
    }

    public function test_existing_argument_requires_explicit_replacement_and_notes_append_only_on_request(): void
    {
        $this->response->update(['argument' => 'Argumen lama']);
        $this->fake();
        $p = $this->open()->call('preview')->set('confirmed', true)->call('generate')
            ->set('reviewed', true)->call('save')->assertHasErrors('replace');
        $this->assertSame('Argumen lama', $this->response->refresh()->argument);
        $p->set('replace', true)->set('includeNotes', true)->set('notes', 'Verifikasi transaksi.')->call('save')->assertHasNoErrors();
        $this->assertSame("Rahasia internal\n\nVerifikasi transaksi.", $this->response->refresh()->internal_note);
        $this->assertStringContainsString('Rp150.000.000,15', $this->response->argument);
    }

    public function test_job_rechecks_versions_and_permissions_before_calling_openai(): void
    {
        Queue::fake();
        $p = $this->open()->call('preview')->set('confirmed', true)->call('generate')->assertSet('step', 'pending');
        $job = Queue::pushed(ComposeResponseDraft::class)->first();
        $this->assertStringNotContainsString('Kartu penjualan', serialize($job));
        $this->monthly->increment('lock_version');
        app()->call([$job, 'handle']);
        $p->call('checkProgress')->assertSet('step', 'stale');
        $this->open()->call('preview')->set('confirmed', true)->call('generate');
        $this->project->update(['status' => 'completed']);
        app()->call([Queue::pushed(ComposeResponseDraft::class)->last(), 'handle']);
        $this->open()->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_note_change_or_cache_expiry_prevents_application(): void
    {
        $this->fake();
        $p = $this->open()->set('codes', ['B-1'])->call('preview')->set('confirmed', true)->call('generate')->set('reviewed', true);
        $this->proof->update(['proves' => 'Koreksi sumber']);
        $p->call('save')->assertSet('step', 'stale');
        $p = $this->open()->call('preview')->set('confirmed', true)->call('generate')->set('reviewed', true);
        $key = ComposeResponseDraft::key($this->user->id, $this->paper->id, $p->get('requestId'));
        $this->assertStringNotContainsString('Kami sedang', Cache::get($key));
        $this->travel(21)->minutes();
        $p->call('save')->assertSet('step', 'stale');
        $this->assertNull($this->response->refresh()->argument);
    }

    public function test_amount_tokens_require_their_supporting_reference(): void
    {
        $this->fake('Kami menelaah retur sebesar [[B-2]].');
        $this->open()->set('codes', ['B-2'])->set('amounts', ['B-2' => '35000000'])
            ->call('preview')->set('confirmed', true)->call('generate')->assertSet('step', 'failed');
        $this->assertNull($this->response->refresh()->argument);
    }

    public function test_trusted_amount_with_its_evidence_reference_is_usable(): void
    {
        $this->fake('Kami menelaah retur sebesar [[B-2]].', ['A-1', 'T-1', 'B-2']);
        $this->open()->set('codes', ['B-2'])->set('amounts', ['B-2' => '35000000'])
            ->call('preview')->set('confirmed', true)->call('generate')->assertSet('step', 'ready')
            ->assertSet('argument', 'Kami menelaah retur sebesar Rp35.000.000.');
    }

    public function test_unknown_sources_and_invented_amounts_are_not_usable(): void
    {
        $this->fake('Kami sedang memeriksa data.', ['A-1', 'T-1', 'B-9']);
        $this->open()->call('preview')->set('confirmed', true)->call('generate')->assertSet('step', 'failed')->call('save')->assertForbidden();
        $this->assertNull($this->response->refresh()->argument);
    }

    public function test_unknown_tokens_and_unverified_rupiah_are_rejected(): void
    {
        $this->fake('Rp100.000.000 telah diakui. [[SISA]]');
        $this->open()->call('preview')->set('confirmed', true)->call('generate')->assertSet('step', 'failed');
        $this->assertNull($this->response->refresh()->argument);
    }

    public function test_references_are_limited_to_same_year_and_visible_revision(): void
    {
        $this->annual->update(['tax_year' => 2022]);
        $this->monthly->revisions()->create(['revision_number' => 1, 'snapshot' => $this->monthly->liveContents(),
            'submitted_by' => $this->user->id, 'submitted_at' => now()]);
        $this->monthly->forceFill(['status' => 'submitted', 'revision_number' => 1])->save();
        $this->monthly->comparisons()->first()->update(['note' => 'Perubahan setelah submit']);
        $ctx = new ResponseDraftContext($this->paper->id, $this->user);
        $choices = $ctx->sources($this->issue->id)['choices'];
        $this->assertSame(['B-1', 'B-2', 'E-1/12'], array_keys($choices));
        $this->assertSame('Periksa masa', $choices['E-1/12']['Catatan']);
        $this->open($this->monthly)->assertForbidden();
        $this->paper->forceFill(['status' => 'submitted'])->save();
        $this->open()->assertForbidden();
    }

    public function test_mismatch_and_unauthorized_users_must_not_generate(): void
    {
        $this->response->update(['stance' => 'accept', 'accepted_amount' => '50']);
        $this->open()->assertSee('konfirmasikan kembali sikap');
        $this->actingAs(User::factory()->create());
        $this->open()->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_annual_position_can_be_linked_without_automatic_subtraction(): void
    {
        $code = 'K-1/'.$this->annual->comparisons()->sole()->id;
        $this->open()->set('codes', [$code])->call('preview')->assertSee('Pendapatan')->assertSee('Sisa belum dihitung');
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'T'])
            ->assertSee('Susun tanggapan dengan AI')->dispatch('response-draft-saved', paperId: $this->paper->id)->assertSee('Argumentasi disimpan di T-1');
    }
}
