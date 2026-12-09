<?php

namespace Tests\Feature\Access;

use App\Filament\Pages\Calendar\Index as Calendar;
use App\Filament\Resources\WorkspaceResource\Pages\ManageWorkspaces;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\CalendarService;
use App\Services\Dashboard\HomeDashboard;
use App\Support\Access\PathPermission;
use App\Support\Access\WorkspaceNotification;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DepartmentDashboardCalendarTest extends TestCase
{
    use DatabaseTransactions;

    private User $tax;
    private User $compliance;
    private Project $taxProject;
    private Project $complianceProject;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        config(['queue.default' => 'sync', 'broadcasting.default' => 'null']);
        $read = Permission::forceCreate(['name' => 'workspace-project-reader', 'guard_name' => 'web', 'http_path' => 'projects/*']);
        $calendar = Permission::forceCreate(['name' => 'kalender.*', 'guard_name' => 'web', 'http_path' => 'kalender*']);
        foreach (['tax', 'compliance'] as $name) {
            $dept = Department::where('workspace_key', $name === 'tax' ? 'tax_audit' : 'tax_compliance')->sole();
            $staff = User::factory()->create(['department_id' => $dept->id]);
            $this->enterFixtureWorkspace($staff, $dept);
            $staff->givePermissionTo([$read, $calendar]);
            $client = Client::withoutEvents(fn () => Client::forceCreate(['name' => "Klien $name", 'status' => 'Active']));
            $this->{$name} = $staff;
            $this->{$name.'Project'} = Project::withoutEvents(fn () => Project::forceCreate([
                'name' => "Proyek $name", 'client_id' => $client->id, 'department_id' => $dept->id, 'pic_id' => $staff->id,
                'type' => 'single', 'due_date' => today()->addDay(), 'status' => 'in_progress',
            ]));
        }
        $this->actingAs($this->tax);
    }

    private function agenda(User $author, ?Project $project, string $title): CalendarEvent
    {
        return CalendarEvent::create(['title' => $title, 'kind' => 'meeting', 'starts_at' => today()->addHour(),
            'created_by' => $author->id, 'project_id' => $project?->id, 'status' => 'scheduled']);
    }

    public function test_both_tax_teams_can_join_an_agenda_on_a_general_project(): void
    {
        $shared = $this->taxProject->replicate();
        $shared->department_id = Department::create(['name' => 'Umum agenda'])->id;
        Project::withoutEvents(fn () => $shared->save());
        $event = $this->agenda($this->tax, $shared, 'Rapat lintas departemen');
        $staffIds = [$this->tax->id, $this->compliance->id];
        $calendar = app(CalendarService::class);
        $this->assertCount(0, $calendar->projectParticipants($shared, $staffIds));
        foreach ([$this->tax, $this->compliance] as $staff) {
            $this->enterFixtureWorkspace($staff, $shared->department);
        }
        $this->assertEqualsCanonicalizing($staffIds, $calendar->projectParticipants($shared, $staffIds)->modelKeys());
        $this->assertEquals([$this->tax->id], $calendar->projectParticipants($this->taxProject, $staffIds)->modelKeys());
        $this->assertTrue(CalendarEvent::visibleTo($this->compliance)->whereKey($event->id)->exists());
        $this->assertTrue(HomeDashboard::for($this->compliance, 'kantor')->projects()->whereKey($shared->id)->exists());
    }

    public function test_counts_feed_and_grouped_activity_follow_the_record_even_when_the_author_works_elsewhere(): void
    {
        $this->complianceProject->userProject()->create(['user_id' => $this->tax->id]);
        foreach ([$this->taxProject, $this->complianceProject] as $project) {
            // Both the old format and the current format occur in existing installations.
            UserActivity::create(['user_id' => $this->compliance->id, 'description' => $project->name,
                'action' => 'project_updated', 'actionable_type' => Project::class, 'actionable_id' => $project->id]);
            UserActivity::create(['user_id' => $this->tax->id, 'description' => $project->name,
                'action' => 'project_updated', 'project_id' => $project->id]);
        }
        foreach ([$this->tax, $this->compliance] as $staff) {
            $expected = $staff->is($this->tax) ? $this->taxProject : $this->complianceProject;
            $home = HomeDashboard::for($staff, 'kantor');
            $this->assertEquals([$expected->id], $home->projects()->pluck('id')->all());
            $this->assertSame([$expected->client_id], $home->clientIds());
            $this->assertSame([$expected->name, $expected->name], array_column($home->activity(), 'text'));
            $this->assertEquals(2, $home->activityCalendar()['total']);
            $this->assertEquals(2, $home->activityDay(today()->toDateString(), 1)['userCount']);
            $this->assertEquals(1, HomeDashboard::for($staff, 'saya')->activityCalendar()['total']);
        }
        DB::table('projects')->where('id', $this->taxProject->id)->update(['department_id' => $this->compliance->department_id]);
        $this->assertSame(0, HomeDashboard::for($this->tax, 'kantor')->activityCalendar()['total']);
        $this->assertSame(4, HomeDashboard::for($this->compliance, 'kantor')->activityCalendar()['total']);
    }

    public function test_a_role_limited_to_one_record_keeps_that_limit_in_dashboard_calendar_and_notifications(): void
    {
        $second = $this->taxProject->replicate();
        $second->name = 'Proyek lain di Tax';
        Project::withoutEvents(fn () => $second->save());
        $viewer = User::factory()->create(['department_id' => $this->tax->department_id]);
        $this->enterFixtureWorkspace($viewer, $this->tax->department);
        $viewer->givePermissionTo(Permission::forceCreate(['name' => 'one-record', 'guard_name' => 'web',
            'http_path' => 'projects/'.$this->taxProject->id.',projects/*/edit']));
        $viewer->givePermissionTo('kalender.*');
        $this->agenda($this->tax, $second, 'Agenda tim lain');
        $event = $this->agenda($this->tax, $this->taxProject, 'Agenda tim saya');

        $this->assertEquals([$this->taxProject->id], HomeDashboard::for($viewer, 'kantor')->projects()->pluck('id')->all());
        $this->assertEquals([$event->id], CalendarEvent::visibleTo($viewer)->pluck('id')->all());
        WorkspaceNotification::forProject($second->id)->title('Penugasan')->deliver($viewer);
        $this->assertSame(0, $viewer->notifications()->count());
    }

    public function test_calendar_invites_deep_links_and_updates_respect_project_access(): void
    {
        $foreign = $this->agenda($this->compliance, $this->complianceProject, 'Agenda privat Compliance');
        $foreign->participants()->attach($this->tax);
        $general = $this->agenda($this->compliance, null, 'Rapat bersama');
        $general->participants()->attach($this->tax);
        $private = $this->agenda($this->compliance, null, 'Rapat internal Compliance');
        $own = $this->agenda($this->tax, $this->taxProject, 'Pembahasan pajak');

        $this->assertEqualsCanonicalizing([$general->id, $own->id], CalendarEvent::visibleTo($this->tax)->pluck('id')->all());
        Livewire::withQueryParams(['event' => $foreign->id])->test(Calendar::class)
            ->assertSet('selectedId', null)->assertDontSee($foreign->title)->assertDontSee($private->title)
            ->call('open', $foreign->id)->assertNotFound();
        Livewire::test(Calendar::class)->call('move', $foreign->id, '2029-08-06');
        $this->assertEquals($foreign->starts_at, $foreign->fresh()->starts_at);
        $this->assertSame('scheduled', $foreign->fresh()->status);
        foreach ([['project_id' => $foreign->project_id], ['project_id' => $own->project_id, 'participants' => [$this->compliance->id]]] as $invalid) {
            try {
                app(CalendarService::class)->create($invalid, $this->tax);
                $this->fail('Unexpected agenda created');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
        }
        // Model the existing ON DELETE SET NULL FK in the isolated schema.
        DB::table('calendar_events')->where('id', $foreign->id)->update(['project_id' => null]);
        $this->assertFalse(CalendarEvent::visibleTo($this->tax)->whereKey($foreign->id)->exists());
    }

    public function test_inbox_unread_count_reminders_and_queued_delivery_recheck_access(): void
    {
        $event = $this->agenda($this->tax, $this->taxProject, 'Rapat tim pajak');
        $event->participants()->attach([$this->tax->id, $this->compliance->id]);
        $event->reminders()->create(['minutes_before' => 0, 'remind_at' => now()->subMinute()]);
        $projectMessage = WorkspaceNotification::forProject($this->taxProject->id)->title('Dokumen diperbarui');
        $projectMessage->deliver([$this->compliance, $this->tax]);
        app(CalendarService::class)->sendDueReminders();
        $this->assertSame(2, $this->tax->unreadNotifications()->count());
        $this->assertSame(0, $this->compliance->notifications()->count());

        $this->tax->workspaces()->detach();
        $this->enterFixtureWorkspace($this->tax, $this->compliance->department);
        $recipient = $this->tax->fresh();
        $this->assertSame(0, $recipient->notifications()->count());
        $this->assertSame(0, $recipient->unreadNotifications()->count());
        foreach ([$projectMessage->toDatabase(), $projectMessage->toBroadcast()] as $pending) {
            $this->assertFalse(Event::until(new NotificationSending($recipient, $pending, $pending->via($recipient)[0])));
        }
    }

    public function test_legacy_bell_entries_keep_their_read_state_and_only_resolvable_links_are_shown_to_staff(): void
    {
        $entries = [
            ['title' => 'Lihat pajak', 'actions' => [['url' => '/projects/'.$this->taxProject->id]]],
            ['title' => 'Lihat Compliance', 'actions' => [['url' => '/projects/'.$this->complianceProject->id]]],
            ['title' => 'Penugasan PIC'],
            ['title' => 'Pemberitahuan akun'],
        ];
        foreach ($entries as $data) {
            $this->tax->notifications()->create(['id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => \Filament\Notifications\DatabaseNotification::class, 'data' => $data, 'read_at' => now()]);
        }
        $migration = require database_path('migrations/2026_12_08_000004_scope_existing_workspace_notifications.php');
        $migration->up();
        $migration->up();
        $this->assertEqualsCanonicalizing(['Lihat pajak', 'Pemberitahuan akun'],
            $this->tax->notifications()->get()->pluck('data.title')->all());
        $this->assertSame(0, $this->tax->unreadNotifications()->count());
        $this->assertSame(4, DB::table('notifications')->where('notifiable_id', $this->tax->id)->count());
    }

    public function test_department_menu_setting_can_be_saved_and_blocks_a_previously_open_calendar(): void
    {
        $page = Livewire::test(Calendar::class);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->actingAs($admin);
        $this->enterFixtureWorkspace($admin, $this->compliance->department);
        Livewire::test(ManageWorkspaces::class)
            ->callTableAction('edit', $this->tax->activeWorkspace(), ['hidden_menus' => ['projects', 'kalender']])->assertHasNoTableActionErrors();
        $staff = $this->tax->fresh();
        $this->actingAs($staff);
        $this->assertFalse(PathPermission::allows($staff, 'projects/'.$this->taxProject->id));
        $this->assertFalse(PathPermission::allows($staff, 'kalender'));
        $this->assertSame([], HomeDashboard::for($staff, 'kantor')->actions(false)['cards']);
        $this->get('/')->assertOk()->assertDontSee('Proyek lewat tenggat')->assertDontSee('Buka kalender');
        $this->assertSame(0, Project::readableByStaff($staff)->count());
        $page->call('next')->assertForbidden();
        $this->assertTrue(PathPermission::allows($admin, 'kalender'));
        $this->assertTrue(PathPermission::allows($this->compliance, 'kalender'));
    }
}
