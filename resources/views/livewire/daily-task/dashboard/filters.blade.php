<div class="dt-dashboard-head" x-data="{ expanded: false }">
    <header class="dt-heading">
        <div>
            <p class="dt-context"><x-heroicon-o-squares-2x2 />{{ auth()->user()->sidebarWorkspaceLabel() }}</p>
            <h1>Dashboard tugas harian</h1>
        </div>
        @if (\App\Filament\Pages\DailyTask\DailyTaskList::canAccess() && \App\Support\Access\PathPermission::allows(auth()->user(), 'daily-task-list'))
            <a class="dt-button dt-primary" href="{{ \App\Filament\Pages\DailyTask\DailyTaskList::getUrl() }}">
                Buka daftar tugas <x-heroicon-m-arrow-right />
            </a>
        @endif
    </header>
    <div class="dt-toolbar dt-periods">
        <div class="dt-inline">
            <x-heroicon-o-calendar-days class="dt-tool-icon" />
            <label class="sr-only" for="dt-period">Periode</label>
            <select id="dt-period" class="dt-period-select" wire:change="setDateRange($event.target.value)">
                @foreach (['today' => 'Hari ini', 'yesterday' => 'Kemarin', 'this_week' => 'Minggu ini', 'last_week' => 'Minggu lalu', 'this_month' => 'Bulan ini', 'last_month' => 'Bulan lalu', 'this_year' => 'Tahun ini', 'custom' => 'Rentang khusus'] as $value => $label)
                    <option value="{{ $value }}" @selected($data['date_range'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <span class="dt-period-label">{{ $this->getDisplayDate() }}</span>
        </div>
        <button type="button" class="dt-button" @click="expanded = !expanded" :aria-expanded="expanded" aria-controls="dt-team-filters">
            <x-heroicon-o-adjustments-horizontal /> Filter tim
            @if ($count = (int) filled($data['department']) + (int) filled($data['position'])) <b class="dt-count">{{ $count }}</b> @endif
        </button>
    </div>
    @if ($data['date_range'] === 'custom')
        <div class="dt-fields dt-reveal">
            <label>Dari tanggal<input type="date" wire:model.live="data.from" max="{{ $data['to'] }}"></label>
            <label>Sampai tanggal<input type="date" wire:model.live="data.to" min="{{ $data['from'] }}"></label>
        </div>
    @endif
    <div class="dt-fields" id="dt-team-filters" x-show="expanded" x-cloak x-transition.opacity.duration.150ms>
        <label>Departemen
            <select wire:model.live="data.department"><option value="">Semua departemen</option>
                @foreach ($this->getDepartmentOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </label>
        <label>Posisi
            <select wire:model.live="data.position"><option value="">Semua posisi</option>
                @foreach ($this->getPositionOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </label>
        <button type="button" class="dt-button" wire:click="resetFilters"><x-heroicon-o-arrow-path /> Reset filter</button>
    </div>
</div>
