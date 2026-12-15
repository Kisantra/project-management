@php
    $modalId = 'readiness-'.$this->getId();
    $choosing = $step === 'preview';
    $pending = $step === 'pending';
    $states = ['priority'=>'Prioritas','review'=>'Perlu ditinjau','clear'=>'Tanpa temuan'];
    $filters = ['all'=>'Semua','priority'=>'Prioritas','review'=>'Perlu ditinjau','ai'=>'Saran AI','clear'=>'Tanpa temuan'];
    $definitions = \App\Models\WorkingPaper::SHEETS;
    $year = $report ? $this->check->paper->tax_year : null;
@endphp
<div class="wp-ai cr-launch" x-data="{ wide: false, large: false }" x-bind:class="{ 'wp-ai-wide': wide, 'wp-ai-large': large }">
    <button type="button" class="wp-ai-toggle" wire:click="open" wire:loading.attr="disabled" aria-haspopup="dialog">
        <x-heroicon-o-clipboard-document-check/>Cek kesiapan kasus
    </button>
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" :close-button="false" sticky-header sticky-footer
        :close-by-clicking-away="false" width="7xl" display-classes="wp-ai-panel cr-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta"><strong><x-heroicon-o-clipboard-document-check/>R-1 · Kesiapan kasus</strong>
                        @if ($year)<span>Tahun pajak {{ $year }}</span>@endif
                    </div>
                    <h2 id="{{ $modalId }}-title">{{ $choosing ? 'Pilih data untuk AI' : 'Pemeriksaan lintas lembar' }}</h2>
                </div>
                <div class="wp-ai-tools">
                    <button type="button" x-on:click="large = !large" aria-label="Perbesar teks" x-bind:aria-pressed="large">
                        <span aria-hidden="true">A<span x-text="large ? '−' : '+'">+</span></span>
                    </button>
                    <button type="button" class="wp-ai-expand" x-on:click="wide = !wide" aria-label="Layar penuh" x-bind:aria-pressed="wide">
                        <x-heroicon-o-arrows-pointing-out x-show="!wide"/><x-heroicon-o-arrows-pointing-in x-show="wide" x-cloak/>
                    </button>
                    <button type="button" aria-label="Tutup" x-on:click="$dispatch('close-modal', { id: @js($modalId) })"><x-heroicon-o-x-mark/></button>
                </div>
            </div>
        </x-slot>
        @if ($step === 'stale')
            <div class="wp-ai-body wp-ai-preview"><p class="wp-ai-alert" role="alert">Sumber berubah sejak pemeriksaan terakhir. Periksa ulang agar hasil sesuai dengan lembar terbaru.</p></div>
        @elseif ($report)
            <div class="wp-ai-body wp-ai-reader cr-{{ $step }}" wire:key="cr-{{ $step }}-{{ $hash }}" x-data="{ showSources: false }" x-bind:class="{ 'wp-ai-show-sources': showSources }">
                <nav class="wp-ai-tabs" aria-label="Pemeriksaan kasus">
                    <button type="button" x-on:click="showSources = false" x-bind:aria-pressed="!showSources">{{ $choosing ? 'Pilihan poin' : 'Temuan' }}</button>
                    <button type="button" x-on:click="showSources = true" x-bind:aria-pressed="showSources">{{ $choosing ? 'Batasan data' : 'Lembar sumber' }}</button>
                </nav>
                @if ($choosing)
                    <article class="wp-ai-answer">
                        <h3>Periksa isi sebelum mengirim</h3>
                        <p class="cr-muted">Buka setiap poin untuk melihat teks yang akan diterima OpenAI. Pilih maksimal 25 poin. Pastikan data sensitif dalam teks bebas boleh dibagikan.</p>
                        @foreach ($preview as $key => $blocks)
                            <div class="cr-select" wire:key="cr-select-{{ $key }}">
                                <input type="checkbox" aria-label="Pilih poin {{ $report['points'][$key]['number'] }}" wire:model.live="selected" value="{{ $key }}">
                                <details>
                                    <summary>Poin {{ $report['points'][$key]['number'] }} · {{ $blocks[$report['scope']['A']['index_code']]['Judul'] ?? 'Tanpa judul' }}</summary>
                                    @foreach ($blocks as $code => $fields)
                                        <h4>{{ $code }}</h4>
                                        <dl>@foreach ($fields as $field => $value)
                                            <dt>{{ $field }}</dt><dd>{{ $value }}</dd>
                                        @endforeach</dl>
                                    @endforeach
                                </details>
                            </div>
                        @endforeach
                        <label class="cr-consent"><input type="checkbox" wire:model="confirmed">Saya telah memeriksa teks dan berwenang mengirim poin yang dipilih ke OpenAI.</label>
                    </article>
                    <aside class="wp-ai-sources">
                        <h3>{{ count($selected) }} dari {{ count($preview) }} poin dipilih</h3>
                        <p>AI membandingkan pertanyaan dan fakta, keterangan bukti pendukung, serta argumentasi dan sikap kantor. Setiap temuan perlu disertai kutipan.</p>
                        <h3>Tetap di aplikasi</h3>
                        <p>Berkas asli, kolom catatan internal, keputusan pimpinan, nilai terstruktur dan rincian E-1, K-1 serta X-1 tidak dikirim. Teks bebas masih bisa memuat identitas dan angka.</p>
                    </aside>
                @else
                    <article class="wp-ai-answer" aria-label="Hasil pemeriksaan">
                        @if ($pending)
                            <div class="wp-ai-wait" wire:poll.2s="checkProgress" role="status"><x-filament::loading-indicator/>AI sedang membandingkan keterangan dan menelusuri kutipan…</div>
                        @elseif ($step === 'failed' || $step === 'expired')
                            <p class="wp-ai-alert" role="alert">{{ $step === 'failed' ? 'Hasil AI belum tersedia atau kutipan tidak dapat diverifikasi.' : 'Hasil AI sudah kedaluwarsa.' }} Hasil pemeriksaan aplikasi tetap tersedia.</p>
                        @endif
                        <h3>{{ $counts['all'] ? ($counts['all'] - $counts['clear']).' dari '.$counts['all'].' poin perlu ditinjau' : 'Belum ada poin DJP' }}</h3>
                        <p class="cr-muted">{{ $counts['priority'] }} poin prioritas · {{ count($report['general']) }} temuan tingkat kasus
                            @if ($step === 'done') · AI menelaah {{ count($ai) }} poin @endif
                        </p>
                        @if ($counts['all'])
                            <div class="cr-filters" role="group" aria-label="Filter temuan">
                                @foreach ($filters as $id => $label)
                                    @if ($counts[$id] || $id === 'all' || $filter === $id)
                                        <button type="button" wire:click="$set('filter', '{{ $id }}')" aria-pressed="{{ $filter === $id ? 'true' : 'false' }}">{{ $label }} <span>{{ $counts[$id] }}</span></button>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                        @foreach ($groups as $key => $group)
                            <details class="cr-point" wire:key="cr-{{ $filter }}-{{ $key }}" @if ($loop->first) open @endif>
                                <summary>
                                    <x-heroicon-m-chevron-right/>
                                    <span><small>Poin {{ $group['number'] }}</small>{{ $group['title'] }}</span>
                                    <b class="cr-status" data-state="{{ $group['state'] }}">{{ $states[$group['state']] }}</b>
                                </summary>
                                <div class="cr-point-body">
                                    @if ($step === 'done')
                                        @if ($group['advice'])
                                            @foreach ($group['advice'] as $suggestion)
                                                <section class="cr-advice">
                                                    <h4><x-heroicon-o-sparkles/>AI · {{ \App\Services\AI\ReadinessAssistant::TYPES[$suggestion['kind']] }}</h4>
                                                    <p>{{ $suggestion['observation'] }}</p>
                                                    @foreach ($suggestion['citations'] as $citation)
                                                        <blockquote><b>{{ $citation['source'] }}</b> “{{ $citation['quote'] }}”</blockquote>
                                                    @endforeach
                                                    <p><strong>Langkah uji</strong> · {{ $suggestion['action'] }}</p>
                                                </section>
                                            @endforeach
                                        @else
                                            <p class="cr-muted">{{ isset($ai[$key]) ? 'AI tidak menemukan celah tambahan dalam teks yang ditelaah.' : 'Poin ini tidak dipilih untuk tinjauan AI.' }}</p>
                                        @endif
                                    @endif
                                    @if ($filter !== 'ai')
                                        @forelse ($group['findings'] as $finding)
                                            @include('livewire.projects.components.readiness-finding')
                                        @empty
                                            <p class="cr-muted">Pemeriksaan aplikasi tidak menemukan isian bermasalah pada sumber yang tersedia.</p>
                                        @endforelse
                                        @if ($group['support'])
                                            <p class="cr-muted">Bukti dengan keterangan · {{ implode(', ', $group['support']) }}</p>
                                        @endif
                                    @endif
                                </div>
                            </details>
                        @endforeach
                        @if ($report['general'] && $filter === 'all')
                            <section class="cr-general">
                                <h4>Temuan tingkat kasus</h4>
                                @foreach ($report['general'] as $finding)
                                    @include('livewire.projects.components.readiness-finding')
                                @endforeach
                            </section>
                        @endif
                    </article>
                    <aside class="wp-ai-sources">
                        <h3>Lembar sumber</h3>
                        <p>Buka lembar di tab baru untuk menindaklanjuti temuan. Periksa ulang setelah mengubah data.</p>
                        <div class="cr-scope">
                            @foreach ($report['scope'] as $sheet => $info)
                                <div>
                                    <span><b>{{ $info['index_code'] ?? $definitions[$sheet]['index'] }}</b> · {{ $definitions[$sheet]['label'] }}
                                        <small>{{ $info ? \App\Models\WorkingPaper::STATUSES[$info['status']].' · Revisi '.$info['revision_number'] : 'Tidak terhubung' }}</small>
                                    </span>
                                    @if ($info && $info['index_code'] === $definitions[$sheet]['index'])
                                        <a href="?lembar={{ $sheet }}#kertas-kerja" target="_blank" rel="noopener" aria-label="Buka {{ $info['index_code'] }}"><x-heroicon-m-arrow-up-right/></a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <p>Prioritas menandai kekurangan utama pada poin. Pemeriksaan hanya menilai isian dan tautan yang tersedia. Isi berkas asli dan keputusan akhir tetap perlu diperiksa tim.</p>
                        @unless ($pending)
                            <button class="cr-refresh" type="button" wire:click="refreshCheck" wire:loading.attr="disabled"><x-heroicon-o-arrow-path/>Periksa ulang data</button>
                            @if ($this->hasRequestPaper)
                                <a class="cr-refresh" href="?lembar=D#kertas-kerja" target="_blank" rel="noopener"><x-heroicon-m-arrow-up-right/>Buka permintaan data D-1</a>
                            @endif
                        @endunless
                    </aside>
                @endif
            </div>
        @endif
        <x-slot name="footer">
            <div class="cr-foot" wire:key="cr-foot-{{ $step }}">
                @if ($errors->any())<p role="alert" class="cr-error">{{ $errors->first() }}</p>@endif
                <div class="wp-ai-foot">
                    @if ($step === 'stale')
                        <x-filament::button wire:click="refreshCheck">Periksa ulang data</x-filament::button>
                    @elseif ($choosing)
                        <button type="button" class="wp-ai-secondary" wire:click="back">Kembali</button>
                        <x-filament::button wire:click="analyze" wire:loading.attr="disabled" x-bind:disabled="!$wire.confirmed || !$wire.selected.length">Analisis dengan AI</x-filament::button>
                    @elseif ($pending)
                        <span class="wp-ai-meta">Pemeriksaan tidak mengubah lembar.</span>
                    @elseif ($report)
                        @if ($lines)
                            <x-working-paper.copy-text label="Salin tindak lanjut" :text="'Tindak lanjut internal · '.$year.chr(10).chr(10).implode(chr(10).chr(10), $lines)"/>
                        @endif
                        @if ($report['points'])
                            <x-filament::button wire:click="preview" wire:loading.attr="disabled" icon="heroicon-o-sparkles">{{ $step === 'done' ? 'Tinjau ulang' : 'Tinjau dengan AI' }}</x-filament::button>
                        @endif
                    @endif
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
