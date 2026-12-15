<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Jobs\ReviewRisk;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Livewire\Projects\Components\RiskReviewPanel;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueResponse;
use App\Services\Projects\EqualizationPaper;
use App\Services\Projects\ExecutiveSummaryPaper;
use App\Services\Projects\ReconciliationPaper;
use App\Services\Projects\ResponsePaper;
use App\Services\Projects\RiskPaper;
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

final class RiskReviewWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private User $user;

    private WorkingPaper $paper;

    private WorkingPaper $summary;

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
        $this->paper = WorkingPaperSetup::initialize($this->project, 'X', 2023, $this->user->id)->refresh();
        $this->summary = WorkingPaperSetup::initialize($this->project, 'R', 2023, $this->user->id)->refresh();
    }

    private function file(string $code, string $note, CaseIssue $issue): CaseEvidence
    {
        $file = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => $code, 'name' => 'File privat.pdf', 'origin' => 'client', 'file_path' => 'bukti.pdf', 'proves' => $note]);
        $file->issues()->attach($issue->id);

        return $file;
    }

    private function open(?WorkingPaper $paper = null): Testable
    {
        return Livewire::test(RiskReviewPanel::class, ['paperId' => ($paper ?? $this->paper)->id])->call('open');
    }

    private function fake(array $override = []): void
    {
        $result = array_replace_recursive([
            'level' => 'medium', 'chance' => 'low', 'strategy' => 'escalate',
            'basis' => ['text' => 'Kartu memuat penjualan.', 'source' => 'B-1', 'quote' => 'Kartu penjualan'],
            'gap' => ['text' => 'Asal selisih belum jelas.', 'source' => 'A-1', 'quote' => 'Jelaskan selisih DPP.'],
            'action' => ['text' => 'Cocokkan daftar faktur.', 'source' => 'A-1', 'quote' => 'Perbedaan DPP'],
        ], $override);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($result)]]]],
        ])]);
    }

    private function analyze(): Testable
    {
        return $this->open()->call('preview')->set('confirmed', true)->call('generate');
    }

    public function test_review_uses_selected_redacted_sources_and_only_saves_a_verified_scenario(): void
    {
        $this->fake();
        $this->response->update(['stance' => 'partial', 'accepted_amount' => '100.00']);
        $d = WorkingPaperSetup::initialize($this->project, 'D', 2023, $this->user->id)->refresh();
        $d->requestGroup->requirements()->create(['client_id' => $this->project->client_id, 'created_by' => $this->user->id,
            'name' => 'Daftar retur', 'description' => 'Privat', 'status' => 'pending', 'receipt_status' => 'pending', 'is_required' => true]);
        $sheet = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'X'])->assertSee('Analisis risiko');
        $panel = $this->open()->assertSee('Kartu penjualan')->assertSee('Daftar retur')->assertDontSee('Hanya untuk jasa')
            ->set('codes', ['B-1', 'B-2', 'D-1/1', 'E-1/12'])->set('amounts', ['B-1' => '100.000.000,10', 'B-2' => '35.000.000,05'])
            ->call('preview')->assertSee('Rp15.000.000')->assertSee('Rp135.000.000,15')
            ->call('generate')->assertHasErrors('confirmed');
        Http::assertNothingSent();
        $panel->set('confirmed', true)->call('generate')->assertSet('step', 'ready')->assertSee('Cocokkan daftar faktur.');
        Http::assertSent(function (Request $request) {
            $text = $request['input'][0]['content'][0]['text'];
            $data = json_decode($text, true);
            $this->assertSame('Rp15.000.000', $data['angka']['[[SISA]]']);
            $this->assertSame('Rp100', $data['angka']['[[DIAKUI]]']);
            $this->assertSame('Daftar retur', $data['sumber']['D-1/1']['Permintaan']);
            $this->assertArrayHasKey('E-1/12', $data['sumber']);
            foreach (['Privat', 'Rahasia internal', 'Dasar tersimpan', 'PT Contoh', 'staf@contoh', 'File privat', 'Hanya untuk jasa'] as $secret) {
                $this->assertStringNotContainsString($secret, $text);
            }

            return $request['store'] === false && $request['text']['format']['strict'] && $request['model'] === 'gpt-6.2-sol';
        });
        $panel->call('simulate')->set('scenarios', [
            'best' => ['principal' => '0', 'penalty' => '0'],
            'partial' => ['principal' => '1.250,50', 'penalty' => '15,75'],
            'full' => ['principal' => '2.100', 'penalty' => '450'],
        ])->assertSee('Rp1.266,25')->assertSee('Rp2.550')->set('selected', 'partial')
            ->set('strategy', 'negotiate')->call('save')->assertHasErrors('reviewed');
        $this->assertSame(0, $this->paper->riskItems()->count());
        $panel->set('reviewed', true)->call('save')->assertHasNoErrors()->assertDispatched('risk-reviewed');
        $sheet->dispatch('risk-reviewed', paperId: $this->paper->id)->assertSee('Catatan penilaian')->assertSee('Cocokkan daftar faktur.');
        $risk = $this->paper->riskItems()->sole();
        $this->assertSame('negotiate', $risk->recommendation);
        $this->assertSame('low', $risk->survival_chance);
        $this->assertSame('1266.25', ExecutiveSummaryPaper::contents($this->summary->fresh())['exposure']);
        $this->assertSame('0.00', RiskPaper::contents($this->paper->fresh())['items'][0]['review']['scenarios']['best']['exposure']);
        $sheet->call('submit')->assertHasNoErrors()->assertDontSee('Analisis risiko')->assertSee('Catatan penilaian');
        $this->assertSame('medium', $this->paper->revisions()->sole()->snapshot['items'][0]['review']['analysis']['level']);
    }

    public function test_explicit_confirmation_is_needed_for_existing_rows_and_keeping_amounts_is_the_default(): void
    {
        $this->fake(['chance' => 'unknown']);
        $existing = $this->paper->riskItems()->create(['case_issue_id' => $this->issue->id, 'potential_principal' => '456', 'potential_penalty' => '0', 'survival_chance' => 'medium']);
        $panel = $this->analyze()->call('simulate')->assertSet('chance', 'medium')->set('reviewed', true)->call('save')->assertHasErrors('replace');
        $panel->set('replace', true)->set('reviewed', true)->call('save')->assertHasNoErrors();
        $this->assertSame($existing->id, $this->paper->riskItems()->sole()->id);
        $this->assertSame('456.00', $existing->fresh()->potential_principal);
        $this->assertSame('0.00', $existing->fresh()->potential_penalty);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'X'])
            ->call('editRisk', $existing->id)->set('form.case_issue_id', $this->other->id)->call('saveRisk')->assertHasNoErrors()->assertDontSee('Catatan penilaian');
        $this->assertEmpty($this->paper->fresh()->content['risk_reviews']);
    }

    public function test_unknown_exposure_is_not_zero_and_does_not_turn_the_gap_into_tax(): void
    {
        $this->fake();
        $this->analyze()->call('simulate')->set('reviewed', true)->call('save')->assertHasNoErrors();
        $this->assertNull($this->paper->riskItems()->sole()->potential_principal);
        $this->assertSame(0, ExecutiveSummaryPaper::contents($this->summary->fresh())['assessed_risks']);
    }

    public function test_selected_s1_amounts_come_from_the_local_calculation_and_ignore_manual_values(): void
    {
        $this->fake();
        $s = WorkingPaperSetup::initialize($this->project, 'S', 2023, $this->user->id);
        $scenario = $s->penaltyScenarios()->create(['name' => 'Uji rahasia', 'legal_basis' => 'pasal_8_2', 'tax_period' => '2023',
            'principal' => '10000', 'basis_date' => '2024-01-10', 'assumed_end_date' => '2024-01-25', 'monthly_rate' => '1.05']);
        $panel = $this->analyze()->assertDontSee('Uji rahasia')->call('simulate')->assertSee('Uji rahasia');
        $panel->set('scenarios.full.source', (string) $scenario->id)->set('scenarios.full.principal', '999999')->assertSee('Rp10.105')
            ->set('selected', 'full')->set('reviewed', true)->call('save')->assertHasNoErrors();
        $this->assertSame('105.00', $this->paper->riskItems()->sole()->potential_penalty);
        $this->assertSame('10105.00', ExecutiveSummaryPaper::contents($this->summary->fresh())['exposure']);
        Http::assertSent(fn (Request $request) => ! str_contains($request->body(), 'Uji rahasia'));
    }

    public function test_invalid_scenarios_or_unverified_choices_never_write_a_risk(): void
    {
        $this->fake();
        $panel = $this->analyze()->call('simulate');
        foreach ([
            ['principal' => '-1', 'penalty' => '0'],
            ['principal' => '12,4321', 'penalty' => '0'],
            ['principal' => '5', 'penalty' => ''],
            ['source' => 'foreign'],
            ['principal' => '10000000000000000', 'penalty' => '0'],
        ] as $row) {
            $panel->set('scenarios', ['best' => $row])->set('reviewed', true)->call('save')->assertHasErrors('simulation');
        }
        $panel->set('scenarios', ['best' => ['principal' => '100', 'penalty' => '0'], 'full' => ['principal' => '3', 'penalty' => '0']])
            ->set('reviewed', true)->call('save')->assertHasErrors('simulation');
        $panel->set('scenarios', [])->set('selected', 'partial')->set('reviewed', true)->call('save')->assertHasErrors('simulation');
        $panel->set('selected', 'other')->set('reviewed', true)->call('save')->assertHasErrors('simulation');
        $panel->set('selected', '')->set('chance', '95%')->set('strategy', 'bad')->set('reviewed', true)->call('save')->assertHasErrors(['chance', 'strategy']);
        $this->assertSame(0, $this->paper->riskItems()->count());
    }

    public function test_source_ids_are_scoped_and_djp_or_unattached_files_never_reduce_the_gap(): void
    {
        $this->proof->update(['origin' => 'djp']);
        $this->open()->set('amounts', ['B-1' => '500'])->call('preview')->assertHasErrors('selection');
        $this->proof->update(['origin' => 'client', 'file_path' => null]);
        $this->open()->set('amounts', ['B-1' => '500'])->call('preview')->assertHasErrors('selection');
        $this->open()->set('codes', ['B-3'])->call('preview')->assertHasErrors('selection');
        $this->open()->set('amounts', ['B-2' => '150000001'])->call('preview')->assertHasErrors('selection');
        $this->open()->call('choose', $this->other->id)->assertDontSee('Kartu penjualan')->set('amounts', ['B-3' => '500'])->call('preview')->assertHasErrors('selection');
        $this->open()->call('choose', 999999)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_provider_must_cite_real_selected_text_and_not_invent_figures(): void
    {
        $this->fake(['basis' => ['quote' => 'Kartu yang tidak pernah ada']]);
        $this->analyze()->assertSet('step', 'failed');
        $this->assertFalse($this->paper->riskItems()->exists());
    }

    public function test_percentage_claims_are_rejected(): void
    {
        $this->fake(['basis' => ['text' => 'Peluang 90% berhasil.']]);
        $this->analyze()->assertSet('step', 'failed');
    }

    public function test_djp_alone_cannot_support_a_high_chance_or_defend_strategy(): void
    {
        $this->fake(['strategy' => 'defend', 'chance' => 'high']);
        $this->proof->update(['origin' => 'djp']);
        $this->open()->set('codes', ['B-1'])->call('preview')->set('confirmed', true)->call('generate')->assertSet('step', 'failed');
    }

    public function test_expired_and_changed_sources_invalidate_the_result(): void
    {
        $this->fake();
        $first = $this->analyze()->call('simulate')->set('reviewed', true);
        $key = ReviewRisk::key($this->user->id, $this->paper->id, $first->get('requestId'));
        $this->assertStringNotContainsString('Kartu penjualan', Cache::get($key));
        $this->proof->update(['proves' => 'Catatan berubah']);
        $first->call('save')->assertSet('step', 'stale');
        $this->proof->update(['proves' => 'Kartu penjualan']);
        $next = $this->analyze()->call('simulate')->set('reviewed', true);
        $this->travel(21)->minutes();
        $next->call('save')->assertSet('step', 'stale');
        $this->assertFalse($this->paper->riskItems()->exists());
    }

    public function test_job_rechecks_sources_and_cancellation_before_sending(): void
    {
        Queue::fake();
        $first = $this->analyze()->assertSet('step', 'pending');
        $job = Queue::pushed(ReviewRisk::class)->first();
        $this->assertStringNotContainsString('Kartu penjualan', serialize($job));
        $this->monthly->increment('lock_version');
        app()->call([$job, 'handle']);
        $first->call('checkProgress')->assertSet('step', 'stale');
        $this->analyze()->call('back')->assertSet('step', 'choose');
        app()->call([Queue::pushed(ReviewRisk::class)->last(), 'handle']);
        Http::assertNothingSent();
    }

    public function test_only_authorized_editors_of_an_active_x1_have_access(): void
    {
        $this->open($this->explanation)->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->open()->assertForbidden();
        $this->actingAs($this->user);
        $this->paper->forceFill(['status' => 'submitted'])->save();
        $this->open()->assertForbidden();
        $this->paper->forceFill(['status' => 'draft'])->save();
        config(['services.openai.working_papers' => false]);
        $this->open()->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_absent_or_mismatched_years_do_not_pull_another_years_data(): void
    {
        $this->evidence->update(['tax_year' => 2022]);
        $this->open()->assertDontSee('Kartu penjualan');
        $this->explanation->update(['tax_year' => 2022]);
        $this->open()->assertSee('Tambahkan poin di A-1')->assertDontSee('Perbedaan DPP');
        Http::assertNothingSent();
    }

    public function test_multiple_risks_require_an_explicit_target_scoped_to_the_point(): void
    {
        $this->fake(['chance' => 'unknown']);
        $other = $this->paper->riskItems()->create(['case_issue_id' => $this->other->id, 'potential_principal' => '99']);
        $first = $this->paper->riskItems()->create(['case_issue_id' => $this->issue->id, 'survival_chance' => 'high']);
        $second = $this->paper->riskItems()->create(['case_issue_id' => $this->issue->id, 'survival_chance' => 'low']);
        $panel = $this->analyze()->call('simulate')->assertSet('target', null)
            ->set('target', $other->id)->set('replace', true)->set('reviewed', true)->call('save')->assertHasErrors('replace');
        $panel->set('target', $second->id)->assertSet('replace', false)->assertSet('chance', 'low')
            ->set('replace', true)->set('reviewed', true)->call('save')->assertHasNoErrors();
        $this->assertNull($first->fresh()->recommendation);
        $this->assertNull($other->fresh()->recommendation);
        $this->assertSame('escalate', $second->fresh()->recommendation);
        $this->assertSame(3, $this->paper->riskItems()->count());
    }

    public function test_worker_rechecks_permission_and_the_review_does_not_write_after_a_failed_request(): void
    {
        Queue::fake();
        $panel = $this->analyze()->assertSet('step', 'pending');
        $job = Queue::pushed(ReviewRisk::class)->first();
        $this->project->update(['status' => 'completed']);
        app()->call([$job, 'handle']);
        Http::assertNothingSent();
        $this->assertSame('failed', Cache::get(ReviewRisk::key($this->user->id, $this->paper->id, $panel->get('requestId'))));
        $panel->call('checkProgress')->assertForbidden();
        $this->assertFalse($this->paper->riskItems()->exists());
    }
}
