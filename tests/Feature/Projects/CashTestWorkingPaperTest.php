<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\CashTestPaper;
use App\Services\Projects\ReconciliationPaper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashTestWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private WorkingPaper $paper;

    private WorkingPaper $source;

    private int $positionId;

    private Testable $cash;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien U', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Proyek U', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->source = $this->project->workingPapers()->create([
            'index_code' => 'K-1', 'type' => 'spt_fs_reconciliation', 'title' => 'Rekonsiliasi', 'tax_year' => 2023,
        ]);
        $this->positionId = $this->source->comparisons()->create([
            'section' => ReconciliationPaper::SECTION, 'label' => 'Pendapatan usaha', 'amount_a' => '1500.50', 'amount_b' => '975.00',
        ])->id;
        $this->cash = $this->sheet('U')->call('createPaper')->assertSet('form.tax_year', 2023)->call('saveCashTest')
            ->assertHasNoErrors()->assertSee('Belum ada rekening');
        $this->paper = $this->project->workingPapers()->where('index_code', 'U-1')->sole();
    }

    private function sheet(string $code): Testable
    {
        return Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => $code]);
    }

    private function selectRevenue(): void
    {
        $this->cash->call('editCashTest', 'reference')->set('form.revenue_position_id', $this->positionId)
            ->call('saveCashTest')->assertHasNoErrors();
    }

    public function test_totals_distinguish_incomplete_accounts_from_zero_and_preserve_cents(): void
    {
        $this->cash->call('submit')->assertHasErrors('paper');
        $this->selectRevenue();
        $this->cash->call('editCashTest', 'account')->set('form.bank', 'BCA')->set('form.inflow', '1.250,75')
            ->set('form.non_revenue', '200,50')->call('saveCashTest')->assertHasNoErrors()->assertSee('−Rp450,25')
            ->call('editCashTest', 'account')->set('form.bank', 'BRI')->set('form.inflow', '0')
            ->call('saveCashTest')->assertHasNoErrors()->assertSee('1 dari 2 rekening terisi');
        $incomplete = CashTestPaper::contents($this->paper->fresh());
        $this->assertSame('1250.75', $incomplete['totals']['inflow']);
        $this->assertNull($incomplete['totals']['turnover']);
        $this->assertNull($incomplete['comparison']['difference']);
        $id = $this->paper->gridRows()->orderByDesc('sort')->firstOrFail()->id;
        $this->cash->call('editCashTest', 'account', $id)->set('form.non_revenue', '1')->call('saveCashTest')
            ->assertHasErrors('form.non_revenue')->set('form.non_revenue', '0')->call('saveCashTest')->assertHasNoErrors()
            ->assertSee('−Rp450,25')->call('editCashTest', 'account', $id)->call('confirmCashRemoval')->call('dismiss');
        $this->assertSame(2, $this->paper->gridRows()->count());
        $this->cash->call('editCashTest', 'account', $id)->call('confirmCashRemoval')->call('saveCashTest')->assertHasNoErrors();
        $this->assertSame(1, $this->paper->gridRows()->count());
        $this->cash->call('editCashTest', 'account')->set('form.inflow', '-1')->set('form.non_revenue', '0,001')
            ->call('saveCashTest')->assertHasErrors(['form.bank', 'form.inflow', 'form.non_revenue']);
    }

    public function test_changed_or_removed_reference_never_silently_compares_to_another_position(): void
    {
        $this->selectRevenue();
        $this->cash->call('editCashTest', 'account')->set('form.bank', 'BCA')->set('form.inflow', '100')->set('form.non_revenue', '0')
            ->call('saveCashTest')->assertHasNoErrors();
        $k = $this->sheet('K')->call('editReconciliation', 'position', $this->positionId)->set('form.amount_a', '1.600')
            ->call('saveReconciliation')->assertHasNoErrors();
        $this->cash->call('submit')->assertHasErrors('paper');
        $this->sheet('U')->assertSee('−Rp1.500');
        $k->call('editReconciliation', 'remove', $this->positionId)->call('saveReconciliation')->assertHasNoErrors();
        $new = $this->source->comparisons()->create(['section' => ReconciliationPaper::SECTION, 'label' => 'Pendapatan usaha', 'amount_a' => '100']);
        $this->sheet('U')->assertSee('Pos pembanding sebelumnya sudah tidak tersedia');
        $this->assertNull(CashTestPaper::contents($this->paper->fresh())['comparison']['difference']);
        $this->source->update(['tax_year' => 2022]);
        $this->sheet('U')->assertSee('Belum ada K-1 untuk tahun pajak ini.')->call('editCashTest', 'reference')
            ->set('form.revenue_position_id', $new->id)->call('saveCashTest')->assertHasErrors('form.revenue_position_id');
    }

    public function test_submitted_cash_test_retains_its_accounts_and_the_visible_reconciliation_amount(): void
    {
        $this->sheet('K')->call('submit')->assertHasNoErrors();
        $this->source->comparisons()->whereKey($this->positionId)->update(['amount_a' => '400.00']);
        $this->selectRevenue();
        $this->cash->call('editCashTest', 'account')->set('form.bank', 'BCA')->set('form.inflow', '1.000,50')
            ->set('form.non_revenue', '0')->call('saveCashTest')->assertHasNoErrors()->call('submit')
            ->assertHasNoErrors()->assertSee('−Rp500')->assertDontSee('Tambah rekening');
        $revision = $this->paper->revisions()->sole();
        $this->assertSame('1500.50', $revision->snapshot['comparison']['revenue']);
        $this->cash->call('review')->call('review')->call('revise')->assertHasNoErrors()
            ->call('editCashTest', 'account', $this->paper->gridRows()->sole()->id)->set('form.inflow', '750')
            ->call('saveCashTest')->assertHasNoErrors()->assertSee('−Rp750,5')
            ->call('showRevision', $revision->id)->assertSee('−Rp500')->assertDontSee('Tambah rekening')
            ->call('editCashTest', 'account')->assertForbidden();
    }
}
