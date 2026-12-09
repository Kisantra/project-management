<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\FinancialStatementsPaper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinancialStatementsWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private WorkingPaper $paper;

    private Testable $sheet;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $this->user = User::factory()->create(['status' => 'active']);
        $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($this->user);
        $this->actingAs($this->user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien L', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Proyek L', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->sheet = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'L'])
            ->call('createPaper')->set('form.framework', 'SAK EMKM')->set('form.tax_year', 2023)
            ->call('saveFinancial')->assertHasNoErrors()->assertSee('SAK EMKM');
        $this->paper = $this->project->workingPapers()->where('index_code', 'L-1')->sole();
    }

    public function test_program_framework_and_review_snapshot(): void
    {
        $data = FinancialStatementsPaper::contents($this->paper);
        $this->assertCount(13, $data['program']);
        $this->assertCount(10, $data['evidence']);
        $this->assertCount(9, $data['balances']);
        $this->assertSame(0, $data['compared']);
        $id = $data['program'][0]['id'];
        $this->sheet->call('submit')->assertHasErrors('paper')
            ->call('editFinancial', 'program', $id)->set('form.status', 'done')
            ->set('form.assignee_id', $this->user->id)->set('form.done_on', '2023-12-30')->set('form.note', 'Inventaris terlampir.')
            ->call('saveFinancial')->assertHasNoErrors()->assertSee('1 dari 13 langkah tuntas')
            ->call('editFinancial', 'program', $data['program'][1]['id'])->set('form.status', 'not_applicable')->call('saveFinancial')->assertHasNoErrors()
            ->call('submit')->assertDontSee('Tambah jenis bukti')->call('review')->call('review')->call('revise')->assertHasNoErrors()
            ->call('editFinancial', 'framework')->set('form.framework', 'SAK Entitas Privat')->call('saveFinancial')
            ->call('editFinancial', 'program', $id)->set('form.status', 'in_progress')->call('saveFinancial')->assertHasNoErrors();
        $revision = $this->paper->revisions()->sole();
        $this->assertSame('SAK EMKM', $revision->snapshot['header']['framework']);
        $this->assertSame(2, $revision->snapshot['finished']);
        $this->assertSame($this->user->name, $revision->snapshot['program'][0]['assignee']);
        $this->assertSame('2023-12-30', $revision->snapshot['program'][0]['done_on']);
        $this->sheet->call('showRevision', $revision->id)->assertSee('2 dari 13 langkah tuntas')
            ->call('editFinancial', 'program', $id)->assertForbidden();
    }

    public function test_evidence_treatments_deletion_and_signed_balances(): void
    {
        $this->sheet->call('editFinancial', 'evidence')->set('form.name', 'Bukti bank')->set('form.completeness', 'partial_bank')
            ->set('form.doc_count', '4')->call('saveFinancial')->assertHasErrors('form.note')
            ->set('form.note', 'Rekonstruksi berdasarkan mutasi Maret.')->call('saveFinancial')->assertHasNoErrors()
            ->call('editFinancial', 'balance')->set('form.label', 'Bank uji')->set('form.amount_b', '100,25')->call('saveFinancial')->assertHasNoErrors();
        $data = FinancialStatementsPaper::contents($this->paper);
        $this->assertSame(1, $data['assessed']);
        $this->assertSame(1, $data['counts']['partial_bank']);
        $balance = collect($data['balances'])->firstWhere('label', 'Bank uji');
        $this->assertNull($balance['difference']);
        $this->sheet->call('editFinancial', 'balance', $balance['id'])->set('form.amount_a', '0')->call('saveFinancial')->assertHasNoErrors();
        $proof = collect($data['evidence'])->firstWhere('name', 'Bukti bank');
        $this->sheet->call('editFinancial', 'evidence', $proof['id'])->set('form.completeness', 'none')
            ->call('saveFinancial')->assertHasErrors('form.doc_count')->set('form.doc_count', '0')->call('saveFinancial')->assertHasNoErrors()
            ->call('editFinancial', 'evidence', $proof['id'])->call('confirmFinancialRemoval')->call('saveFinancial')->assertHasNoErrors();
        $data = FinancialStatementsPaper::contents($this->paper);
        $this->assertSame('-100.25', collect($data['balances'])->firstWhere('label', 'Bank uji')['difference']);
        $this->assertSame(1, $data['different']);
        $this->assertSame(0, $data['assessed']);
        $this->sheet->call('editFinancial', 'balance', $balance['id'])->call('confirmFinancialRemoval')->call('saveFinancial')->assertHasNoErrors();
        $this->assertCount(9, FinancialStatementsPaper::contents($this->paper)['balances']);
    }

    public function test_conflicting_edits_and_cross_sheet_row_ids(): void
    {
        $id = $this->paper->gridRows()->where('section', 'program')->firstOrFail()->id;
        $old = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'L'])->call('editFinancial', 'program', $id);
        $this->sheet->call('editFinancial', 'program', $id)->set('form.status', 'in_progress')->call('saveFinancial')->assertHasNoErrors();
        $old->set('form.status', 'done')->call('saveFinancial')->assertHasErrors('paper');
        $other = $this->project->workingPapers()->create(['index_code' => 'K-1', 'type' => 'spt_fs_reconciliation', 'title' => 'K', 'tax_year' => 2023]);
        $row = $other->comparisons()->create(['section' => 'spt_vs_fs', 'label' => 'Bank']);
        $this->expectException(ModelNotFoundException::class);
        $this->sheet->call('editFinancial', 'balance', $row->id);
    }

    public function test_badge_updates_only_the_selected_field_and_respects_workflow_locks(): void
    {
        $step = $this->paper->gridRows()->where('row_key', 's1')->sole();
        $this->sheet->call('editFinancial', 'program', $step->id)
            ->set('form.assignee_id', $this->user->id)->set('form.done_on', '2023-12-30')->set('form.note', 'Periksa arsip.')
            ->call('saveFinancial')->assertHasNoErrors();
        $stale = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'L']);
        $this->sheet->call('setFinancialStatus', 'program', $step->id, 'complete')->assertHasErrors('status')
            ->call('setFinancialStatus', 'program', $step->id, 'done')->assertHasNoErrors()->assertSee('1 dari 13 langkah tuntas');
        $step->refresh();
        $this->assertSame('done', $step->cells['status']);
        $this->assertSame('2023-12-30', $step->cells['done_on']);
        $this->assertSame('Periksa arsip.', $step->cells['note']);
        $this->assertEquals($this->user->id, $step->assignee_id);
        $stale->call('setFinancialStatus', 'program', $step->id, 'not_started')->assertHasErrors('paper');
        $this->sheet->call('submit')->call('setFinancialStatus', 'program', $step->id, 'not_started')->assertForbidden();
        $this->assertSame('done', $step->fresh()->cells['status']);
    }

    public function test_evidence_badge_preserves_document_details_and_opens_editor_only_when_required(): void
    {
        $row = $this->paper->gridRows()->where('section', 'evidence')->firstOrFail();
        $this->sheet->call('setFinancialStatus', 'evidence', $row->id, 'complete')
            ->assertSet('editor', '')->assertHasNoErrors()
            ->call('setFinancialStatus', 'evidence', $row->id, 'partial_bank')
            ->assertSet('editor', 'l_evidence')->assertSet('form.completeness', 'partial_bank')->assertHasErrors('form.note');
        $this->assertSame('complete', $row->fresh()->cells['completeness']);
        $this->sheet->set('form.note', 'Rekening koran Desember.')->set('form.doc_count', '2')->call('saveFinancial')->assertHasNoErrors()
            ->call('setFinancialStatus', 'evidence', $row->id, 'partial_client')->assertSet('editor', '')->assertHasNoErrors()
            ->call('setFinancialStatus', 'evidence', $row->id, 'none')->assertHasErrors('form.doc_count')->call('dismiss')
            ->call('setFinancialStatus', 'evidence', $row->id, null)->assertHasNoErrors();
        $cells = $row->fresh()->cells;
        $this->assertNull($cells['completeness']);
        $this->assertSame('Rekening koran Desember.', $cells['note']);
        $this->assertEquals(2, $cells['doc_count']);
        $this->expectException(ModelNotFoundException::class);
        $this->sheet->call('setFinancialStatus', 'program', $row->id, 'done');
    }
}
