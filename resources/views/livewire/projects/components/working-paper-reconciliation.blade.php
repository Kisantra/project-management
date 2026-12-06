@php
    $rows = $reconciliation['rows'];
    $compared = $reconciliation['compared'];
    $totals = $reconciliation['totals'];
    $number = [\App\Services\Projects\CoretaxPaper::class, 'number'];
    $money = static fn ($value) => (str_starts_with((string) $value, '-') ? '−Rp' : 'Rp').$number(ltrim((string) $value, '-'));
    $causes = \App\Services\Projects\ReconciliationPaper::CAUSES;
    $states = ['match' => ['ok', 'Cocok'], 'explained' => ['ok', 'Terjelaskan'],
        'partial' => ['none', 'Belum lengkap'], 'open' => ['warn', 'Perlu ditelusuri']];
@endphp
<div class="wp-eq wp-reconciliation" wire:key="rekon-{{ $paper->id }}-{{ $revision?->id ?? 'draft' }}" x-data="{ expanded: null }">
    <dl class="wp-eq-summary">
        <div><dt>Pos dibandingkan</dt><dd>{{ $compared }} <small>/ {{ count($rows) }}</small></dd></div>
        @foreach ($causes as $cause => $name)
            <div><dt>{{ $name }}</dt><dd>{{ $compared ? $money($totals[$cause]) : '—' }}</dd></div>
        @endforeach
    </dl>
    <div class="wp-eq-toolbar">
        <div><h3 class="pd-h">Perbandingan per pos</h3><p class="wp-eq-empty">Selisih dihitung dari nilai LK dikurangi SPT Tahunan.</p></div>
        @if ($editable)<x-filament::button size="sm" icon="heroicon-m-plus" wire:click="editReconciliation('position')">Tambah pos</x-filament::button>@endif
    </div>
    @if ($rows)
        <div class="wp-eq-scroll" role="region" tabindex="0" aria-label="Rekonsiliasi pos dalam rupiah">
            <table class="wp-eq-table">
                <caption class="sr-only">Nilai laporan keuangan dan SPT Tahunan per pos dalam rupiah</caption>
                <thead><tr><th scope="col">Pos</th><th scope="col" class="num">Menurut LK (Rp)</th><th scope="col" class="num">Menurut SPT (Rp)</th>
                    <th scope="col" class="num">Selisih (Rp)</th><th scope="col">Status</th>@if ($editable)<th scope="col"><span class="sr-only">Ubah pos</span></th>@endif</tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php
                            $id = $row['id'];
                            $detailId = 'pos-'.$this->getId().'-'.$id;
                            [$tone, $statusLabel] = $states[$row['state']];
                            $hasDetail = $row['note'] || $row['breakdowns'] || $row['state'] === 'open';
                        @endphp
                        <tr class="wp-eq-period" wire:key="pos-{{ $id }}">
                            <th scope="row">@if ($hasDetail)
                                <button type="button" class="wp-eq-month" x-on:click="expanded = expanded === {{ $id }} ? null : {{ $id }}"
                                    :aria-expanded="expanded === {{ $id }}" aria-controls="{{ $detailId }}">
                                    <x-heroicon-m-chevron-right aria-hidden="true"/>{{ $row['label'] }}
                                </button>
                            @else<span class="wp-eq-month-empty">{{ $row['label'] }}</span>@endif</th>
                            @foreach (['amount_a' => 'Menurut LK', 'amount_b' => 'Menurut SPT', 'difference' => 'Selisih'] as $key => $label)
                                <td class="num" data-label="{{ $label }}">{{ $number($row[$key]) }}</td>
                            @endforeach
                            <td class="wp-eq-state"><span class="pd-pill pd-t-{{ $tone }}">{{ $statusLabel }}</span></td>
                            @if ($editable)<td class="wp-eq-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                                label="Ubah {{ $row['label'] }}" wire:click="editReconciliation('position', {{ $id }})"/></td>@endif
                        </tr>
                        @if ($hasDetail)
                            <tr id="{{ $detailId }}" x-cloak x-show="expanded === {{ $id }}" wire:key="pos-detail-{{ $id }}">
                                <td class="wp-eq-detail" colspan="{{ $editable ? 6 : 5 }}"><dl>
                                    @foreach ($row['breakdowns'] as $part)<div><dt>{{ $causes[$part['cause']] }}</dt><dd>{{ $money($part['amount']) }}</dd></div>@endforeach
                                    @if ($row['state'] === 'open')<div><dt>Belum teralokasi</dt><dd>{{ $money($row['remaining']) }}</dd></div>@endif
                                    @if ($row['note'])<div><dt>Penyebab dan dasar</dt><dd>{{ $row['note'] }}</dd></div>@endif
                                </dl></td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
                <tfoot><tr><th scope="row">Total pos dibandingkan</th>
                    @foreach (['amount_a' => 'Menurut LK', 'amount_b' => 'Menurut SPT', 'difference' => 'Selisih'] as $key => $label)
                        <td class="num" data-label="{{ $label }}">{{ $compared ? $number($totals[$key]) : '—' }}</td>
                    @endforeach
                    <td colspan="{{ $editable ? 2 : 1 }}">{{ $reconciliation['open'] ? $reconciliation['open'].' pos perlu ditindaklanjuti' : 'Semua pos selesai ditelusuri' }}</td>
                </tr></tfoot>
            </table>
        </div>
    @else
        <p class="wp-register-empty">Belum ada pos rekonsiliasi.@if ($editable) Tambahkan pos dari laporan keuangan, misalnya pendapatan usaha atau beban penyusutan.@endif</p>
    @endif
    @include('livewire.projects.components.working-paper-history')
</div>
