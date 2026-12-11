@php
    $assignees = array_map('intval', $filterData['assignee'] ?? []);
    $mine = $assignees === [(int) auth()->id()];
    $mode = $filterData['view_mode'] ?? 'kanban';
    $chips = array_filter($activeFilters, fn ($item) => !($mine && $item['type'] === 'assignee'));
    $period = $filterData['work_period'] ?? 'all';
    $hideCompleted = $filterData['hide_completed'] ?? false;
    $quickMenus = [
        'date_preset' => ['Tenggat', 'heroicon-o-calendar-days', ['today' => 'Hari ini', 'tomorrow' => 'Besok', 'this_week' => 'Minggu ini', 'next_week' => 'Minggu depan', 'this_month' => 'Bulan ini', 'overdue' => 'Terlambat']],
        'status' => ['Status', 'heroicon-o-adjustments-vertical', $statusOptions],
        'priority' => ['Prioritas', 'heroicon-o-flag', $priorityOptions],
    ];
@endphp
<div class="dt-command" x-data="{ advanced: false, mobileFilters: false }">
    <div class="dt-viewline">
        <div class="dt-switch" role="group" aria-label="Tampilan tugas">
            @foreach (['kanban' => ['Papan', 'heroicon-o-view-columns'], 'list' => ['Daftar', 'heroicon-o-list-bullet']] as $value => [$label, $icon])
                <button type="button" wire:click="$set('filterData.view_mode', '{{ $value }}')" aria-pressed="{{ $mode === $value ? 'true' : 'false' }}">
                    <x-dynamic-component :component="$icon" /><span>{{ $label }}</span>
                </button>
            @endforeach
        </div>
        <div class="dt-scope" role="group" aria-label="Lingkup tugas">
            <button type="button" aria-pressed="{{ $mine ? 'true' : 'false' }}" wire:click="setAssigneeScope(true)"><x-heroicon-o-user />Tugas saya</button>
            <button type="button" aria-pressed="{{ !$assignees ? 'true' : 'false' }}" wire:click="setAssigneeScope(false)"><x-heroicon-o-users />Semua tugas</button>
        </div>
    </div>
    <div class="dt-findline">
        <label class="dt-search">
            <x-heroicon-o-magnifying-glass />
            <input type="search" aria-label="Cari tugas" placeholder="Cari tugas atau proyek" wire:model.live.debounce.350ms="filterData.search">
        </label>
        <button type="button" class="dt-facet dt-mobile-filter-toggle" :aria-expanded="mobileFilters" aria-controls="dt-facets"
            @click="mobileFilters = !mobileFilters; if (!mobileFilters) advanced = false">
            <x-heroicon-o-adjustments-horizontal />Filter
        </button>
        <div class="dt-facets" id="dt-facets" :class="{ 'dt-facets-open': mobileFilters }">
            @foreach ($quickMenus as $type => [$label, $icon, $choices])
                @php($active = !empty($filterData[$type]))
                <x-filament::dropdown placement="bottom-start" :shift="true" wire:key="task-facet-{{ $type }}">
                    <x-slot name="trigger">
                        <button type="button" class="dt-facet" @if ($active) data-active @endif aria-label="Filter {{ strtolower($label) }}">
                            <x-dynamic-component :component="$icon" /><span>{{ $label }}</span><x-heroicon-m-chevron-down class="dt-down" />
                        </button>
                    </x-slot>
                    <div class="dt-menu-options" role="group" aria-label="{{ $label }}">
                        @foreach ($choices as $value => $text)
                            @php($selected = $type === 'date_preset' ? ($filterData[$type] ?? '') === $value : in_array($value, $filterData[$type] ?? []))
                            <button type="button" aria-pressed="{{ $selected ? 'true' : 'false' }}"
                                @if ($type === 'date_preset') wire:click="{{ $selected ? "removeFilter('date_preset')" : "setDateFilter('$value')" }}" x-on:click="close()"
                                @else wire:click="toggleQuickFilter('{{ $type }}', '{{ $value }}')" @endif>
                                {{ $text }} @if ($selected)<x-heroicon-m-check />@endif
                            </button>
                        @endforeach
                    </div>
                </x-filament::dropdown>
            @endforeach
            <button type="button" class="dt-facet" @click="advanced = !advanced" :aria-expanded="advanced" aria-controls="dt-advanced">
                <x-heroicon-o-adjustments-horizontal /><span>Filter lainnya</span>
            </button>
        </div>
    </div>
    <div class="dt-period-line">
        <div class="dt-work-period">
            <span id="dt-work-period-label">Periode kerja</span>
            <div class="dt-period-options" role="group" aria-labelledby="dt-work-period-label">
                @foreach (['all' => 'Semua waktu', 'today' => 'Hari ini', 'this_week' => 'Minggu ini', 'this_month' => 'Bulan ini'] as $value => $label)
                    <button type="button" wire:click="$set('filterData.work_period', '{{ $value }}')" aria-pressed="{{ $period === $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <button type="button" role="switch" class="dt-hide-completed" aria-checked="{{ $hideCompleted ? 'true' : 'false' }}" wire:click="toggleHideCompleted">
            <span class="dt-toggle-track" aria-hidden="true"></span>Sembunyikan tugas selesai
        </button>
    </div>
    @if ($chips)
        <div class="dt-chips">
            @foreach ($chips as $filter)
                <button type="button" wire:click="removeFilter('{{ $filter['type'] }}')" aria-label="Hapus filter {{ $filter['label'] }} {{ $filter['value'] }}">
                    {{ $filter['label'] }} · {{ $filter['value'] }} <x-heroicon-m-x-mark />
                </button>
            @endforeach
            <button class="dt-clear" type="button" wire:click="resetFilters">Reset filter</button>
        </div>
    @endif
    <div class="dt-advanced" id="dt-advanced" x-show="advanced" x-cloak>
        {{ $this->filterForm }}
        <div class="dt-form-actions"><button type="button" class="dt-button" wire:click="resetFilters">Reset filter</button><button type="button" class="dt-button dt-primary" @click="advanced = false; $root.querySelector('[aria-controls=dt-advanced]').focus()">Selesai</button></div>
    </div>
</div>
