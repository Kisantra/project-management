<?php

namespace App\Livewire\DailyTask\Dashboard;

use Filament\Widgets\Widget;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Carbon;

class Filters extends Widget
{
    protected static bool $isLazy = false;

    protected static string $view = 'livewire.daily-task.dashboard.filters';
    
    public ?array $data = [];
    
    protected static ?int $sort = 1; // Tampil di atas widgets lain

    public function mount(): void
    {
        $this->resetFilters();
    }

    public function setDateRange(string $range): void
    {
        if (! in_array($range, ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'custom'], true)) {
            return;
        }

        $this->data['date_range'] = $range;
        if ($range !== 'custom') {
            $this->data = array_merge($this->data, $this->getDateRangeFromString($range));
        }
        $this->dispatchFilters();
    }

    public function updatedData(): void
    {
        $this->validate([
            'data.from' => ['required', 'date_format:Y-m-d'],
            'data.to' => ['required', 'date_format:Y-m-d', 'after_or_equal:data.from'],
        ]);
        $this->dispatchFilters();
    }

    public function resetFilters(): void
    {
        $this->resetValidation();
        $this->data = ['date_range' => 'today', 'department' => null, 'position' => null] + $this->getDateRangeFromString('today');
        $this->dispatchFilters();
    }

    public function getDisplayDate(): string
    {
        if (! $this->data['from'] || ! $this->data['to']) {
            return '';
        }
        $from = Carbon::parse($this->data['from'])->locale('id');
        $to = Carbon::parse($this->data['to'])->locale('id');

        return $from->isSameDay($to) ? $from->translatedFormat('j F Y')
            : $from->translatedFormat('j M Y').' – '.$to->translatedFormat('j M Y');
    }

    protected function getDateRangeFromString(string $range): array
    {
        return match($range) {
            'today' => [
                'from' => now()->format('Y-m-d'),
                'to' => now()->format('Y-m-d'),
            ],
            'yesterday' => [
                'from' => now()->subDay()->format('Y-m-d'),
                'to' => now()->subDay()->format('Y-m-d'),
            ],
            'this_week' => [
                'from' => now()->startOfWeek()->format('Y-m-d'),
                'to' => now()->endOfWeek()->format('Y-m-d'),
            ],
            'last_week' => [
                'from' => now()->subWeek()->startOfWeek()->format('Y-m-d'),
                'to' => now()->subWeek()->endOfWeek()->format('Y-m-d'),
            ],
            'this_month' => [
                'from' => now()->startOfMonth()->format('Y-m-d'),
                'to' => now()->endOfMonth()->format('Y-m-d'),
            ],
            'last_month' => [
                'from' => now()->subMonth()->startOfMonth()->format('Y-m-d'),
                'to' => now()->subMonth()->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'from' => now()->startOfYear()->format('Y-m-d'),
                'to' => now()->endOfYear()->format('Y-m-d'),
            ],
            default => [
                'from' => now()->format('Y-m-d'),
                'to' => now()->format('Y-m-d'),
            ],
        };
    }

    protected function getDepartmentOptions(): array
    {
        return Department::orderBy('name')->pluck('name', 'id')->toArray();
    }

    protected function getPositionOptions(): array
    {
        return User::whereNotNull('position')
            ->distinct('position')
            ->pluck('position', 'position')
            ->toArray();
    }

    protected function dispatchFilters(): void
    {
        $this->dispatch('filtersUpdated', filters: $this->data);
    }

    public static function canView(): bool
    {
        return true;
    }
}