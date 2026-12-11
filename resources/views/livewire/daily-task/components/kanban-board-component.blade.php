<div>
    <div class="dt-board-shell" wire:key="board-columns-{{ implode('-', array_keys($visibleColumns)) }}" x-data="{ lane: @js(array_key_first($visibleColumns)) }">
        <div class="dt-mobile-lanes" role="group" aria-label="Kolom papan">
            @foreach ($visibleColumns as $status => $config)
                <button type="button" data-status="{{ $status }}" @click="lane = '{{ $status }}'" :aria-pressed="lane === '{{ $status }}'">
                    {{ $config['title'] }} <b>{{ $columnTotals->get($status, 0) }}</b>
                </button>
            @endforeach
        </div>
        <div class="dt-board" wire:loading.delay.class="dt-updating">
            @foreach ($visibleColumns as $status => $config)
                @php
                    $tasks = $kanbanTasks->get($status, collect());
                    $total = $columnTotals->get($status, 0);
                    $limit = $config['limit'];
                @endphp
                <section class="dt-lane" :class="{ 'dt-lane-active': lane === '{{ $status }}' }" data-status="{{ $status }}" wire:key="lane-{{ $status }}">
                    <header class="dt-lane-head">
                        <span class="dt-lane-dot" aria-hidden="true"></span>
                        <h2>{{ $config['title'] }}</h2><b class="dt-count">{{ $total }}</b>
                        @if ($limit)<span class="dt-capacity" @if ($total >= $limit) data-full @endif title="Batas tugas yang dapat dikerjakan bersamaan">{{ $total }} / {{ $limit }}</span>@endif
                        @if ($currentFormStatus !== $status && (!$limit || $total < $limit))
                            <button type="button" class="dt-lane-add" aria-label="Tambah tugas {{ strtolower($config['title']) }}" title="Tambah tugas" wire:click="startCreatingKanbanTask('{{ $status }}')"><x-heroicon-m-plus /></button>
                        @endif
                    </header>
                    @if ($currentFormStatus === $status)
                        <form class="dt-lane-form dt-reveal" wire:submit="saveKanbanTask('{{ $status }}')" wire:key="create-{{ $status }}">
                            {{ $this->form }}
                            <div class="dt-form-actions">
                                <button type="button" class="dt-button" wire:click="cancelKanbanTask('{{ $status }}')">Batal</button>
                                <button type="submit" class="dt-button dt-primary" wire:loading.attr="disabled">Simpan tugas</button>
                            </div>
                        </form>
                    @endif
                    <div class="dt-lane-cards" data-status="{{ $status }}" data-full="{{ $limit && $total >= $limit ? 'true' : 'false' }}"
                        x-data="{ destroy() { window.Sortable.get(this.$el)?.destroy() } }"
                        x-init="window.Sortable.create($el, {
                            group: $wire.$id, sort: false, draggable: '.dt-ticket', handle: '.dt-grip',
                            animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 160,
                            ghostClass: 'dt-ghost', chosenClass: 'dt-chosen',
                            onMove: event => event.to.dataset.full !== 'true',
                            onEnd(event) {
                                if (event.from === event.to) return;
                                const status = event.to.dataset.status;
                                event.from.insertBefore(event.item, event.from.children[event.oldIndex] || null);
                                $wire.handleTaskMoved(Number(event.item.dataset.taskId), status, event.newIndex);
                            }
                        })">
                        @forelse ($tasks as $task)
                            @include('components.daily-task.partials.kanban-task-card')
                        @empty
                            <p class="dt-lane-empty">Belum ada tugas {{ strtolower($config['title']) }}.</p>
                        @endforelse
                    </div>
                    @if ($total > $tasks->count())
                        <button type="button" class="dt-more" wire:click="loadMoreTasksInColumn('{{ $status }}')" wire:loading.attr="disabled"
                            x-intersect.once="$wire.loadMoreTasksInColumn('{{ $status }}')">Muat tugas lainnya ({{ $total - $tasks->count() }})</button>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</div>
