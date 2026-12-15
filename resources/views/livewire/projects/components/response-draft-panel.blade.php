@php
    $modalId = 'compose-'.$this->getId();
    $ready = $step === 'ready';
    $pending = $step === 'pending';
    $row = $source['row'] ?? [];
    $title = match ($step) {
        'preview','failed' => 'Periksa sumber',
        'pending' => 'Menyusun tanggapan',
        'ready' => 'Tinjau tanggapan',
        default => 'Susun tanggapan dengan AI',
    };
    $references = $input['sumber'] ?? $source['base'] ?? [];
@endphp
<div class="wp-ai td-launch" x-data="{ wide: false, large: false }" x-bind:class="{ 'wp-ai-wide': wide, 'wp-ai-large': large }">
    <button type="button" class="wp-ai-toggle" wire:click="open" wire:loading.attr="disabled" aria-haspopup="dialog">
        <x-heroicon-o-sparkles/>Susun tanggapan dengan AI
    </button>
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" :close-button="false"
        :close-by-clicking-away="false" sticky-header sticky-footer width="7xl" display-classes="wp-ai-panel td-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta">
                        <strong><x-heroicon-o-sparkles/>Kisantra AI</strong>
                        @if ($ctx)<span>T-1 · {{ $ctx->paper->tax_year }}</span>@endif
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
                @if ($ctx && $ctx->rows->isNotEmpty())
                    <div class="wp-ai-choice">
                        @if ($step === 'choose')
                            <select aria-label="Pilih poin DJP" wire:change="choose($event.target.value)" wire:loading.attr="disabled">
                                @foreach ($ctx->rows as $id => $choice)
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
                <p role="alert" class="wp-ai-alert">{{ $step === 'stale' ? 'Sumber berubah atau waktu peninjauan sudah habis. Periksa ulang sumber sebelum menyusun draf baru.' : ($errors->first() ?: 'Tarik poin dari A-1 untuk tahun pajak yang sama.') }}</p>
            </div>
        @elseif ($ctx)
            <div class="wp-ai-body wp-ai-reader td-{{ $step }}" wire:key="compose-{{ $issueId }}-{{ $step }}"
                x-data="{ showSources: false }" x-bind:class="{ 'wp-ai-show-sources': showSources }">
                <nav class="wp-ai-tabs" aria-label="Tampilan penyusunan tanggapan">
                    <button type="button" x-on:click="showSources = false" x-bind:aria-pressed="!showSources">{{ $ready ? 'Draf' : ($step === 'choose' ? 'Pilih sumber' : 'Ringkasan') }}</button>
                    <button type="button" x-on:click="showSources = true" x-bind:aria-pressed="showSources">{{ $step === 'choose' ? 'Poin DJP' : 'Sumber ('.count($references).')' }}</button>
                </nav>
                <article class="wp-ai-answer">
                    @if ($step === 'choose')
                        @include('livewire.projects.components.response-draft-choices')
                    @elseif ($ready)
                        @foreach (\App\Services\AI\ResponseDraftAssistant::SECTIONS as $key => $label)
                            <section class="wp-ai-section">
                                <div class="wp-ai-section-head">
                                    <h4>{{ $label }}</h4>
                                    <div class="wp-ai-links">
                                        @foreach ($result[$key]['sources'] as $ref)
                                            <button type="button" aria-controls="{{ $modalId }}-{{ $ref }}"
                                                x-on:click="showSources = true
                                                    const target = document.getElementById($el.getAttribute('aria-controls'))
                                                    $nextTick(() => { target.open = true
                                                        target.querySelector('summary').focus({ preventScroll: true })
                                                        target.scrollIntoView({block: 'start'}) })">{{ $ref }}</button>
                                        @endforeach
                                    </div>
                                </div>
                                @if ($key === 'draft')
                                    <textarea rows="12" maxlength="15000" aria-label="Argumentasi ke DJP" wire:model="argument" x-on:input="$wire.reviewed = false"></textarea>
                                    <div class="td-copy" x-data="{ feedback: '' }">
                                        <small>Hanya redaksi di atas yang masuk ke naskah DJP.</small>
                                        <button type="button" class="wp-ai-copy" x-on:click="async () => {
                                            try { await navigator.clipboard.writeText($wire.argument); feedback = 'Tersalin' }
                                            catch { feedback = 'Salin manual' }
                                            setTimeout(() => feedback = '', 2500)
                                        }">
                                            <x-heroicon-o-clipboard-document/><span x-text="feedback || 'Salin redaksi'" aria-live="polite">Salin redaksi</span>
                                        </button>
                                    </div>
                                @else
                                    <p>{{ $result[$key]['text'] }}</p>
                                @endif
                            </section>
                        @endforeach
                        <div class="td-confirm">
                            <label><input type="checkbox" wire:model="includeNotes" x-on:change="$wire.reviewed = false">Tambahkan analisis, kekurangan bukti, dan catatan ke catatan internal T-1.</label>
                            <div x-show="$wire.includeNotes" x-cloak>
                                <textarea rows="6" aria-label="Tambahan catatan internal" wire:model="notes" x-on:input="$wire.reviewed = false" maxlength="15000"></textarea>
                            </div>
                            @if (filled($row['argument']))
                                <details><summary>Lihat argumentasi tersimpan</summary><p>{{ $row['argument'] }}</p></details>
                                <label><input type="checkbox" wire:model="replace">Ganti argumentasi lama pada poin ini.</label>
                            @endif
                            <label><input type="checkbox" wire:model="reviewed">Saya sudah memeriksa redaksi, angka, dan rujukan bukti.</label>
                        </div>
                    @else
                        <h3>{{ $row['title'] }}</h3>
                        <p class="td-question">{{ $references['A-1']['Pertanyaan DJP'] }}</p>
                        @include('livewire.projects.components.response-draft-figures')
                        @if ($pending)
                            <div wire:poll.2s="checkProgress" role="status" class="wp-ai-wait"><x-filament::loading-indicator/>Menyusun draf dan memeriksa rujukan…</div>
                        @else
                            @if ($step === 'failed')<p class="wp-ai-alert" role="alert">Draf belum tersedia atau jawaban AI tidak lolos pemeriksaan. Coba lagi atau ubah sumber. T-1 belum berubah.</p>@endif
                            <section class="wp-ai-section">
                                <h4>Data yang akan dikirim ke OpenAI</h4>
                                <p>{{ count($references) }} sumber dipilih, termasuk A-1 dan T-1. Periksa isi setiap sumber, terutama data sensitif dalam teks bebas. AI menerima teks yang ditampilkan dan angka di atas. Berkas asli, dasar hukum, serta kolom catatan internal T-1 tidak disertakan.</p>
                            </section>
                            <div class="td-confirm">
                                <label><input type="checkbox" wire:model="confirmed">Saya berwenang membagikan data ini. Sumber sesuai dengan poin DJP dan tidak ada nominal yang dihitung dua kali.</label>
                            </div>
                        @endif
                    @endif
                </article>
                <aside class="wp-ai-sources">
                    <h3>{{ $step === 'choose' ? 'Dasar tanggapan' : 'Rujukan sumber' }}</h3>
                    @if ($ready)
                        @include('livewire.projects.components.response-draft-figures')
                    @elseif ($step !== 'choose')
                        <p>Buka kode sumber untuk memeriksa data yang {{ $pending ? 'dikirim' : 'akan dikirim' }}.</p>
                    @endif
                    @foreach ($references as $code => $fields)
                        <details id="{{ $modalId }}-{{ $code }}" @if ($code === 'A-1' || ($step === 'choose' && $code === 'T-1')) open @endif>
                            <summary>{{ $code }} · {{ $fields['Cakupan'] ?? match ($code) { 'A-1' => 'Penjelasan', 'T-1' => 'Tanggapan', default => 'Bukti' } }}<x-heroicon-m-chevron-down/></summary>
                            <dl>
                                @foreach (array_filter($fields, fn ($value) => filled($value)) as $field => $value)
                                    <div><dt>{{ $field }}</dt><dd>{{ $input['angka'][$value] ?? $value }}</dd></div>
                                @endforeach
                            </dl>
                        </details>
                    @endforeach
                </aside>
            </div>
        @endif
        <x-slot name="footer">
            <div class="td-foot" wire:key="compose-actions-{{ $step }}">
                @if ($errors->any() && $source)<p class="td-error" role="alert">{{ $errors->first() }}</p>@endif
                <div class="wp-ai-foot">
                    @if ($step === 'stale')
                        <x-filament::button wire:click="choose({{ $ctx->rows->keys()->first() ?? 'null' }})">Muat ulang sumber</x-filament::button>
                    @elseif ($source)
                        @if ($step === 'choose')
                            <span class="wp-ai-meta">Pemeriksaan awal di server aplikasi</span>
                            <x-filament::button wire:click="preview" wire:loading.attr="disabled">Periksa sumber</x-filament::button>
                        @elseif ($pending)
                            <button type="button" class="wp-ai-secondary" wire:click="back" wire:confirm="Berhenti menunggu hasil? Permintaan yang terkirim tidak dapat ditarik kembali.">Berhenti menunggu</button>
                        @elseif ($ready)
                            <span class="wp-ai-meta" x-show="!$wire.reviewed">Konfirmasi pemeriksaan di bawah catatan internal.</span>
                            <button type="button" class="wp-ai-secondary" wire:click="back" wire:confirm="Buang draf dan kembali memilih sumber?">Ubah sumber</button>
                            <x-filament::button wire:click="save" wire:loading.attr="disabled" x-bind:disabled="!$wire.reviewed || ({{ filled($row['argument']) ? 'true' : 'false' }} && !$wire.replace)">Simpan ke T-1</x-filament::button>
                        @else
                            <button type="button" class="wp-ai-secondary" wire:click="back">Ubah sumber</button>
                            <x-filament::button wire:click="generate" wire:loading.attr="disabled" x-bind:disabled="!$wire.confirmed">{{ $step === 'failed' ? 'Coba lagi' : 'Susun dengan AI' }}</x-filament::button>
                        @endif
                    @endif
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
