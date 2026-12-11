<?php
// app/Services/DailyTask/DailyTaskList/TaskFilterService.php

namespace App\Services\DailyTask\DailyTaskList;

use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class TaskFilterService
{
    public function apply(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['hide_completed'] ?? false, fn ($q) => $q->where('status', '!=', 'completed'))
            ->when(($filters['work_period'] ?? 'all') !== 'all', fn ($q) => $this->applyWorkPeriod($q, $filters['work_period']))
            ->when(($filters['date_preset'] ?? null) === 'overdue', fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled']))
            ->when($filters['search'] ?? null, fn($q, $search) => 
                $this->applySearch($q, $search)
            )
            ->when($filters['date'] ?? null, fn($q, $date) => 
                $this->applyDateFilter($q, $date)
            )
            ->when($filters['date_start'] ?? null, fn($q, $date) => 
                $this->applyDateStartFilter($q, $date)
            )
            ->when($filters['date_end'] ?? null, fn($q, $date) => 
                $this->applyDateEndFilter($q, $date)
            )
            ->when(!empty($filters['status']), fn($q) => 
                $q->whereIn('status', $filters['status'])
            )
            ->when(!empty($filters['priority']), fn($q) => 
                $q->whereIn('priority', $filters['priority'])
            )
            ->when(!empty($filters['project']), fn($q) => 
                $q->whereIn('project_id', $filters['project'])
            )
            ->when(!empty($filters['assignee']), fn($q) => 
                $this->applyAssigneeFilter($q, $filters['assignee'])
            )
            ->when(!empty($filters['department']), fn($q) => 
                $this->applyDepartmentFilter($q, $filters['department'])
            )
            ->when(!empty($filters['position']), fn($q) => 
                $this->applyPositionFilter($q, $filters['position'])
            );
    }

    private function applyWorkPeriod(Builder $query, string $period): Builder
    {
        $today = today()->toImmutable();
        $range = match ($period) {
            'today' => [$today, $today],
            'this_week' => [$today->startOfWeek(Carbon::MONDAY), $today->endOfWeek(Carbon::SUNDAY)],
            'this_month' => [$today->startOfMonth(), $today->endOfMonth()],
            default => null,
        };
        if ($range === null) {
            return $query;
        }

        [$from, $through] = $range;

        return $query->where('task_date', '>=', $from->toDateString())
            ->whereRaw('COALESCE(start_task_date, task_date) <= ?', [$through->toDateString()]);
    }

    private function applySearch(Builder $query, string $search): Builder
    {
        return $query->where(function ($q) use ($search) {
            $q->where('title', 'like', "%{$search}%")
              ->orWhere('description', 'like', "%{$search}%")
              ->orWhereHas('project', fn ($project) => $project->where('name', 'like', "%{$search}%"));
        });
    }

    private function applyDateFilter(Builder $query, $date): Builder
    {
        try {
            $carbonDate = $date instanceof Carbon ? $date : Carbon::parse($date);
            return $query->whereDate('task_date', $carbonDate->format('Y-m-d'));
        } catch (\Exception $e) {
            return $query;
        }
    }

    private function applyDateStartFilter(Builder $query, $date): Builder
    {
        try {
            $carbonDate = $date instanceof Carbon ? $date : Carbon::parse($date);
            return $query->whereDate('task_date', '>=', $carbonDate->format('Y-m-d'));
        } catch (\Exception $e) {
            return $query;
        }
    }

    private function applyDateEndFilter(Builder $query, $date): Builder
    {
        try {
            $carbonDate = $date instanceof Carbon ? $date : Carbon::parse($date);
            return $query->whereDate('task_date', '<=', $carbonDate->format('Y-m-d'));
        } catch (\Exception $e) {
            return $query;
        }
    }

    private function applyAssigneeFilter(Builder $query, array $assignees): Builder
    {
        return $query->whereHas('assignedUsers', function ($q) use ($assignees) {
            $q->whereIn('users.id', $assignees);
        });
    }

    private function applyDepartmentFilter(Builder $query, array $departments): Builder
    {
        return $query->whereHas('assignedUsers', function ($q) use ($departments) {
            $q->whereIn('users.department_id', $departments);
        });
    }

    private function applyPositionFilter(Builder $query, array $positions): Builder
    {
        return $query->whereHas('assignedUsers', function ($q) use ($positions) {
            $q->whereIn('users.position', $positions);
        });
    }

    public function applySorting(Builder $query, string $sortBy, string $direction): Builder
    {
        if ($sortBy === 'priority') {
            return $this->sortByPriority($query, $direction);
        }

        return $query->orderBy($sortBy, $direction);
    }

    private function sortByPriority(Builder $query, string $direction): Builder
    {
        $order = $direction === 'desc' ? 'DESC' : 'ASC';
        
        return $query->orderByRaw("CASE priority 
            WHEN 'urgent' THEN 4 
            WHEN 'high' THEN 3 
            WHEN 'normal' THEN 2 
            WHEN 'low' THEN 1 
            ELSE 0 END {$order}")
            ->orderBy('task_date', 'asc');
    }
}
