@php
    $sources = $summary['sources'];
    $caseSource = $sources['explanation']['index_code'] ?? null;
    $stanceLabels = \App\Models\WorkingPaperIssueResponse::STANCES;
    $formatTotal = static fn ($value) => $value === null ? '—' : $rupiah($value);
    $withDispute = $points->whereNotNull('disputed_amount')->count();
    $withResponse = $points->whereNotNull('accepted_amount')->count();
@endphp
<div class="wp-eq wp-summary">
    <dl class="wp-eq-summary wp-summary-figures">
        <div><dt>Nilai dipersoalkan DJP</dt><dd>{{ $formatTotal($summary['disputed']) }}</dd>
            <small>{{ $caseSource ? $caseSource.' · '.$withDispute.' dari '.$points->count().' poin memiliki nilai' : 'Menunggu lembar A-1' }}</small></div>
        <div><dt>Nilai diakui kantor</dt><dd>{{ $formatTotal($summary['accepted']) }}</dd>
            <small>{{ $sources['response'] ? $sources['response']['index_code'].' · '.$withResponse.' dari '.$points->count().' poin terisi' : 'Menunggu lembar T-1' }}</small></div>
        <div><dt>Eksposur pokok dan sanksi</dt><dd>{{ $formatTotal($summary['exposure']) }}</dd>
            <small>{{ $sources['risk'] ? $sources['risk']['index_code'].' · '.$summary['assessed_risks'].' dari '.$summary['risk_count'].' risiko terhitung' : 'Menunggu lembar X-1' }}</small>
            @if (!$revision && ($sources['risk']['index_code'] ?? null) === 'X-1')
                <a class="wp-edit-link" href="?lembar=X#kertas-kerja">Buka X-1<x-heroicon-m-arrow-up-right class="pd-ic"/></a>
            @endif
        </div>
    </dl>

    <div class="wp-eq-toolbar">
        <h3 class="pd-h">Poin yang dipersoalkan <span class="wp-count">{{ $points->count() }}</span></h3>
        @if ($editable && !$revision && \App\Services\AI\WorkingPaperContext::enabled())
            <livewire:projects.components.case-readiness-panel :paper-id="$paper->id"
                :key="'case-readiness-'.$paper->id.'-'.$paper->lock_version" />
        @endif
        @unless ($revision)
            <div class="wp-eq-actions">
                @foreach (['A' => $caseSource, 'T' => $sources['response']['index_code'] ?? null] as $code => $index)
                    @if ($index === $code.'-1')
                        <a class="wp-edit-link" href="?lembar={{ $code }}#kertas-kerja">Buka {{ $index }}<x-heroicon-m-arrow-up-right class="pd-ic"/></a>
                    @endif
                @endforeach
            </div>
        @endunless
    </div>
    @if ($points->isNotEmpty())
        @if ($editable && !$revision && \App\Services\AI\WorkingPaperContext::enabled())
            <p class="wp-muted cr-note">Label “Dokumen lengkap” hanya menunjukkan bahwa kolom asumsi dan kebutuhan data di lembar penjelasan kosong. Periksa bukti dan tanggapan melalui Cek kesiapan kasus.</p>
        @endif
        <table class="wp-eq-table wp-lk-table">
            <caption class="sr-only">Ringkasan poin DJP dan tanggapan kantor</caption>
            <thead><tr><th scope="col">Poin DJP</th><th scope="col" class="num">Nilai DJP</th>
                <th scope="col">Kelengkapan data</th><th scope="col">Sikap kantor</th><th scope="col" class="num">Nilai diakui</th></tr></thead>
            <tbody>@foreach ($points as $item)
                <tr wire:key="summary-point-{{ $item['id'] }}">
                    <th scope="row"><small>Poin {{ $item['number'] }} · {{ $caseSource }}@if ($item['stance']) · {{ $sources['response']['index_code'] }}@endif</small>{{ $item['title'] }}</th>
                    <td class="num" data-label="Nilai DJP">{{ $formatTotal($item['disputed_amount']) }}</td>
                    <td data-label="Kelengkapan data"><x-working-paper.status-badge :status="$item['complete'] ? 'complete' : 'needs_confirmation'">{{ $item['complete'] ? 'Dokumen lengkap' : 'Masih berasumsi' }}</x-working-paper.status-badge></td>
                    <td data-label="Sikap kantor"><x-working-paper.status-badge :status="$item['stance']">{{ $stanceLabels[$item['stance']] ?? 'Belum ditetapkan' }}</x-working-paper.status-badge></td>
                    <td class="num" data-label="Nilai diakui">{{ $formatTotal($item['accepted_amount']) }}</td>
                </tr>
            @endforeach</tbody>
        </table>
    @else
        <p class="wp-register-empty">{{ $caseSource ? 'Belum ada poin di '.$caseSource.'.' : 'Belum ada lembar penjelasan yang terhubung untuk tahun pajak ini.' }}</p>
    @endif

    <div class="wp-eq-toolbar wp-summary-note-head">
        <h3 class="pd-h">Arahan pimpinan</h3>
        @if ($editable)<x-filament::button size="sm" color="gray" icon="heroicon-o-pencil-square" wire:click="editSummary">Ubah ringkasan</x-filament::button>@endif
    </div>
    <dl class="wp-summary-notes">
        @foreach (['leadership_note' => 'Catatan pimpinan', 'decision' => 'Keputusan yang diambil'] as $key => $label)
            <div><dt>{{ $label }}</dt><dd @class(['wp-muted' => blank($summary[$key])])>{{ filled($summary[$key]) ? $summary[$key] : 'Belum dicatat' }}</dd></div>
        @endforeach
    </dl>
    @include('livewire.projects.components.working-paper-history')
</div>
