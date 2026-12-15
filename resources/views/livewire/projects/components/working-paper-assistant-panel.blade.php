@php
    $modalId = 'wp-ai-'.$this->getId();
    $done = is_array($result);
    $busy = $result === 'pending';
    $input = $context['input'] ?? [];
    $sources = $input['sumber'] ?? [];
    $model = $done ? $result['model'] : config('services.openai.model');
    $reviewNote = 'Periksa hasil sebelum digunakan. Isi lembar tetap sama.';
    $titles = [
        'A-1' => 'Penjelasan kasus', 'T-1' => 'Argumentasi kantor', 'R-1' => 'Cakupan penilaian risiko',
    ];
    $copy = $done ? collect($result['sections'])->map(fn ($part) => implode("\n", array_filter([
        $part['headline'], $part['title'], $part['text'],
        $part['draft'] ? "Usulan redaksi untuk DJP\n".$part['draft'] : null,
        'Sumber · '.implode(', ', $part['sources']),
    ], fn ($line) => filled($line))))->implode("\n\n") : '';
@endphp
<div class="wp-ai" x-data="{ wide: false, large: false }"
    x-bind:class="{ 'wp-ai-wide': wide, 'wp-ai-large': large }"
    x-on:modal-closed.window="if ($event.detail.id === @js($modalId)) $wire.close()">
    <button type="button" class="wp-ai-toggle" wire:click="open" wire:loading.attr="disabled" wire:target="open" aria-haspopup="dialog">
        <x-heroicon-o-sparkles aria-hidden="true"/> Kisantra AI
    </button>
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" width="6xl"
        :close-button="false" sticky-header sticky-footer display-classes="wp-ai-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta">
                        <strong><x-heroicon-o-sparkles aria-hidden="true"/> Kisantra AI</strong>
                        @if ($context)
                            <span>{{ $input['lembar'] }} · <span class="wp-ai-year-label">Tahun pajak </span>{{ $input['tahun_pajak'] }}</span>
                        @endif
                    </div>
                    <h2 id="{{ $modalId }}-title">{{ $done ? match ($input['lembar']) {
                        'A-1' => 'Analisis kasus', 'T-1' => 'Tinjauan tanggapan', 'R-1' => 'Ringkasan kasus',
                    } : $action }}</h2>
                </div>
                <div class="wp-ai-tools">
                    <button type="button" x-on:click="large = !large" aria-label="Perbesar teks"
                        x-bind:aria-pressed="large" x-bind:title="large ? 'Ukuran teks normal' : 'Perbesar teks'">
                        <span aria-hidden="true">A<span x-text="large ? '−' : '+'">+</span></span>
                    </button>
                    <button type="button" class="wp-ai-expand" x-on:click="wide = !wide" aria-label="Layar penuh"
                        x-bind:aria-pressed="wide" x-bind:title="wide ? 'Kembali ke ukuran semula' : 'Layar penuh'">
                        <x-heroicon-o-arrows-pointing-out x-show="!wide" aria-hidden="true"/>
                        <x-heroicon-o-arrows-pointing-in x-show="wide" x-cloak aria-hidden="true"/>
                    </button>
                    <button type="button" aria-label="Tutup" title="Tutup" x-on:click="$dispatch('close-modal', { id: @js($modalId) })">
                        <x-heroicon-o-x-mark aria-hidden="true"/>
                    </button>
                </div>
                @if ($context && $context['options'])
                    <div class="wp-ai-choice">
                        <label class="sr-only" for="{{ $modalId }}-point">Pilih tanggapan</label>
                        <select id="{{ $modalId }}-point" wire:change="selectResponse($event.target.value)"
                            wire:loading.attr="disabled" wire:target="selectResponse,analyze" @disabled($busy)>
                            @foreach ($context['options'] as $id => $option)
                                <option value="{{ $id }}" @selected($id === $pointId)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif (isset($sources['A-1']))
                    <div class="wp-ai-choice">Poin {{ $sources['A-1']['poin'] }} · {{ $sources['A-1']['judul'] }}</div>
                @endif
            </div>
        </x-slot>

        @if ($context)
            <div class="wp-ai-body {{ $done ? 'wp-ai-reader' : 'wp-ai-preview' }}"
                wire:key="analysis-{{ $context['hash'] }}-{{ $done ? $requestId : 'preview' }}"
                x-data="{ showSources: false }" x-bind:class="{ 'wp-ai-show-sources': showSources }">
                @if ($stale)
                    <p class="wp-ai-alert" role="alert">Data sumber berubah. Periksa versi terbaru sebelum melanjutkan.</p>
                @elseif ($context['problem'])
                    <p class="wp-ai-alert" role="status">{{ $context['problem'] }}</p>
                @else
                    @if ($done)
                        <nav class="wp-ai-tabs" aria-label="Tampilan analisis">
                            <button type="button" x-on:click="showSources = false" x-bind:aria-pressed="!showSources">Hasil analisis</button>
                            <button type="button" x-on:click="showSources = true" x-bind:aria-pressed="showSources">Sumber ({{ count($sources) }})</button>
                        </nav>
                        <article class="wp-ai-answer" aria-label="Hasil analisis" tabindex="0">
                            @if ($error)<p class="wp-ai-alert" role="alert">{{ $error }}</p>@endif
                            <h3 aria-live="polite">{{ $result['sections'][0]['headline'] }}</h3>
                            @foreach ($result['sections'] as $section)
                                <section class="wp-ai-section">
                                    <div class="wp-ai-section-head">
                                        <h4>{{ $section['title'] }}</h4>
                                        <div class="wp-ai-links" role="group" aria-label="Rujukan {{ $section['title'] }}">
                                            @foreach ($section['sources'] as $source)
                                                @php $ref = $modalId.'-source-'.array_search($source, array_keys($sources), true); @endphp
                                                <button type="button" aria-controls="{{ $ref }}" aria-label="Buka sumber {{ $source }}"
                                                    title="{{ $titles[$source] ?? $sources[$source]['judul'] ?? 'Keterangan bukti' }}"
                                                    x-on:click="
                                                        showSources = true
                                                        const ref = document.getElementById($el.getAttribute('aria-controls'))
                                                        $nextTick(() => {
                                                            ref.open = true
                                                            const heading = ref.querySelector('summary')
                                                            heading.focus({preventScroll:true})
                                                            heading.scrollIntoView({block:'start'})
                                                        })
                                                    ">
                                                    {{ $source }}
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                    <p>{{ $section['text'] }}</p>
                                    @if ($section['draft'])
                                        <div class="wp-ai-draft">
                                            <div>
                                                <h5>Usulan redaksi untuk DJP</h5>
                                                <x-working-paper.copy-text label="Salin redaksi" :text="$section['draft']"/>
                                            </div>
                                            <blockquote>{{ $section['draft'] }}</blockquote>
                                        </div>
                                    @endif
                                </section>
                            @endforeach
                            <p class="wp-ai-reader-note">{{ $model }} · {{ $reviewNote }}</p>
                        </article>
                    @endif

                    <aside class="wp-ai-sources" aria-label="Sumber analisis" tabindex="0">
                        @if ($busy)
                            <div class="wp-ai-wait" wire:poll.3s role="status">
                                <x-filament::loading-indicator class="wp-ai-spinner"/> Memeriksa catatan dan rujukan…
                            </div>
                        @elseif ($result === 'failed')
                            <p class="wp-ai-alert" role="alert">Analisis gagal atau rujukannya tidak valid. Coba lagi atau hubungi admin.</p>
                        @elseif ($result === 'expired')
                            <p class="wp-ai-alert" role="alert">Waktu tunggu atau masa simpan hasil sudah habis. Silakan coba lagi.</p>
                        @endif
                        @if ($error && !$done)<p class="wp-ai-alert" role="alert">{{ $error }}</p>@endif

                        <h3>{{ $done || $busy ? 'Sumber analisis' : 'Data yang akan dikirim' }}</h3>
                        @if (!$done)
                            <p>OpenAI menerima teks di bawah ini, kode lembar, dan tahun pajak. Isi berkas dan catatan internal T-1 tidak disertakan.</p>
                            @if (!$busy)<p>Buka setiap sumber untuk memeriksa informasi sensitif sebelum mengirim.</p>@endif
                        @endif
                        @if ($input['lembar'] === 'T-1')
                            <p>Tanggapan dibandingkan dengan A-1 yang aktif pada tahun pajak yang sama.</p>
                        @elseif ($done && $input['lembar'] === 'A-1')
                            <p>Rujukan bukti berasal dari keterangan staf. AI tidak membaca isi berkas.</p>
                        @endif
                        @if ($done && $context['figures'])
                            <details class="wp-ai-totals" open>
                                <summary>Angka dari R-1 <x-heroicon-m-chevron-down class="wp-chevron" aria-hidden="true"/></summary>
                                @foreach ($context['figures'] as $figure)
                                    <div>
                                        <span>{{ $figure['label'] }}<small>{{ $figure['coverage'] }}</small></span>
                                        <b>{{ $figure['amount'] }}</b>
                                    </div>
                                @endforeach
                            </details>
                        @endif
                        @foreach ($sources as $code => $fields)
                            <details id="{{ $modalId }}-source-{{ $loop->index }}" wire:key="{{ $modalId }}-source-{{ $loop->index }}"
                                @if ($loop->first && !($done && $context['figures'])) open @endif>
                                <summary>
                                    <b>{{ $code }}</b>
                                    <span>{{ $titles[$code] ?? $fields['judul'] ?? 'Keterangan bukti' }}</span>
                                    <x-heroicon-m-chevron-down class="wp-chevron" aria-hidden="true"/>
                                </summary>
                                <dl>
                                    @foreach ($fields as $field => $value)
                                        <div>
                                            <dt>{{ match ($field) {
                                                'sikap_tim_konsultan' => 'Sikap tim konsultan', 'jumlah_risiko' => 'Jumlah risiko',
                                                'keterangan_bukti' => 'Keterangan bukti', 'pertanyaan' => 'Pertanyaan DJP',
                                                'dipersoalkan' => 'Nilai dipersoalkan', 'diakui' => 'Nilai diakui',
                                                default => ucfirst(str_replace('_', ' ', $field)),
                                            } }}</dt>
                                            <dd>{{ in_array($field, ['dipersoalkan', 'diakui'], true) && filled($value)
                                                ? 'Rp'.\App\Services\Projects\CoretaxPaper::number($value)
                                                : ($value ?? 'Belum diisi') }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </details>
                        @endforeach
                    </aside>
                @endif
            </div>
        @endif
        <x-slot name="footer">
            @if ($context)
                <div class="wp-ai-foot">
                    <div class="wp-ai-meta">
                        <span>{{ $model }}</span>
                        @if ($done)<span>{{ $reviewNote }}</span>@endif
                    </div>
                    @if ($stale)
                        <x-filament::button wire:click="open">Muat sumber terbaru</x-filament::button>
                    @elseif ($context['problem'] || $busy)
                        <button type="button" class="wp-ai-secondary" x-on:click="$dispatch('close-modal', { id: @js($modalId) })">Tutup</button>
                    @elseif ($done)
                        <button class="wp-ai-secondary" type="button" wire:click="analyze" wire:loading.attr="disabled">
                            <x-heroicon-o-arrow-path aria-hidden="true"/> Analisis ulang
                        </button>
                        <x-working-paper.copy-text label="Salin hasil" :text="$copy"/>
                    @else
                        <x-filament::button icon="heroicon-o-sparkles" wire:click="analyze" wire:loading.attr="disabled">
                            {{ $result ? 'Coba lagi' : $action }}
                        </x-filament::button>
                    @endif
                </div>
            @endif
        </x-slot>
    </x-filament::modal>
</div>
