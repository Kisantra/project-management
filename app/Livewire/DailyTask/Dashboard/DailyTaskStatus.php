<?php

namespace App\Livewire\DailyTask\Dashboard;

class DailyTaskStatus extends DailyTaskBreakdown
{
    protected static string $view = 'livewire.daily-task.dashboard.distribution';

    protected function getViewData(): array
    {
        $counts = $this->tasks()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return ['counts' => $counts, 'total' => $counts->sum(), 'statuses' => self::STATUSES];
    }
}
