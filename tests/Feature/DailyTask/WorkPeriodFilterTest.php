<?php

namespace Tests\Feature\DailyTask;

use App\Models\DailyTask;
use App\Models\User;
use App\Services\DailyTask\DailyTaskList\TaskFilterService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WorkPeriodFilterTest extends TestCase
{
    use DatabaseTransactions;

    public function test_work_periods_include_overlapping_tasks_and_compose_with_other_filters(): void
    {
        $this->travelTo(Carbon::parse('2026-12-30 10:00'));
        $user = User::factory()->create();
        $tasks = [
            ['Lintas periode', '2026-11-30', '2027-01-07', 'in_progress'],
            ['Awal minggu', null, '2026-12-28', 'completed'],
            ['Akhir minggu', null, '2027-01-03', 'pending'],
            ['Awal bulan', null, '2026-12-01', 'pending'],
            ['Minggu depan', '2027-01-04', '2027-01-05', 'pending'],
        ];
        foreach ($tasks as [$title, $start, $due, $status]) {
            DailyTask::withoutEvents(fn () => DailyTask::create([
                'created_by' => $user->id, 'title' => $title, 'start_task_date' => $start,
                'task_date' => $due, 'status' => $status,
            ]));
        }

        $titles = fn (array $filters) => app(TaskFilterService::class)
            ->apply(DailyTask::where('created_by', $user->id), $filters)->pluck('title')->all();

        $this->assertEqualsCanonicalizing(['Lintas periode'], $titles(['work_period' => 'today']));
        $this->assertEqualsCanonicalizing(['Lintas periode', 'Awal minggu', 'Akhir minggu'], $titles(['work_period' => 'this_week']));
        $this->assertEqualsCanonicalizing(['Lintas periode', 'Awal minggu', 'Awal bulan'], $titles(['work_period' => 'this_month']));
        $this->assertEqualsCanonicalizing(['Lintas periode', 'Akhir minggu'], $titles(['work_period' => 'this_week', 'hide_completed' => true]));
        $this->assertSame(['Awal minggu'], $titles(['work_period' => 'this_week', 'date_end' => '2026-12-31']));
        $this->assertCount(5, $titles([]));
    }
}
