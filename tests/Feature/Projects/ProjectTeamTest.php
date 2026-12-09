<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectMember;
use App\Livewire\Projects\Components\ProjectPersonInCharge;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProjectTeamTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;
    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $department = Department::create(['name' => 'Tim uji']);
        $this->actor = User::factory()->create(['department_id' => $department->id]);
        $this->enterFixtureWorkspace($this->actor, $department);
        $this->actingAs($this->actor);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien uji tim', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'client_id' => $client->id, 'department_id' => $department->id, 'name' => 'Proyek uji tim', 'status' => 'analysis', 'type' => 'single', 'due_date' => today(),
        ]));
    }

    public function test_picker_adds_multiple_members_once_and_removal_is_scoped(): void
    {
        $this->actor->assignRole(Role::findOrCreate('super-admin', 'web'));
        [$a, $b] = User::factory()->count(2)->create(['status' => 'active', 'department_id' => $this->project->department_id]);
        $permission = Permission::create(['name' => 'team-read', 'guard_name' => 'web', 'http_path' => 'projects/*']);
        $this->enterFixtureWorkspace($a, $this->project->department);
        $this->enterFixtureWorkspace($b, $this->project->department);
        $a->givePermissionTo($permission);
        $b->givePermissionTo($permission);
        $page = Livewire::test(ProjectMember::class, ['project' => $this->project])->assertSee('Belum ada anggota tim')
            ->mountAction('addMembers')->assertSee($a->email)->assertSee($b->email)
            ->callMountedAction()->assertHasActionErrors(['user_ids' => 'required']);
        $page->setActionData(['user_ids' => [$a->id, $b->id]])->callMountedAction()
            ->assertHasNoActionErrors()->assertDispatched('refresh')->assertSee('2 anggota')->assertSee($b->email);

        // A second open modal can still submit the same selection after the first one saves.
        $page->callAction('addMembers', data: ['user_ids' => [$a->id]])->assertHasNoActionErrors();
        $this->assertSame(2, $this->project->userProject()->count());
        Notification::assertSentToTimes($a, DatabaseNotification::class, 1);
        Notification::assertSentToTimes($b, DatabaseNotification::class, 1);

        $page->mountAction('addMembers')->assertFormFieldExists('user_ids', 'mountedActionForm',
            fn ($field) => ! array_key_exists($a->id, $field->getOptions()))->call('unmountAction')
            ->callAction('removeMember', arguments: ['user' => $b->id])->assertSee('1 anggota')->assertDontSee($b->email);
        $this->assertFalse($this->project->userProject()->where('user_id', $b->id)->exists());
    }

    public function test_duplicate_assignments_show_once_and_task_comments_belong_to_their_author(): void
    {
        $member = User::factory()->create();
        foreach (['Tax Consultant', 'Supervisor'] as $role) {
            $this->project->userProject()->create(['user_id' => $member->id, 'role' => $role]);
        }
        $task = $this->project->steps()->create(['name' => 'Analisis', 'order' => 1])
            ->tasks()->create(['title' => 'Verifikasi']);
        $task->comments()->create(['user_id' => $member->id, 'content' => 'Sudah diperiksa.']);
        $task->comments()->create(['user_id' => $this->actor->id, 'content' => 'Terima kasih.']);

        Livewire::test(ProjectMember::class, ['project' => $this->project])
            ->assertSee('1 anggota')->assertSee($member->name)->assertSee('Tax Consultant')->assertSee('Supervisor')
            ->assertSee('1 komentar')->assertSee('Komentar terakhir');
    }

    public function test_picker_rechecks_eligibility_and_rejects_the_whole_invalid_batch(): void
    {
        $this->actor->assignRole(Role::findOrCreate('project-manager', 'web'));
        $this->actor->givePermissionTo(Permission::create(['name' => 'team-test-'.$this->project->id,
            'guard_name' => 'web', 'http_path' => 'projects/'.$this->project->id.'/edit']));
        $this->actor->userClients()->create(['client_id' => $this->project->client_id]);
        [$eligible, $inactive, $client, $outside] = User::factory()->count(4)->create(['status' => 'active']);
        foreach ([$eligible, $inactive, $client] as $member) {
            $member->userClients()->create(['client_id' => $this->project->client_id]);
        }
        $inactive->update(['status' => 'inactive']);
        $client->assignRole(Role::findOrCreate('client', 'web'));

        $page = Livewire::test(ProjectMember::class, ['project' => $this->project])->mountAction('addMembers')
            ->assertSee($eligible->email)->assertDontSee($inactive->email)->assertDontSee($client->email)->assertDontSee($outside->email)
            ->setActionData(['user_ids' => [$eligible->id, $outside->id]])->callMountedAction()->assertHasActionErrors(['user_ids']);
        $this->assertSame(0, $this->project->userProject()->count());
        $page->set('mountedActionsData.0.user_ids', [$eligible->id])->callMountedAction()->assertHasNoActionErrors()->assertSee('1 anggota');
    }

    public function test_staff_cannot_open_the_picker_or_remove_an_existing_member(): void
    {
        $this->actor->assignRole(Role::findOrCreate('staff', 'web'));
        $this->actor->givePermissionTo(Permission::create(['name' => 'team-staff-'.$this->project->id,
            'guard_name' => 'web', 'http_path' => 'projects/'.$this->project->id]));
        $this->project->userProject()->create(['user_id' => $this->actor->id]);
        Livewire::test(ProjectMember::class, ['project' => $this->project])->assertDontSee('Tambah anggota')
            ->assertActionHidden('addMembers')->assertActionHidden('removeMember')
            ->call('mountAction', 'removeMember', ['user' => $this->actor->id])->assertActionNotMounted('removeMember');
        $this->assertSame(1, $this->project->userProject()->count());
    }

    public function test_pic_picker_only_commits_a_confirmed_choice_from_the_client(): void
    {
        $this->actor->assignRole(Role::findOrCreate('super-admin', 'web'));
        [$eligible, $other] = User::factory()->count(2)->create(['department_id' => $this->project->department_id]);
        $this->enterFixtureWorkspace($eligible, $this->project->department);
        $eligible->givePermissionTo(Permission::create(['name' => 'pic-read', 'guard_name' => 'web', 'http_path' => 'projects/*']));
        $eligible->userClients()->create(['client_id' => $this->project->client_id]);
        $picker = Livewire::test(ProjectPersonInCharge::class, ['project' => $this->project])
            ->call('openChangePicModal')->assertActionMounted('choosePic')->assertSee($eligible->email)->assertDontSee($other->email)
            ->setActionData(['pic_id' => $eligible->id])->call('closeChangePicModal');
        $this->assertNull($this->project->fresh()->pic_id);

        $picker->callAction('choosePic', ['pic_id' => $other->id])->assertHasActionErrors(['pic_id' => 'in'])
            ->setActionData(['pic_id' => $eligible->id])->callMountedAction()->assertHasNoActionErrors();
        $this->assertEquals($eligible->id, $this->project->fresh()->pic_id);
        $picker->callAction('choosePic', ['pic_id' => $eligible->id])->assertHasNoActionErrors();
        Notification::assertSentToTimes($eligible, DatabaseNotification::class, 1);

        $picker->callAction('clearPic')->assertDispatched('refresh');
        $this->assertNull($this->project->fresh()->pic_id);
    }
}
