<?php

namespace Tests\Feature\Access;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Livewire\Projects\ProjectListClickup;
use App\Livewire\Projects\Modals\DocumentModal;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

class DepartmentProjectAccessTest extends AccessTestCase
{
    private function colleague(Department $department, string $paths = 'projects*'): User
    {
        $role = $this->makeRoleWith(uniqid('department-'), [uniqid('project-') => $paths]);
        $user = $this->makeUser($role->name);
        $user->update(['department_id' => $department->id]);

        $this->enterFixtureWorkspace($user, $department);

        return $user;
    }

    private function project(Department $department): Project
    {
        $client = Client::withoutEvents(fn () => Client::forceCreate(['name' => 'Client '.$department->name, 'status' => 'Active']));

        return Project::withoutEvents(fn () => Project::forceCreate([
            'name' => 'Workspace '.$department->name, 'client_id' => $client->id, 'department_id' => $department->id,
            'status' => 'analysis', 'type' => 'single', 'priority' => 'normal', 'due_date' => today()->addWeek(),
        ]));
    }

    public static function departmentPairs(): array
    {
        return [['tax_audit', 'tax_compliance'], ['tax_compliance', 'tax_audit']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('departmentPairs')]
    public function test_departments_see_their_own_projects_even_with_an_opposite_assignment(string $home, string $away): void
    {
        $department = Department::where('workspace_key', $home)->sole();
        $own = $this->project($department);
        $other = $this->project(Department::where('workspace_key', $away)->sole());
        $user = $this->colleague($department);
        $other->userProject()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $this->get('/projects')->assertOk()->assertSee($own->name)->assertDontSee($other->name);
        $list = Livewire::test(ProjectListClickup::class)->set('search', 'Workspace')
            ->assertSee($own->name)->assertDontSee($other->name)->call('loadFilterOptions');
        $this->assertEquals([$own->client_id], $list->instance()->clientOptions->modelKeys());
        $this->assertSame(1, $list->instance()->sopFacets['total']);
        $list->set('departmentFilter', (string) $other->department_id)->assertDontSee($own->name)->assertDontSee($other->name);
        $list->set('departmentFilter', '');
        $list->call('switchView', 'kanban')->assertSee($own->name)->assertDontSee($other->name);
        $this->assertSame('1', ProjectResource::getNavigationBadge());
        $this->assertEquals([$department->name], collect(ProjectResource::getNavigationItems()[0]->getChildItems())->map->getLabel()->all());
        $this->assertSame([$own->name], ProjectResource::getGlobalSearchResults('Workspace')->pluck('title')->all());
        $list->call('openProjectView', $other->id);
        $this->assertNull($list->instance()->viewingProject);
        $this->get("/projects/{$own->id}")->assertOk()->assertSee($own->name)->assertDontSee($other->name);
        $this->get("/projects/{$own->id}/edit")->assertOk();
        foreach (['', '/edit', '/activity'] as $suffix) {
            $this->get("/projects/{$other->id}{$suffix}")->assertNotFound();
        }
        $list->call('updatePriority', $other->id, 'urgent')->assertNotFound();
        $this->assertSame('normal', $other->fresh()->priority);
    }

    public function test_only_the_selected_membership_exposes_projects_even_for_a_pic(): void
    {
        $finance = Department::create(['name' => 'Finance pengujian']);
        $audit = Department::where('workspace_key', 'tax_audit')->sole();
        $own = $this->project($finance);
        $other = $this->project($audit);
        $staff = $this->colleague($finance);
        $other->updateQuietly(['pic_id' => $staff->id]);
        $this->actingAs($staff);
        $this->get("/projects/{$own->id}")->assertOk();
        $this->get("/projects/{$other->id}")->assertNotFound();
        $workspace = $this->workspaceFixture($audit);
        $this->post(route('workspace.switch', $workspace))->assertNotFound();
        $workspace->members()->attach($staff);
        $this->post(route('workspace.switch', $workspace))->assertRedirect('/');
        $this->get("/projects/{$own->id}")->assertNotFound();
        $this->get("/projects/{$other->id}")->assertOk();
        $this->assertEquals($finance->id, $staff->fresh()->department_id);
    }

    public function test_linked_tasks_client_communications_and_steps_follow_project_visibility(): void
    {
        $staff = $this->colleague(Department::create(['name' => 'Finance tugas']));
        $shared = $this->project(Department::create(['name' => 'HR tugas']));
        $this->enterFixtureWorkspace($staff, $shared->department);
        $protected = $this->project(Department::where('workspace_key', 'tax_compliance')->sole());
        $this->actingAs($staff);

        foreach ([$shared, $protected] as $project) {
            $task = \App\Models\DailyTask::withoutEvents(fn () => \App\Models\DailyTask::create([
                'title' => 'Tugas '.$project->name, 'project_id' => $project->id, 'created_by' => $staff->id,
                'task_date' => today(), 'priority' => 'normal', 'status' => 'pending',
            ]));
            $comm = \App\Models\ClientCommunication::withoutEvents(fn () => \App\Models\ClientCommunication::create([
                'title' => 'Rapat '.$project->name, 'client_id' => $project->client_id,
                'user_id' => $staff->id, 'project_id' => $project->id, 'communication_date' => today(), 'type' => 'meeting',
            ]));
            $step = $project->steps()->create(['name' => 'Proses', 'order' => 1]);
            $allowed = $project->is($shared);
            $this->assertSame($allowed, \App\Models\DailyTask::inProjectWorkspace($staff)->whereKey($task->id)->exists());
            $this->assertSame($allowed, $project->client->communications()->inProjectWorkspace($staff)->whereKey($comm->id)->exists());
            $this->assertSame($allowed, \App\Filament\Resources\ProjectStepResource::getEloquentQuery()->whereKey($step->id)->exists());
        }
    }

    public function test_api_profiles_and_activity_only_include_the_callers_readable_projects(): void
    {
        $general = Department::create(['name' => 'Umum API']);
        $shared = $this->project($general);
        $alsoGeneral = $this->project($general);
        $restricted = $this->project(Department::where('workspace_key', 'tax_audit')->sole());
        $staff = $this->colleague($general, "projects/{$shared->id},projects/{$restricted->id}");
        foreach ([$shared, $alsoGeneral, $restricted] as $project) {
            $project->userProject()->create(['user_id' => $staff->id]);
            $events[$project->id] = activity()->causedBy($staff)->performedOn($project)->log("Proyek {$project->id}");
        }

        foreach (['projects', 'users', 'activities'] as $path) {
            $this->get("/api/v1/$path")->assertUnauthorized();
        }
        $this->withToken($staff->createToken('Verifikasi ruang kerja')->plainTextToken);
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $shared->id);
        $this->getJson("/api/v1/projects/{$shared->id}")->assertOk();
        $this->getJson("/api/v1/projects/{$restricted->id}")->assertNotFound();
        $this->getJson("/api/v1/projects/{$alsoGeneral->id}")->assertNotFound();
        $direct = $this->getJson("/api/v1/users/{$staff->id}")->assertOk()->json('data');
        $directory = $this->getJson('/api/v1/users')->assertOk()->collect('data')->firstWhere('id', $staff->id);
        foreach ([$direct, $directory] as $profile) {
            $this->assertSame([$shared->id], array_column($profile['projects'], 'id'));
            $this->assertSame(1, $profile['statistics']['total_projects']);
            $this->assertCount(1, $profile['recent_activities']);
        }
        $this->getJson('/api/v1/activities')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $events[$shared->id]->id);
        $this->getJson('/api/v1/activities/'.$events[$restricted->id]->id)->assertNotFound();
        $this->getJson('/api/v1/activities/'.$events[$shared->id]->id)->assertOk();
    }

    public function test_confirming_project_deletion_keeps_the_audit_subject_without_a_dangling_project_link(): void
    {
        $department = Department::where('workspace_key', 'tax_audit')->sole();
        $staff = $this->colleague($department);
        $this->actingAs($staff);
        $project = $this->project($department);
        $project->update(['status' => 'in_progress']);
        $prior = UserActivity::where('action', 'project_status_changed')->where('project_id', $project->id)->sole();

        Livewire::test(ProjectListClickup::class)
            ->mountAction('deleteProject', ['project' => $project->id])
            ->assertSee('Ya, Hapus')
            ->callMountedAction()
            ->assertHasNoErrors()
            ->assertDontSee($project->name);

        $this->assertModelMissing($project);
        $this->assertNull($prior->refresh()->project_id);
        $deletion = $project->userActivities()->where('action', 'project_deleted')->sole();
        $this->assertNull($deletion->project_id);
        $this->assertEquals($project->client_id, $deletion->client_id);
        $this->assertEquals($staff->id, $deletion->user_id);
        $this->assertSame("Proyek '{$project->name}' telah dihapus oleh {$staff->name}", $deletion->description);
        $this->assertFalse(UserActivity::visibleTo($staff)->whereKey($deletion)->exists());
    }

    public function test_project_list_rolls_back_deletion_if_the_activity_cannot_be_written(): void
    {
        $department = Department::where('workspace_key', 'tax_audit')->sole();
        $this->actingAs($this->colleague($department));
        $project = $this->project($department);
        $this->withoutExceptionHandling();
        Event::listen('eloquent.creating: '.UserActivity::class, function (UserActivity $activity) {
            if ($activity->action === 'project_deleted') {
                throw new \RuntimeException('Activity unavailable');
            }
        });

        try {
            Livewire::test(ProjectListClickup::class)
                ->callAction('deleteProject', arguments: ['project' => $project->id]);
            $this->fail('Expected the audit failure to reach the caller.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Activity unavailable', $e->getMessage());
        }

        $this->assertModelExists($project);
        $this->assertFalse($project->userActivities()->where('action', 'project_deleted')->exists());
    }

    public function test_read_only_view_leaves_document_status_untouched_and_cannot_modify_project(): void
    {
        $department = Department::create(['name' => 'Pajak baca']);
        $user = $this->colleague($department, 'projects/*');
        $this->actingAs($user);
        $project = $this->project($department);
        $step = $project->steps()->create(['name' => 'Periksa', 'order' => 1]);
        $document = $step->requiredDocuments()->create(['name' => 'Bukti', 'status' => 'pending_review']);

        $this->get("/projects/{$project->id}")->assertOk();
        $this->assertSame('pending_review', $document->fresh()->status);
        $this->assertFalse(ProjectResource::canEdit($project));
        Livewire::test(ProjectListClickup::class)->call('updatePriority', $project->id, 'urgent')->assertForbidden();
        $this->assertSame('normal', $project->fresh()->priority);
        Livewire::test(ProjectListClickup::class)
            ->mountAction('deleteProject', ['project' => $project->id])
            ->call('callMountedAction')->assertForbidden();
        $this->assertModelExists($project);
    }

    public function test_staff_project_forms_keep_the_owner_and_super_admin_can_transfer_it(): void
    {
        $home = Department::create(['name' => 'Pajak form']);
        $away = Department::create(['name' => 'Keuangan form']);
        $actor = $this->colleague($home);
        $this->actingAs($actor);
        $client = $this->project($home)->client;
        $actor->userClients()->create(['client_id' => $client->id]);
        Livewire::test(CreateProject::class)->set('data.name', 'Hasil pembuatan')->set('data.client_id', $client->id)
            ->set('data.department_id', $away->id)->set('data.type', 'single')
            ->set('data.due_date', today()->addWeek()->toDateString())
            ->call('create')->assertHasNoFormErrors();
        $project = Project::whereName('Hasil pembuatan')->sole();
        $this->assertEquals($home->id, $project->department_id);

        Livewire::test(EditProject::class, ['record' => $project->id])->set('data.name', 'Hasil edit')
            ->set('data.department_id', $away->id)->call('save')->assertHasNoFormErrors();
        $this->assertSame('Hasil edit', $project->fresh()->name);
        $this->assertEquals($home->id, $project->fresh()->department_id);
        Livewire::test(ProjectListClickup::class)->call('updateProjectDepartment', $project->id, $away->id)->assertForbidden();

        $admin = $this->makeUser('super-admin');
        $this->enterFixtureWorkspace($admin, $home);
        $this->actingAs($admin);
        Livewire::test(ProjectListClickup::class)->call('updateProjectDepartment', $project->id, $away->id);
        $this->assertEquals($away->id, $project->fresh()->department_id);
    }

    public function test_checklist_preview_stays_with_the_selected_project_and_read_access_cannot_approve(): void
    {
        $home = Department::create(['name' => 'Berkas']);
        $own = $this->project($home);
        $other = $this->project(Department::create(['name' => 'Lain']));
        $actor = $this->colleague($home, 'projects/*');
        $this->actingAs($actor);
        $docs = [];
        foreach ([$own, $other] as $project) {
            $step = $project->steps()->create(['name' => 'Checklist', 'order' => 1]);
            $docs[] = $step->requiredDocuments()->create(['name' => 'Dokumen '.$project->id, 'status' => 'draft']);
        }
        $submission = $docs[1]->submittedDocuments()->create(['user_id' => $actor->id, 'file_path' => 'berkas.pdf', 'status' => 'uploaded']);
        $list = Livewire::test(ProjectListClickup::class)->call('openProjectView', $own->id)
            ->call('openSubmittedDocumentPreview', $submission->id);
        $this->assertNull($list->instance()->previewingSubmittedDocument);
        Livewire::test(DocumentModal::class, ['document' => $docs[0]])->call('approveAllDocuments')->assertForbidden();
        $this->assertSame('draft', $docs[0]->fresh()->status);
    }

    public static function workspaceChanges(): array
    {
        return [['project'], ['user']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('workspaceChanges')]
    public function test_open_detail_rechecks_workspace_after_reassignment(string $moved): void
    {
        $own = Department::where('workspace_key', 'tax_audit')->sole();
        $other = Department::where('workspace_key', 'tax_compliance')->sole();
        $this->actingAs($this->colleague($own));
        $project = $this->project($own);
        $page = $this->get("/projects/{$project->id}")->assertOk();
        $html = new \DOMDocument();
        @$html->loadHTML($page->getContent());
        $snapshots = (new \DOMXPath($html))->query('//*[@*[name()="wire:snapshot"]]');
        foreach ($snapshots as $element) {
            $snapshot = $element->getAttribute('wire:snapshot');
            if (str_ends_with(json_decode($snapshot, true)['memo']['name'], '.view-project')) {
                break;
            }
        }
        $this->assertStringEndsWith('.view-project', json_decode($snapshot, true)['memo']['name']);
        if ($moved === 'project') {
            $project->update(['department_id' => $other->id]);
        } else {
            auth()->user()->workspaces()->detach();
        }

        $this->postJson('/livewire/update', ['components' => [[
            'snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]]], ['X-Livewire' => 'true'])->assertStatus($moved === 'project' ? 404 : 403);
    }
}
