<div class="ag-tools">
    <label class="ag-search">
        <x-heroicon-m-magnifying-glass />
        <input type="search" wire:model.live.debounce.300ms="q" placeholder="Cari agenda" aria-label="Cari agenda, klien, atau lokasi">
    </label>
    @php $filterCount = (int) ($status !== 'all') + (int) ($kind !== '') + (int) (bool) $participant + (int) $mine; @endphp
    <div class="ag-filter" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false; $refs.toggle.focus()">
        <button type="button" class="ag-filter-button" x-ref="toggle" @click="open = !open" :aria-expanded="open" aria-controls="agenda-filters">
            <x-heroicon-m-adjustments-horizontal /> Filter @if ($filterCount)<b>{{ $filterCount }}</b>@endif
        </button>
        <div id="agenda-filters" x-show="open" x-cloak x-transition.opacity.duration.150ms class="ag-popover">
            <fieldset>
                <legend>Status agenda</legend>
                <div class="ag-options">
                    @foreach (['all' => 'Semua', 'scheduled' => 'Terjadwal', 'done' => 'Selesai', 'late' => 'Terlewat'] as $key => $label)
                        <button type="button" wire:click="setStatusFilter('{{ $key }}')" aria-pressed="{{ $status === $key ? 'true' : 'false' }}">{{ $label }} <span>{{ $counts[$key] }}</span></button>
                    @endforeach
                </div>
            </fieldset>
            <fieldset>
                <legend>Jenis agenda</legend>
                <div class="ag-options">
                    <button type="button" wire:click="setKindFilter('')" aria-pressed="{{ $kind === '' ? 'true' : 'false' }}">Semua jenis</button>
                    @foreach ($kindsMeta as $key => $meta)
                        <button type="button" wire:click="setKindFilter('{{ $key }}')" aria-pressed="{{ $kind === $key ? 'true' : 'false' }}">{{ $meta['label'] }}</button>
                    @endforeach
                </div>
            </fieldset>
            <details class="ag-people">
                <summary>Peserta <span>{{ $participants[$participant] ?? 'Semua peserta' }}</span><x-heroicon-m-chevron-down /></summary>
                <div class="ag-options">
                    <button type="button" wire:click="setParticipant(null)" aria-pressed="{{ ! $participant ? 'true' : 'false' }}">Semua peserta</button>
                    @foreach ($participants as $id => $name)
                        <button type="button" wire:click="setParticipant({{ $id }})" aria-pressed="{{ $participant === $id ? 'true' : 'false' }}">{{ $name }}</button>
                    @endforeach
                </div>
            </details>
            <div class="ag-popover-foot">
                <button type="button" wire:click="toggleMine" aria-pressed="{{ $mine ? 'true' : 'false' }}" class="ag-mine"><x-heroicon-o-user /> Agenda saya</button>
                @if ($hasFilters)<button type="button" wire:click="clearFilters" class="ag-link">Hapus filter</button>@endif
            </div>
        </div>
    </div>
</div>
