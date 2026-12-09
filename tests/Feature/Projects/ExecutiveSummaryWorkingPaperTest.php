<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\ExecutiveSummaryPaper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExecutiveSummaryWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien R', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Kasus', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
    }

    private function source(string $index, string $type, int $year = 2023): WorkingPaper
    {
        return $this->project->workingPapers()->create(['index_code' => $index, 'type' => $type, 'title' => $index, 'tax_year' => $year]);
    }

    private function point(WorkingPaper $source, int $number, ?string $amount, ?string $need = null): CaseIssue
    {
        $issue = CaseIssue::create(['project_id' => $source->project_id, 'number' => $number, 'title' => 'Satu judul',
            'amount_type' => 'tax_base', 'disputed_amount' => $amount]);
        $source->explanations()->create(['case_issue_id' => $issue->id, 'client_needs' => $need]);

        return $issue;
    }

    private function page(): Testable
    {
        return Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'R']);
    }

    public function test_summary_can_precede_sources_and_distinguishes_unknown_and_zero(): void
    {
        $page = $this->page()->assertSee('Buat lembar R-1')->call('createPaper')->set('form.tax_year', 1800)
            ->call('saveSummary')->assertHasErrors('form.tax_year')->set('form.tax_year', 2023)->call('saveSummary')
            ->assertHasNoErrors()->assertSee('Menunggu lembar A-1')->assertSee('Menunggu lembar T-1')->assertSee('Menunggu lembar X-1')
            ->assertDontSee('Rp0')->call('submit')->assertHasErrors('paper');
        $r = $this->project->workingPapers()->where('index_code', 'R-1')->sole();
        $a = $this->source('A-1', 'explanation');
        $second = $this->point($a, 2, '2140000000.35', 'Invoice');
        $first = $this->point($a, 1, null);
        $t = $this->source('T-1', 'response');
        $t->responses()->create(['case_issue_id' => $second->id, 'stance' => 'partial', 'accepted_amount' => '48000000.01']);
        $t->responses()->create(['case_issue_id' => $first->id, 'stance' => 'reject', 'accepted_amount' => '0']);
        $x = $this->source('X-1', 'risk');
        $x->riskItems()->create(['case_issue_id' => $first->id, 'potential_principal' => '0', 'potential_penalty' => '0']);
        $x->riskItems()->create(['title' => 'Risiko mandiri', 'potential_principal' => '13.10', 'potential_penalty' => '1.91']);
        $x->riskItems()->create(['title' => 'Belum dinilai', 'potential_principal' => '5000']);
        $data = ExecutiveSummaryPaper::contents($r);
        $this->assertSame([$first->id, $second->id], array_column($data['points'], 'id'));
        $this->assertSame([true, false], array_column($data['points'], 'complete'));
        $this->assertSame(['0.00', '48000000.01'], array_column($data['points'], 'accepted_amount'));
        $this->assertSame('15.01', $data['exposure']);
        $page->call('reloadPaper')->assertSee('Rp15,01')->assertSee('2 dari 3 risiko')->assertSee('Rp0')
            ->assertSee('Rp2.140.000.000,35')->assertSee('Rp48.000.000,01')->assertSee('Masih berasumsi')->call('submit')->assertHasNoErrors();
        $this->assertEquals(['explanation' => $a->id, 'response' => $t->id, 'risk' => $x->id], $r->fresh()->content['sources']);
    }

    public function test_source_selection_is_scoped_and_edits_are_versioned(): void
    {
        $a = $this->source('A-1', 'explanation');
        $other = $this->source('A-2', 'explanation');
        $wrongYear = $this->source('A-3', 'explanation', 2024);
        $this->point($a, 1, '100');
        $this->point($other, 2, '99');
        $page = $this->page()->call('createPaper')->call('saveSummary')->assertSee('Rp100');
        $stale = $this->page()->call('editSummary');
        $page->call('editSummary')->assertSee('Sumber · Penjelasan kasus')
            ->set('form.sources.explanation', $wrongYear->id)->call('saveSummary')->assertHasErrors('form.sources.explanation')
            ->set('form.sources.explanation', $other->id)->set('form.decision', 'Minta konfirmasi.')
            ->call('saveSummary')->assertHasNoErrors()->assertSee('Rp99')->assertDontSee('Rp100');
        $r = $this->project->workingPapers()->where('index_code', 'R-1')->sole();
        $this->assertSame($other->id, $r->content['sources']['explanation']);
        $stale->set('form.decision', 'Catatan lama')->call('saveSummary')->assertHasErrors('paper');
        $foreign = $this->project->replicate();
        Project::withoutEvents(fn () => $foreign->save());
        $foreignSource = $foreign->workingPapers()->create(['index_code' => 'A-1', 'type' => 'explanation', 'title' => 'Asing', 'tax_year' => 2023]);
        $page->call('editSummary')->set('form.sources.explanation', $foreignSource->id)
            ->call('saveSummary')->assertHasErrors('form.sources.explanation')->call('dismiss');
        $page->call('submit')->call('review')->call('review')->call('revise')->assertHasNoErrors();
        $revision = $r->revisions()->sole();
        $this->assertSame($other->id, $revision->snapshot['sources']['explanation']['id']);
        $other->explanations()->firstOrFail()->issue->update(['title' => 'Judul baru', 'disputed_amount' => '200']);
        $page->call('reloadPaper')->assertSee('Judul baru')->assertSee('Rp200')
            ->call('showRevision', $revision->id)->assertSee('Rp99')->assertSee('Minta konfirmasi.')
            ->assertDontSee('Judul baru')->assertDontSee('Ubah ringkasan')->call('editSummary')->assertForbidden();
    }

    public function test_summary_uses_visible_revisions_of_its_sources(): void
    {
        $a = $this->source('A-1', 'explanation');
        $point = $this->point($a, 1, '3', 'Invoice');
        $t = $this->source('T-1', 'response');
        $x = $this->source('X-1', 'risk');
        $page = $this->page()->call('createPaper')->call('saveSummary')->assertSee('Rp3');
        foreach ([
            [$a, ['points' => [['id' => $point->id, 'number' => 1, 'title' => 'Judul arsip', 'amount_type' => 'tax_base', 'disputed_amount' => '15.00']]]],
            [$t, ['responses' => [['case_issue_id' => $point->id, 'stance' => 'accept', 'accepted_amount' => '15.00']]]],
            [$x, ['items' => [['potential_principal' => '10.00', 'potential_penalty' => '9.00']]]],
        ] as [$source, $snapshot]) {
            $source->revisions()->create(['revision_number' => 1, 'submitted_at' => now(), 'snapshot' => $snapshot]);
            $source->forceFill(['status' => 'approved'])->save();
        }
        $page->call('reloadPaper')->assertSee('Judul arsip')->assertSee('Dokumen lengkap')->assertSee('Rp15')->assertSee('Rp19')
            ->assertDontSee('Satu judul')->assertDontSee('Rp3')->call('submit')->assertHasNoErrors();
        $a->forceFill(['status' => 'draft', 'revision_number' => 2])->save();
        $page->call('reloadPaper')->assertSee('Judul arsip')->assertDontSee('Rp3');
    }
}
