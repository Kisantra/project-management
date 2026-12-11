<section class="dt-register">
    <h2>Rincian tugas</h2>
    <div class="dt-tabs" role="group" aria-label="Status tugas">
        @foreach ($tabs as $key => $tab)
            <button type="button" wire:click="changeTab('{{ $key }}')" aria-pressed="{{ $activeTab === $key ? 'true' : 'false' }}">
                {{ $tab['label'] }} <b>{{ $this->statusCounts[$key] }}</b>
            </button>
        @endforeach
    </div>
    @php($tasks = match ($activeTab) {
        'pending' => $this->pendingTasks, 'in_progress' => $this->inProgressTasks,
        'completed' => $this->completedTasks, 'cancelled' => $this->cancelledTasks, default => $this->allTasks,
    })
    <div wire:key="daily-register-{{ $activeTab }}" class="dt-register-body dt-reveal" wire:loading.delay.class="dt-updating">
        @forelse ($tasks as $task)
            @include('livewire.daily-task.dashboard.partials.task-card-pill')
        @empty
            <div class="dt-empty"><x-heroicon-o-inbox /><strong>Tidak ada tugas</strong><span>Coba pilih periode atau status lain.</span></div>
        @endforelse
        @if ($this->hasMoreTasks($activeTab))
            <button type="button" class="dt-more" wire:click="loadMore('{{ $activeTab }}')" wire:loading.attr="disabled">Muat lebih banyak <x-heroicon-m-chevron-down /></button>
        @endif
    </div>
    <livewire:daily-task.modals.daily-task-detail-modal />
</section>
