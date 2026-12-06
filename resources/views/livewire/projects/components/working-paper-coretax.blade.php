@php
    $streams = \App\Services\Projects\CoretaxPaper::STREAMS;
    $tabs = ['overview' => 'Ikhtisar'] + $streams + ['checks' => 'Pengujian silang'];
    $months = collect($coretax['months'])->groupBy('stream');
    $slips = collect($coretax['slips']);
    $rowsFor = fn ($key) => $key === 'withholding_received' ? $slips : $months->get($key, collect());
    $fmt = [\App\Services\Projects\CoretaxPaper::class, 'number'];
    $filledStreams = collect(array_keys($streams))->filter(fn ($key) => $rowsFor($key)->isNotEmpty())->count();
    $received = $ctTab === 'withholding_received';
    $monthNames = \App\Support\TaxPeriod::NAMES;
@endphp
<div class="wp-ct">
    <nav class="wp-ct-tabs" aria-label="Bagian Lembar C">
        @foreach ($tabs as $key => $label)
            <button type="button" wire:click="selectCoretax('{{ $key }}')" aria-pressed="{{ $ctTab === $key ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </nav>
    <section class="wp-ct-section" wire:key="ct-view-{{ $ctTab }}-{{ $revision?->id ?? 'live' }}" aria-label="{{ $tabs[$ctTab] }}">
        @if ($ctTab === 'overview')
            <div class="wp-register-heading"><div><h3>Ikhtisar tahun pajak {{ $coretax['header']['tax_year'] }}</h3>
                <p>{{ $coretax['header']['client'] }} · {{ $filledStreams }} dari 5 kelompok data terisi</p></div></div>
            <div class="wp-ct-scroll" tabindex="0" aria-label="Ringkasan kelompok data">
                <table class="wp-ct-table"><thead><tr><th>Kelompok data</th><th>Cakupan</th><th class="num">Pajak tercatat (Rp)</th><th class="num">Menurut SPT (Rp)</th></tr></thead><tbody>
                @foreach ($streams as $key => $label)
                    @php $list = $rowsFor($key); $sum = $coretax['totals'][$key]; @endphp
                    <tr><th scope="row"><button type="button" class="wp-ct-link" wire:click="selectCoretax('{{ $key }}')">{{ $label }}<x-heroicon-m-chevron-right class="pd-ic"/></button></th>
                        <td>{{ $key === 'withholding_received' ? $list->count().' bupot' : $list->pluck('month')->unique()->count().' dari 12 masa' }}</td>
                        <td class="num">{{ $fmt($sum['tax_amount']) }}</td><td class="num">{{ $fmt($sum['reported_tax'] ?? null) }}</td></tr>
                @endforeach
                </tbody></table>
            </div>
            <p class="wp-ct-footnote">Angka merangkum masa yang sudah terisi. Untuk faktur masukan, uji SPT menggunakan PPN yang dapat dikreditkan.</p>
            @php $mismatches = collect($coretax['checks'])->where('mismatch', '>', 0); @endphp
            @if ($mismatches->isNotEmpty() || $coretax['duplicate'] || $coretax['missing'])
                <h4 class="wp-ct-subtitle">Perlu ditelusuri</h4>
                <dl class="wp-ct-findings">
                    @foreach ($mismatches as $name => $check)
                        <div><dt>{{ $name }}</dt><dd><button type="button" class="wp-ct-link" wire:click="selectCoretax('{{ $check['stream'] }}')">{{ $check['mismatch'] }} baris berselisih · Selisih neto Rp{{ $fmt($check['net']) }}<x-heroicon-m-chevron-right class="pd-ic"/></button></dd></div>
                    @endforeach
                    @if ($coretax['duplicate'] || $coretax['missing'])
                        <div><dt>Bupot diterima</dt><dd><button type="button" class="wp-ct-link" wire:click="selectCoretax('withholding_received')">{{ implode(' · ', array_filter([$coretax['duplicate'] ? count($coretax['duplicate']).' nomor ganda' : null, $coretax['missing'] ? $coretax['missing'].' bupot tanpa nomor atau NPWP' : null])) }}<x-heroicon-m-chevron-right class="pd-ic"/></button></dd></div>
                    @endif
                </dl>
            @endif
        @elseif ($ctTab === 'checks')
            <div class="wp-register-heading"><div><h3>Pengujian silang</h3><p>Selisih dihitung per masa dari arsip transaksi dikurangi SPT.</p></div></div>
            <div class="wp-ct-scroll" tabindex="0" aria-label="Hasil perbandingan dengan SPT">
                <table class="wp-ct-table"><thead><tr><th>Pengujian</th><th>Baris diuji</th><th>Hasil</th><th class="num">Selisih neto (Rp)</th></tr></thead><tbody>
                    @foreach ($coretax['checks'] as $name => $check)
                        <tr><th scope="row"><button type="button" class="wp-ct-link" wire:click="selectCoretax('{{ $check['stream'] }}')">{{ $name }}</button></th>
                            <td>{{ $check['compared'] }} dari {{ $check['compared'] + $check['pending'] }} tercatat</td>
                            <td><span @class([
                                'wp-ct-attention' => $check['mismatch'],
                                'pd-pill pd-t-ok' => $check['compared'] && ! $check['pending'] && ! $check['mismatch'],
                            ])>{{ $check['mismatch'] ? $check['mismatch'].' baris berselisih' : ($check['compared'] ? ($check['pending'] ? 'Sebagian cocok' : 'Cocok') : 'Belum diuji') }}</span></td>
                            <td class="num">{{ $fmt($check['net']) }}</td></tr>
                    @endforeach
                </tbody></table>
            </div>
            <h4 class="wp-ct-subtitle">Identitas bukti potong diterima</h4>
            <dl class="wp-ct-findings">
                <div><dt>Nomor digunakan lebih dari sekali</dt><dd>{{ $slips->isEmpty() ? 'Belum diuji' : count($coretax['duplicate']).' nomor' }}
                    @if ($coretax['duplicate']) · {{ implode(', ', $coretax['duplicate']) }}@endif</dd></div>
                <div><dt>Bupot tanpa nomor atau NPWP</dt><dd>{{ $slips->isEmpty() ? 'Belum diuji' : $coretax['missing'].' bupot' }}</dd></div>
            </dl>
        @else
            @php
                $rows = $rowsFor($ctTab);
                $columns = \App\Services\Projects\CoretaxPaper::COLUMNS[$ctTab];
                $pairs = \App\Services\Projects\CoretaxPaper::CHECKS[$ctTab] ?? [];
                $issued = $ctTab === 'withholding_issued';
            @endphp
            <div class="wp-register-heading"><div><h3>{{ $streams[$ctTab] }}</h3><p>{{ $coretax['header']['client'] }} · Tahun {{ $coretax['header']['tax_year'] }} · Nilai dalam rupiah</p></div>
                @if ($editable)<div class="wp-actions">
                    <x-filament::button size="sm" icon="heroicon-o-arrow-down-tray" wire:click="editCoretax('import')">Ambil dari laporan</x-filament::button>
                </div>@endif
            </div>
            @if (!$received)
                <div class="wp-ct-scroll" tabindex="0" aria-label="Rekap per masa">
                    <table class="wp-ct-table wp-ct-months"><thead><tr><th>Masa</th>@if ($issued)<th>Jenis PPh</th>@endif
                        @foreach ($columns as $label)<th class="num">{{ $label }}</th>@endforeach
                        @foreach ($pairs as $label => $pair)<th class="num">{{ count($pairs) === 1 ? 'Selisih' : 'Selisih '.($pair[1] === 'reported_base' ? 'DPP' : 'PPN') }}</th>@endforeach
                        @if ($editable)<th><span class="sr-only">Tindakan</span></th>@endif</tr></thead><tbody>
                    @foreach ($monthNames as $month => $name)
                        @forelse ($rows->where('month', $month) as $row)
                            <tr><th scope="row">{{ $name }}</th>@if ($issued)<td>{{ $row['tax_type'] }}</td>@endif
                                @foreach ($columns as $field => $label)<td class="num">{{ $fmt($row[$field]) }}</td>@endforeach
                                @foreach ($pairs as $pair)
                                    @php $diff = \App\Services\Projects\CoretaxPaper::difference($row, $pair); @endphp
                                    <td @class(['num', 'wp-ct-attention' => $diff !== null && (float) $diff != 0])>{{ $diff === null ? 'Belum diuji' : $fmt($diff) }}</td>
                                @endforeach
                                @if ($editable)
                                    <td><div class="wp-actions">
                                        <button type="button" class="wp-edit-link" wire:click="editCoretax('comparison', {{ $row['id'] }})" aria-label="Pembanding SPT {{ $name }} {{ $row['tax_type'] }}">Pembanding SPT</button>
                                        <x-filament::icon-button icon="heroicon-o-trash" size="sm" color="gray" label="Hapus baris {{ $name }} {{ $row['tax_type'] }}" wire:click="editCoretax('remove', {{ $row['id'] }})"/>
                                    </div></td>
                                @endif
                            </tr>
                            @if (filled($row['note']) || filled($row['source_label']))
                                <tr class="wp-ct-note"><td></td><td colspan="{{ count($columns) + count($pairs) + (int) $issued + (int) $editable }}">{{ implode(' · ',array_filter([$row['source_label'], $row['note']], fn ($v) => filled($v))) }}</td></tr>
                            @endif
                        @empty
                            <tr><th scope="row">{{ $name }}</th><td class="wp-ct-blank" colspan="{{ count($columns) + count($pairs) + (int) $issued + (int) $editable }}">Belum ada data</td></tr>
                        @endforelse
                    @endforeach
                    </tbody><tfoot><tr><th scope="row" colspan="{{ $issued ? 2 : 1 }}">Total tercatat</th>
                        @foreach ($columns as $field => $label)<td class="num">{{ $fmt($coretax['totals'][$ctTab][$field]) }}</td>@endforeach
                        @foreach ($pairs as $label => $pair)<td class="num">{{ $fmt($coretax['checks'][$label]['net']) }}</td>@endforeach
                        @if ($editable)<td></td>@endif</tr></tfoot></table>
                </div>
                <p class="wp-ct-footnote">Total selisih mencakup baris dengan kedua angka terisi. Tanda — berarti angka belum tersedia.</p>
            @elseif ($slips->isNotEmpty())
                <div class="wp-ct-scroll" tabindex="0" aria-label="Bukti potong diterima">
                    <table class="wp-ct-table"><thead><tr><th>Masa</th><th>Jenis / nomor bupot</th><th>Pemotong / NPWP</th><th class="num">DPP</th><th class="num">Tarif (%)</th><th class="num">PPh dipotong</th>@if ($editable)<th>Tindakan</th>@endif</tr></thead><tbody>
                    @foreach ($slips as $slip)
                        <tr><th scope="row">{{ $monthNames[$slip['month']] }}</th>
                            <td>{{ $slip['tax_type'] }}<small>{{ $slip['slip_number'] ?: 'Nomor belum diisi' }}@if (in_array(mb_strtoupper(trim($slip['slip_number'] ?? '')), $coretax['duplicate'], true)) · Nomor ganda @endif</small>@if ($slip['source_label'])<small>{{ $slip['source_label'] }}</small>@endif</td>
                            <td>{{ $slip['withholder_name'] }}<small>{{ $slip['withholder_npwp'] ?: 'NPWP belum diisi' }}</small></td>
                            @foreach ($columns as $field => $label)<td class="num">{{ $fmt($slip[$field]) }}</td>@endforeach
                            @if ($editable)<td><x-filament::icon-button icon="heroicon-o-trash" size="sm" color="gray" label="Hapus bupot {{ $slip['slip_number'] ?: $slip['withholder_name'] }}" wire:click="editCoretax('remove', {{ $slip['id'] }})"/></td>@endif</tr>
                    @endforeach
                    </tbody><tfoot><tr><th colspan="3">Total tercatat</th><td class="num">{{ $fmt($coretax['totals'][$ctTab]['base_amount']) }}</td><td></td><td class="num">{{ $fmt($coretax['totals'][$ctTab]['tax_amount']) }}</td>@if ($editable)<td></td>@endif</tr></tfoot></table>
                </div>
            @else
                <p class="wp-register-empty">Belum ada bukti potong diterima untuk tahun ini.</p>
            @endif
            <div class="wp-ct-source-heading"><h4>Sumber data</h4>@if ($editable)<button class="wp-edit-link" wire:click="editCoretax('source')">Ubah sumber</button>@endif</div>
            <dl class="wp-ct-findings">
                @foreach (($received ? [$ctTab => 'Arsip transaksi'] : [$ctTab => 'Arsip transaksi', $ctTab.'.reported' => 'Pembanding SPT']) as $key => $label)
                    @php $source = $coretax['sources'][$key] ?? null; @endphp
                    <div><dt>{{ $label }}</dt><dd>@if ($source){{ $source['source_label'] }} · {{ \App\Support\TaxPeriod::date($source['as_of_date']) }}
                        @if ($source['case_evidence_id'])<button class="wp-edit-link" wire:click="download({{ $source['case_evidence_id'] }})"><x-heroicon-o-arrow-down-tray class="pd-ic"/>{{ $source['document'] }}</button>@endif
                        @else Belum dicatat @endif</dd></div>
                @endforeach
            </dl>
        @endif
    </section>
    @include('livewire.projects.components.working-paper-history')
</div>
