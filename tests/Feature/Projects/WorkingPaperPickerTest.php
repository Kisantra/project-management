<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Livewire\Projects\Components\WorkingPaperGuide;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Lang;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WorkingPaperPickerTest extends TestCase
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
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien pemilih lembar', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Proyek pilihan', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
    }

    private function workspace(): Testable
    {
        return Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project]);
    }

    public function test_every_worksheet_has_a_complete_guide_before_it_is_added(): void
    {
        $page = $this->workspace()->assertSeeLivewire(WorkingPaperGuide::class)->assertSee('Panduan kertas kerja');
        $catalog = Livewire::test(WorkingPaperGuide::class, ['modalId' => 'guide-test'])->viewData('catalog');
        $this->assertSame(array_keys(WorkingPaper::SHEETS), $catalog->keys()->all());
        $page->call('openSheetPicker');
        foreach ($catalog as $code => $guide) {
            $this->assertSame(WorkingPaper::SHEETS[$code]['title'], $guide['title']);
            foreach (['summary', 'when', 'result', 'example'] as $field) {
                $this->assertNotEmpty($guide[$field]);
            }
            $this->assertNotEmpty($guide['steps']);
            $page->assertSee($guide['summary']);
        }
        $this->assertFalse($this->project->workingPapers()->exists());
    }

    public function test_opening_the_workspace_with_the_legacy_language_directory(): void
    {
        $this->app->useLangPath(resource_path('lang'));
        $this->app->forgetInstance('translation.loader');
        $this->app->forgetInstance('translator');
        Lang::clearResolvedInstance('translator');

        $summary = 'Uraikan apa yang dipertanyakan DJP dan bukti yang menjawab setiap poin.';
        $this->workspace()->assertSee('Belum ada lembar yang ditampilkan')
            ->call('openSheetPicker')->assertSee('<small class="wp-picker-purpose">'.$summary.'</small>', false)
            ->set('selectedSheets', ['A'])->call('saveSheetSelection')->assertHasNoErrors();

        $this->workspace()->assertSet('sheet', 'A')->assertSee('<p class="wp-guide-purpose">'.$summary.'</p>', false);
    }

    public function test_only_selected_sheets_are_listed_and_batch_creation_initializes_each_dependency_once(): void
    {
        $page = $this->workspace()->assertViewHas('listedSheets', [])->assertSee('Tambah lembar')
            ->assertSee('Belum ada lembar yang ditampilkan')->assertDontSee('Buat lembar A-1')
            ->call('openSheetPicker')->assertSet('initialSheets', [])
            ->set('selectedSheets', ['R', 'L', 'D', 'X', 'T', 'A'])->set('newSheetYear', '2023')->set('newSheetFramework', 'SAK EMKM')
            ->call('saveSheetSelection')->assertHasNoErrors()->assertSet('initialSheets', null)
            ->assertViewHas('listedSheets', ['A', 'D', 'L', 'R', 'T', 'X'])->assertSet('sheet', 'A');
        $papers = $this->project->workingPapers()->get()->keyBy('index_code');
        $this->assertEquals(['explanation' => $papers['A-1']->id, 'risk' => $papers['X-1']->id, 'response' => $papers['T-1']->id], $papers['R-1']->content['sources']);
        $this->assertSame('SAK EMKM', $papers['L-1']->content['framework']);
        $this->assertSame(13, $papers['L-1']->gridRows()->where('section', 'program')->count());
        $this->assertEquals(2023, $papers['D-1']->requestGroup->year);
        $page->call('openSheetPicker')->set('selectedSheets', ['D'])->call('saveSheetSelection')->assertSet('sheet', 'D')->assertViewHas('listedSheets', ['D']);
        $this->workspace()->assertSet('sheet', 'D')->call('openSheetPicker')->set('selectedSheets', ['D', 'L'])
            ->set('newSheetYear', '2026')->call('saveSheetSelection')->assertHasNoErrors()->assertSet('sheet', 'L');
        $this->assertSame(6, $this->project->workingPapers()->count());
        $this->assertEquals(2023, $papers['L-1']->fresh()->tax_year);
        $this->assertSame('SAK EMKM', $papers['L-1']->fresh()->content['framework']);
        $this->assertSame(13, $papers['L-1']->gridRows()->where('section', 'program')->count());
    }

    public function test_concurrent_pickers_only_apply_their_own_changes_and_can_hide_the_last_sheet(): void
    {
        $first = $this->workspace()->call('openSheetPicker')->set('selectedSheets', ['B']);
        $other = $this->workspace()->call('openSheetPicker')->set('selectedSheets', ['C']);
        $first->call('saveSheetSelection')->assertHasNoErrors();
        $other->call('saveSheetSelection')->assertHasNoErrors()->assertViewHas('listedSheets', ['B', 'C']);
        $stale = $this->workspace()->call('openSheetPicker')->set('selectedSheets', ['B', 'C', 'D']);
        $first->call('openSheetPicker')->set('selectedSheets', ['C'])->call('saveSheetSelection');
        $stale->call('saveSheetSelection')->assertHasNoErrors()->assertViewHas('listedSheets', ['C', 'D']);
        $stale->call('openSheetPicker')->set('selectedSheets', [])->call('saveSheetSelection')->assertHasNoErrors()
            ->assertViewHas('listedSheets', [])->assertViewHas('showSheet', false)->assertSee('Belum ada lembar yang ditampilkan');
        $this->workspace()->assertViewHas('showSheet', false);
        $this->assertSame(3, $this->project->workingPapers()->count());
    }

    public function test_a_link_to_a_missing_sheet_preselects_it_in_the_same_picker(): void
    {
        Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'B'])
            ->assertViewHas('listedSheets', [])->assertViewHas('showSheet', false)->assertDontSee('Indeks lampiran')
            ->call('openSheetPicker')->assertSet('selectedSheets', ['B'])->call('saveSheetSelection')
            ->assertHasNoErrors()->assertViewHas('listedSheets', ['B'])->assertSee('Indeks lampiran');
    }

    public function test_switching_sheets_changes_only_the_open_view_and_resets_the_editor_and_review_context(): void
    {
        $page = $this->workspace()->call('openSheetPicker')->set('selectedSheets', ['A', 'C', 'X'])
            ->call('saveSheetSelection')->assertHasNoErrors()->call('switchSheet', 'X')->call('editRisk')
            ->set('form.title', 'Biaya sewa')->call('saveRisk')->assertHasNoErrors()->call('submit')->assertHasNoErrors();
        $risk = $this->project->workingPapers()->where('index_code', 'X-1')->sole();
        $page->call('showRevision', $risk->revisions()->sole()->id)->call('switchSheet', 'C')
            ->assertSet('revisionId', null)->assertSet('notice', '')->assertSee('Ikhtisar tahun pajak')
            ->call('selectCoretax', 'checks')->call('switchSheet', 'X')->call('switchSheet', 'C')
            ->assertSet('ctTab', 'overview')->call('openSheetPicker')->set('selectedSheets', [])
            ->call('switchSheet', 'A')->assertSet('initialSheets', null)->assertSet('editor', '')->assertSet('form', [])
            ->call('editHeader')->set('form.tax_year', 2001)->call('switchSheet', 'X')
            ->assertSet('editor', '')->assertSet('form', [])->assertSet('version', $risk->lock_version)
            ->assertSee('Biaya sewa')->call('switchSheet', '')->assertSet('sheet', 'A')->assertSet('directSheet', false);
        $this->assertSame(3, $this->project->workingPapers()->where('is_listed', true)->count());
        $this->assertNotEquals(2001, $this->project->workingPapers()->where('index_code', 'A-1')->value('tax_year'));
    }

    public function test_switching_to_missing_or_hidden_sheets_preserves_deep_link_behavior(): void
    {
        $page = $this->workspace()->call('switchSheet', 'U')->assertViewHas('showSheet', false)->assertSet('directSheet', true)
            ->call('openSheetPicker')->assertSet('selectedSheets', ['U'])->call('saveSheetSelection')
            ->call('openSheetPicker')->set('selectedSheets', [])->call('saveSheetSelection')->assertViewHas('listedSheets', []);
        $page->call('switchSheet', 'U')->assertViewHas('showSheet', true)->assertViewHas('listedSheets', [])
            ->call('switchSheet', '')->assertViewHas('showSheet', false)->assertSee('Belum ada lembar yang ditampilkan');
        $page->call('switchSheet', 'Z')->assertNotFound();
    }

    public function test_invalid_or_cancelled_selections_do_not_mutate_the_project_and_permissions_are_rechecked(): void
    {
        $page = $this->workspace()->call('openSheetPicker')->set('selectedSheets', ['B', 'Z'])->call('saveSheetSelection')
            ->assertHasErrors('selectedSheets.1')->set('selectedSheets', ['B', 'L'])->set('newSheetYear', '0')
            ->call('saveSheetSelection')->assertHasErrors('newSheetYear')->set('newSheetYear', '2023')->set('newSheetFramework', 'Invalid')
            ->call('saveSheetSelection')->assertHasErrors('newSheetFramework')->call('closeSheetPicker')->assertSet('initialSheets', null)
            ->assertViewHas('listedSheets', []);
        $this->assertSame(0, $this->project->workingPapers()->count());
        $page->call('openSheetPicker')->set('selectedSheets', ['D']);
        Project::withoutEvents(fn () => $this->project->update(['status' => 'completed']));
        $page->call('saveSheetSelection')->assertForbidden();
        $this->workspace()->assertDontSee('class="wp-sheet-add"', false)->call('openSheetPicker')->assertForbidden();
    }
}
