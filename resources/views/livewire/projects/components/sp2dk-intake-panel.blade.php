@php
    $modalId = 'sp2dk-'.$this->getId();
    $busy = in_array($stage, ['queued', 'pending']);
    $review = $stage === 'review';
    $count = count($form['points'] ?? []);
    $finish = $review && $step > $count;
@endphp
<div class="sp-intake" x-data="{ large: false, showPdf: false, page: 1, zoom: 100, broken: false,
        showPage(n) {
            this.page = Math.min($wire.pages, Math.max(1, Number(n) || 1))
            this.broken = false
            this.$refs.preview?.scrollTo(0, 0)
        }
    }"
    x-bind:class="{ 'wp-ai-large': large, 'sp-show-pdf': showPdf }"
    x-on:sp2dk-page="showPage($event.detail.page); showPdf = false; $nextTick(() => $refs.editor?.scrollTo(0,0))">
    <button class="wp-ai-toggle" type="button" wire:click="open" wire:loading.attr="disabled" aria-haspopup="dialog">
        <x-heroicon-o-document-arrow-up/> Impor SP2DK
    </button>
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" width="7xl" :close-button="false"
        :close-by-clicking-away="false" sticky-header sticky-footer display-classes="wp-ai-panel sp-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta"><strong><x-heroicon-o-sparkles/>Kisantra AI</strong><span>{{ $clientName }}</span></div>
                    <h2 id="{{ $modalId }}-title">{{ $review ? 'Tinjau hasil analisis' : 'Impor surat SP2DK' }}</h2>
                </div>
                <div class="wp-ai-tools">
                    @if ($draftId)
                        <button class="sp-swap" type="button" x-on:click="showPdf = !showPdf" x-text="showPdf ? 'Lihat isian' : 'Lihat PDF'"></button>
                    @endif
                    <button type="button" x-on:click="large = !large" aria-label="Perbesar teks" x-bind:aria-pressed="large">
                        <span aria-hidden="true">A<span x-text="large ? '−' : '+'">+</span></span>
                    </button>
                    <button type="button" aria-label="Tutup" title="Tutup" x-on:click="$dispatch('close-modal', { id: @js($modalId) })"><x-heroicon-o-x-mark/></button>
                </div>
            </div>
        </x-slot>
        @if (! $draftId)
            <div class="sp-start" wire:key="sp-upload" x-init="page = 1; zoom = 100; showPdf = false; broken = false"
                x-data="{ uploading: false, error: false, progress: 0 }"
                x-on:livewire-upload-start="uploading = true; error = false"
                x-on:livewire-upload-finish="uploading = false"
                x-on:livewire-upload-error="uploading = false; error = true"
                x-on:livewire-upload-progress="progress = $event.detail.progress">
                <p>Unggah satu surat beserta lampirannya. Anda bisa memeriksa setiap pertanyaan, nominal, dan saran analisis sebelum mengisi kertas kerja.</p>
                <label class="sp-drop">
                    <x-heroicon-o-arrow-up-tray/>
                    <b x-text="uploading ? 'Mengunggah ' + progress + '%' : 'Pilih PDF atau tarik ke sini'">Pilih PDF atau tarik ke sini</b>
                    <span>PDF teks atau hasil pindai · Maks. 10 MB, 20 halaman</span>
                    <input type="file" accept="application/pdf,.pdf" wire:model="pdf" aria-label="Pilih PDF SP2DK" x-bind:disabled="uploading">
                </label>
                <p class="sp-warn" x-cloak x-show="error" role="alert">Unggahan gagal. Periksa ukuran PDF dan koneksi Anda.</p>
                @if (app()->isLocal())
                    <button type="button" class="sp-link" wire:click="sample"><x-heroicon-o-arrow-down-tray/>Unduh contoh SP2DK untuk uji coba</button>
                @endif
            </div>
        @else
            <div class="sp-split" wire:key="sp-{{ $draftId }}">
                <section class="sp-pdf" aria-label="Pratinjau surat">
                    <div class="sp-controls">
                        <button type="button" aria-label="Halaman sebelumnya" x-on:click="showPage(page - 1)" x-bind:disabled="page <= 1"><x-heroicon-m-chevron-left/></button>
                        <span>Hal. <strong x-text="page"></strong> / {{ $pages }}</span>
                        <button type="button" aria-label="Halaman berikutnya" x-on:click="showPage(page + 1)" x-bind:disabled="page >= $wire.pages"><x-heroicon-m-chevron-right/></button>
                        <button type="button" aria-label="Perkecil PDF" x-on:click="zoom -= 25" x-bind:disabled="zoom <= 75"><x-heroicon-o-minus/></button>
                        <button type="button" aria-label="Ukuran semula" x-text="zoom + '%'" x-on:click="zoom = 100"></button>
                        <button type="button" aria-label="Perbesar PDF" x-on:click="zoom += 25" x-bind:disabled="zoom >= 250"><x-heroicon-o-plus/></button>
                    </div>
                    <div class="sp-preview" tabindex="0" x-ref="preview">
                        <p class="sp-warn" x-cloak x-show="broken">Pratinjau gagal dimuat. Periksa masa berlaku draf dan koneksi.</p>
                        <img alt="Halaman surat SP2DK" x-on:error="broken = true" x-on:load="broken = false"
                            x-bind:src="@js(route('projects.sp2dk.page', [$projectId, $draftId, 1], false)).slice(0,-1) + page"
                            x-bind:style="{ width: zoom + '%' }">
                    </div>
                </section>
                <section class="sp-right" aria-label="Tinjauan surat">
                    @if ($review)
                        <div class="sp-nav">
                            <select wire:key="sp-jump-{{ $step }}-{{ $count }}" aria-label="Bagian tinjauan" wire:change="goToStep($event.target.value)">
                                <option value="0" @selected($step === 0)>Identitas surat</option>
                                @foreach ($form['points'] as $i => $item)
                                    <option value="{{ $i + 1 }}" @selected($step === $i + 1)>Poin {{ $i + 1 }} · {{ $item['title'] }}</option>
                                @endforeach
                                <option value="{{ $count + 1 }}" @selected($finish)>Ringkasan impor</option>
                            </select>
                            <span>{{ $step + 1 }} / {{ $count + 2 }}</span>
                        </div>
                    @endif
                    <div class="sp-editor" x-ref="editor" wire:key="sp-stage-{{ $stage }}-{{ $step }}-{{ $count }}">
                        @if ($busy)
                            <div wire:poll.2s="checkProgress" role="status">
                                <div class="wp-ai-wait"><x-filament::loading-indicator/> Membaca {{ $pages }} halaman…</div>
                                <p>AI sedang memeriksa pertanyaan, angka, dan lampiran. Anda bisa melihat PDF sambil menunggu.</p>
                                <p class="sp-muted">Tetap di halaman proyek ini agar draf dapat dibuka kembali.</p>
                            </div>
                        @elseif ($review)
                            @include('livewire.projects.components.sp2dk-review')
                        @elseif (in_array($stage, ['invalid', 'stale']))
                            <h3>{{ $stage === 'invalid' ? 'Surat belum dapat dikenali' : 'Proyek telah berubah' }}</h3>
                            <p>{{ $stage === 'invalid' ? 'Gunakan satu SP2DK untuk satu tahun pajak, dengan maksimal 25 poin. Pastikan halaman pertanyaan terbaca jelas.' : 'Periksa lembar terbaru sebelum mengunggah ulang surat.' }}</p>
                        @else
                            @if ($stage === 'failed')
                                <p class="sp-warn" role="alert">Analisis tidak selesai. Coba lagi atau input poin secara manual.</p>
                            @endif
                            <h3>Periksa surat sebelum analisis</h3>
                            <p>Pastikan nama wajib pajak sesuai dengan <strong>{{ $clientName }}</strong> dan semua lampiran terbaca.</p>
                            <div class="sp-note">
                                <x-heroicon-o-lock-closed/>
                                <div><strong>Pengiriman data ke OpenAI</strong>
                                    <p>Saat Anda memilih “Analisis dengan OpenAI”, seluruh PDF termasuk identitas dan data pajak akan dikirim untuk dianalisis. Pastikan Anda berwenang membagikannya.</p>
                                </div>
                            </div>
                            <p class="sp-muted">Draf tersedia selama 30 menit sejak unggahan. Kertas kerja baru berubah setelah Anda menyimpan hasil tinjauan.</p>
                        @endif
                    </div>
                </section>
            </div>
        @endif
        <x-slot name="footer">
            <div class="sp-footer">
                @if ($errors->any())
                    <p class="sp-warn" role="alert">{{ $errors->first() }}</p>
                @endif
                <div class="wp-ai-foot">
                    @if ($draftId)
                        <button type="button" wire:click="discard" class="wp-ai-secondary sp-discard" @if ($review || $busy) wire:confirm="Buang draf ini? Perubahan tinjauan akan hilang." @endif>
                            <x-heroicon-o-trash/>Buang draf
                        </button>
                    @else
                        <span class="wp-ai-meta"><x-heroicon-o-lock-closed/>PDF baru dikirim ke OpenAI setelah Anda memilih analisis.</span>
                    @endif
                    @if (in_array($stage, ['ready', 'failed']))
                        <x-filament::button icon="heroicon-o-sparkles" wire:click="analyze" wire:loading.attr="disabled">Analisis dengan OpenAI</x-filament::button>
                    @elseif ($review)
                        @if ($step > 0)
                            <button type="button" class="wp-ai-secondary" wire:click="goToStep({{ $step - 1 }})" wire:loading.attr="disabled">Kembali</button>
                        @endif
                        @if ($finish)
                            <x-filament::button wire:click="confirm" wire:loading.attr="disabled" x-bind:disabled="!$wire.reviewed">Simpan ke kertas kerja</x-filament::button>
                        @else
                            <x-filament::button wire:click="goToStep({{ $step + 1 }})" wire:loading.attr="disabled">{{ $step === $count ? 'Ringkasan impor' : 'Tinjau poin '.($step + 1) }}</x-filament::button>
                        @endif
                    @endif
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
