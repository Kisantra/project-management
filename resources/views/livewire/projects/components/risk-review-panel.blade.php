@php
    $modalId = 'risk-review-'.$this->getId();
    $ready = in_array($step, ['ready', 'simulate'], true);
    $money = static fn ($value) => $value === null ? 'Belum dihitung' : \App\Models\CaseIssue::rupiah($value);
    $strategies = \App\Services\Projects\RiskPaper::RECOMMENDATIONS;
    $levels = \App\Services\AI\RiskAssistant::LEVELS;
    $pending = $step === 'pending';
    $row = $source['row'] ?? [];
    $title = match ($step) {
        'preview','failed' => 'Periksa sumber',
        'pending' => 'Menganalisis risiko',
        'ready' => 'Hasil analisis risiko',
        'simulate' => 'Simulasi eksposur',
        default => 'Analisis risiko',
    };
    $references = $input['sumber'] ?? $source['base'] ?? [];
@endphp
<div class="wp-ai xr-launch" x-data="{ wide: false, large: false }" x-bind:class="{ 'wp-ai-wide': wide, 'wp-ai-large': large }">
    <button type="button" class="wp-ai-toggle" wire:click="open" wire:loading.attr="disabled" aria-haspopup="dialog">
        <x-heroicon-o-sparkles/>Analisis risiko
    </button>
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" :close-button="false"
        :close-by-clicking-away="false" sticky-header sticky-footer width="7xl" display-classes="wp-ai-panel td-panel xr-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta">
                        <strong><x-heroicon-o-sparkles/>Kisantra AI</strong>
                        @if ($ctx)<span>X-1 · {{ $ctx->paper->tax_year }}</span>@endif
                    </div>
                    <h2 id="{{ $modalId }}-title">{{ $title }}</h2>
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
                @if ($ctx && $ctx->points->isNotEmpty())
                    <div class="wp-ai-choice">
                        @if ($step === 'choose')
                            <select aria-label="Pilih poin DJP" wire:change="choose($event.target.value)" wire:loading.attr="disabled">
                                @foreach ($ctx->points as $id => $choice)
                                    <option value="{{ $id }}" @selected($issueId === $id)>Poin {{ $choice['number'] }} · {{ $choice['title'] }}</option>
                                @endforeach
                            </select>
                        @elseif ($row)
                            Poin {{ $row['number'] }} · {{ $row['title'] }}
                        @endif
                    </div>
                @endif
            </div>
        </x-slot>
        @if ($ctx && ($step === 'stale' || !$source))
            <div class="wp-ai-body wp-ai-preview">
                <p class="wp-ai-alert" role="alert">{{ $step === 'stale' ? 'Sumber berubah atau waktu peninjauan sudah habis. Muat ulang sumber untuk menilai kembali.' : ($errors->first() ?: 'Tambahkan poin di A-1 untuk tahun pajak ini terlebih dahulu.') }}</p>
            </div>
        @elseif ($ctx)
            <div class="wp-ai-body wp-ai-reader" wire:key="risk-{{ $issueId }}-{{ $step }}"
                x-data="{ showSources: false }" x-bind:class="{ 'wp-ai-show-sources': showSources }">
                <nav class="wp-ai-tabs" aria-label="Tampilan analisis risiko">
                    <button type="button" x-on:click="showSources = false" x-bind:aria-pressed="!showSources">{{ match ($step) { 'simulate' => 'Simulasi', 'ready' => 'Penilaian', 'choose' => 'Pilih sumber', default => 'Ringkasan' } }}</button>
                    <button type="button" x-on:click="showSources = true" x-bind:aria-pressed="showSources">Sumber ({{ count($references) }})</button>
                </nav>
                <article class="wp-ai-answer">
                    @if ($step === 'choose')
                        @include('livewire.projects.components.response-draft-choices')
                    @elseif ($step === 'simulate')
                        @include('livewire.projects.components.risk-simulation')
                    @elseif ($ready)
                        <h3>{{ $row['title'] }}</h3>
                        <dl class="xr-rating">
                            <div><dt>Risiko</dt><dd data-level="{{ $result['level'] }}">{{ $levels[$result['level']] }}</dd></div>
                            <div><dt>Peluang bertahan</dt><dd>{{ $levels[$result['chance']] }}</dd></div>
                            <div><dt>Rekomendasi AI</dt><dd>{{ $strategies[$result['strategy']] }}</dd></div>
                        </dl>
                        @foreach (\App\Services\AI\RiskAssistant::PARTS as $key => $label)
                            @php $part = $result[$key]; @endphp
                            <section class="wp-ai-section">
                                <div class="wp-ai-section-head">
                                    <h4>{{ $label }}</h4>
                                    <div class="wp-ai-links">
                                        <button type="button" aria-controls="{{ $modalId }}-{{ $part['source'] }}"
                                            x-on:click="showSources = true
                                                const target = document.getElementById($el.getAttribute('aria-controls'))
                                                $nextTick(() => { target.open = true
                                                    target.querySelector('summary').focus({ preventScroll: true })
                                                    target.scrollIntoView({block: 'start'}) })">{{ $part['source'] }}</button>
                                    </div>
                                </div>
                                <p>{{ $part['text'] }}</p>
                                <blockquote>“{{ $part['quote'] }}”</blockquote>
                            </section>
                        @endforeach
                        <p class="td-help xr-caution">AI menilai dukungan bukti dari catatan yang dipilih. Periksa dokumen asli sebelum memutuskan strategi.</p>
                    @else
                        <h3>{{ $row['title'] }}</h3>
                        <p class="td-question">{{ $references['A-1']['Pertanyaan DJP'] }}</p>
                        @include('livewire.projects.components.response-draft-figures')
                        @if ($pending)
                            <div wire:poll.2s="checkProgress" role="status" class="wp-ai-wait"><x-filament::loading-indicator/>Menilai dukungan bukti dan memeriksa kutipan…</div>
                        @else
                            @if ($step === 'failed')<p class="wp-ai-alert" role="alert">Analisis gagal atau kutipan tidak dapat diverifikasi. X-1 belum berubah. Coba lagi atau periksa pilihan sumber.</p>@endif
                            <section class="wp-ai-section">
                                <h4>Data yang akan dikirim ke OpenAI</h4>
                                <p>AI akan membaca teks dari {{ count($references) }} sumber, tahun pajak, dan angka di atas. Periksa data sensitif di setiap sumber. Berkas asli, catatan internal T-1, dan simulasi sanksi tetap di aplikasi.</p>
                            </section>
                            <div class="td-confirm">
                                <label><input type="checkbox" wire:model="confirmed">Saya berwenang membagikan data ini dan sudah memeriksa kesesuaian sumber serta kemungkinan hitung ganda.</label>
                            </div>
                        @endif
                    @endif
                </article>
                <aside class="wp-ai-sources">
                    <h3>{{ $step === 'choose' ? 'Dasar penilaian' : 'Rujukan sumber' }}</h3>
                    @if ($ready)
                        @include('livewire.projects.components.response-draft-figures')
                        @if (isset($input['angka']['[[SISA]]']))<p>Bagian yang belum dipadankan masih perlu diperiksa. Angka ini tidak otomatis menjadi pokok pajak.</p>@endif
                    @else
                        <p>Buka setiap sumber untuk memeriksa isinya.</p>
                    @endif
                    @foreach ($references as $code => $fields)
                        <details id="{{ $modalId }}-{{ $code }}" @if ($code === 'A-1' || ($step === 'choose' && $code === 'T-1')) open @endif>
                            <summary>{{ $code }} · {{ $fields['Cakupan'] ?? $fields['Permintaan'] ?? match ($code) { 'A-1' => 'Penjelasan', 'T-1' => 'Tanggapan', default => 'Bukti' } }}<x-heroicon-m-chevron-down/></summary>
                            <dl>
                                @foreach (array_filter($fields, fn ($value) => filled($value)) as $field => $value)
                                    <div><dt>{{ $field }}</dt><dd>{{ $input['angka'][$value] ?? $value }}</dd></div>
                                @endforeach
                                @if (isset($source['attachments'][$code]))
                                    <div><dt>Dokumen asli</dt><dd><a class="xr-file" href="{{ route('projects.evidence.file', $source['attachments'][$code]) }}" target="_blank" rel="noopener">Buka {{ $code }} <x-heroicon-m-arrow-up-right/></a></dd></div>
                                @endif
                            </dl>
                        </details>
                    @endforeach
                </aside>
            </div>
        @endif
        <x-slot name="footer">
            <div class="td-foot" wire:key="risk-actions-{{ $step }}">
                @if ($errors->any() && $source)<p class="td-error" role="alert">{{ $errors->first() }}</p>@endif
                <div class="wp-ai-foot">
                    @if ($step === 'stale')
                        <x-filament::button wire:click="choose({{ $ctx->points->keys()->first() ?? 'null' }})">Muat ulang sumber</x-filament::button>
                    @elseif ($source)
                        @if ($step === 'choose')
                            <span class="wp-ai-meta">Belum ada data yang dikirim</span>
                            <x-filament::button wire:click="preview" wire:loading.attr="disabled">Periksa sumber</x-filament::button>
                        @elseif ($pending)
                            <button type="button" class="wp-ai-secondary" wire:click="back" wire:confirm="Berhenti menunggu hasil? Permintaan yang terkirim tidak dapat ditarik kembali.">Berhenti menunggu</button>
                        @elseif ($step === 'simulate')
                            <button type="button" class="wp-ai-secondary" wire:click="showAnalysis">Lihat analisis</button>
                            <button type="button" class="wp-ai-secondary xr-jump" x-show="!$wire.reviewed"
                                x-on:click="const panel = $el.closest('.fi-modal-window').querySelector('.wp-ai-reader')
                                    panel.querySelector('.wp-ai-tabs button').click()
                                    $nextTick(() => panel.querySelector('.xr-decision').scrollIntoView({block: 'start'}))">Keputusan tim ↓</button>
                            <x-filament::button wire:click="save" wire:loading.attr="disabled" x-bind:disabled="!$wire.reviewed || ({{ $source['existing'] ? 'true' : 'false' }} && (!$wire.replace || !$wire.target))">Simpan ke X-1</x-filament::button>
                        @elseif ($ready)
                            <button type="button" class="wp-ai-secondary" wire:click="back" wire:confirm="Buang analisis dan pilih ulang sumber?">Ubah sumber</button>
                            <x-filament::button wire:click="simulate" wire:loading.attr="disabled">Simulasi & tinjau</x-filament::button>
                        @else
                            <button type="button" class="wp-ai-secondary" wire:click="back">Ubah sumber</button>
                            <x-filament::button wire:click="generate" wire:loading.attr="disabled" x-bind:disabled="!$wire.confirmed">{{ $step === 'failed' ? 'Coba lagi' : 'Analisis dengan AI' }}</x-filament::button>
                        @endif
                    @endif
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
