<x-filament-panels::page class="daily-desk">
    <div class="dt-dashboard">
        <livewire:daily-task.dashboard.filters />
        <livewire:daily-task.dashboard.stats-overview />
        <div class="dt-analysis">
            <livewire:daily-task.dashboard.daily-task-timeline />
            <livewire:daily-task.dashboard.daily-task-status />
        </div>
        <livewire:daily-task.dashboard.tasks-by-status />
    </div>
</x-filament-panels::page>
