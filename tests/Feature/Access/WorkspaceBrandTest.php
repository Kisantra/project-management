<?php

namespace Tests\Feature\Access;

use App\Filament\Resources\WorkspaceResource\Pages\ManageWorkspaces;
use App\Models\Department;
use App\Models\Project;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class WorkspaceBrandTest extends AccessTestCase
{
    public function test_sidebar_identifies_selected_workspace_and_keeps_portal_branding(): void
    {
        $brand = fn () => Filament::getPanel('admin')->getBrandLogo()->toHtml();
        $visibleText = fn (string $html) => \Illuminate\Support\Str::squish(html_entity_decode(strip_tags($html)));
        $this->assertSame('Project Management Kisantra', $visibleText($brand()));
        $staff = $this->makeUser('staff');
        $this->actingAs($staff);
        $this->assertSame('Project Management Belum ditetapkan', $visibleText($brand()));
        foreach (['tax_audit', 'tax_compliance'] as $key) {
            $department = Department::where('workspace_key', $key)->sole();
            $workspace = $this->enterFixtureWorkspace($staff, $department);
            $this->assertSame('Project Management '.$workspace->name, $visibleText($brand()));
        }
        $portal = Filament::getPanel('klien')->getBrandLogo()->toHtml();
        $this->assertSame('Portal Klien Kisantra', $visibleText($portal));
    }

    public function test_staff_switch_from_the_brand_when_they_belong_to_multiple_workspaces(): void
    {
        $staff = $this->makeUser('staff');
        $first = $this->enterFixtureWorkspace($staff);
        $this->actingAs($staff);
        $this->get('/')->assertOk()->assertSee('kis-workspace-trigger', false)
            ->assertSee('workspace-members-'.$first->id, false)->assertDontSee(route('workspace.switch', $first), false);

        $second = $this->enterFixtureWorkspace($staff, Department::where('workspace_key', 'tax_audit')->sole());
        $html = $this->get('/')->assertOk()->getContent();
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $this->assertCount(1, $xpath->query('//header//button[contains(@class,"kis-workspace-trigger") and not(ancestor::a)]'));
        $this->assertCount(1, $xpath->query('//button[contains(@class,"kis-workspace-trigger")]'));
        $this->assertEquals($second->name, $xpath->evaluate('string(//header//button[@aria-current="true"]/@aria-label)'));
        $this->assertEquals($second->members()->count().' anggota', $xpath->evaluate('string(//*[@id="workspace-members-'.$second->id.'"])'));
        $this->assertEquals('TA', trim($xpath->evaluate('string(//header//button[@aria-current="true"]/span[@aria-hidden="true"])')));
        $this->assertSame(route('workspace.switch', $first), $xpath->evaluate('string(//header//button[@formaction]/@formaction)'));
        $this->assertCount(0, $xpath->query('//header//a[contains(@href,"/workspaces")]'));
    }

    public function test_admin_uploads_a_profile_and_its_photo_follows_workspace_access(): void
    {
        $disk = Storage::fake(Workspace::AVATAR_DISK);
        $manager = $this->makeUser('admin');
        $staff = $this->makeUser('staff');
        $dept = Department::create(['name' => 'Tim foto']);
        $this->actingAs($manager);
        $photo = UploadedFile::fake()->image('tim.png', 40, 40);
        Livewire::test(ManageWorkspaces::class)->mountAction('create')
            ->setActionData(['department_id' => $dept->id, 'name' => 'Tim Foto', 'members' => [$staff->id]])
            ->set('mountedActionsData.0.avatar_path', $photo)->callMountedAction()->assertHasNoActionErrors();
        $workspace = Workspace::where('department_id', $dept->id)->sole();
        $disk->assertExists($workspace->avatar_path);
        $url = route('workspace.avatar', $workspace->avatar_path);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($staff)->get($url)->assertOk();
        $this->actingAs($this->makeUser('staff'))->get($url)->assertNotFound();

        $this->actingAs($manager);
        Livewire::test(ManageWorkspaces::class)->callTableAction('edit', $workspace, ['name' => 'Tim Baru'])
            ->assertHasNoTableActionErrors();
        $this->assertSame($workspace->avatar_path, $workspace->fresh()->avatar_path);
        Livewire::test(ManageWorkspaces::class)->mountTableAction('edit', $workspace)
            ->set('mountedTableActionsData.0.avatar_path', [])
            ->set('mountedTableActionsData.0.avatar_path', UploadedFile::fake()->image('baru.jpg'))
            ->callMountedTableAction()->assertHasNoTableActionErrors();
        $workspace->refresh();
        $disk->assertExists($workspace->avatar_path);
        $this->get($url)->assertNotFound();
        $url = route('workspace.avatar', $workspace->avatar_path);
        Livewire::test(ManageWorkspaces::class)->callTableAction('edit', $workspace, ['avatar_path' => []])
            ->assertHasNoTableActionErrors();
        $this->assertNull($workspace->fresh()->avatar_path);
        $this->get($url)->assertNotFound();
    }

    public function test_workspace_photo_rejects_an_unrelated_stored_path_and_non_image_upload(): void
    {
        Storage::fake(Workspace::AVATAR_DISK);
        $this->actingAs($this->makeUser('admin'));
        $workspace = $this->workspaceFixture();
        Livewire::test(ManageWorkspaces::class)->callTableAction('edit', $workspace, [
            'avatar_path' => ['other' => str_repeat('a', 40).'.png'],
        ])->assertHasTableActionErrors(['avatar_path']);
        Livewire::test(ManageWorkspaces::class)->mountTableAction('edit', $workspace)
            ->set('mountedTableActionsData.0.avatar_path', UploadedFile::fake()->create('catatan.pdf', 1, 'application/pdf'))
            ->callMountedTableAction()->assertHasTableActionErrors(['avatar_path']);
        $this->assertNull($workspace->fresh()->avatar_path);
    }

    public static function administrators(): array
    {
        return [['admin'], ['super-admin']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('administrators')]
    public function test_manager_can_create_edit_and_delete_workspaces_without_deleting_departments_or_projects(string $role): void
    {
        $this->actingAs($this->makeUser($role));
        $user = $this->makeUser('staff');
        $department = Department::create(['name' => 'Tim audit contoh']);
        $this->get('/workspaces')->assertOk()->assertSee('Buat workspace');
        $page = Livewire::test(ManageWorkspaces::class);
        $data = ['name' => 'Tim Pemeriksaan', 'department_id' => $department->id, 'members' => [$user->id], 'hidden_menus' => ['kalender']];
        $page->callAction('create', $data)->assertHasNoActionErrors();
        $workspace = Workspace::where('department_id', $department->id)->sole();
        $this->assertTrue($workspace->members()->whereKey($user->id)->exists());
        $this->assertEquals(['kalender'], $workspace->hidden_menus);
        $page = Livewire::test(ManageWorkspaces::class);
        $page->callAction('create', $data)->assertHasActionErrors(['department_id']);
        $page->unmountAction();
        $page->callTableAction('edit', $workspace, ['name' => 'Pemeriksaan & Pajak', 'members' => [], 'hidden_menus' => []])
            ->assertHasNoTableActionErrors();
        $this->assertEquals('Pemeriksaan & Pajak', $workspace->fresh()->name);
        $this->assertCount(0, $workspace->members);
        $project = Project::withoutEvents(fn () => Project::create(['department_id' => $department->id,
            'name' => 'Proyek tersimpan', 'client_id' => \App\Models\Client::withoutEvents(fn () => \App\Models\Client::create(['name'=>'Perusahaan', 'status'=>'Active']))->id,
            'status'=>'draft', 'due_date' => today()]));
        Livewire::test(ManageWorkspaces::class)->callTableAction('delete', $workspace);
        $this->assertNull($workspace->fresh());
        $this->assertEquals($department->id, $project->fresh()->department_id);
    }

    public function test_portal_accounts_cannot_be_added_as_members(): void
    {
        $this->actingAs($this->makeUser('admin'));
        $portal = $this->makeUser('client');
        $department = Department::create(['name' => 'Departemen internal']);
        Livewire::test(ManageWorkspaces::class)->callAction('create', [
            'name' => 'Internal', 'department_id' => $department->id, 'members' => [$portal->id],
        ])->assertHasActionErrors(['members.0']);
        $this->assertFalse(Workspace::where('department_id', $department->id)->exists());
    }

    public function test_revoking_the_last_membership_blocks_workspace_menus_even_with_role_permission(): void
    {
        $role = $this->makeRoleWith('workspace-staff', ['workspace-menus' => '*']);
        $user = $this->makeUser($role->name);
        $workspace = $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $this->assertTrue(\App\Support\Access\PathPermission::allows($user, 'clients'));
        $workspace->members()->detach($user);
        $this->getJson('/clients')->assertForbidden();
        $this->post(route('workspace.switch', $workspace))->assertNotFound();
    }

    public function test_global_search_follows_hidden_menus_after_switching(): void
    {
        $admin = $this->makeUser('super-admin');
        $first = $this->enterFixtureWorkspace($admin);
        $other = $this->workspaceFixture(Department::create(['name' => 'Departemen pencarian']));
        $other->update(['hidden_menus' => ['clients']]);
        $this->actingAs($admin);
        $name = 'Perusahaan Uji Pencarian';
        \App\Models\Client::withoutEvents(fn () => \App\Models\Client::create(['name' => $name, 'status' => 'Active']));
        $found = fn () => Filament::getGlobalSearchProvider()->getResults($name)->getCategories()
            ->has(\App\Filament\Resources\ClientResource::getPluralModelLabel());
        $this->post(route('workspace.switch', $first))->assertRedirect('/');
        $this->assertTrue($found());
        $this->post(route('workspace.switch', $other))->assertRedirect('/');
        $this->assertFalse($found());
    }

    public function test_project_creation_form_belongs_to_the_workspace_where_it_was_opened(): void
    {
        $manager = $this->makeUser('super-admin');
        $this->enterFixtureWorkspace($manager);
        $this->actingAs($manager);
        $page = Livewire::test(\App\Filament\Resources\ProjectResource\Pages\CreateProject::class);
        $other = $this->workspaceFixture(Department::create(['name' => 'Departemen kedua']));
        $this->post(route('workspace.switch', $other))->assertRedirect('/');
        $page->call('create')->assertStatus(409);
    }

    public function test_staff_cannot_manage_workspaces_even_with_wildcard_path_permission(): void
    {
        $role = $this->makeRoleWith('staff-admin-test', ['semua-halaman' => '*']);
        $this->actingAs($this->makeUser($role->name));
        $this->getJson('/workspaces')->assertForbidden();
        Livewire::test(ManageWorkspaces::class)->assertForbidden();
    }
}
