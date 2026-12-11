<?php

namespace App\Livewire\DailyTask\Dashboard;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use App\Models\DailyTask;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Illuminate\Support\Carbon;

class StatsOverview extends BaseWidget
{
    protected static string $view = 'livewire.daily-task.dashboard.stats-overview';
    protected static bool $isLazy = false;
    protected static ?int $sort = 2; // Tampil setelah filter

    // Filter properties
    public Carbon $fromDate;
    public Carbon $toDate;
    public ?string $dateRange = 'today';
    public ?string $department = null;
    public ?string $position = null;

    public function mount(): void
    {
        // Set default date range
        $this->fromDate = now()->startOfDay();
        $this->toDate = now()->endOfDay();
    }

    // Event Listeners - Simplify jadi satu event utama
    #[On('daily-task-metrics-changed')]
    public function refreshMetrics(): void
    {
    }

    #[On('filtersUpdated')]
    public function updateFilters(array $filters): void
    {
 
        $this->dateRange = $filters['date_range'];
        $this->fromDate = Carbon::parse($filters['from'])->startOfDay();
        $this->toDate = Carbon::parse($filters['to'])->endOfDay();
        $this->department = $filters['department'];
        $this->position = $filters['position'];
        
        // Clear cache when filters change
        $this->clearStatsCache();
        
        // Force refresh widget

    }

    protected function getStats(): array
    {
        // Base query dengan filter tanggal
        $baseQuery = DailyTask::inProjectWorkspace(auth()->user())->whereBetween('task_date', [
            $this->fromDate->format('Y-m-d'),
            $this->toDate->format('Y-m-d')
        ]);

        // Apply user filters (department/position) melalui assignments
        if ($this->department || $this->position) {
            $baseQuery->whereHas('assignments.user', function ($query) {
                if ($this->department) {
                    $query->where('department_id', $this->department);
                }
                if ($this->position) {
                    $query->where('position', $this->position);
                }
            });
        }

        // Optimized query untuk mendapatkan semua statistik
        $taskStats = (clone $baseQuery)->select([
            DB::raw('COUNT(*) as total_tasks'),
            DB::raw('SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending_tasks'),
            DB::raw('SUM(CASE WHEN status = "in_progress" THEN 1 ELSE 0 END) as in_progress_tasks'),
            DB::raw('SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as completed_tasks'),
            DB::raw('SUM(CASE WHEN status = "cancelled" THEN 1 ELSE 0 END) as cancelled_tasks'),
            DB::raw('SUM(CASE WHEN task_date < CURDATE() AND status NOT IN ("completed", "cancelled") THEN 1 ELSE 0 END) as overdue_tasks')
        ])->first();

        // Query untuk task yang assigned ke user yang sedang login (dengan filter)
        $myTaskStats = null;
        if (auth()->check()) {
            $myTaskQuery = (clone $baseQuery)->whereHas('assignments', fn ($query) => $query->where('user_id', auth()->id()));
            $myTaskStats = $myTaskQuery->select([
                DB::raw('COUNT(*) as my_total_tasks'),
                DB::raw('SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as my_pending_tasks'),
                DB::raw('SUM(CASE WHEN status = "in_progress" THEN 1 ELSE 0 END) as my_in_progress_tasks'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as my_completed_tasks')
            ])->first();
        }

        // Hitung completion rate
        $completionRate = $taskStats->total_tasks > 0 
            ? round(($taskStats->completed_tasks / $taskStats->total_tasks) * 100, 1)
            : 0;

        $overdue = (int) $taskStats->overdue_tasks;

        return [
            Stat::make('Total tugas', $taskStats->total_tasks)
                ->icon('heroicon-o-clipboard-document-list')->description($this->getPeriodDescription()),
            Stat::make('Tugas saya', (int) $myTaskStats?->my_total_tasks)
                ->icon('heroicon-o-user')->description((int) $myTaskStats?->my_pending_tasks.' menunggu · '.(int) $myTaskStats?->my_in_progress_tasks.' dikerjakan'),
            Stat::make('Lewat tenggat', $overdue)->icon('heroicon-o-clock')
                ->color($overdue > 0 ? 'danger' : 'gray')->description('Belum selesai dalam periode ini'),
            Stat::make('Penyelesaian', $taskStats->total_tasks ? number_format($completionRate, fmod($completionRate, 1) ? 1 : 0, ',', '.').'%' : '—')
                ->icon('heroicon-o-check-circle')->description((int) $taskStats->completed_tasks.' dari '.$taskStats->total_tasks.' tugas selesai'),
        ];
    }

    protected function getPeriodDescription(): string
    {
        return match($this->dateRange) {
            'today' => 'Hari ini',
            'yesterday' => 'Kemarin',
            'this_week' => 'Minggu ini',
            'last_week' => 'Minggu lalu',
            'this_month' => 'Bulan ini',
            'last_month' => 'Bulan lalu',
            'this_year' => 'Tahun ini',
            'custom' => $this->fromDate->format('d M') . ' - ' . $this->toDate->format('d M Y'),
            default => 'Periode yang dipilih'
        };
    }

    protected function clearStatsCache(): void
    {
        $cacheKey = $this->getCacheKey();
        cache()->forget($cacheKey);
    }

    /**
     * Refresh widget data setiap 30 detik
     */
    protected function getPollingInterval(): ?string
    {
        return '30s';
    }

    /**
     * Cache key berdasarkan filter yang aktif
     */
    protected function getCacheKey(): string
    {
        $filterHash = md5(serialize([
            'user_id' => auth()->id(),
            'from' => $this->fromDate->format('Y-m-d'),
            'to' => $this->toDate->format('Y-m-d'),
            'department' => $this->department,
            'position' => $this->position,
        ]));
        
        return "daily-task-stats-{$filterHash}-" . now()->format('Y-m-d-H-i');
    }
}