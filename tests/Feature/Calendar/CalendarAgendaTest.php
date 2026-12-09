<?php

namespace Tests\Feature\Calendar;

use App\Filament\Pages\Calendar\Index;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CalendarAgendaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $this->enterFixtureWorkspace($user);
        $user->givePermissionTo(Permission::forceCreate(['name' => 'kalender.*', 'guard_name' => 'web', 'http_path' => 'kalender*']));
        $this->actingAs($user);
    }

    public function test_selected_day_follows_navigation_and_prefills_new_agendas(): void
    {
        Livewire::withQueryParams(['cursor' => '2028-01-31'])->test(Index::class)
            ->call('next')->assertSet('cursor', '2028-02-29')
            ->assertViewHas('focusDay', fn ($day) => $day['date'] === '2028-02-29' && $day['keyDates'][0]['label'] === 'Bayar')
            ->call('selectDay', '2028-03-02')->assertSet('mode', 'month')
            ->call('openCreate')->assertSet('data.date', fn ($date) => str_starts_with($date, '2028-03-02'))
            ->set('data.title', 'Review laporan uji')->set('data.kind', 'review')->set('data.reminders', [])
            ->call('save')->assertHasNoErrors()->assertSet('dialogOpen', false)
            ->assertViewHas('focusDay', fn ($day) => $day['events']->contains('title', 'Review laporan uji'))
            ->call('setMode', 'week')->assertViewHas('days', fn ($days) => count($days) === 7)
            ->call('previous')->assertSet('cursor', '2028-02-24')
            ->call('today')->assertSet('cursor', today()->toDateString());
    }

    public function test_day_agenda_includes_every_matching_event_and_deadline_and_supports_record_links(): void
    {
        foreach (['Sidang awal' => '09:00', 'Sidang lanjutan' => '14:00', 'Sidang penutup' => '16:00'] as $title => $time) {
            $event = CalendarEvent::create([
                'title' => $title, 'kind' => 'hearing', 'starts_at' => "2028-06-20 $time", 'created_by' => auth()->id(),
            ]);
        }

        $page = Livewire::withQueryParams(['event' => $event->id])->test(Index::class)
            ->assertSet('cursor', '2028-06-20')->assertSet('panelOpen', true)
            ->call('closePanel')->assertSee('+2 lagi')
            ->assertViewHas('focusDay', fn ($day) => $day['events']->pluck('title')->all() === ['Sidang awal', 'Sidang lanjutan', 'Sidang penutup']
                && $day['keyDates'][0]['label'] === 'PPN')
            ->set('q', 'lanjutan')->assertViewHas('focusDay', fn ($day) => $day['keyDates'] === [] && $day['events']->count() === 1)
            ->call('setKindFilter', 'visit')->assertSee('Tidak ada agenda yang cocok')
            ->call('clearFilters')->call('selectDay', '2028-06-21')->assertSee('Belum ada agenda');
        $page->call('open', $event->id)->assertViewHas('selected', fn ($model) => $model->is($event));
    }

    public function test_week_entry_and_editor_keep_optional_details_when_only_the_schedule_changes(): void
    {
        $page = Livewire::test(Index::class)->call('setMode', 'week')
            ->call('openCreate', '2028-06-22')
            ->set('data.title', 'Review kontrak agenda uji')
            ->set('data.location', 'Ruang rapat')
            ->set('data.description', 'Bawa salinan kontrak')
            ->set('data.reminders', [60])
            ->set('data.all_day', true)
            ->call('save')->assertHasNoErrors()
            ->assertSee('Review kontrak agenda uji');

        $event = CalendarEvent::where('created_by', auth()->id())->where('title', 'Review kontrak agenda uji')->sole();
        $this->assertTrue($event->all_day);
        $page->call('open', $event->id, '2028-06-22')->assertSet('cursor', '2028-06-22')
            ->call('startEdit')->set('editData.all_day', false)
            ->set('editData.start_time', '11:00')->set('editData.end_time', '10:00')
            ->call('update')->assertHasErrors(['editData.end_time'])
            ->set('editData.end_time', '12:00')->call('update')->assertHasNoErrors();

        $event->refresh();
        $this->assertFalse($event->all_day);
        $this->assertSame('11.00–12.00', $event->timeLabel());
        $this->assertSame('Ruang rapat', $event->location);
        $this->assertSame('Bawa salinan kontrak', $event->description);
        $this->assertSame([60], $event->reminders->pluck('minutes_before')->all());
    }

    public function test_upcoming_can_cross_months_without_inflating_counts_or_repeating_multiday_agendas(): void
    {
        CalendarEvent::create([
            'title' => 'Pemeriksaan lintas bulan', 'kind' => 'review', 'starts_at' => '2031-01-29 09:00',
            'ends_at' => '2031-02-02 17:00', 'created_by' => auth()->id(),
        ]);
        CalendarEvent::create([
            'title' => 'Review penutupan', 'kind' => 'review', 'starts_at' => '2031-02-03 10:00', 'created_by' => auth()->id(),
        ]);
        Livewire::withQueryParams(['cursor' => '2031-01-31', 'jenis' => 'review'])->test(Index::class)
            ->assertViewHas('sourceCounts', fn ($counts) => $counts['team'] === 1)
            ->assertViewHas('upcomingDays', fn ($days) => array_column($days, 'title') === ['Review penutupan'])
            ->call('selectDay', '2031-02-03')->assertSee('Review penutupan')
            ->assertViewHas('sourceCounts', fn ($counts) => $counts['team'] === 2)
            ->call('setMode', 'week')->assertViewHas('sourceCounts', fn ($counts) => $counts['team'] === 1);
    }

    public function test_project_deadlines_follow_record_access_project_status_and_calendar_filters(): void
    {
        $client = Client::forceCreate(['name' => 'PT Agenda Kalender', 'status' => 'Active']);
        $department = \App\Models\Department::create(['name' => 'Kalender uji']);
        auth()->user()->update(['department_id' => $department->id]);
        $this->enterFixtureWorkspace(auth()->user(), $department);
        $attributes = ['client_id' => $client->id, 'department_id' => $department->id, 'due_date' => '2031-05-07', 'type' => 'single'];
        $project = Project::forceCreate($attributes + ['name' => 'Persiapan dokumen', 'status' => 'in_progress']);
        $closed = Project::forceCreate($attributes + ['name' => 'Proyek selesai', 'status' => 'completed']);
        Project::forceCreate($attributes + ['name' => 'Proyek tanpa akses', 'status' => 'in_progress']);
        auth()->user()->givePermissionTo(Permission::forceCreate([
            'name' => 'kalender-uji-' . uniqid(), 'guard_name' => 'web', 'http_path' => "projects/{$project->id},projects/{$closed->id}",
        ]));

        Livewire::withQueryParams(['cursor' => '2031-05-06'])->test(Index::class)
            ->assertViewHas('sourceCounts', fn ($counts) => $counts['project'] === 1)
            ->assertViewHas('upcomingDays', fn ($days) => $days[0]['title'] === $project->name)
            ->set('q', $client->name)->call('selectDay', '2031-05-07')
            ->assertViewHas('focusDay', fn ($day) => count($day['keyDates']) === 1 && str_ends_with($day['keyDates'][0]['url'], '/projects/' . $project->id))
            ->call('setStatusFilter', 'done')->assertViewHas('focusDay', fn ($day) => $day['keyDates'] === [])
            ->call('clearFilters')->call('toggleMine')->assertViewHas('sourceCounts', fn ($counts) => $counts['project'] === 0);
    }
}
