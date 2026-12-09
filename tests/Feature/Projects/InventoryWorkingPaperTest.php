<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\InventoryPaper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InventoryWorkingPaperTest extends TestCase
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
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien P', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Proyek P', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->sheet = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'P'])
            ->assertSee('Buat lembar P-1')->call('createPaper')->set('form.tax_year', 2023)
            ->call('saveInventory')->assertHasNoErrors()->assertSee('Belum ada barang');
        $this->paper = $this->project->workingPapers()->where('index_code', 'P-1')->sole();
    }

    public function test_quantities_preserve_precision_and_totals_respect_units_and_missing_inputs(): void
    {
        $this->sheet->call('submit')->assertHasErrors('paper')
            ->call('editInventoryItem')->set('form.item', 'Semen A')->set('form.unit', 'sak')
            ->set('form.opening_qty', '12.000')->set('form.purchases_qty', '140.000')
            ->set('form.closing_qty', '9.500')->set('form.reported_sold_qty', '141.000')
            ->call('saveInventory')->assertHasNoErrors()->assertSee('142.500')->assertSee('1.500')
            ->call('editInventoryItem')->set('form.item', 'Semen B')->set('form.unit', 'sak')
            ->set('form.opening_qty', '2')->set('form.purchases_qty', '0')->set('form.closing_qty', '1')->set('form.reported_sold_qty', '1')
            ->call('saveInventory')->assertHasNoErrors()
            ->call('editInventoryItem')->set('form.item', 'Besi')->set('form.unit', 'kg')->set('form.opening_qty', '1,125')
            ->set('form.purchases_qty', '2,001')->set('form.closing_qty', '0,125')->set('form.reported_sold_qty', '4,5')
            ->call('saveInventory')->assertHasNoErrors()
            ->call('editInventoryItem')->set('form.item', 'Semen C')->set('form.unit', 'sak')
            ->set('form.opening_qty', '10')->set('form.purchases_qty', '0')->set('form.closing_qty', '0')
            ->call('saveInventory')->assertHasNoErrors();
        $data = InventoryPaper::contents($this->paper);
        $this->assertSame(3, $data['compared']);
        $this->assertSame(2, $data['different']);
        $this->assertSame('142501', $data['totals']['sak']['expected_sold_qty']);
        $this->assertSame('1500', $data['totals']['sak']['difference']);
        $this->assertSame('3.001', $data['totals']['kg']['expected_sold_qty']);
        $this->assertSame('-1.499', $data['totals']['kg']['difference']);
        $this->assertSame(['discrepancy', 'matched', 'discrepancy', 'incomplete'], array_column($data['rows'], 'state'));
        $this->assertNull($data['rows'][3]['difference']);
        $this->assertSame('10', $data['rows'][3]['expected_sold_qty']);
    }

    public function test_revisions_and_concurrent_edits_do_not_change_an_archived_result(): void
    {
        $this->sheet->call('editInventoryItem')->set('form.item', 'Paku')->set('form.unit', 'kg')
            ->set('form.opening_qty', '0')->set('form.purchases_qty', '0')->set('form.closing_qty', '0')
            ->set('form.reported_sold_qty', '0')->call('saveInventory')->assertHasNoErrors();
        $row = $this->paper->gridRows()->sole();
        $other = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'P'])
            ->call('editInventoryItem', $row->id);
        $this->sheet->call('editInventoryItem', $row->id)->set('form.purchases_qty', '25')->call('saveInventory')->assertHasNoErrors();
        $other->set('form.purchases_qty', '30')->call('saveInventory')->assertHasErrors('paper');
        $this->sheet->call('submit')->assertDontSee('Tambah barang')->call('review')->call('review')->call('revise')->assertHasNoErrors()
            ->call('editInventoryItem', $row->id)->call('confirmInventoryRemoval')->call('dismiss');
        $this->assertSame(1, $this->paper->gridRows()->count());
        $this->sheet->call('editInventoryItem', $row->id)->call('confirmInventoryRemoval')->call('saveInventory')->assertSee('Belum ada barang');
        $revision = $this->paper->revisions()->sole();
        $this->assertSame('25', $revision->snapshot['rows'][0]['difference']);
        $this->sheet->call('showRevision', $revision->id)->assertSee('Paku')->assertSee('Berselisih')
            ->call('editInventoryItem')->assertForbidden();
    }

    public function test_invalid_quantities_and_cross_paper_row_ids(): void
    {
        $this->sheet->call('editInventoryItem')->set('form.closing_qty', '-5')->set('form.purchases_qty', '1,0001')
            ->call('saveInventory')->assertHasErrors(['form.item', 'form.unit', 'form.closing_qty', 'form.purchases_qty'])
            ->call('dismiss');
        $this->assertSame(0, $this->paper->gridRows()->count());
        $other = $this->project->workingPapers()->create(['index_code' => 'L-1', 'type' => 'financial_statements', 'title' => 'L', 'tax_year' => 2023]);
        $row = $other->gridRows()->create(['section' => 'rows', 'sort' => 1, 'cells' => ['item' => 'Lainnya']]);
        $this->expectException(ModelNotFoundException::class);
        $this->sheet->call('editInventoryItem', $row->id);
    }
}
