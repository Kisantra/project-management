<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\PenaltyPaper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PenaltyWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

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
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien S', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Proyek S', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->page = $this->open()->call('createPaper')->set('form.tax_year', 2023)->call('savePenalty')->assertHasNoErrors();
        $this->paper = $this->project->workingPapers()->where('index_code', 'S-1')->sole();
    }

    private function open(): Testable
    {
        return Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'S']);
    }

    private function prepare(): Testable
    {
        return $this->page->call('editPenaltyScenario')->set('form.name', 'Pembetulan')
            ->set('form.tax_period', '2023-12')->set('form.principal', '1.100.000')
            ->set('form.basis_date', '2023-12-31')->set('form.assumed_end_date', '2026-10-31');
    }

    public function test_dates_include_partial_months_and_handle_anniversaries_and_rates_precisely(): void
    {
        foreach ([
            ['2024-01-15', '2024-01-10', 0], ['2024-01-15', '2024-01-15', 0],
            ['2024-01-15', '2024-01-16', 1], ['2024-01-15', '2024-02-15', 1],
            ['2024-01-15', '2024-02-16', 2], ['2024-01-31', '2024-02-29', 1],
            ['2023-01-30', '2023-02-28', 1], ['2023-01-31', '2023-03-01', 2],
            ['2024-02-29', '2024-03-31', 1], ['2023-12-31', '2026-01-01', 24],
        ] as [$start, $end, $months]) {
            $result = PenaltyPaper::calculation(['legal_basis' => 'pasal_8_2a', 'basis_date' => $start,
                'assumed_end_date' => $end, 'principal' => '100.00', 'monthly_rate' => '0.5000']);
            $this->assertSame($months, $result['months'], "$start / $end");
            if ($months === 1) {
                $this->assertSame('1', $result['interest']);
                $this->assertSame('101.00', $result['total']);
            }
        }
        $result = PenaltyPaper::calculation(['legal_basis' => 'pasal_13_2', 'basis_date' => '2024-01-01',
            'assumed_end_date' => '2024-01-01', 'principal' => '9999999999999999.99', 'monthly_rate' => '0.0001']);
        $this->assertSame(1, $result['months']);
        $this->assertSame('10000000000', $result['interest']);
        $this->assertSame('10000009999999999.99', $result['total']);
    }

    public function test_catalog_and_manual_rate_edits_validate_basis_period_and_date(): void
    {
        $this->page->call('submit')->assertHasErrors('paper');
        $this->prepare()->call('savePenalty')->assertHasNoErrors()->assertSee('KMK 54/KM.10/2023')->assertSee('Rp1.356.080');
        $row = $this->paper->penaltyScenarios()->sole();
        $this->assertNotNull($row->interest_rate_id);
        $this->assertSame('0.9700', $row->monthly_rate);
        $this->page->call('editPenaltyScenario', $row->id)->set('form.basis_date', '2024-01-31')
            ->call('savePenalty')->assertHasErrors('form.rate_mode')
            ->set('form.rate_mode', 'manual')->set('form.monthly_rate', '100,0001')->set('form.principal', '-10')
            ->call('savePenalty')->assertHasErrors(['form.monthly_rate', 'form.principal'])
            ->set('form.principal', '1.100.000')->set('form.monthly_rate', '0,6000')
            ->set('form.legal_basis', 'pasal_8_2')->set('form.tax_period', '2023-12')
            ->call('savePenalty')->assertHasErrors('form.tax_period')->set('form.tax_period', '2023')
            ->call('savePenalty')->assertHasNoErrors()->assertSee('Rp1.258.400')->assertDontSee('KMK 54/KM.10/2023');
        $this->assertNull($row->fresh()->interest_rate_id);
        $this->page->call('editPenaltyScenario', $row->id)->set('form.legal_basis', 'pasal_13_2')
            ->set('form.tax_period', '2023-12')->set('form.rate_mode', 'kmk')
            ->set('form.basis_date', '2024-01-01')->set('form.assumed_end_date', '2023-12-31')
            ->call('savePenalty')->assertHasErrors('form.assumed_end_date')->set('form.assumed_end_date', '2024-01-31')
            ->call('savePenalty')->assertHasNoErrors()->assertSee('Rp1.119.800');
        $this->assertSame('1.8000', $row->fresh()->monthly_rate);
    }

    public function test_reviews_freeze_inputs_and_results_and_edits_are_scoped(): void
    {
        $this->prepare()->set('form.rate_mode', 'manual')->set('form.monthly_rate', '0,6')->call('savePenalty')->assertHasNoErrors();
        $id = $this->paper->penaltyScenarios()->sole()->id;
        $stale = $this->open()->call('editPenaltyScenario', $id);
        $this->page->call('editPenaltyScenario', $id)->set('form.name', 'Skenario revisi 1')->call('savePenalty')->assertHasNoErrors();
        $stale->call('savePenalty')->assertHasErrors('paper');
        $this->page->call('submit')->call('review')->call('review')->call('revise')->assertHasNoErrors()
            ->call('editPenaltyScenario', $id)->call('confirmPenaltyRemoval')->call('dismiss')->assertSee('Skenario revisi 1')
            ->call('editPenaltyScenario', $id)->call('confirmPenaltyRemoval')->call('savePenalty')->assertSee('Belum ada skenario');
        $revision = $this->paper->revisions()->sole();
        $this->assertSame('1258400.00', $revision->snapshot['scenarios'][0]['total']);
        $this->page->call('showRevision', $revision->id)->assertSee('Skenario revisi 1')->assertSee('Rp1.258.400')
            ->assertDontSee('Tambah skenario')->call('editPenaltyScenario', $id)->assertForbidden();

        $other = $this->project->workingPapers()->create(['index_code' => 'S-2', 'type' => 'penalty', 'title' => 'S2', 'tax_year' => 2023]);
        $row = $other->penaltyScenarios()->create(['name' => 'Lain', 'tax_period' => '2023-11', 'legal_basis' => 'pasal_8_2a',
            'basis_date' => '2024-01-02', 'assumed_end_date' => '2024-02-01', 'principal' => 0, 'monthly_rate' => 0]);
        $this->expectException(ModelNotFoundException::class);
        $this->open()->call('editPenaltyScenario', $row->id);
    }
}
