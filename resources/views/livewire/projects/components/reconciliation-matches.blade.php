@php
    $counts = $report['counts'];
    $hasFindings = count($report['results']) > $counts['excluded'] + $counts['match'];
@endphp
<div class="rc-sums" aria-live="polite">
    @foreach ($labels as $side => $label)
        <div><small>{{ strtoupper($side) }} · {{ $label }}</small><strong>{{ $money($report['totals'][$side]) }}</strong></div>
    @endforeach
    <div><small>Selisih A − B</small><strong>{{ $money($report['totals']['difference']) }}</strong></div>
</div>
<div class="rc-intro">
    <div>
        <h3>{{ $report['lineCount'] }} baris sumber · {{ $counts['match'] }} {{ $annual ? 'pos' : 'pasangan' }} cocok</h3>
        <p class="rc-muted">{{ $counts['excluded'] }} baris dikecualikan. {{ $hasFindings ? 'OpenAI hanya menerima pola temuan, jumlah, masa dan arah selisih saat Anda meminta analisis.' : 'Tidak ada temuan lain untuk dianalisis.' }}</p>
    </div>
    @if ($hasFindings)
        <button type="button" class="wp-ai-toggle" wire:click="assist" wire:loading.attr="disabled" @disabled($busy)><x-heroicon-o-sparkles/>{{ $advice ? 'Analisis ulang' : 'Analisis selisih' }}</button>
    @endif
</div>
@if ($report['issues'])
    <p class="rc-warning" role="alert">{{ implode(' ', $report['issues']) }}
        @if ($counts['duplicate']) Total sementara masih mencakup baris ganda. @endif
        @if ($counts['invalid']) Baris tidak valid belum dijumlahkan. @endif
    </p>
@endif
@if ($advice)
    <details class="rc-advice" open wire:key="rc-advice-{{ md5(json_encode($advice)) }}">
        <summary><x-heroicon-o-sparkles/>Saran pemeriksaan AI · {{ count($advice) }} pola</summary>
        @foreach ($advice as $flag => $tip)
            <div><b>{{ $statusNames[$flag] }}</b><p>{{ $tip['hypothesis'] }} {{ $tip['check'] }}</p></div>
        @endforeach
    </details>
@endif
<div class="rc-tools">
    <input type="search" aria-label="Cari transaksi" placeholder="{{ $annual ? 'Cari nama pos' : 'Cari nomor atau pihak' }}" wire:model.live.debounce.300ms="search">
    <select aria-label="Filter hasil" wire:model.live="filter">
        <option value="all">Semua status ({{ count($report['results']) }})</option>
        @foreach ($counts as $status => $qty)
            @if ($qty || $filter === $status)<option value="{{ $status }}">{{ $statusNames[$status] }} ({{ $qty }})</option>@endif
        @endforeach
    </select>
    <small>{{ $count }} hasil · Pilih baris untuk melihat sumber</small>
</div>
<div class="rc-head rc-grid"><span>{{ $annual ? 'Nama pos' : 'Transaksi' }}</span><span>Nilai A</span><span>Nilai B</span><span>Selisih</span><span>Status</span></div>
@forelse ($rows as $index => $row)
    @php $status = $row['status']; $group = $row['lines']; @endphp
    <details class="rc-match" wire:key="match-{{ $index }}-{{ $status }}-{{ md5(json_encode($group)) }}">
        <summary class="rc-grid">
            <span class="rc-name"><x-heroicon-m-chevron-right/><b>{{ $row['label'] }}</b></span>
            @foreach (['a','b'] as $side)<span data-label="Nilai {{ strtoupper($side) }}">{{ $money($row['sums'][$side]) }}</span>@endforeach
            <span data-label="Selisih">{{ $money($row['difference']) }}</span>
            <span>@foreach ($row['flags'] as $flag)<b class="rc-flag" data-status="{{ $flag }}">{{ $statusNames[$flag] }}</b>@endforeach</span>
        </summary>
        <div class="rc-detail">
            @if ($status === 'duplicate')<p>Nomor atau pos ini muncul beberapa kali di sisi yang sama. Cek apakah transaksi diimpor berulang atau dicatat dalam beberapa baris yang sah.</p>@endif
            @if ($status === 'candidate')<p>Tanggal, pihak, dan nilai sama. Pastikan kedua baris merujuk transaksi yang sama.</p>@endif
            <div class="rc-pair">
                @foreach ($group as $side => $lines)
                    <section>
                        <h4><span class="rc-letter">{{ strtoupper($side) }}</span>{{ $labels[$side] }}</h4>
                        @forelse ($lines as $line)
                            @php
                                [$tableId, $number] = explode('-', $line['id']);
                                $source = $draft['tables'][$tableId];
                                $headers = $source['rows'][$chosen[$tableId]['header']]['cells'];
                            @endphp
                            <div class="rc-source">
                                <b>{{ \App\Services\Projects\ReconciliationDraft::sourceLabel($source, (int) $number) }}</b>
                                @if ($line['error'])<p class="rc-warning">{{ $line['error'] }}</p>@endif
                                <dl>@foreach ($source['rows'][$number]['cells'] as $col => $value)
                                    <dt>{{ $col }} · {{ $headers[$col] ?? 'Kolom' }}</dt><dd>{{ $value }}</dd>
                                @endforeach</dl>
                                <button type="button" class="rc-link" wire:click="toggleRow('{{ $line['id'] }}')" wire:loading.attr="disabled" @disabled($busy)>
                                    {{ $status === 'excluded' ? 'Kembalikan' : 'Kecualikan' }} baris {{ $number }}
                                </button>
                            </div>
                        @empty <p class="rc-muted">Tidak ada baris pasangan.</p>@endforelse
                    </section>
                @endforeach
            </div>
        </div>
    </details>
@empty
    <p class="rc-muted">Tidak ada transaksi yang sesuai dengan filter.</p>
@endforelse
