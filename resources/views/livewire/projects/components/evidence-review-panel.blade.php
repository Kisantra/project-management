@php
    $modalId = 'evidence-ai-'.$this->getId();
    $title = match ($step) {
        'ready' => 'Periksa data yang akan dikirim', 'review' => 'Hasil pemeriksaan bukti',
        'notes' => 'Tinjau catatan bukti', default => 'Analisis bukti',
    };
@endphp
<div class="wp-ai" x-data="{ wide: false, large: false }" x-bind:class="{ 'wp-ai-wide': wide, 'wp-ai-large': large }">
    <button type="button" class="wp-ai-toggle" aria-haspopup="dialog" wire:click="open" wire:loading.attr="disabled">
        <x-heroicon-o-sparkles/>Analisis bukti
    </button>
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" :close-button="false" :close-by-clicking-away="false"
        width="7xl" sticky-header sticky-footer display-classes="wp-ai-panel ev-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta">
                        <strong><x-heroicon-o-sparkles/>Kisantra AI</strong>
                        @if ($context)<span>B · {{ $context->paper->tax_year }} @if ($point) · Poin {{ $point['number'] }} @endif</span>@endif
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
            </div>
        </x-slot>
        @if ($context)
            @if ($step === 'review')
                @include('livewire.projects.components.evidence-findings')
            @else
                <div class="wp-ai-body ev-body" wire:key="ev-{{ $step }}">
                    @if ($step === 'choose')
                        @if (! $point)
                            <p class="wp-ai-alert">Isi poin di lembar A-1 untuk tahun pajak {{ $context->paper->tax_year }} terlebih dahulu.</p>
                        @else
                            <label class="ev-pick">Pertanyaan DJP
                                <select aria-label="Pilih poin DJP" wire:change="chooseIssue($event.target.value)">
                                    @foreach ($context->points as $item)
                                        <option value="{{ $item['id'] }}" @selected($issueId === $item['id'])>Poin {{ $item['number'] }} · {{ $item['title'] }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <p>{{ $point['djp_question'] }}</p>
                            <div class="ev-index-head"><h3>Pilih bukti</h3><span x-text="$wire.files.length + ' / 5 dipilih'"></span></div>
                            @forelse ($context->files as $file)
                                @php $format = $context->format($file); @endphp
                                <label class="ev-file" wire:key="ev-file-{{ $file->id }}">
                                    <input type="checkbox" wire:model="files" value="{{ $file->id }}" @disabled(!$format)>
                                    <strong>{{ $file->index_code }}</strong>
                                    <span>
                                        <b>{{ $file->name }}</b>
                                        <small>{{ \App\Models\CaseEvidence::ORIGINS[$file->origin] }} ·
                                            @if (! $format) Format atau sumber belum didukung
                                            @elseif ($file->issues->contains('id', $issueId)) Sudah tertaut ke poin ini
                                            @else Belum tertaut ke poin ini @endif
                                        </small>
                                    </span>
                                    @if ($format)<small>{{ strtoupper($format) }}</small>@endif
                                </label>
                            @empty
                                <p class="ev-empty">Belum ada berkas. Tutup panel dan pilih <b>Tambah bukti</b> di lembar B.</p>
                            @endforelse
                            <p class="ev-muted">PDF, XLSX atau CSV. Total maksimal 10 MB dan 20 halaman PDF. Pilihan diperiksa di server sebelum Anda mengirimnya ke OpenAI.</p>
                        @endif
                    @elseif ($step === 'ready' && $point)
                        <h3>{{ $point['title'] }}</h3>
                        <p>{{ $point['djp_question'] }}</p>
                        <p class="ev-amount">{{ \App\Models\CaseIssue::AMOUNTS[$point['amount_type']] }} · {{ \App\Models\CaseIssue::rupiah($point['disputed_amount']) }}</p>
                        @foreach ($manifest as $code => $file)
                            <div class="ev-file"><strong>{{ $code }}</strong>
                                <span><b>{{ $file['name'] }}</b><small>{{ \App\Models\CaseEvidence::ORIGINS[$file['origin']] }} · {{ strtoupper($file['format']) }}</small></span>
                                <small>{{ $file['scope'] }}</small>
                            </div>
                        @endforeach
                        <div class="ev-consent">
                            <x-heroicon-o-lock-closed/>
                            <div>
                                <b>Pastikan Anda berwenang membagikan data ini.</b>
                                <p>OpenAI akan menerima isi poin di atas, semua halaman PDF dan nilai sel tabel yang dipilih, termasuk identitas yang tercantum di dalamnya.</p>
                                @if (collect($manifest)->contains(fn ($file) => $file['format'] !== 'pdf'))
                                    <p>Excel mencakup baris dan kolom tersembunyi pada lembar yang terlihat. Nilai rumus memakai hasil terakhir yang tersimpan.</p>
                                @endif
                            </div>
                        </div>
                    @elseif ($step === 'pending')
                        <div class="wp-ai-wait" wire:poll.2s="checkProgress" role="status"><x-filament::loading-indicator/>
                            Memeriksa {{ count($manifest) }} berkas dan mencocokkan rujukan…
                        </div>
                        <p class="ev-muted">Anda bisa menutup panel dan membukanya lagi di lembar ini. Hasil belum mengubah kertas kerja.</p>
                    @elseif ($step === 'notes')
                        <p>Pilih catatan yang akan ditambahkan ke B. Setiap dokumen yang dipilih juga akan ditautkan ke <b>poin {{ $point['number'] }}</b>. Catatan lama tetap tersimpan.</p>
                        @foreach ($manifest as $code => $file)
                            @php $old = $context->files->get($file['id'])->proves; @endphp
                            <section class="ev-note" wire:key="ev-note-{{ $code }}">
                                <label><input type="checkbox" wire:model="include" value="{{ $code }}"><b>{{ $code }} · {{ $file['name'] }}</b></label>
                                <div x-show="$wire.include.includes(@js($code))">
                                    @if ($old)<details><summary>Catatan lama</summary><p>{{ $old }}</p></details>@endif
                                    <textarea rows="4" aria-label="Tambahan catatan {{ $code }}" wire:model="notes.{{ $code }}"></textarea>
                                    <small x-text="({{ mb_strlen($old ?? '') + ($old ? 2 : 0) }} + ($wire.notes[@js($code)] || '').length) + ' / 3.000 karakter'"></small>
                                </div>
                            </section>
                        @endforeach
                        <label class="ev-check"><input type="checkbox" wire:model="reviewed">Saya telah mencocokkan catatan dan nominal dengan dokumen asli.</label>
                    @else
                        <p class="wp-ai-alert" role="alert">{{ match ($step) {
                            'failed' => 'Analisis gagal atau rujukan tidak lengkap. Coba lagi dengan berkas yang lebih ringkas.',
                            'expired' => 'Waktu tunggu atau masa tinjauan sudah berakhir. Silakan pilih kembali bukti.',
                            default => 'Data sumber berubah. Periksa kembali poin dan berkas sebelum melanjutkan.',
                        } }}</p>
                    @endif
                </div>
            @endif
        @endif
        <x-slot name="footer">
            <div class="ev-footer">
                @if ($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
                <div class="wp-ai-foot">
                    @if ($step === 'choose')
                        <span class="wp-ai-meta">{{ config('services.openai.model') }}</span>
                        @if ($point && $context->files->isNotEmpty())
                            <x-filament::button wire:click="prepare" x-bind:disabled="!$wire.files.length || $wire.files.length > 5" wire:loading.attr="disabled">Periksa pilihan</x-filament::button>
                        @endif
                    @elseif ($step === 'notes')
                        <button class="wp-ai-secondary" type="button" wire:click="back" wire:confirm="Kembali ke hasil analisis? Perubahan teks catatan akan direset.">Kembali</button>
                        <x-filament::button wire:click="save" x-bind:disabled="!$wire.reviewed || !$wire.include.length" wire:loading.attr="disabled">Simpan catatan ke B</x-filament::button>
                    @elseif (! in_array($step, ['closed', 'pending']))
                        <button class="wp-ai-secondary" type="button" wire:click="changeFiles" wire:loading.attr="disabled">Pilih ulang</button>
                        @if ($step === 'ready' && $point)
                            <x-filament::button wire:click="analyze" icon="heroicon-o-sparkles" wire:loading.attr="disabled">Analisis dengan OpenAI</x-filament::button>
                        @elseif ($step === 'review')
                            <x-filament::button wire:click="draftNotes" wire:loading.attr="disabled">Siapkan catatan</x-filament::button>
                        @endif
                    @else
                        <span class="wp-ai-meta">{{ config('services.openai.model') }}</span>
                    @endif
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
