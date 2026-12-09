<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\TaxReport;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\EqualizationPaper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EqualizationWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;
    private Testable $sheet;
    private WorkingPaper $paper;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien ekualisasi', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Ekualisasi uji', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->sheet = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'E'])
            ->assertSee('Buat lembar E-1')->call('createPaper')->set('form.tax_year', 2023)
            ->call('saveEqualization')->assertHasNoErrors()->assertSee('Desember');
        $this->paper = $this->project->workingPapers()->where('index_code', 'E-1')->sole();
    }

    public function test_signed_months_breakdowns_and_review_history(): void
    {
        $this->sheet->call('submit')->assertHasErrors('paper')
            ->call('editEqualization', 'month', 1)->set('form.amount_a', '0')->call('saveEqualization')->assertHasNoErrors()
            ->call('editEqualization', 'month', 11)->set('form.amount_a', '110,50')->set('form.amount_b', '100,00')
            ->set('form.breakdowns', [['cause' => 'underreported', 'amount' => '10,00', 'note' => 'Penjualan']])
            ->call('saveEqualization')->assertHasNoErrors()
            ->call('editEqualization', 'month', 12)->set('form.amount_a', '100')->set('form.amount_b', '110,50')
            ->set('form.breakdowns', [['cause' => 'advance_payment', 'amount' => '-10,50', 'note' => 'Uang muka']])
            ->call('saveEqualization')->assertHasNoErrors();
        $data = EqualizationPaper::contents($this->paper);
        $this->assertCount(12, $data['rows']);
        $this->assertSame(2, $data['compared']);
        $this->assertSame('partial', $data['rows'][1]['state']);
        $this->assertNull($data['rows'][1]['difference']);
        $this->assertSame('explained', $data['rows'][12]['state']);
        $this->assertSame('0.50', $data['rows'][11]['remaining']);
        $this->assertSame(1, $data['open']);
        $this->assertSame('0.00', $data['difference']);
        $this->assertSame('10.00', $data['correction']);
        $this->sheet->call('editEqualization', 'labels')->set('form.label_a', 'Buku penjualan')->call('saveEqualization')
            ->assertHasNoErrors()->call('submit')->call('review')->call('review')->call('revise')->assertHasNoErrors();
        $revision = $this->paper->revisions()->sole();
        $this->sheet->call('editEqualization', 'month', 11)->set('form.amount_a', '200')->call('saveEqualization')
            ->call('showRevision', $revision->id)->assertSee('Buku penjualan')->assertSee('110,5')
            ->assertDontSee('Ambil angka')->call('editEqualization', 'month', 11)->assertForbidden();
        $this->assertSame('110.50', $revision->snapshot['rows'][11]['amount_a']);
        $this->assertSame('200.00', $this->paper->comparisons()->where('month', 11)->sole()->amount_a);
    }

    public function test_import_distinguishes_reported_spt_from_invoice_amounts_and_preserves_existing_cells(): void
    {
        $this->sheet->call('editEqualization', 'import')->call('saveEqualization')->assertHasErrors('form.source')->call('dismiss');
        $c = $this->project->workingPapers()->create(['index_code' => 'C-1', 'type' => 'coretax', 'title' => 'Coretax', 'tax_year' => 2023]);
        $c->coretaxMonths()->create(['stream' => 'output_vat', 'month' => 1, 'base_amount' => 200, 'reported_base' => 175]);
        $report = TaxReport::withoutEvents(fn () => TaxReport::forceCreate(['client_id' => $this->project->client_id, 'month' => 'February', 'year' => 2023]));
        foreach (['01012' => '523.15', '07013' => '50'] as $number => $dpp) {
            Invoice::withoutEvents(fn () => Invoice::forceCreate(['invoice_number' => $number, 'tax_report_id' => $report->id,
                'invoice_date' => '2023-02-02', 'client_type' => 'Swasta', 'has_ppn' => true, 'is_business_related' => true,
                'type' => 'Faktur Keluaran', 'company_name' => 'Klien', 'npwp' => 'TEST', 'ppn_percentage' => 11, 'dpp' => $dpp, 'ppn' => 0]));
        }
        $this->sheet->call('editEqualization', 'import')->call('saveEqualization')->assertHasNoErrors()
            ->call('editEqualization', 'import')->call('saveEqualization')->assertSee('sudah terisi')
            ->call('editEqualization', 'import')->set('form.source', 'invoices')->set('form.report_id', $report->id)
            ->call('saveEqualization')->assertHasNoErrors()->assertSee('Faktur keluaran · Tax Report #'.$report->id);
        $this->assertSame('175.00', $this->paper->comparisons()->where('month', 1)->sole()->amount_b);
        $this->assertSame('523.15', $this->paper->comparisons()->where('month', 2)->sole()->amount_b);
    }

    public function test_an_outdated_form_does_not_replace_another_staff_members_edit(): void
    {
        $other = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'E'])
            ->call('editEqualization', 'month', 3);
        $this->sheet->call('editEqualization', 'month', 3)->set('form.amount_a', '300')
            ->call('saveEqualization')->assertHasNoErrors();
        $other->set('form.amount_a', '900')->call('saveEqualization')->assertHasErrors('paper');
        $this->assertSame('300.00', $this->paper->comparisons()->where('month', 3)->sole()->amount_a);
    }

    public function test_spt_import_reads_the_submitted_revision_and_scopes_reports_to_the_client_and_year(): void
    {
        $c = $this->project->workingPapers()->create(['index_code' => 'C-1', 'type' => 'coretax', 'title' => 'Coretax', 'tax_year' => 2023]);
        $month = $c->coretaxMonths()->create(['stream' => 'output_vat', 'month' => 4, 'base_amount' => 100, 'reported_base' => 95]);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'C'])->call('submit')->assertHasNoErrors();
        $month->update(['reported_base' => 88]);
        $this->sheet->call('editEqualization', 'import')->call('saveEqualization')->assertHasNoErrors();
        $this->assertSame('95.00', $this->paper->comparisons()->sole()->amount_b);

        $other = Client::withoutEvents(fn () => Client::create(['name' => 'Klien lainnya']));
        foreach ([[$other->id, 2023], [$this->project->client_id, 2022]] as [$clientId, $year]) {
            $wrong = TaxReport::withoutEvents(fn () => TaxReport::forceCreate(['client_id' => $clientId, 'month' => 'May', 'year' => $year]));
            $this->sheet->call('editEqualization', 'import')->set('form.source', 'invoices')->set('form.report_id', $wrong->id)
                ->call('saveEqualization')->assertHasErrors('form.report_id')->call('dismiss');
        }
        $this->assertSame(1, $this->paper->comparisons()->count());
    }

    public function test_csv_validates_the_whole_upload_before_filling_empty_ledger_cells(): void
    {
        $this->sheet->call('editEqualization', 'month', 1)->set('form.amount_a', '0')->call('saveEqualization');
        $file = fn ($text) => UploadedFile::fake()->createWithContent('peredaran.csv', $text);
        $this->sheet->call('editEqualization', 'import')->set('form.source', 'ledger')
            ->set('form.csv', [$file("masa;peredaran\n2;900\n2;600")])->call('saveEqualization')->assertHasErrors('form.csv');
        $this->assertCount(1, $this->paper->comparisons()->get());
        $this->sheet->call('dismiss')->call('editEqualization', 'import')->set('form.source', 'ledger')
            ->set('form.csv', [$file("masa;peredaran\n1;1200\nFebruari;1635,25")])
            ->call('saveEqualization')->assertHasNoErrors()->assertSee('Angka disalin untuk 1 masa.');
        $this->assertSame('0.00', $this->paper->comparisons()->where('month', 1)->sole()->amount_a);
        $this->assertSame('1635.25', $this->paper->comparisons()->where('month', 2)->sole()->amount_a);
    }
}
