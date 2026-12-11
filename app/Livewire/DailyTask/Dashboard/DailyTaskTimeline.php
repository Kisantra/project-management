<?php

namespace App\Livewire\DailyTask\Dashboard;

use App\Models\User;

class DailyTaskTimeline extends DailyTaskBreakdown
{
    protected static string $view = 'livewire.daily-task.dashboard.workload';

    protected function getViewData(): array
    {
        $tasks = $this->tasks();
        $counts = $this->filterMembers(User::query())
            ->join('daily_task_assignments as assignment', 'assignment.user_id', '=', 'users.id')
            ->joinSub((clone $tasks)->select('id', 'status'), 'tasks', 'tasks.id', '=', 'assignment.daily_task_id')
            ->select('users.id', 'users.name', 'tasks.status')
            ->selectRaw('count(*) as total')
            ->groupBy('users.id', 'users.name', 'tasks.status')
            ->orderBy('users.name')
            ->get();

        $members = $counts->groupBy('id')->map(fn ($rows) => [
            'name' => $rows->first()->name,
            'total' => $rows->sum('total'),
            'counts' => $rows->pluck('total', 'status'),
        ])->sortByDesc('total');

        return [
            'members' => $members, 'maximum' => $members->max('total') ?: 1,
            'total' => $tasks->count(), 'statuses' => self::STATUSES,
        ];
    }
}
