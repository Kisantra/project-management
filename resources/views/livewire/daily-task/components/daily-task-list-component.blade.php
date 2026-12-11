<div class="dt-task-list">
    <livewire:daily-task.form.daily-task-filter-component :initial-filters="$currentFilters" />
    <div class="dt-results-head">
        <h2>{{ $viewMode === 'kanban' ? 'Papan tugas' : 'Daftar tugas' }}</h2>
        <span aria-live="polite">{{ number_format($totalTasks, 0, ',', '.') }} tugas</span>
    </div>
    <div class="dt-reveal" wire:key="view-content-{{ $viewMode }}-{{ $kanbanMountKey }}">
        @if ($viewMode === 'kanban')
            <livewire:daily-task.components.kanban-board-component :initial-filters="$currentFilters" :key="'kanban-'.$kanbanMountKey" />
        @else
            @php
                $groups = $groupBy === 'none' ? collect(['' => $paginatedTasks->getCollection()])->filter->isNotEmpty() : $groupedTasks;
                $labels = ['Pending' => 'Menunggu', 'In Progress' => 'Dikerjakan', 'Completed' => 'Selesai', 'Cancelled' => 'Dibatalkan', 'High' => 'Tinggi', 'Low' => 'Rendah', 'Urgent' => 'Mendesak'];
            @endphp
            <div class="dt-groups dt-ledger">
                @forelse ($groups as $groupName => $tasks)
                    @php
                        $groupKey = $this->getGroupKey($groupBy, $groupName);
                        $rows = $groupBy === 'none' ? $tasks : $this->getGroupTasks($groupName);
                        $done = $tasks->where('status', 'completed')->count();
                    @endphp
                    <section class="dt-group" wire:key="grp-{{ $groupKey }}" x-data="{ collapsed: false, selected: false }">
                        @if ($groupBy !== 'none')
                            <button type="button" class="dt-group-heading" @click="collapsed = !collapsed" :aria-expanded="!collapsed">
                                <x-heroicon-m-chevron-down class="dt-caret" /><strong>{{ in_array($groupBy, ['status', 'priority']) ? ($labels[$groupName] ?? $groupName) : $groupName }}</strong><b class="dt-count">{{ $tasks->count() }}</b>
                                <span class="dt-group-progress"><progress value="{{ $done }}" max="{{ $tasks->count() }}"></progress>{{ round(100 * $done / $tasks->count()) }}%</span>
                            </button>
                        @endif
                        <div x-show="!collapsed">
                            <div class="dt-task-row dt-row-head">
                                @if ($groupBy === 'none')<label><input type="checkbox" x-model="selected" aria-label="Sorot semua tugas di halaman ini"></label>@else<span></span>@endif
                                @foreach (['title' => 'Tugas', 'status' => 'Status', 'priority' => 'Prioritas', 'assignee' => 'Anggota', 'project' => 'Proyek', 'task_date' => 'Tenggat'] as $key => $name)
                                    @if ($groupBy === 'none' && in_array($key, ['title', 'status', 'priority', 'task_date']))
                                        <button type="button" wire:click="sortBy('{{ $key }}')">{{ $name }} @if ($sortBy === $key){{ $sortDirection === 'asc' ? '↑' : '↓' }}@endif</button>
                                    @else<span>{{ $name }}</span>@endif
                                @endforeach
                            </div>
                            @foreach ($rows as $task)
                                <div wire:key="row-{{ $groupKey }}-{{ $task->id }}" :class="{ 'dt-highlight': selected }">
                                    @include('components.daily-task.list.task-row')
                                </div>
                            @endforeach
                            @if ($groupBy !== 'none')
                                @if ($this->hasMoreInGroup($groupName))
                                    <button type="button" class="dt-more" wire:click="loadMoreInGroup(@js($groupName))">Muat lainnya ({{ $this->getRemainingCount($groupName) }})</button>
                                @endif
                                @if ($this->isCreatingTask($groupBy, $groupName))
                                    <form class="dt-inline-create" wire:submit="saveNewTask(@js($groupKey))">
                                        <input aria-label="Judul tugas baru" placeholder="Judul tugas baru" wire:model="newTaskData.{{ $groupKey }}.title" required x-init="$el.focus()">
                                        <button class="dt-button dt-primary" type="submit" wire:loading.attr="disabled">Simpan</button>
                                        <button class="dt-button" type="button" wire:click="cancelNewTask(@js($groupKey))">Batal</button>
                                    </form>
                                @else
                                    <button type="button" class="dt-add" wire:click="startCreatingTask(@js($groupBy), @js($groupName))"><x-heroicon-m-plus /> Tambah tugas</button>
                                @endif
                            @endif
                        </div>
                    </section>
                @empty
                    <div class="dt-empty"><x-heroicon-o-magnifying-glass /><strong>Tugas tidak ditemukan</strong><span>Coba kata kunci lain atau reset filter.</span>
                        <button type="button" class="dt-button" wire:click="$dispatch('resetFilters')">Reset filter</button>
                    </div>
                @endforelse
                @if ($groupBy === 'none' && $paginatedTasks->total())
                    <div class="dt-pagination"><x-filament::dropdown placement="top-start" :shift="true">
                        <x-slot name="trigger"><button type="button" class="dt-facet">{{ $perPage }} per halaman <x-heroicon-m-chevron-down /></button></x-slot>
                        <div class="dt-menu-options" aria-label="Tugas per halaman">
                            @foreach ($perPageOptions as $option)
                                <button type="button" wire:click="updatePerPage({{ $option }})" x-on:click="close()" aria-pressed="{{ $perPage === $option ? 'true' : 'false' }}">{{ $option }} per halaman</button>
                            @endforeach
                        </div>
                    </x-filament::dropdown><span>{{ $paginatedTasks->firstItem() }}–{{ $paginatedTasks->lastItem() }} dari {{ $paginatedTasks->total() }}</span>
                    {{ $paginatedTasks->links() }}</div>
                @endif
            </div>
        @endif
    </div>
    <livewire:daily-task.modals.daily-task-detail-modal />
</div>
