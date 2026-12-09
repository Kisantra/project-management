<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\ExecutiveSummaryPaper;
use App\Services\Projects\ResponsePaper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ResponseWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private WorkingPaper $source;

    private WorkingPaper $paper;

    private Testable $page;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien T', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Proyek T', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->source = $this->project->workingPapers()->create(['index_code' => 'A-1', 'type' => 'explanation', 'title' => 'A-1', 'tax_year' => 2023]);
        $this->page = $this->sheet('T')->call('createPaper')->assertSet('form.tax_year', 2023)
            ->set('form.opening', 'Menanggapi surat …')->call('saveResponse')->assertHasNoErrors()->assertSee('Menanggapi surat');
        $this->paper = $this->project->workingPapers()->where('index_code', 'T-1')->sole();
    }

    private function sheet(string $sheet): Testable
    {
        return Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => $sheet]);
    }

    private function point(int $number, ?string $amount, string $title = 'Poin dari surat'): CaseIssue
    {
        $point = CaseIssue::create(['project_id' => $this->project->id, 'number' => $number, 'title' => $title, 'djp_question' => 'Apa dasar transaksi?',
            'amount_type' => 'tax_base', 'disputed_amount' => $amount]);
        $this->source->explanations()->create(['case_issue_id' => $point->id]);

        return $point;
    }

    public function test_import_is_scoped_by_year_revision_and_id_and_preserves_answers(): void
    {
        $point = $this->point(1, '1250.75');
        $later = $this->point(2, null);
        $this->page->call('submit')->assertHasErrors('paper')->call('editResponseOpening')->set('form.tax_year', 2024)
            ->call('saveResponse')->call('pullResponsePoints')->assertHasErrors('paper')->call('editResponseOpening')
            ->set('form.tax_year', 2023)->call('saveResponse')->assertSee('Tarik 2 poin');
        $this->source->revisions()->create(['revision_number' => 1, 'submitted_at' => now(), 'snapshot' => ['points' => [['id' => $point->id]]]]);
        $this->source->forceFill(['status' => 'submitted'])->save();
        $this->page->call('pullResponsePoints')->assertHasNoErrors()->assertSee('Dalam kajian')->assertSee('Rp1.250,75');
        $row = $this->paper->responses()->sole();
        $this->page->call('setResponseStance', $row->id, 'reject')->call('pullResponsePoints')->assertHasNoErrors();
        $this->source->forceFill(['status' => 'draft'])->save();
        $this->page->call('pullResponsePoints')->assertHasNoErrors();
        $this->assertSame([$point->id, $later->id], $this->paper->responses()->orderBy('id')->pluck('case_issue_id')->all());
        $this->assertSame('reject', $row->fresh()->stance);
        $data = ResponsePaper::contents($this->paper);
        $this->assertNull($data['responses'][1]['denied_amount']);
        $this->assertSame('0.00', $data['accepted']);
        $this->assertSame('1250.75', $data['denied']);
    }

    public function test_partial_amount_and_letters_flow_into_the_live_summary_and_frozen_revision(): void
    {
        $point = $this->point(1, '212000000.25');
        $this->page->call('pullResponsePoints');
        $id = $this->paper->responses()->sole()->id;
        $this->page->call('setResponseStance', $id, 'partial')->assertSet('editor', 't_point')->assertSet('form.stance', 'partial')
            ->set('form.accepted_amount', '212.000.000,25')->call('saveResponse')->assertHasErrors('form.accepted_amount')
            ->set('form.accepted_amount', '0')->call('saveResponse')->assertHasErrors('form.accepted_amount')
            ->set('form.accepted_amount', '48.000.000,01')->set('form.legal_basis', 'Dasar tanggapan')->set('form.argument', 'Rujuk B-3.')
            ->set('form.internal_note', 'Khusus tim')->call('saveResponse')->assertHasNoErrors()->assertSee('Rp164.000.000,24');
        $r = $this->project->workingPapers()->create(['index_code' => 'R-1', 'type' => 'summary', 'tax_year' => 2023, 'title' => 'R']);
        $this->assertSame('48000000.01', ExecutiveSummaryPaper::contents($r)['accepted']);
        $this->page->call('submit')->call('review')->call('review')->assertHasNoErrors();
        $rev = $this->paper->revisions()->sole();
        $this->assertSame($point->id, $rev->snapshot['responses'][0]['case_issue_id']);
        $this->paper->responses()->whereKey($id)->update(['accepted_amount' => '100.00']);
        $this->assertSame('48000000.01', ExecutiveSummaryPaper::contents($r)['accepted']);
        $this->page->call('revise')->assertSee('Rp100')->call('editResponse', $id)->call('confirmResponseRemoval')->call('dismiss')
            ->call('editResponse', $id)->call('confirmResponseRemoval')->call('saveResponse')->assertSee('Tarik 1 poin');
        $this->assertDatabaseHas('case_issues', ['id' => $point->id]);
        $this->page->call('showRevision', $rev->id)->assertSee('Rp48.000.000,01')->assertDontSee('Ubah pengantar')->call('pullResponsePoints')->assertForbidden();
    }

    public function test_source_changes_do_not_silently_change_the_accepted_amount(): void
    {
        $point = $this->point(1, '30.00');
        $this->page->call('pullResponsePoints');
        $row = $this->paper->responses()->sole();
        $this->page->call('setResponseStance', $row->id, 'accept')->assertHasNoErrors();
        $this->assertSame('30.00', $row->fresh()->accepted_amount);
        $this->page->call('editResponse', $row->id);
        $this->sheet('A')->call('editPoint', $point->id)->set('form.disputed_amount', '40,50')->call('savePoint')->assertHasNoErrors();
        $this->page->call('saveResponse')->assertHasErrors('paper')->call('reloadPaper')->assertSee('Nilai DJP berubah')
            ->call('submit')->assertHasErrors('paper')->call('setResponseStance', $row->id, 'accept')->assertHasNoErrors();
        $this->assertSame('40.50', $row->fresh()->accepted_amount);
        $this->page->call('setResponseStance', $row->id, 'under_review')->assertHasNoErrors();
        $this->assertNull(ResponsePaper::contents($this->paper)['denied']);
        $this->assertNull($row->fresh()->accepted_amount);

        $other = $this->project->workingPapers()->create(['index_code' => 'T-2', 'type' => 'response', 'tax_year' => 2023, 'title' => 'T-2']);
        $foreign = $other->responses()->create(['case_issue_id' => $point->id, 'stance' => 'reject']);
        $this->expectException(ModelNotFoundException::class);
        $this->page->call('setResponseStance', $foreign->id, 'accept');
    }
}
