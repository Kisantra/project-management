@php
    $accounts = $cash['rows'];
    $totals = $cash['totals'];
    $comparison = $cash['comparison'];
    $amounts = \App\Services\Projects\CashTestPaper::AMOUNTS;
    $money = static fn ($value) => $value === null ? '—' : (str_starts_with((string) $value, '-') ? '−Rp' : 'Rp').\App\Services\Projects\CoretaxPaper::number(ltrim((string) $value, '-'));
@endphp
<div class="wp-eq wp-cash">
    <dl class="wp-eq-summary wp-summary-figures">
        @foreach ($amounts as $key => $label)
            <div><dt>{{ $label }}</dt><dd>{{ $money($totals[$key]) }}</dd>
                @if ($cash['counts'][$key] < count($accounts))<small>{{ $cash['counts'][$key] }} dari {{ count($accounts) }} rekening terisi</small>@endif
            </div>
        @endforeach
    </dl>
    <div class="wp-eq-toolbar">
        <h3 class="pd-h">Mutasi per rekening <span class="wp-count">{{ count($accounts) }}</span></h3>
        @if ($editable)<x-filament::button size="sm" icon="heroicon-m-plus" wire:click="editCashTest('account')">Tambah rekening</x-filament::button>@endif
    </div>
    @if ($accounts)
        <table class="wp-eq-table wp-lk-table">
            <caption class="sr-only">Uji mutasi masuk per rekening dalam rupiah</caption>
            <thead><tr><th scope="col">Rekening / bank</th><th scope="col" class="num">Mutasi masuk</th><th scope="col" class="num">Bukan omzet</th>
                <th scope="col">Penjelasan pengurang</th><th scope="col" class="num">Indikasi omzet</th>
                @if ($editable)<th scope="col"><span class="sr-only">Ubah rekening</span></th>@endif</tr></thead>
            <tbody>@foreach ($accounts as $row)
                <tr wire:key="cash-account-{{ $row['id'] }}">
                    <th scope="row">{{ $row['bank'] }}</th>
                    <td class="num" data-label="Mutasi masuk">{{ $money($row['inflow']) }}</td>
                    <td class="num" data-label="Bukan omzet">{{ $money($row['non_revenue']) }}</td>
                    <td data-label="Penjelasan pengurang"><span class="wp-cash-note">{{ filled($row['note']) ? $row['note'] : '—' }}</span></td>
                    <td class="num" data-label="Indikasi omzet"><strong>{{ $money($row['turnover']) }}</strong></td>
                    @if ($editable)<td class="wp-lk-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                        label="Ubah rekening {{ $row['bank'] }}" wire:click="editCashTest('account', {{ $row['id'] }})"/></td>@endif
                </tr>
            @endforeach</tbody>
        </table>
    @else
        <p class="wp-register-empty">Belum ada rekening. @if ($editable)Tambahkan mutasi masuk dari rekening koran untuk memulai pengujian.@endif</p>
    @endif

    <section aria-label="Perbandingan dengan laporan keuangan">
        <div class="wp-eq-toolbar wp-summary-note-head">
            <h3 class="pd-h">Perbandingan dengan laporan keuangan</h3>
            <div class="wp-eq-actions">
                @if (!$revision && $comparison['source_id'])
                    <a class="wp-edit-link" href="{{ route('filament.admin.resources.projects.view', ['record' => $project, 'lembar' => 'K']).'#kertas-kerja' }}">Buka K-1<x-heroicon-m-arrow-up-right class="pd-ic"/></a>
                @endif
                @if ($editable && $comparison['has_positions'])
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-adjustments-horizontal" wire:click="editCashTest('reference')">{{ $comparison['label'] ? 'Ubah pos' : 'Pilih pos' }}</x-filament::button>
                @endif
            </div>
        </div>
        @if ($comparison['label'] !== null)
            <dl class="wp-summary-notes wp-cash-comparison">
                <div><dt>{{ $comparison['label'] }} · K-1</dt><dd>{{ $money($comparison['revenue']) }}</dd></div>
                <div><dt>Selisih indikasi omzet terhadap LK</dt><dd>{{ $money($comparison['difference']) }}</dd></div>
            </dl>
            @if ($comparison['revenue'] === null)<p class="wp-inventory-formula">Nilai menurut LK belum diisi pada pos pembanding.</p>
            @elseif ($totals['turnover'] === null)<p class="wp-inventory-formula">Selisih tersedia setelah mutasi masuk dan nilai bukan omzet terisi untuk setiap rekening.</p>@endif
        @else
            <p class="wp-register-empty">{{ match (true) {
                !$comparison['source_id'] => 'Belum ada K-1 untuk tahun pajak ini.',
                !$comparison['has_positions'] => 'Belum ada pos rekonsiliasi di K-1.',
                $comparison['position_id'] !== null => 'Pos pembanding sebelumnya sudah tidak tersedia di K-1.',
                default => 'Belum ada pos pendapatan K-1 yang dipilih sebagai pembanding.',
            } }}</p>
        @endif
    </section>
    @include('livewire.projects.components.working-paper-history')
</div>
