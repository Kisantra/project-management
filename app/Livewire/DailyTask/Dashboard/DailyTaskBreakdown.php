<?php

namespace App\Livewire\DailyTask\Dashboard;

use App\Models\DailyTask;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

abstract class DailyTaskBreakdown extends Widget
{
    protected static bool $isLazy = false;

    public array $filters = [];

    protected const STATUSES = [
        'pending' => 'Menunggu',
        'in_progress' => 'Dikerjakan',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    #[On('filtersUpdated')]
    public function updateFilters(array $filters): void
    {
        $this->filters = $filters;
    }

    public function getListeners(): array
    {
        return ['daily-task-metrics-changed' => '$refresh'];
    }

    protected function tasks(): Builder
    {
        $today = today()->toDateString();
        $query = DailyTask::inProjectWorkspace(auth()->user())->whereBetween('task_date', [
            $this->filters['from'] ?? $today, $this->filters['to'] ?? $today,
        ]);
        if (!empty($this->filters['department']) || !empty($this->filters['position'])) {
            $query->whereHas('assignedUsers', fn (Builder $members) => $this->filterMembers($members));
        }

        return $query;
    }

    protected function filterMembers(Builder $members): Builder
    {
        return $members
            ->when($this->filters['department'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($this->filters['position'] ?? null, fn ($q, $position) => $q->where('position', $position));
    }
}
