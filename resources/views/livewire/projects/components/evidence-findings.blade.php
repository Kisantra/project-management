@php
    $citations = collect($result['findings'])->pluck('citations')->collapse()->groupBy('ref');
    $refs = $citations->keys()->all();
    $rupiah = \App\Models\CaseIssue::rupiah(...);
    $over = str_starts_with($totals['remaining'] ?? '', '-');
@endphp
<div class="wp-ai-body wp-ai-reader ev-reader" wire:key="evidence-results-{{ $requestId }}"
    x-data="{ active: 0, showSources: false, reveal(i) { this.active = i; this.showSources = true; this.$nextTick(() => this.$refs.sources.scrollTo(0,0)) } }"
    x-bind:class="{ 'wp-ai-show-sources': showSources }">
    <nav class="wp-ai-tabs" aria-label="Pemeriksaan bukti">
        <button type="button" x-on:click="showSources = false" x-bind:aria-pressed="!showSources">Temuan ({{ count($result['findings']) }})</button>
        <button type="button" x-on:click="showSources = true" x-bind:aria-pressed="showSources">Sumber ({{ count($refs) }})</button>
    </nav>
    <article class="wp-ai-answer" aria-label="Hasil analisis bukti" tabindex="0">
        <h3>{{ $point['title'] }}</h3>
        <p class="ev-summary">{{ $result['summary'] }}</p>
        @if ($point['disputed_amount'] !== null)
            <div class="ev-totals" aria-live="polite">
                <div><small>Nilai DJP</small><b>{{ $rupiah($point['disputed_amount']) }}</b></div>
                <div><small>Dipilih staf</small><b>{{ $totals ? $rupiah($totals['total']) : '—' }}</b></div>
                <div><small>{{ $over ? 'Melebihi nilai' : 'Sisa selisih' }}</small><b>{{ $totals ? $rupiah(ltrim($totals['remaining'], '-')) : '—' }}</b></div>
            </div>
            @if ($over)
                <p role="alert" class="wp-ai-alert">Periksa duplikasi. Jumlah pilihan melebihi nilai yang dipersoalkan.</p>
            @else
                <p class="ev-muted">Centang nominal setelah memeriksa sumber. Hitung setiap transaksi sekali. Sisa selisih adalah simulasi untuk peninjauan.</p>
            @endif
        @else
            <p class="ev-muted">Nilai DJP belum disebutkan. Pemeriksaan ini hanya menilai isi bukti.</p>
        @endif
        @foreach ($result['findings'] as $i => $finding)
            <section class="wp-ai-section ev-finding" wire:key="ev-finding-{{ $i }}">
                <div class="wp-ai-section-head">
                    <span class="ev-kind ev-{{ $finding['kind'] }}">{{ \App\Services\AI\EvidenceReview::KINDS[$finding['kind']] }}</span>
                    <div class="wp-ai-links">
                        @foreach (collect($finding['citations'])->unique('ref') as $ref)
                            @php $idx = array_search($ref['ref'], $refs, true); @endphp
                            <button type="button" x-on:click="reveal({{ $idx }})" x-bind:aria-pressed="active === {{ $idx }}">
                                {{ $ref['code'] }} · {{ $ref['label'] }}
                            </button>
                        @endforeach
                    </div>
                </div>
                <h4>{{ $finding['title'] }}</h4>
                <p>{{ $finding['description'] }}</p>
                @if ($finding['amount'] !== null)
                    <label class="ev-check"><input type="checkbox" wire:model.live="selected" value="{{ $i }}">Perhitungkan {{ $rupiah($finding['amount']) }}</label>
                @endif
            </section>
        @endforeach
        <div class="wp-ai-draft"><h5>Langkah berikutnya</h5><p>{{ $result['next'] }}</p></div>
    </article>
    <aside class="wp-ai-sources" aria-label="Rujukan dokumen" x-ref="sources" tabindex="0">
        <div class="ev-source-picker">
            <h3>Periksa sumber</h3>
            <select class="ev-select" aria-label="Rujukan dokumen" x-model.number="active" x-on:change="$refs.sources.scrollTo(0, 0)">
                @foreach ($citations as $rows)
                    <option value="{{ $loop->index }}">{{ $rows->first()['code'] }} · {{ $rows->first()['label'] }}</option>
                @endforeach
            </select>
        </div>
        @foreach ($citations as $rows)
            @php
                $source = $rows->first();
                $doc = $manifest[$source['code']];
                $url = route('projects.evidence.file', [$context->paper->project_id, $doc['id']]);
            @endphp
            <div x-show="active === {{ $loop->index }}" x-cloak class="ev-source" wire:key="ev-source-{{ $requestId }}-{{ $loop->index }}">
                <div class="ev-document">
                    <h4>{{ $doc['name'] }}</h4>
                    <small>{{ \App\Models\CaseEvidence::ORIGINS[$doc['origin']] }} · {{ $source['label'] }}</small>
                </div>
                @if (isset($source['page']))
                    @include('livewire.projects.components.evidence-page', ['position' => $loop->index])
                    <div class="ev-excerpts">
                        <h5>Kutipan yang dibaca AI</h5>
                        @foreach ($rows->pluck('quote')->filter(fn ($quote) => filled($quote))->unique() as $quote)<blockquote>{{ $quote }}</blockquote>@endforeach
                        @if ($source['matched'] === null)
                            <p class="wp-ai-alert">Teks halaman tidak tersedia untuk pencocokan otomatis. Periksa setiap angka pada PDF asli.</p>
                        @elseif ($rows->containsStrict('matched', false))
                            <p class="wp-ai-alert">Ada kutipan yang tidak ditemukan persis di teks halaman. Periksa PDF asli.</p>
                        @else
                            <p class="ev-muted">Kutipan ditemukan di teks halaman. Periksa konteks dan kesesuaian transaksi.</p>
                        @endif
                    </div>
                @else
                    <a href="{{ $url }}?download=1" download><x-heroicon-o-arrow-down-tray/>Unduh tabel asli</a>
                    <h5>Nilai sel dari berkas</h5>
                    @if ($source['heading'])<small>Judul kolom dari baris {{ $source['heading']['number'] }}</small>@endif
                    <dl>
                        @foreach ($source['cells'] as $col => $value)
                            <div><dt>{{ $col }}</dt><dd>@if (isset($source['heading']['labels'][$col]))<small>{{ $source['heading']['labels'][$col] }}</small>@endif{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                @endif
            </div>
        @endforeach
    </aside>
</div>
