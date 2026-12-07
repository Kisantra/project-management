<header class="ag-header">
    <h1>Kalender</h1>
    <div class="ag-header-actions">
        <div class="ag-modes" role="group" aria-label="Tampilan kalender">
            @foreach (['month' => 'Bulan', 'week' => 'Minggu'] as $key => $label)
                <button type="button" wire:click="setMode('{{ $key }}')" aria-pressed="{{ $mode === $key ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <x-filament::button icon="heroicon-m-plus" wire:click="openCreate">Tambah agenda</x-filament::button>
    </div>
</header>
