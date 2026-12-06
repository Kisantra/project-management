@php
    $eq = $equalization;
    $number = [\App\Services\Projects\CoretaxPaper::class, 'number'];
    $money = static fn ($value) => $value === null ? '—' : (str_starts_with((string) $value, '-') ? '−Rp' : 'Rp').$number(ltrim((string) $value, '-'));
    $causes = \App\Services\Projects\EqualizationPaper::CAUSES;
    $states = ['empty' => ['none', 'Belum diisi'], 'partial' => ['none', 'Belum lengkap'], 'match' => ['ok', 'Cocok'],
        'open' => ['warn', 'Perlu ditelusuri'], 'explained' => ['ok', 'Terjelaskan']];
@endphp
<div class="wp-eq" wire:key="eq-{{ $paper->id }}-{{ $revision?->id ?? 'draft' }}" x-data="{ page: 'months', openMonth: null }">
    <dl class="wp-eq-summary">
        <div><dt>Masa dibandingkan</dt><dd>{{ $eq['compared'] }} <small>/ 12</small></dd></div>
        <div><dt>Selisih buku − DPP <small>· masa dibandingkan</small></dt><dd>{{ $money($eq['difference']) }}</dd></div>
        <div><dt>Berpotensi koreksi</dt><dd>{{ $money($eq['compared'] ? $eq['correction'] : null) }}</dd></div>
    </dl>
    <div class="wp-eq-toolbar">
        <div class="wp-d-nav" role="group" aria-label="Tampilan ekualisasi">
            <button type="button" :aria-pressed="page === 'months'" x-on:click="page = 'months'">Per masa</button>
            <button type="button" :aria-pressed="page === 'causes'" x-on:click="page = 'causes'">Rekap penyebab</button>
        </div>
        @if ($editable)
            <div class="wp-eq-actions">
                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="editEqualization('import')">Ambil angka</x-filament::button>
                <x-filament::icon-button size="sm" icon="heroicon-o-adjustments-horizontal" color="gray" label="Ubah judul kolom" wire:click="editEqualization('labels')"/>
            </div>
        @endif
    </div>
    <section x-show="page === 'months'" aria-label="Ekualisasi per masa">
        <div class="wp-eq-scroll" tabindex="0" role="region" aria-label="Perbandingan bulanan dalam rupiah">
            <table class="wp-eq-table">
                <caption class="sr-only">Perbandingan per masa dalam rupiah. Selisih adalah peredaran buku dikurangi DPP.</caption>
                <thead><tr><th scope="col">Masa</th><th scope="col" class="num">{{ $header['label_a'] }} (Rp)</th><th scope="col" class="num">{{ $header['label_b'] }} (Rp)</th>
                    <th scope="col" class="num">Selisih (Rp)</th><th scope="col">Penelusuran</th>@if ($editable)<th scope="col"><span class="sr-only">Ubah masa</span></th>@endif</tr></thead>
                <tbody>
                @foreach ($eq['rows'] as $row)
                    @php
                        $m = $row['month'];
                        $monthName = \App\Support\TaxPeriod::NAMES[$m];
                        [$tone, $label] = $states[$row['state']];
                        $hasDetail = $row['source_a'] || $row['source_b'] || $row['note'] || $row['breakdowns'];
                        $detailId = 'eq-'.$this->getId().'-'.$m;
                    @endphp
                    <tr class="wp-eq-period" data-state="{{ $row['state'] }}" wire:key="eq-month-{{ $m }}">
                        <th scope="row">@if ($hasDetail)
                            <button type="button" class="wp-eq-month" x-on:click="openMonth = openMonth === {{ $m }} ? null : {{ $m }}"
                                :aria-expanded="openMonth === {{ $m }}" aria-controls="{{ $detailId }}">
                                <x-heroicon-m-chevron-right aria-hidden="true"/>{{ $monthName }}
                            </button>
                        @else<span class="wp-eq-month-empty">{{ $monthName }}</span>@endif</th>
                        @foreach (['amount_a' => $header['label_a'], 'amount_b' => $header['label_b'], 'difference' => 'Selisih'] as $key => $columnLabel)
                            <td data-label="{{ $columnLabel }}" @class(['num','wp-eq-blank' => $row[$key] === null])>{{ $number($row[$key]) }}</td>
                        @endforeach
                        <td class="wp-eq-state">@if ($row['state'] === 'empty')<span class="wp-eq-empty">{{ $label }}</span>@else<span class="pd-pill pd-t-{{ $tone }}">{{ $label }}</span>@endif</td>
                        @if ($editable)<td class="wp-eq-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square" label="Ubah masa {{ $monthName }}" wire:click="editEqualization('month', {{ $m }})"/></td>@endif
                    </tr>
                    @if ($hasDetail)
                        <tr x-cloak x-show="openMonth === {{ $m }}" id="{{ $detailId }}" wire:key="eq-detail-{{ $m }}">
                            <td colspan="{{ $editable ? 6 : 5 }}" class="wp-eq-detail">
                                <dl>
                                    @if ($row['source_a'])<div><dt>Sumber buku</dt><dd>{{ $row['source_a'] }}</dd></div>@endif
                                    @if ($row['source_b'])<div><dt>Sumber DPP</dt><dd>{{ $row['source_b'] }}</dd></div>@endif
                                    @if ($row['note'])<div><dt>Penjelasan</dt><dd>{{ $row['note'] }}</dd></div>@endif
                                    @foreach ($row['breakdowns'] as $part)
                                        <div><dt>{{ $causes[$part['cause']] }}</dt><dd>{{ $money($part['amount']) }}@if ($part['note']) · {{ $part['note'] }}@endif</dd></div>
                                    @endforeach
                                    @if ($row['state'] === 'open')<div><dt>Sisa alokasi</dt><dd>{{ $money($row['remaining']) }}</dd></div>@endif
                                </dl>
                            </td>
                        </tr>
                    @endif
                @endforeach
                </tbody>
                <tfoot><tr><th scope="row">Total tercatat</th><td class="num" data-label="{{ $header['label_a'] }}">{{ $number($eq['total_a']) }}</td><td class="num" data-label="{{ $header['label_b'] }}">{{ $number($eq['total_b']) }}</td>
                    <td class="num" data-label="Selisih">{{ $number($eq['difference']) }}</td><td colspan="{{ $editable ? 2 : 1 }}">{{ $eq['open'] }} masa perlu ditelusuri</td></tr></tfoot>
            </table>
        </div>
    </section>
    <section x-cloak x-show="page === 'causes'" aria-label="Rekap penyebab selisih">
        @if ($eq['causes'])
            <table class="wp-eq-table wp-eq-recap"><thead><tr><th scope="col">Penyebab selisih</th><th scope="col" class="num">Jumlah (Rp)</th></tr></thead><tbody>
                @foreach ($causes as $key => $name)
                    @if (isset($eq['causes'][$key]))<tr><th scope="row">{{ $name }}</th><td class="num">{{ $number($eq['causes'][$key]) }}</td></tr>@endif
                @endforeach
            </tbody></table>
        @else<p class="wp-register-empty">Belum ada rincian penyebab. Rincian dapat ditambahkan saat mengubah masa yang berselisih.</p>@endif
    </section>
    @include('livewire.projects.components.working-paper-history')
</div>
