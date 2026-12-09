<?php

namespace Tests\Feature\Access;

use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\UserProject;

class DepartmentWorkspaceAuditTest extends AccessTestCase
{
    public function test_colleagues_see_the_department_even_without_a_team_assignment(): void
    {
        $tax = Department::where('workspace_key', 'tax_audit')->sole();
        $finance = Department::where('workspace_key', 'tax_compliance')->sole();
        $staff = $this->makeUser('staff');
        $this->enterFixtureWorkspace($staff, $tax);
        $client = Client::withoutEvents(fn () => Client::forceCreate(['name' => 'Klien bersama', 'status' => 'Active']));
        $own = $this->project($client, $tax);
        $other = $this->project($client, $finance);
        $unassigned = $this->project($client);
        UserProject::create(['user_id' => $staff->id, 'project_id' => $other->id]);

        $visible = fn ($user) => Project::inStaffWorkspace($user)
            ->whereKey([$own->id, $other->id, $unassigned->id])->orderBy('id')->pluck('id')->all();

        $this->assertSame([$own->id], $visible($staff));
        $this->assertSame([], $visible($this->makeUser('staff')));
        $this->assertSame([], $visible(null));
        $admin = $this->makeUser('super-admin');
        $this->enterFixtureWorkspace($admin, $tax);
        $this->assertSame([$own->id], $visible($admin));

        $portal = $this->makeUser('client');
        $portal->update(['department_id' => $tax->id]);
        $this->assertSame([], $visible($portal));
        $this->enterFixtureWorkspace($staff, $finance);
        $this->assertSame([$other->id], $visible($staff));
        $staff->update(['status' => 'inactive']);
        $this->assertSame([], $visible($staff));
    }

    public function test_admin_can_identify_records_and_preview_scope_without_reassigning_them(): void
    {
        $tax = Department::where('workspace_key', 'tax_audit')->sole();
        $finance = Department::where('workspace_key', 'tax_compliance')->sole();
        $staff = $this->makeUser('staff');
        $this->enterFixtureWorkspace($staff, $tax);
        $client = Client::withoutEvents(fn () => Client::forceCreate(['name' => 'Klien inventaris', 'status' => 'Active']));
        $own = $this->project($client, $tax);
        $other = $this->project($client, $finance);
        $unassigned = $this->project($client);
        $unmappedUser = $this->makeUser('staff');
        UserProject::create(['user_id' => $staff->id, 'project_id' => $other->id]);

        $this->artisan('workspace:audit', ['--details' => true])
            ->expectsOutputToContain($unassigned->name)
            ->expectsOutputToContain($unmappedUser->name)
            ->expectsOutputToContain($other->name)
            ->assertSuccessful();
        $this->artisan('workspace:audit', ['--user' => (string) $staff->id, '--details' => true])
            ->expectsOutputToContain($own->name)->doesntExpectOutputToContain($other->name)
            ->doesntExpectOutputToContain($unassigned->name)->assertSuccessful();
        $this->artisan('workspace:audit', ['--user' => 'tidak-valid'])->assertFailed();
        $this->assertNull($unassigned->fresh()->department_id);
        $this->assertNull($unmappedUser->fresh()->department_id);
    }

    private function project(Client $client, ?Department $department = null): Project
    {
        return Project::withoutEvents(fn () => Project::forceCreate([
            'name' => 'Proyek audit '.uniqid(),
            'client_id' => $client->id,
            'department_id' => $department?->id,
            'status' => 'draft',
            'due_date' => today()->addWeek(),
        ]));
    }
}
