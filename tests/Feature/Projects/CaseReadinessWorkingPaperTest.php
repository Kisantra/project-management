<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Jobs\ReviewCaseReadiness;
use App\Livewire\Projects\Components\CaseReadinessPanel;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Services\Projects\CaseReadiness;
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

final class CaseReadinessWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Project $project;

    private array $sheets = [];

    private CaseIssue $first;

    private CaseIssue $second;

    private CaseEvidence $proof;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null', 'queue.default' => 'sync', 'services.openai.key' => 'test-only',
            'services.openai.working_papers' => true, 'services.openai.model' => 'gpt-6.2-sol']);
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($this->user);
        $this->actingAs($this->user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'PT Simulasi', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id,
            'name' => 'Pemeriksaan simulasi', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        foreach (['A', 'B', 'T', 'X', 'E', 'K', 'R'] as $code) {
            $this->sheets[$code] = WorkingPaperSetup::initialize($this->project, $code, 2023, $this->user->id)->refresh();
        }
        $this->first = $this->point(1, 'Masa penyerahan');
        $this->second = $this->point(2, 'Pertanyaan lainnya');
        ResponsePaper::pull($this->sheets['T']);
        $this->sheets['T']->responses()->where('case_issue_id', $this->first->id)->update([
            'stance' => 'reject', 'accepted_amount' => 0, 'internal_note' => 'Privat kantor', 'argument' => 'Barang diserahkan Desember.',
        ]);
        $this->proof = $this->file('B-1', 'client', 'Catatan hanya menunjukkan pemuatan.', $this->first);
        $this->file('B-2', 'djp', 'Pertanyaan SP2DK.', $this->second);
        $this->sheets['X']->riskItems()->create(['case_issue_id' => $this->first->id, 'title' => 'Risiko 1', 'potential_principal' => 0, 'potential_penalty' => 0]);
        $this->sheets['X']->riskItems()->create(['case_issue_id' => $this->second->id, 'title' => 'Risiko 2', 'potential_principal' => 10]);
    }

    private function point(int $number, string $title): CaseIssue
    {
        $issue = CaseIssue::create(['project_id' => $this->project->id, 'number' => $number, 'title' => $title,
            'djp_question' => 'Jelaskan '.$title, 'amount_type' => 'turnover', 'disputed_amount' => '8100123.40']);
        $this->sheets['A']->explanations()->create(['case_issue_id' => $issue->id, 'facts' => 'PT Simulasi mencatat pemuatan. test@example.test']);

        return $issue;
    }

    private function file(string $code, string $origin, string $note, CaseIssue $issue): CaseEvidence
    {
        $file = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => $code,
            'origin' => $origin, 'name' => 'Rahasia.pdf', 'file_path' => 'working-papers/'.$this->project->id.'/uploads/test.pdf', 'proves' => $note]);
        $file->issues()->attach($issue->id);

        return $file;
    }

    private function open(string $code = 'R'): Testable
    {
        return Livewire::test(CaseReadinessPanel::class, ['paperId' => $this->sheets[$code]->id])->call('open');
    }

    private function fake(string $quote = 'Catatan hanya menunjukkan pemuatan.', string $code = 'B-1'): void
    {
        $output = ['P1' => [['kind' => 'conflict', 'observation' => 'Penyerahan belum terbukti.', 'action' => 'Periksa berita acara penerimaan.',
            'citations' => [['source' => 'T-1', 'quote' => 'Barang diserahkan Desember.'], ['source' => $code, 'quote' => $quote]]]]];
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($output)]]]],
        ])]);
    }

    private function analyze(): Testable
    {
        return $this->open()->call('preview')->set('selected', ['P1'])->set('confirmed', true)->call('analyze');
    }

    public function test_local_check_is_read_only_and_keeps_zero_distinct_from_unknown(): void
    {
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'R'])->assertSee('Cek kesiapan kasus');
        $this->open()->assertSee('1 dari 2 poin perlu ditinjau')->assertSee('Hanya ada dokumen dari DJP')
            ->assertSee('Argumentasi belum ditulis')->assertSee('Penilaian eksposur belum lengkap')
            ->set('filter', 'clear')->assertSee('Masa penyerahan')->assertDontSee('Penilaian eksposur belum lengkap');
        $report = (new CaseReadiness($this->sheets['R']->id, $this->user))->report();
        $this->assertSame([], $report['points']['P1']['findings']);
        $this->assertSame(['B-1'], $report['points']['P1']['support']);
        $this->assertTrue($report['points']['P2']['priority']);
        Http::assertNothingSent();
    }

    public function test_per_point_consent_redaction_citations_and_read_only_result(): void
    {
        $this->fake();
        $p = $this->open()->call('preview')->set('selected', ['P1'])->call('analyze')->assertHasErrors('confirmed');
        Http::assertNothingSent();
        $p->set('confirmed', true)->call('analyze')->assertSet('step', 'done')->assertSee('Penyerahan belum terbukti.')
            ->assertSee('Catatan hanya menunjukkan pemuatan.')->assertSee('Poin ini tidak dipilih untuk tinjauan AI.')
            ->set('filter', 'ai')->assertSee('Periksa berita acara penerimaan.')->assertDontSee('Argumentasi belum ditulis');
        Http::assertSent(function (Request $req) {
            $text = $req['input'][0]['content'][0]['text'];
            foreach (['PT Simulasi', 'test@example.test', 'Rahasia.pdf', 'Privat kantor', 'Pertanyaan lainnya', '8100123', 'SP2DK', 'uploads/test.pdf'] as $private) {
                $this->assertStringNotContainsString($private, $text);
            }
            $this->assertSame(['P1'], array_keys(json_decode($text, true)));

            return $req['store'] === false && $req['text']['format']['strict'] && $req['model'] === 'gpt-6.2-sol';
        });
        $key = ReviewCaseReadiness::key($this->user->id, $this->sheets['R']->id, $p->get('requestId'));
        $this->assertStringNotContainsString('Penyerahan belum terbukti', Cache::get($key));
        $this->assertSame('Barang diserahkan Desember.', $this->sheets['T']->responses()->where('case_issue_id', $this->first->id)->sole()->argument);
        $this->assertSame(0, $this->sheets['R']->refresh()->lock_version);
        $this->travel(21)->minutes();
        $p->call('open')->assertSet('step', 'expired')->assertDontSee('Penyerahan belum terbukti.');
    }

    public function test_unverified_quote_and_wrong_point_cannot_enter_advice(): void
    {
        $this->fake('Barang tiba di tujuan.');
        $this->analyze()->assertSet('step', 'failed')->assertDontSee('Penyerahan belum terbukti.')->assertSee('Argumentasi belum ditulis');
    }

    public function test_reference_to_unselected_evidence_is_rejected(): void
    {
        $this->fake('Pertanyaan SP2DK.', 'B-2');
        $this->analyze()->assertSet('step', 'failed')->assertDontSee('Penyerahan belum terbukti.');
    }

    public function test_empty_duplicates_and_forged_keys_are_rejected(): void
    {
        $p = $this->open()->call('preview');
        foreach ([[], ['P1', 'P1'], ['P123456']] as $keys) {
            $p->set('selected', $keys)->set('confirmed', true)->call('analyze')->assertHasErrors('selection');
        }
        Http::assertNothingSent();
    }

    public function test_active_revision_and_mismatched_amount_and_year(): void
    {
        $a = $this->sheets['A'];
        $snapshot = $a->liveContents();
        $snapshot['points'][0]['disputed_amount'] = '10.45';
        $snapshot['points'][0]['facts'] = 'Fakta dari arsip';
        $a->revisions()->create(['revision_number' => 1, 'submitted_at' => now(), 'snapshot' => $snapshot]);
        $a->forceFill(['status' => 'approved'])->save();
        $this->sheets['B']->update(['tax_year' => 2024]);
        $this->open()->assertSee('Angka atau jenis nilai tidak konsisten')->assertSee('Rp10,45')->assertSee('Rp8.100.123,40')
            ->call('preview')->assertSee('Fakta dari arsip')->assertDontSee('Catatan hanya menunjukkan pemuatan.');
        Http::assertNothingSent();
    }

    public function test_selection_pinned_by_summary_and_open_comparisons_remain_case_wide(): void
    {
        $other = $this->project->workingPapers()->create(['index_code' => 'A-2', 'type' => 'explanation', 'title' => 'Alternatif', 'tax_year' => 2023]);
        $other->explanations()->create(['case_issue_id' => $this->second->id, 'facts' => 'Fakta terpilih']);
        $this->sheets['R']->update(['content' => ['sources' => ['explanation' => $other->id]]]);
        EqualizationPaper::saveMonth($this->sheets['E'], 12, ['amount_a' => '10', 'amount_b' => '15']);
        ReconciliationPaper::savePosition($this->sheets['K'], null, ['label' => 'Biaya', 'amount_a' => '10', 'amount_b' => null]);
        $this->open()->assertSee('1 masa belum tuntas')->assertSee('1 pos belum tuntas')->assertSee('Ada tanggapan di luar daftar poin')
            ->assertDontSee('Masa penyerahan')->call('preview')->assertSee('Fakta terpilih')->assertSee('A-2');
    }

    public function test_worker_discards_stale_or_revoked_requests(): void
    {
        Queue::fake();
        $p = $this->analyze()->assertSet('step', 'pending');
        $job = Queue::pushed(ReviewCaseReadiness::class)->first();
        $this->assertStringNotContainsString('Barang diserahkan', serialize($job));
        $this->proof->update(['proves' => 'Keterangan diperbaiki']);
        app()->call([$job, 'handle']);
        $p->call('checkProgress')->assertSet('step', 'stale')->call('refreshCheck')->assertSet('step', 'report');
        $this->analyze();
        $this->project->update(['status' => 'completed']);
        app()->call([Queue::pushed(ReviewCaseReadiness::class)->last(), 'handle']);
        Http::assertNothingSent();
        $this->open()->assertForbidden();
    }

    public function test_locked_and_wrong_sheets_and_non_writers_are_denied(): void
    {
        $this->open('A')->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->open()->assertForbidden();
        $this->actingAs($this->user);
        $this->sheets['R']->forceFill(['status' => 'submitted'])->save();
        $this->open()->assertForbidden();
    }

    public function test_missing_links_notes_or_responses_are_distinguished(): void
    {
        $this->proof->update(['proves' => null]);
        $this->sheets['T']->responses()->delete();
        $this->open()->assertSee('Bukti belum dijelaskan')->assertSee('Belum ada baris tanggapan');
        $this->proof->update(['file_path' => null]);
        $this->open()->assertSee('Berkas belum tertaut');
    }
}
