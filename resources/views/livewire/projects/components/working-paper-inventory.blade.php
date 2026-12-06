@php
    $columns = \App\Services\Projects\InventoryPaper::COLUMNS;
    $number = [\App\Services\Projects\CoretaxPaper::class, 'number'];
    $states = ['matched' => 'Cocok', 'discrepancy' => 'Berselisih', 'incomplete' => 'Belum lengkap'];
@endphp
<div class="wp-eq wp-inventory">
    <div class="wp-eq-toolbar">
        <div>
            <h3 class="pd-h">Pergerakan persediaan</h3>
            @if ($inventory['rows'])
                <p class="wp-eq-empty">{{ $inventory['compared'] }} dari {{ count($inventory['rows']) }} barang diuji · {{ $inventory['different'] }} berselisih</p>
            @endif
        </div>
        @if ($editable)
            <x-filament::button size="sm" icon="heroicon-m-plus" wire:click="editInventoryItem">Tambah barang</x-filament::button>
        @endif
    </div>
    @if ($inventory['rows'])
        <table class="wp-eq-table wp-lk-table">
            <caption class="sr-only">Arus barang menurut satuan masing-masing</caption>
            <thead><tr><th scope="col">Barang</th>
                @foreach ($columns as $label)<th scope="col" class="num">{{ $label }}</th>@endforeach
                @if ($editable)<th scope="col"><span class="sr-only">Ubah barang</span></th>@endif
            </tr></thead>
            <tbody>
                @foreach ($inventory['rows'] as $row)
                    <tr wire:key="inventory-item-{{ $row['id'] }}">
                        <th scope="row">{{ $row['item'] }} <span class="wp-inventory-unit">({{ $row['unit'] }})</span></th>
                        @foreach ($columns as $key => $label)
                            <td class="num" data-label="{{ $label }}">
                                @if ($key === 'difference')
                                    <span class="wp-inventory-result"><strong>{{ $number($row[$key]) }}</strong>
                                        <x-working-paper.status-badge :status="$row['state']">{{ $states[$row['state']] }}</x-working-paper.status-badge>
                                    </span>
                                @else
                                    {{ $number($row[$key]) }}
                                @endif
                            </td>
                        @endforeach
                        @if ($editable)<td class="wp-lk-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                            label="Ubah barang {{ $row['item'] }}" wire:click="editInventoryItem({{ $row['id'] }})"/></td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="wp-inventory-formula">Seharusnya terjual = persediaan awal + pembelian/produksi − persediaan akhir.
            Selisih = seharusnya terjual − dilaporkan terjual.</p>
        @if ($inventory['totals'])
            <details class="wp-history">
                <summary>Total per satuan<x-heroicon-m-chevron-down class="wp-chevron"/></summary>
                <p>Total mencakup barang dengan keempat kuantitas terisi.</p>
                <table class="wp-eq-table wp-lk-table">
                    <caption class="sr-only">Total kuantitas barang yang telah diuji, menurut satuan</caption>
                    <thead><tr><th scope="col">Satuan</th>@foreach ($columns as $label)<th scope="col" class="num">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($inventory['totals'] as $unit => $totals)
                            <tr><th scope="row">{{ $unit }}</th>
                                @foreach ($columns as $key => $label)<td class="num" data-label="{{ $label }}">{{ $number($totals[$key]) }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        @endif
    @else
        <p class="wp-register-empty">Belum ada barang yang dicatat.@if ($editable) Tambahkan barang pertama dari kartu stok atau rekap persediaan klien.@endif</p>
    @endif
    @include('livewire.projects.components.working-paper-history')
</div>
