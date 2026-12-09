<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\ReconciliationPaper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReconciliationWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private WorkingPaper $paper;

    private Testable $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien K', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Proyek K', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->sheet = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'K'])
            ->assertSee('Buat lembar K-1')->call('createPaper')->set('form.tax_year', 2023)
            ->call('saveReconciliation')->assertHasNoErrors()->assertSee('Belum ada pos rekonsiliasi');
        $this->paper = $this->project->workingPapers()->where('index_code', 'K-1')->sole();
    }

    public function test_classification_signed_amounts_incomplete_positions_and_frozen_review(): void
    {
        $this->sheet->call('submit')->assertHasErrors('paper')
            ->call('editReconciliation', 'position')->set('form.label', 'Beban')
            ->set('form.amount_a', '0')->set('form.amount_b', '10,50')
            ->set('form.breakdowns', [['cause' => 'permanent_difference', 'amount' => '-3,50'], ['cause' => 'temporary_difference', 'amount' => '-7']])
            ->call('saveReconciliation')->assertHasNoErrors()->assertSee('Terjelaskan')
            ->call('editReconciliation', 'position')->set('form.label', 'Pendapatan')->set('form.amount_a', '2.000')
            ->call('saveReconciliation')->assertHasNoErrors()->assertSee('Belum lengkap');
        $data = ReconciliationPaper::contents($this->paper);
        $this->assertSame(1, $data['compared']);
        $this->assertSame(1, $data['open']);
        $this->assertSame('-10.50', $data['totals']['difference']);
        $this->assertSame('0.00', $data['totals']['amount_a']);
        $this->assertSame('-3.50', $data['totals']['permanent_difference']);
        $this->assertSame('-7.00', $data['totals']['temporary_difference']);
        $this->assertNull($data['rows'][1]['difference']);
        $id = $data['rows'][0]['id'];
        $this->sheet->call('submit')->assertDontSee('Tambah pos')->call('review')->call('review')->call('revise')
            ->call('editReconciliation', 'position', $id)->set('form.amount_a', '1')->call('saveReconciliation')
            ->assertHasNoErrors()->assertSee('Perlu ditelusuri');
        $this->assertSame('1.00', ReconciliationPaper::contents($this->paper)['rows'][0]['remaining']);
        $revision = $this->paper->revisions()->sole();
        $this->sheet->call('showRevision', $revision->id)->assertSee('Terjelaskan')->assertDontSee('Tambah pos')
            ->call('editReconciliation', 'remove', $id)->assertForbidden();
        $this->assertSame('-10.50', $revision->snapshot['rows'][0]['difference']);
    }

    public function test_validation_scoped_ids_and_stale_delete(): void
    {
        $this->sheet->call('editReconciliation', 'position')->call('saveReconciliation')->assertHasErrors('form.label')
            ->set('form.label', 'Jamuan')->set('form.amount_a', '1')->set('form.breakdowns', [['cause' => 'permanent_difference', 'amount' => '1']])
            ->call('saveReconciliation')->assertHasErrors('form.breakdowns')
            ->set('form.amount_b', '0')->call('saveReconciliation')->assertHasNoErrors();
        $id = $this->paper->comparisons()->sole()->id;
        $stale = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'K'])->call('editReconciliation', 'remove', $id);
        $this->sheet->call('editReconciliation', 'position', $id)->set('form.note', 'Sumber baru')->call('saveReconciliation')->assertHasNoErrors();
        $stale->call('saveReconciliation')->assertHasErrors('paper');
        $this->sheet->call('editReconciliation', 'remove', $id)->call('saveReconciliation')->assertHasNoErrors()->assertSee('Belum ada pos rekonsiliasi');
        $this->assertDatabaseMissing('wp_comparison_breakdowns', ['comparison_row_id' => $id]);
        $e = $this->project->workingPapers()->create(['index_code' => 'E-1', 'type' => 'equalization', 'title' => 'E', 'tax_year' => 2023]);
        $other = $e->comparisons()->create(['month' => 1]);
        $this->expectException(ModelNotFoundException::class);
        $this->sheet->call('editReconciliation', 'position', $other->id);
    }
}
