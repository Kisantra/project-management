@php
    $modalId = 'incoming-'.$this->getId();
    $pending = $step === 'pending';
    $deciding = in_array($step, ['decide','saved'], true);
    $showDraft = $deciding && (bool) $messages;
    $heading = match ($step) {
        'select' => 'Pilih berkas untuk diperiksa',
        'preview', 'failed' => 'Periksa data yang akan dibagikan',
        'pending' => 'Memeriksa unggahan',
        'review' => 'Hasil pemeriksaan unggahan',
        'decide' => 'Tinjau keputusan tim',
        'saved' => 'Pemeriksaan tersimpan',
        default => 'Periksa unggahan',
    };
    $status = $review ? \App\Services\AI\IncomingReview::STATUSES[$review['status']] : null;
    $row = $context?->row;
    $receipt = \App\Services\AI\DataRequestContext::STATUS[$row['receipt'] ?? ''] ?? 'Belum diperiksa';
    $source = isset($row['step_id']) ? 'checklist' : 'client';
    $fileUrl = fn ($id) => route('projects.requests.file', ['project' => $context->paper->project_id, 'source' => $source, 'document' => $id]);
@endphp
<div class="wp-ai" x-data="{ wide: false, large: false }" x-bind:class="{ 'wp-ai-wide': wide, 'wp-ai-large': large }">
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" :close-button="false" sticky-header sticky-footer
        :close-by-clicking-away="false" width="7xl" display-classes="wp-ai-panel dr-panel in-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta">
                        <strong><x-heroicon-o-sparkles/>Kisantra AI</strong>
                        @if ($context)<span>D-1 · Tahun pajak {{ $context->paper->tax_year }}</span>@endif
                    </div>
                    <h2 id="{{ $modalId }}-title">{{ $heading }}</h2>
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
            <div class="wp-ai-body wp-ai-preview"><p class="wp-ai-alert" role="alert">Sumber berubah, grup tidak aktif atau hasil 20 menit sudah kedaluwarsa. Periksa tahun pajak dan berkas sebelum mengulang.</p></div>
        @elseif ($context)
            <div class="wp-ai-body wp-ai-reader in-{{ $step }}" wire:key="incoming-{{ $rowKey }}-{{ $step }}" x-data="{ showSources: false }" x-bind:class="{ 'wp-ai-show-sources': showSources }">
                <nav class="wp-ai-tabs" aria-label="Bagian pemeriksaan">
                    <button type="button" x-on:click="showSources = false" x-bind:aria-pressed="!showSources">{{ $deciding ? 'Keputusan' : ($review ? 'Temuan' : 'Berkas') }}</button>
                    <button type="button" x-on:click="showSources = true" x-bind:aria-pressed="showSources">{{ $showDraft ? 'Draf pesan' : ($review ? 'Rujukan' : 'Permintaan') }}</button>
                </nav>
                <article class="wp-ai-answer" tabindex="0">
                    <h3>{{ $row['name'] }}</h3>
                    @if ($step === 'saved')
                        <div class="wp-ai-wait" role="status"><x-heroicon-o-check-circle/>Catatan tim disimpan di D-1. Tidak ada pesan yang dikirim.</div>
                        <p class="dr-muted">Status penerimaan {{ $form['receipt'] === 'keep' ? 'tetap' : 'diperbarui menjadi' }} {{ mb_strtolower($receipt) }}.</p>
                        @foreach ($indices as $code => $index)
                            <p><a class="in-link" href="?lembar=B#kertas-kerja" target="_blank" rel="noopener">{{ $index }} · {{ $manifest[$code]['name'] }} <x-heroicon-m-arrow-up-right/></a></p>
                        @endforeach
                    @elseif ($step === 'decide')
                        @include('livewire.projects.components.incoming-decision')
                    @elseif ($step === 'review')
                        <p class="in-state" data-status="{{ $review['status'] }}">Saran AI · {{ $status }}</p>
                        <p>{{ $review['summary'] }}</p>
                        @if (filled($review['missing']))
                            <div class="in-gap"><h4>Yang masih diperlukan</h4><p>{{ $review['missing'] }}</p></div>
                        @endif
                        @if ($review['manual'] || !$input['semua_lampiran_dipilih'])
                            <p class="wp-ai-alert">{{ $review['manual'] ? 'Ada gambar atau halaman tanpa lapisan teks. Cocokkan kutipan dengan berkas asli.' : 'Sebagian lampiran tidak diperiksa.' }} Status lengkap tidak tersedia pada hasil ini.</p>
                        @endif
                        @foreach ($review['files'] as $code => $file)
                            <section class="in-finding">
                                <h4>{{ $code }} · {{ $file['kind'] }}</h4>
                                <p class="in-period">{{ $file['period'] }}</p>
                                <p>{{ $file['finding'] }}</p>
                                @forelse ($file['points'] as $key)
                                    <p class="in-point">Poin {{ substr($key,1) }} · {{ $input['poin'][$key]['judul'] }}</p>
                                @empty
                                    <small>Belum ada poin terpilih yang dapat dikaitkan.</small>
                                @endforelse
                                <button class="in-link" type="button" x-on:click="showSources = true; $nextTick(() => $refs.{{ $code }}.focus())">
                                    <x-heroicon-o-document-magnifying-glass/>Lihat {{ count($file['citations']) }} rujukan
                                </button>
                            </section>
                        @endforeach
                        <p class="dr-muted">Periksa ruang lingkup dan periode di berkas asli sebelum memutuskan. Status D-1 dan daftar bukti belum berubah.</p>
                    @elseif ($step === 'select')
                        <p class="dr-muted">Pilih hingga 5 berkas PDF, XLSX, CSV, JPG atau PNG. Batas gabungan 10 MB dan 20 halaman termasuk gambar.</p>
                        @foreach ($context->files as $code => $file)
                            <label class="dr-check in-file">
                                <input type="checkbox" wire:model="files" value="{{ $code }}" @disabled(!$file['eligible'])>
                                <span>{{ $code }} · {{ $file['name'] }}
                                    <small>{{ $file['eligible'] ? strtoupper($file['format']) : 'Format belum didukung' }}{{ $file['index'] ? ' · Sudah terdaftar di '.$file['index'] : '' }}</small>
                                </span>
                            </label>
                        @endforeach
                        <h4>Poin SP2DK yang ingin dicocokkan</h4>
                        <p class="dr-muted">Pilih hingga 25 poin. Kosongkan untuk memeriksa kelengkapan permintaan saja.</p>
                        @foreach ($context->points as $key => $point)
                            <label class="dr-check in-file">
                                <input type="checkbox" wire:model="points" value="{{ $key }}">
                                <span>Poin {{ substr($key,1) }} · {{ $point['title'] }}</span>
                            </label>
                        @endforeach
                    @else
                        @if ($step === 'failed')
                            <p class="wp-ai-alert" role="alert">Analisis belum selesai atau rujukan tidak dapat diverifikasi. Periksa berkas atau coba lagi.</p>
                        @endif
                        @if ($pending)
                            <div class="wp-ai-wait" role="status" wire:poll.2s="checkProgress"><x-filament::loading-indicator/>Mencocokkan jenis dokumen, periode dan poin SP2DK…</div>
                        @endif
                        @foreach ($manifest as $code => $file)
                            <div class="in-file">
                                @if ($file['format'] === 'xlsx')
                                    <a class="in-link" href="{{ $fileUrl($file['id']) }}?download=1" download>{{ $code }} · {{ $file['name'] }} <x-heroicon-o-arrow-down-tray/></a>
                                @else
                                    <a class="in-link" href="{{ $fileUrl($file['id']) }}" target="_blank" rel="noopener">{{ $code }} · {{ $file['name'] }} <x-heroicon-m-arrow-up-right/></a>
                                @endif
                                <small>{{ strtoupper($file['format']) }} · {{ $file['scope'] }}</small>
                            </div>
                        @endforeach
                        @if (!$input['semua_lampiran_dipilih'])<p class="wp-ai-alert">Pilihan ini belum mencakup semua berkas. Status lengkap tidak dapat dipilih.</p>@endif
                        @foreach ($input['poin'] as $key => $point)
                            <details class="dr-recon"><summary>Poin {{ substr($key,1) }} · {{ $point['judul'] }}</summary><p>{{ $point['pertanyaan'] }}</p></details>
                        @endforeach
                        @unless ($pending)
                            <p class="dr-muted">OpenAI akan menerima gambar, PDF lengkap dan isi tabel terpilih, termasuk data tersembunyi pada lembar terlihat, teks permintaan, tahun pajak dan pertanyaan terpilih. Nama berkas diganti dengan kode. Identitas dan nominal bisa terbaca dalam dokumen.</p>
                            <label class="dr-check dr-approve"><input type="checkbox" wire:model="consent">Saya sudah memeriksa sumber dan berwenang membagikan data ini kepada OpenAI.</label>
                        @endunless
                    @endif
                    @if ($showDraft)
                        <button type="button" class="dr-show-message" x-on:click="showSources = true">Buka draf pesan <x-heroicon-m-arrow-right/></button>
                    @endif
                </article>
                <aside class="wp-ai-sources" tabindex="0">
                    @if ($showDraft)
                        @include('livewire.projects.components.data-request-messages')
                    @else
                        <h3>Permintaan D-1</h3>
                        <p>{{ $context->request['dokumen'] }}</p>
                        <p>{{ $context->request['keterangan'] ?: 'Tanpa keterangan tambahan.' }}</p>
                        <p>Status saat ini · {{ $receipt }}</p>
                        @if ($row['source'])<p>Status dikelola di {{ $row['source'] }}.</p>@endif
                        @if ($review)
                            @include('livewire.projects.components.incoming-citations')
                        @elseif ($step === 'select')
                            <p>Periksa pilihan di server aplikasi sebelum memberikan izin berbagi data dengan OpenAI.</p>
                        @endif
                    @endif
                </aside>
            </div>
        @endif
        <x-slot name="footer">
            <div class="dr-foot" wire:key="in-actions-{{ $step }}">
                @if ($errors->any())<p role="alert" class="dr-error">{{ $errors->first() }}</p>@endif
                <div class="wp-ai-foot">
                    @if ($step === 'select')
                        <x-filament::button wire:click="preview" wire:loading.attr="disabled" x-bind:disabled="!$wire.files.length">Periksa pilihan</x-filament::button>
                    @elseif ($step === 'preview' || $step === 'failed')
                        <button type="button" class="wp-ai-secondary" wire:click="restart">Ubah pilihan</button>
                        <x-filament::button wire:click="analyze" wire:loading.attr="disabled" x-bind:disabled="!$wire.consent">{{ $step === 'failed' ? 'Coba lagi' : 'Analisis dengan AI' }}</x-filament::button>
                    @elseif ($step === 'review')
                        <button type="button" class="wp-ai-secondary" wire:click="restart" wire:confirm="Buang hasil dan pilih ulang sumber?">Ubah pilihan</button>
                        <x-filament::button wire:click="decide">Tinjau keputusan</x-filament::button>
                    @elseif ($step === 'decide')
                        <button type="button" class="wp-ai-secondary" wire:click="back">Kembali</button>
                        <x-filament::button wire:click="save" wire:loading.attr="disabled" x-bind:disabled="!$wire.approved">Simpan pemeriksaan</x-filament::button>
                    @elseif ($step === 'saved')
                        <button type="button" class="wp-ai-copy" x-on:click="$dispatch('close-modal', { id: @js($modalId) })">Selesai</button>
                    @elseif ($step === 'stale')
                        <x-filament::button wire:click="restart">Muat ulang sumber</x-filament::button>
                    @elseif ($pending)
                        <span class="wp-ai-meta">Belum ada perubahan di D-1 atau B.</span>
                    @endif
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
