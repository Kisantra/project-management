<?php

namespace Tests\Feature\Projects;

use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\Sop;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProjectDepartmentAssignmentTest extends TestCase
{
    use DatabaseTransactions;

    private string $url;
    private Client $client;
    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();
        $this->url = URL::signedRoute('project-departments.show');
        $this->client = Client::withoutEvents(fn () => Client::forceCreate(['name' => 'Klien uji pembagian', 'status' => 'Active']));
        $this->department = Department::create(['name' => 'Departemen uji pembagian']);
    }

    private function project(string $name, array $attributes = []): Project
    {
        return Project::withoutEvents(fn () => Project::forceCreate($attributes + [
            'name' => $name, 'client_id' => $this->client->id, 'type' => 'single',
            'due_date' => '2027-01-01', 'status' => 'completed',
        ]));
    }

    private function change(Project $project, ?int $department): array
    {
        return ['id' => $project->id, 'original_department_id' => $project->department_id, 'department_id' => $department];
    }

    public function test_guest_sees_active_clients_projects_with_all_department_and_sop_states(): void
    {
        $sop = Sop::create(['name' => 'SOP uji departemen']);
        $assigned = $this->project('Proyek uji dengan SOP', ['sop_id' => $sop->id, 'department_id' => $this->department->id]);
        $unassigned = $this->project('Proyek uji tanpa SOP');
        $inactive = Client::withoutEvents(fn () => Client::forceCreate(['name' => 'Klien nonaktif uji', 'status' => 'Inactive']));
        $hidden = $this->project('Proyek uji tersembunyi', ['client_id' => $inactive->id]);

        $this->get($this->url)->assertOk()->assertViewHas('groups', function ($groups) use ($sop, $assigned, $unassigned, $hidden) {
            return $groups[$sop->id]->contains('id', $assigned->id) && $groups['']->contains('id', $unassigned->id)
                && ! $groups->collapse()->contains('id', $hidden->id);
        })->assertSeeText('Tanpa SOP')->assertSeeText($this->department->name)->assertSeeText('Apply');
        $this->assertNull($unassigned->fresh()->department_id);
        $this->assertGuest();
    }

    public function test_apply_assigns_moves_and_clears_ownership_and_can_be_retried(): void
    {
        $other = Department::create(['name' => 'Departemen tujuan uji']);
        $assign = $this->project('Uji penetapan');
        $move = $this->project('Uji pindah', ['department_id' => $this->department->id]);
        $clear = $this->project('Uji lepas', ['department_id' => $this->department->id]);
        $body = ['changes' => [$this->change($assign, $this->department->id), $this->change($move, $other->id), $this->change($clear, null)]];

        $this->patchJson($this->url, $body)->assertNoContent();
        $this->patchJson($this->url, $body)->assertNoContent();
        $this->assertEquals($this->department->id, $assign->fresh()->department_id);
        $this->assertEquals($other->id, $move->fresh()->department_id);
        $this->assertSame('completed', $move->fresh()->status);
        $this->assertNull($clear->fresh()->department_id);
        $this->assertSame(1, $move->activities()->where('event', 'department_changed')->count());
    }

    public function test_a_concurrent_edit_or_inactive_client_blocks_the_entire_batch(): void
    {
        $first = $this->project('Uji atomik');
        $second = $this->project('Uji bersamaan');
        $changes = [$this->change($first, $this->department->id), $this->change($second, $this->department->id)];
        $other = Department::create(['name' => 'Departemen pilihan rekan']);
        $second->updateQuietly(['department_id' => $other->id]);
        $this->patchJson($this->url, ['changes' => $changes])->assertConflict();
        $this->assertNull($first->fresh()->department_id);
        $this->assertEquals($other->id, $second->fresh()->department_id);

        $this->client->updateQuietly(['status' => 'Inactive']);
        $this->patchJson($this->url, ['changes' => [$changes[0]]])->assertConflict();
        $this->assertNull($first->fresh()->department_id);
    }

    public function test_only_valid_signed_requests_can_change_ownership(): void
    {
        $project = $this->project('Uji akses');
        $change = $this->change($project, $this->department->id);
        $unsigned = route('project-departments.show');
        $this->get($unsigned)->assertForbidden();
        $this->patchJson($unsigned, ['changes' => [$change]])->assertForbidden();
        $this->patchJson($this->url, ['changes' => [$change, $change]])->assertUnprocessable();
        $this->patchJson($this->url, ['changes' => [['id' => $project->id, 'original_department_id' => null]]])->assertUnprocessable();
        $this->patchJson($this->url, ['changes' => [$this->change($project, Department::max('id') + 1)]])->assertConflict();
        $this->assertNull($project->fresh()->department_id);
    }
}
