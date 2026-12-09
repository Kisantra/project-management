<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WorkingPaperExportTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private function project(): Project
    {
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien uji ekspor', 'status' => 'Active']));

        return Project::withoutEvents(fn () => Project::create(['department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id, 'name' => 'Uji ekspor', 'status' => 'analysis', 'type' => 'single', 'due_date' => today()->addMonth()]));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $this->project = $this->project();
    }

    private function staff(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
    }

    private function paper(string $code, ?Project $project = null): WorkingPaper
    {
        $definition = WorkingPaper::SHEETS[$code];

        return ($project ?? $this->project)->workingPapers()->create(['type' => $definition['type'],
            'index_code' => $definition['index'], 'title' => $definition['title'], 'tax_year' => 2023]);
    }

    public function test_only_currently_listed_sheets_are_downloaded_in_order_with_live_and_frozen_contents(): void
    {
        $this->withoutExceptionHandling();
        $this->staff();
        $this->paper('U')->gridRows()->create(['section' => 'rows', 'sort' => 1,
            'cells' => ['bank' => '001234', 'inflow' => '1234.50', 'non_revenue' => '0.00', 'note' => '=1+1']]);
        $this->paper('D')->forceFill(['is_listed' => false])->save();
        $this->paper('P', $this->project());
        $a = $this->paper('A');
        $a->update(['objective' => 'Tujuan pada revisi yang disetujui']);
        $issue = CaseIssue::create(['project_id' => $this->project->id, 'number' => 1, 'title' => 'Pertanyaan arsip',
            'djp_question' => 'Apa dasar nilai ini?', 'amount_type' => 'turnover', 'disputed_amount' => '5000.00']);
        $a->explanations()->create(['case_issue_id' => $issue->id, 'facts' => 'Catatan arsip',
            'source_note' => 'Sumber lama', 'analysis_markup' => ['source_note' => '<a href="https://example.test/arsip">Sumber lama</a>'],
            'supporting_table' => [
            'title' => 'Rekap invoice', 'columns' => ['Nomor', 'Keterangan'], 'rows' => [['0012', 'Baris pendukung']],
        ]]);
        $a->revisions()->create(['revision_number' => 1, 'submitted_at' => now(), 'snapshot' => $a->liveContents()]);
        $a->update(['objective' => 'Perubahan di luar revisi']);
        $a->forceFill(['status' => 'approved'])->save();

        $url = route('projects.working-papers.export', $this->project);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])->assertSee('Ekspor Excel')->assertSee($url);
        $response = $this->get($url)->assertOk()->assertDownload('Kertas-kerja_uji-ekspor_'.today()->format('Y-m-d').'.xlsx');
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $book = IOFactory::load($path);
            $this->assertSame(['A-1 Penjelasan kasus', 'U-1 Arus kas & bank'], $book->getSheetNames());
            $values = collect($book->getSheet(0)->toArray(null, false, false))->flatten();
            foreach (['Tujuan pada revisi yang disetujui', 'Catatan arsip', '0012', 'Baris pendukung', 'https://example.test/arsip'] as $expected) {
                $this->assertTrue($values->containsStrict($expected), $expected);
            }
            $this->assertFalse($values->containsStrict('Perubahan di luar revisi'));
            $cash = $book->getSheet(1);
            $bank = collect($cash->getCellCollection()->getCoordinates())
                ->first(fn ($coordinate) => $cash->getCell($coordinate)->getValue() === '001234');
            $this->assertNotNull($bank);
            $row = $cash->getCell($bank)->getRow();
            $this->assertSame(DataType::TYPE_STRING, $cash->getCell('B'.$row)->getDataType());
            $this->assertSame(1234.5, $cash->getCell('C'.$row)->getValue());
            $this->assertSame(DataType::TYPE_NUMERIC, $cash->getCell('D'.$row)->getDataType());
            $this->assertEquals(0, $cash->getCell('D'.$row)->getValue());
            $this->assertSame('=1+1', $cash->getCell('F'.$row)->getValue());
            $this->assertSame(DataType::TYPE_STRING, $cash->getCell('F'.$row)->getDataType());
            $this->assertSame('A5', $cash->getFreezePane());
        } finally {
            @unlink($path);
        }
    }

    public function test_empty_workspace_has_no_export_even_when_evidence_exists(): void
    {
        $this->staff();
        $this->paper('B')->forceFill(['is_listed' => false])->save();
        CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1', 'name' => 'Bukti terkait A', 'origin' => 'office']);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])->assertDontSee('Ekspor Excel')->assertDontSee('Ekspor PDF');
        $this->get(route('projects.working-papers.export', $this->project))->assertNotFound();
    }

    public function test_pdf_download_contains_only_the_selected_listed_papers_in_workspace_order(): void
    {
        $this->staff();
        $this->paper('B');
        $this->paper('U');
        $a = $this->paper('A');
        $a->update(['objective' => 'Tujuan yang diajukan']);
        $a->revisions()->create(['revision_number' => 1, 'submitted_at' => now(), 'snapshot' => $a->liveContents()]);
        $a->forceFill(['status' => 'approved', 'objective' => 'Tulisan setelah disetujui'])->save();

        $sheets = [];
        View::composer('pdf.working-papers', function ($view) use (&$sheets) {
            $sheets = $view->getData()['sheets'];
        });
        $url = route('projects.working-papers.pdf', $this->project);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project])->assertSee('Ekspor PDF')->assertSee($url);
        $response = $this->get($url.'?sheets[]=U&sheets[]=A')->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('Kertas-kerja_uji-ekspor_'.today()->format('Y-m-d').'.pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame(['A', 'U'], array_keys($sheets));
        $this->assertSame('Tujuan yang diajukan', $sheets['A']['sections'][0]['rows'][0]['objective']);

        $this->get($url.'?sheets[]=B')->assertOk()->assertDownload();
        $this->assertSame(['B'], array_keys($sheets));
    }

    public function test_pdf_requires_project_access_and_rejects_empty_invalid_or_unavailable_selections(): void
    {
        $this->paper('A');
        $this->paper('B')->forceFill(['is_listed' => false])->save();
        $this->paper('U', $this->project());
        $url = route('projects.working-papers.pdf', $this->project);
        $this->getJson($url.'?sheets[]=A')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url.'?sheets[]=A')->assertForbidden();
        $this->staff();
        foreach (['', '?sheets=A', '?sheets[]=Z', '?sheets[]=A&sheets[]=A'] as $invalid) {
            $this->getJson($url.$invalid)->assertUnprocessable();
        }
        foreach (['B', 'U'] as $unavailable) {
            $this->getJson($url.'?sheets[]=A&sheets[]='.$unavailable)->assertNotFound();
        }
    }

    public function test_project_access_is_required_for_download(): void
    {
        $this->paper('A');
        $url = route('projects.working-papers.export', $this->project);
        $this->getJson($url)->assertUnauthorized();
        $user = User::factory()->create();
        $this->actingAs($user)->get($url)->assertForbidden();
        $user->assignRole(Role::findOrCreate('client', 'web'), Role::findOrCreate('super-admin', 'web'));
        $this->get($url)->assertForbidden();
    }
}
