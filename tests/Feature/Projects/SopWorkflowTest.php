<?php

namespace Tests\Feature\Projects;

use App\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Filament\Resources\SopResource\Pages\CreateSop;
use App\Filament\Resources\SopResource\Pages\EditSop;
use App\Filament\Resources\SopResource\Pages\ListSops;
use App\Models\Client;
use App\Models\Project;
use App\Models\Sop;
use App\Models\User;
use App\Models\UserClient;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SopWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->actingAs($user);
    }

    public function test_sop_can_be_created_previewed_and_edited_with_nested_items(): void
    {
        $name = 'Prosedur uji '.uniqid();
        Livewire::test(CreateSop::class)->fillForm(['name' => $name, 'steps' => [
            ['name' => 'Periksa permintaan', 'tasks' => [['title' => 'Cek nilai']], 'requiredDocuments' => [['name' => 'Bukti setor']]],
            ['name' => 'Finalisasi', 'tasks' => [], 'requiredDocuments' => []],
        ]])->call('create')->assertHasNoFormErrors();
        $sop = Sop::whereName($name)->firstOrFail();
        $this->assertEquals(['Periksa permintaan', 'Finalisasi'], $sop->steps->pluck('name')->all());
        Livewire::test(ListSops::class)->searchTable($name)->assertCanSeeTableRecords([$sop])
            ->mountTableAction('preview', $sop)->assertSee('Cek nilai')->assertSee('Bukti setor')->assertSee('Buat proyek dari SOP');
        Livewire::test(EditSop::class, ['record' => $sop->id])->set('data.name', $name.' final')->call('save')->assertHasNoFormErrors();
        $this->assertSame('Bukti setor', $sop->fresh()->steps->first()->requiredDocuments->sole()->name);
    }

    public function test_selected_sheets_are_initialized_in_the_project_and_sop_edits_do_not_rewrite_project_work(): void
    {
        $name = 'SOP kertas kerja '.uniqid();
        $editor = Livewire::test(CreateSop::class)->fillForm(['name' => $name])
            ->set('data.working_paper_codes', ['R', 'X', 'A', 'T', 'L', 'D'])
            ->set('data.working_paper_framework', 'SAK EMKM');
        $editor->call('create')->assertHasNoFormErrors();
        $sop = Sop::whereName($name)->firstOrFail();
        Livewire::test(ListSops::class)->searchTable($name)->mountTableAction('preview', $sop)
            ->assertSee('Kertas kerja bawaan')->assertSee('SAK EMKM');

        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien lembar kerja', 'status' => 'Active']));
        $create = Livewire::withQueryParams(['sop' => (string) $sop->id])->test(CreateProject::class)
            ->assertSet('data.sop_id', $sop->id)->assertSee('Tahun pajak kertas kerja')
            ->set('data.client_id', $client->id)->set('data.name', $name)->set('data.type', 'single')
            ->set('data.due_date', now()->addWeek()->toDateString())->set('data.working_paper_year', 2200);
        $create->call('create')->assertHasFormErrors(['working_paper_year']);
        $create->set('data.working_paper_year', 2023)->call('create')->assertHasNoFormErrors();
        $project = Project::whereName($name)->sole();
        $papers = $project->workingPapers()->get()->keyBy('index_code');
        $this->assertCount(6, $papers);
        $this->assertEquals([2023], $papers->pluck('tax_year')->unique()->values()->all());
        $this->assertSame('SAK EMKM', $papers['L-1']->content['framework']);
        $this->assertSame(13, $papers['L-1']->gridRows()->where('section', 'program')->count());
        $this->assertEquals(2023, $papers['D-1']->requestGroup->year);
        $this->assertEquals(['explanation' => $papers['A-1']->id, 'response' => $papers['T-1']->id, 'risk' => $papers['X-1']->id], $papers['R-1']->content['sources']);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $project])
            ->assertViewHas('listedSheets', ['A', 'D', 'L', 'R', 'T', 'X']);

        $papers['A-1']->forceFill(['objective' => 'Analisis proyek', 'is_listed' => false])->save();
        Livewire::test(EditSop::class, ['record' => $sop->id])->set('data.working_paper_codes', ['B'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertNull($sop->fresh()->working_paper_framework);
        $page = Livewire::test(EditProject::class, ['record' => $project->id])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($project->workingPapers()->where('type', 'evidence_index')->exists());

        $other = Sop::create(['name' => $name.' baru', 'working_paper_codes' => ['A', 'B', 'D']]);
        $page->set('data.sop_id', $other->id)->set('data.working_paper_year', 2025)->call('save')->assertHasNoFormErrors();
        $this->assertEquals(2025, $project->workingPapers()->where('index_code', 'B')->sole()->tax_year);
        $this->assertEquals(2023, $papers['A-1']->fresh()->tax_year);
        $this->assertSame('Analisis proyek', $papers['A-1']->fresh()->objective);
        $this->assertFalse($papers['A-1']->fresh()->is_listed);
        $this->assertSame(7, $project->workingPapers()->count());
        $this->assertSame(1, $papers['D-1']->requestGroup()->count());
    }

    public function test_sop_rejects_unknown_sheets_and_requires_a_framework_only_for_l(): void
    {
        $name = 'Validasi lembar SOP '.uniqid();
        $form = Livewire::test(CreateSop::class)->fillForm(['name' => $name])
            ->set('data.working_paper_codes', ['Z'])->call('create')->assertHasErrors('data.working_paper_codes.0');
        $form->set('data.working_paper_codes', ['L'])->call('create')->assertHasFormErrors(['working_paper_framework']);
        $form->set('data.working_paper_codes', [])->call('create')->assertHasNoFormErrors();
        $this->assertSame([], Sop::whereName($name)->sole()->workingPaperDefinitions());
    }

    public function test_usage_tabs_and_project_status_filter_return_matching_templates(): void
    {
        $prefix = 'Pengujian filter '.uniqid();
        $used = Sop::create(['name' => $prefix.' satu']);
        $unused = Sop::create(['name' => $prefix.' dua']);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien filter', 'status' => 'Active']));
        Project::withoutEvents(fn () => Project::create(['client_id' => $client->id, 'name' => 'Proyek terakhir',
            'sop_id' => $used->id, 'type' => 'single', 'status' => 'analysis', 'due_date' => today()->addWeek()]));

        Livewire::test(ListSops::class)->searchTable($prefix)->assertCanSeeTableRecords([$used, $unused])
            ->set('activeTab', 'tersedia')->assertCanSeeTableRecords([$unused])->assertCanNotSeeTableRecords([$used])
            ->set('activeTab', 'digunakan')->assertSee('Proyek terakhir')->assertCanNotSeeTableRecords([$unused])
            ->set('activeTab', 'semua')->filterTable('project_status', ['analysis'])
            ->assertCanSeeTableRecords([$used])->assertCanNotSeeTableRecords([$unused]);
    }

    public function test_project_uses_template_and_edit_preserves_existing_checklist_until_replaced(): void
    {
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien alur SOP', 'status' => 'Active']));
        $actor = auth()->user();
        UserClient::create(['client_id' => $client->id, 'user_id' => $actor->id]);
        $sop = Sop::create(['name' => 'Template proyek '.uniqid()]);
        $step = $sop->steps()->create(['name' => 'Minta dokumen', 'order' => 1]);
        $step->tasks()->create(['title' => 'Hubungi klien']);
        $step->requiredDocuments()->create(['name' => 'Invoice']);
        $name = 'Proyek uji '.uniqid();
        Livewire::test(CreateProject::class)->set('data.client_id', $client->id)->set('data.name', $name)
            ->set('data.type', 'single')->set('data.due_date', today()->addWeek()->toDateString())
            ->set('data.sop_id', $sop->id)->assertSet('data.steps.0.name', 'Minta dokumen')
            ->set('data.userProject', [['user_id' => $actor->id]])->call('create')->assertHasNoFormErrors();
        $project = Project::whereName($name)->firstOrFail();
        $this->assertEquals($sop->id, $project->sop_id);
        $this->assertEquals(1, $project->userProject()->where('user_id', $actor->id)->count());
        $original = $project->steps()->sole();
        $this->assertSame('Invoice', $original->requiredDocuments()->sole()->name);
        $task = $original->tasks()->sole();
        $task->update(['status' => 'completed']);

        $other = Sop::create(['name' => 'Template lanjutan '.uniqid()]);
        $other->steps()->create(['name' => 'Verifikasi akhir', 'order' => 1]);
        $page = Livewire::test(EditProject::class, ['record' => $project->id])->set('data.sop_id', $other->id)
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('completed', $task->fresh()->status);
        $this->assertEquals($original->id, $project->fresh()->steps()->sole()->id);
        $page->call('mountFormComponentAction', 'data.sop_id', 'replaceChecklist')
            ->call('callMountedFormComponentAction')->call('save')->assertHasNoFormErrors();
        $this->assertSame('Verifikasi akhir', $project->fresh()->steps()->sole()->name);
    }
}
