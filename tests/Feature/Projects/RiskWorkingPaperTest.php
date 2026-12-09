<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\RiskPaper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RiskWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private WorkingPaper $source;

    private CaseIssue $point;

    private WorkingPaper $paper;

    private Testable $risk;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien X', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'name' => 'Proyek X', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->source = $this->project->workingPapers()->create(['index_code' => 'A-1', 'title' => 'Penjelasan', 'type' => 'explanation', 'tax_year' => 2023]);
        $this->point = CaseIssue::create(['project_id' => $this->project->id, 'number' => 1, 'title' => 'Biaya jasa', 'amount_type' => 'tax_base']);
        $this->source->explanations()->create(['case_issue_id' => $this->point->id]);
        $this->risk = $this->sheet('X')->assertSee('Buat lembar X-1')->call('createPaper')->assertSet('form.tax_year', 2023)
            ->call('saveRisk')->assertHasNoErrors()->assertSee('Belum ada risiko');
        $this->paper = $this->project->workingPapers()->where('index_code', 'X-1')->sole();
    }

    private function sheet(string $code): Testable
    {
        return Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => $code]);
    }

    public function test_linked_and_independent_risks_share_precise_totals_with_the_summary(): void
    {
        $this->risk->call('submit')->assertHasErrors('paper')
            ->call('editRisk')->set('form.case_issue_id', $this->point->id)->set('form.potential_principal', '1.250,50')
            ->set('form.potential_penalty', '15,75')->set('form.survival_chance', 'low')->set('form.recommendation', 'defend')
            ->call('saveRisk')->assertHasNoErrors()->assertSee('Rp1.266,25')->assertSee('Biaya jasa')->assertSee('A-1 · Poin 1')
            ->call('editRisk')->set('form.title', 'Tanpa sanksi')->set('form.potential_principal', '0')->set('form.potential_penalty', '0')
            ->call('saveRisk')->assertHasNoErrors()
            ->call('editRisk')->set('form.title', 'Potensi belum lengkap')->set('form.potential_principal', '900')
            ->call('saveRisk')->assertHasNoErrors()->assertSee('2 dari 3 risiko terhitung');
        $data = RiskPaper::contents($this->paper);
        $this->assertSame(['1266.25', '0.00', null], array_column($data['items'], 'exposure'));
        $this->assertSame('1250.50', $data['totals']['potential_principal']);
        $summary = $this->sheet('R')->call('createPaper')->call('saveSummary')->assertHasNoErrors()->assertSee('Rp1.266,25')->assertSee('Buka X-1');
        $id = $data['items'][0]['id'];
        $stale = $this->sheet('X')->call('editRisk', $id);
        $this->risk->call('setRiskChance', $id, 'high')->assertHasNoErrors();
        $stale->set('form.potential_penalty', '99')->call('saveRisk')->assertHasErrors('paper');
        $this->risk->call('editRisk', $id)->set('form.potential_penalty', '20,50')->call('saveRisk')->assertHasNoErrors();
        $summary->call('submit')->assertHasErrors('paper')->call('reloadPaper')->assertSee('Rp1.271')->call('submit')->assertHasNoErrors();
        $this->risk->call('editRisk', $id)->call('confirmRiskRemoval')->call('dismiss');
        $this->assertSame(3, $this->paper->riskItems()->count());
        $this->risk->call('editRisk', $id)->call('confirmRiskRemoval')->call('saveRisk')->assertHasNoErrors()->assertSee('1 dari 2 risiko terhitung');
        $this->sheet('R')->assertSee('Rp1.271')->assertSee('2 dari 3 risiko terhitung');
    }

    public function test_review_preserves_issue_titles_and_exposure_independently_of_later_revisions(): void
    {
        $this->sheet('A')->call('submit')->assertHasNoErrors();
        $this->point->update(['title' => 'Judul di draf lain']);
        $this->risk->call('editRisk')->set('form.case_issue_id', $this->point->id)->set('form.potential_principal', '50')
            ->set('form.potential_penalty', '0')->call('saveRisk')->assertHasNoErrors()->assertSee('Biaya jasa')->assertDontSee('Judul di draf lain')
            ->call('submit')->assertHasNoErrors()->assertDontSee('Tambah risiko');
        $revision = $this->paper->revisions()->sole();
        $this->assertSame('Biaya jasa', $revision->snapshot['items'][0]['title']);
        $this->assertSame('50.00', $revision->snapshot['totals']['exposure']);
        $id = $this->paper->riskItems()->sole()->id;
        $this->risk->call('review')->call('review')->call('revise')->assertHasNoErrors()
            ->call('editRisk', $id)->set('form.case_issue_id', null)->set('form.title', 'Sewa mandiri')
            ->set('form.potential_principal', '75')->call('saveRisk')->assertHasNoErrors()->assertSee('Rp75')->assertSee('Risiko mandiri')
            ->call('showRevision', $revision->id)->assertSee('Biaya jasa')->assertSee('Rp50')->assertDontSee('Sewa mandiri')
            ->call('setRiskChance', $id, 'medium')->assertForbidden();
    }

    public function test_validation_scopes_issue_references_and_prevents_invalid_assessments(): void
    {
        $this->risk->call('editRisk')->set('form.survival_chance', 'other')->set('form.recommendation', 'other')
            ->set('form.potential_principal', '-1')->set('form.potential_penalty', '1,001')->call('saveRisk')
            ->assertHasErrors(['form.title', 'form.potential_principal', 'form.potential_penalty', 'form.survival_chance', 'form.recommendation']);
        $foreign = $this->project->replicate();
        Project::withoutEvents(fn () => $foreign->save());
        $foreignIssue = CaseIssue::create(['project_id' => $foreign->id, 'number' => 1, 'title' => 'Isu asing', 'amount_type' => 'tax_base']);
        $this->risk->call('editRisk')->set('form.case_issue_id', $foreignIssue->id)
            ->call('saveRisk')->assertHasErrors('form.case_issue_id');
        $this->source->update(['tax_year' => 2022]);
        $this->risk->call('editRisk')->set('form.case_issue_id', $this->point->id)->call('saveRisk')->assertHasErrors('form.case_issue_id');
        $this->assertSame(0, $this->paper->riskItems()->count());
        $other = $foreign->workingPapers()->create(['type' => 'risk', 'index_code' => 'X-1', 'title' => 'X-1', 'tax_year' => 2023]);
        $otherItem = $other->riskItems()->create(['title' => 'Risiko lain']);
        $this->expectException(ModelNotFoundException::class);
        $this->risk->call('editRisk', $otherItem->id);
    }
}
