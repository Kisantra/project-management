@php
    $scenarios = $penalty['scenarios'];
    $bases = \App\Services\Projects\PenaltyPaper::BASES;
    $number = [\App\Services\Projects\CoretaxPaper::class, 'number'];
    $date = [\App\Support\TaxPeriod::class, 'date'];
@endphp
<div class="wp-eq wp-penalty">
    <div class="wp-eq-toolbar">
        <h3 class="pd-h">Perbandingan skenario <span class="wp-count">{{ count($scenarios) }}</span></h3>
        @if ($editable)<x-filament::button size="sm" icon="heroicon-m-plus" wire:click="editPenaltyScenario">Tambah skenario</x-filament::button>@endif
    </div>
    @if ($scenarios)
        <table class="wp-eq-table wp-lk-table">
            <caption class="sr-only">Perbandingan pokok, bunga, dan total per skenario</caption>
            <thead><tr><th scope="col">Skenario</th><th scope="col" class="num">Pokok kurang bayar</th><th scope="col" class="num">Tarif / bulan</th>
                <th scope="col" class="num">Bulan</th><th scope="col" class="num">Bunga</th><th scope="col" class="num">Total</th>
                @if ($editable)<th scope="col"><span class="sr-only">Ubah skenario</span></th>@endif</tr></thead>
            <tbody>
                @foreach ($scenarios as $row)
                    @php
                        $assessment = $row['legal_basis'] === 'pasal_13_2';
                        $period = explode('-', $row['tax_period']);
                        $periodLabel = isset($period[1]) ? \App\Support\TaxPeriod::label((int) $period[1], $period[0]) : 'Tahun '.$period[0];
                    @endphp
                    <tr wire:key="penalty-{{ $row['id'] }}">
                        <th scope="row">
                            <details class="wp-penalty-details">
                                <summary><x-heroicon-m-chevron-right aria-hidden="true"/><span>{{ $row['name'] }}<small>{{ $periodLabel }}</small></span></summary>
                                <dl>
                                    <div><dt>Dasar sanksi</dt><dd>{{ $bases[$row['legal_basis']] }}</dd></div>
                                    @unless ($assessment)<div><dt>Jatuh tempo</dt><dd>{{ $date($row['basis_date']) }}</dd></div>@endunless
                                    <div><dt>Mulai bunga</dt><dd>{{ $date($row['start_date']) }}</dd></div>
                                    <div><dt>{{ $assessment ? 'Asumsi terbit SKPKB' : 'Asumsi pembayaran' }}</dt><dd>{{ $date($row['assumed_end_date']) }}</dd></div>
                                    <div><dt>Sumber tarif</dt><dd>@if ($row['rate_reference'])<a class="wp-edit-link" href="{{ $row['rate_url'] }}" target="_blank" rel="noopener noreferrer">{{ $row['rate_reference'] }}</a>@else Asumsi manual @endif</dd></div>
                                </dl>
                            </details>
                        </th>
                        <td class="num" data-label="Pokok kurang bayar">{{ $rupiah($row['principal']) }}</td>
                        <td class="num" data-label="Tarif per bulan"><span>{{ $number($row['monthly_rate']) }}%<small>{{ $row['rate_reference'] ? 'KMK' : 'Asumsi' }}</small></span></td>
                        <td class="num" data-label="Jumlah bulan">{{ $row['months'] }}</td>
                        <td class="num" data-label="Bunga">{{ $rupiah($row['interest']) }}</td>
                        <td class="num" data-label="Total"><strong>{{ $rupiah($row['total']) }}</strong></td>
                        @if ($editable)<td class="wp-lk-edit"><x-filament::icon-button icon="heroicon-o-pencil-square" color="gray" size="sm" label="Ubah skenario {{ $row['name'] }}" wire:click="editPenaltyScenario({{ $row['id'] }})"/></td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="wp-inventory-formula">Bunga = pokok × tarif bulanan × jumlah bulan. Bagian bulan dihitung penuh hingga 24 bulan. Bunga simulasi dibulatkan ke rupiah terdekat.</p>
    @else
        <p class="wp-register-empty">Belum ada skenario. @if ($editable)Tambahkan skenario untuk menghitung pokok dan bunga.@endif</p>
    @endif
    @include('livewire.projects.components.working-paper-history')
</div>
