@php
    $modalId = 'data-requests-'.$this->getId();
    $pending = $step === 'pending';
    $drafts = in_array($step, ['preview','saved'], true);
    $input = $snapshot['input'] ?? [];
    $canAnalyze = ($snapshot['available'] ?? false) && !empty($input['points']);
    $heading = match ($step) {
        'review' => 'Pilih dokumen dan pengingat',
        'preview' => 'Periksa daftar dan draf pesan',
        'saved' => 'Permintaan ditambahkan',
        'pending' => 'Memeriksa kebutuhan data',
        default => 'Analisis kebutuhan data',
    };
    $priorities = \App\Services\AI\DataRequestAssistant::PRIORITIES;
@endphp
<div class="wp-ai dr-launch" x-data="{ wide: false, large: false }" x-bind:class="{ 'wp-ai-wide': wide, 'wp-ai-large': large }">
    <button type="button" class="wp-ai-toggle" wire:click="open" wire:loading.attr="disabled" aria-haspopup="dialog">
        <x-heroicon-o-sparkles/>Analisis kebutuhan data
    </button>
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" :close-button="false" sticky-header sticky-footer
        :close-by-clicking-away="false" width="7xl" display-classes="wp-ai-panel dr-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta">
                        <strong><x-heroicon-o-sparkles/>Kisantra AI</strong>
                        @if ($snapshot)<span>D-1 · Tahun pajak {{ $snapshot['year'] }}</span>@endif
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
        @if ($step === 'stale' || ($snapshot && !$drafts && !$canAnalyze))
            <div class="wp-ai-body wp-ai-preview">
                <p class="wp-ai-alert" role="alert">{{ $step === 'stale' ? 'Sumber berubah atau draf 20 menit sudah kedaluwarsa. Muat ulang status penerimaan dan periksa kembali usulan.' : (!$snapshot['available'] ? 'Periksa klien, status aktif dan tahun grup permintaan D-1.' : 'Belum ada poin A-1 untuk proyek dan tahun pajak ini. Lengkapi poin atau impor SP2DK dahulu.') }}</p>
            </div>
        @elseif ($snapshot)
            <div class="wp-ai-body wp-ai-reader dr-{{ $step }}" wire:key="dr-{{ $step }}-{{ $hash }}" x-data="{ showSources: false }" x-bind:class="{ 'wp-ai-show-sources': showSources }">
                <nav class="wp-ai-tabs" aria-label="Bagian permintaan data">
                    <button type="button" x-on:click="showSources = false" x-bind:aria-pressed="!showSources">{{ $drafts ? 'Daftar klien' : ($step === 'review' ? 'Usulan' : 'Poin DJP') }}</button>
                    <button type="button" x-on:click="showSources = true" x-bind:aria-pressed="showSources">{{ $drafts ? 'Draf pesan' : 'Status dokumen' }}</button>
                </nav>
                <article class="wp-ai-answer">
                    @if ($drafts)
                        @if ($step === 'saved')
                            <div class="wp-ai-wait" role="status"><x-heroicon-o-check-circle/>{{ $added }} permintaan baru sudah tersedia di portal klien. Pesan belum dikirim.</div>
                        @endif
                        <h3>{{ count($new) }} permintaan baru · {{ count($final) - count($new) }} pengingat</h3>
                        <p class="dr-muted">{{ $new ? 'Hanya permintaan baru yang ditambahkan ke D-1 dan terlihat di portal klien.' : 'Hanya pengingat yang dipilih. Gunakan draf pesan untuk menindaklanjuti tanpa mengubah daftar di portal.' }}</p>
                        @foreach ($final as $row)
                            <section class="dr-summary">
                                <small>{{ $row['mode'] === 'new' ? 'Baru · '.($row['required'] ? 'Wajib' : 'Opsional') : $row['label'].' · Hanya di pesan' }}</small>
                                <h4>{{ $row['name'] }} · {{ $row['period'] }}</h4>
                                <p>{{ $row['description'] }}</p>
                            </section>
                        @endforeach
                        @if ($new && $step === 'preview')
                            <label class="dr-check dr-approve"><input type="checkbox" wire:model="approved">Saya sudah memeriksa isi dan periode. Saya setujui {{ count($new) }} permintaan baru untuk ditampilkan di portal klien.</label>
                        @endif
                        <button type="button" class="dr-show-message" x-on:click="showSources = true">Buka draf pesan <x-heroicon-m-arrow-right/></button>
                    @elseif ($step === 'review')
                        <h3>{{ count(array_filter($items, fn ($item) => $item['mode'] === 'new')) }} usulan baru · {{ count(array_filter($items, fn ($item) => $item['mode'] === 'remind')) }} pengingat</h3>
                        <p class="dr-muted">Centang untuk menyunting. Periksa dulu apakah dokumen dengan nama berbeda sudah diterima. Prioritas, nomor poin dan alasan hanya terlihat oleh tim.</p>
                        @forelse ($items as $i => $row)
                            @php $checked = in_array((string) $i, $selected, true) || in_array($i, $selected, true); @endphp
                            <section class="dr-item" wire:key="dr-item-{{ $i }}" data-mode="{{ $row['mode'] }}">
                                <label class="dr-check">
                                    <input type="checkbox" value="{{ $i }}" wire:model.live="selected" aria-label="Pilih usulan {{ $i + 1 }}" @disabled($row['mode'] === 'skip')>
                                    <span>
                                        <span class="dr-meta"><b>{{ $row['label'] }}</b><span>{{ $priorities[$row['priority']] }} · Poin {{ implode(', ', array_map(fn ($p) => substr($p,1),$row['points'])) }}</span></span>
                                        <strong>{{ $row['name'] }}</strong>
                                        <small>{{ $row['period'] }}</small>
                                    </span>
                                </label>
                                <div class="dr-info">
                                    <p>{{ $row['reason'] }}</p>
                                    @if ($checked && $row['mode'] !== 'skip')
                                        <div class="dr-edit">
                                            @if ($row['mode'] === 'new')
                                                <label>Nama dokumen<input type="text" aria-label="Nama dokumen {{ $i+1 }}" wire:model="edits.{{ $i }}.name" maxlength="255"></label>
                                            @endif
                                            <label>Periode<input type="text" aria-label="Periode {{ $i+1 }}" wire:model="edits.{{ $i }}.period" maxlength="120"></label>
                                            <label>{{ $row['mode'] === 'new' ? 'Keterangan untuk klien' : 'Redaksi pengingat' }}
                                                <textarea rows="3" aria-label="Keterangan {{ $i+1 }}" wire:model="edits.{{ $i }}.description" maxlength="1200"></textarea>
                                            </label>
                                            @if ($row['mode'] === 'new')
                                                <div class="dr-properties">
                                                    <label>Prioritas internal
                                                        <select aria-label="Prioritas {{ $i+1 }}" wire:model="edits.{{ $i }}.priority">
                                                            @foreach ($priorities as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                                        </select>
                                                    </label>
                                                    <label class="dr-check"><input type="checkbox" wire:model="edits.{{ $i }}.required">Wajib bagi klien</label>
                                                </div>
                                            @endif
                                        </div>
                                    @elseif ($row['mode'] !== 'skip')
                                        <details><summary>Lihat redaksi untuk klien</summary><p>{{ $row['description'] }}</p></details>
                                    @endif
                                </div>
                            </section>
                        @empty
                            <p class="wp-ai-alert">Tidak ada kebutuhan tambahan yang disarankan. Periksa kembali daftar dokumen dan cakupan poin.</p>
                        @endforelse
                    @else
                        @if ($step === 'failed')<p class="wp-ai-alert" role="alert">Analisis belum berhasil atau rujukan AI tidak valid. Coba kembali. Daftar D-1 belum berubah.</p>@endif
                        <h3>{{ $pending ? 'Mencocokkan kebutuhan dengan D-1' : 'Pilih poin SP2DK' }}</h3>
                        <p class="dr-muted">Buka tiap poin untuk memeriksa teks sumber. AI akan membandingkan kebutuhan dengan bukti, temuan pemeriksaan dan status dokumen D-1.</p>
                        @if ($pending)
                            <div class="wp-ai-wait" wire:poll.2s="checkProgress" role="status"><x-filament::loading-indicator/>Menyiapkan usulan untuk {{ count($points) }} poin…</div>
                        @endif
                        @foreach ($input['points'] as $key => $source)
                            <div class="dr-source" wire:key="dr-source-{{ $key }}">
                                <input type="checkbox" aria-label="Pilih poin {{ substr($key,1) }}" value="{{ $key }}" wire:model.live="points" @disabled($pending)>
                                <details>
                                    <summary>Poin {{ substr($key,1) }} · {{ $source['A-1 · Judul'] ?? 'Tanpa judul' }}</summary>
                                    <dl>@foreach ($source as $label => $text)
                                        <dt>{{ $label }}</dt><dd>{{ $text }}</dd>
                                    @endforeach</dl>
                                </details>
                            </div>
                        @endforeach
                        @if ($input['reconciliation'])
                            <details class="dr-recon"><summary>Rekonsiliasi yang belum tuntas</summary>
                                <dl>@foreach ($input['reconciliation'] as $code => $text)<dt>{{ $code }}</dt><dd>{{ $text }}</dd>@endforeach</dl>
                            </details>
                        @endif
                        @unless ($pending)
                            <p class="dr-muted">OpenAI menerima teks dari maksimal 25 poin terpilih, tahun pajak, status dan keterangan dokumen D-1, serta ringkasan rekonsiliasi di atas. Teks bebas bisa memuat data sensitif. Berkas dan kolom catatan internal tidak disertakan.</p>
                            <label class="dr-check dr-approve"><input type="checkbox" wire:model="consent">Saya telah memeriksa data dan berwenang mengirimkannya ke OpenAI.</label>
                        @endunless
                    @endif
                </article>
                <aside class="wp-ai-sources">
                    @if ($drafts)
                        @include('livewire.projects.components.data-request-messages')
                    @else
                        <h3>{{ count($input['inventory']) }} dokumen di D-1</h3>
                        <p>Termasuk permintaan dan checklist yang ditautkan. Diterima, dikecualikan, dan menunggu pemeriksaan akan dilewati.</p>
                        @foreach ($input['inventory'] as $code => $record)
                            <details>
                                <summary>
                                    <span>{{ $record['Nama'] }}<small>{{ $record['Status'] }}</small></span><x-heroicon-m-chevron-down/>
                                </summary>
                                <dl>
                                    @if (isset($record['Keterangan']))<dt>Keterangan untuk klien</dt><dd>{{ $record['Keterangan'] }}</dd>@endif
                                    <dt>Berkas tertaut</dt><dd>{{ $record['Berkas tertaut'] }}</dd>
                                </dl>
                            </details>
                        @endforeach
                    @endif
                </aside>
            </div>
        @endif
        <x-slot name="footer">
            <div class="dr-foot" wire:key="dr-actions-{{ $step }}">
                @if ($errors->any())<p role="alert" class="dr-error">{{ $errors->first() }}</p>@endif
                <div class="wp-ai-foot">
                    @if ($step === 'stale')
                        <x-filament::button wire:click="restart">Muat ulang sumber</x-filament::button>
                    @elseif ($step === 'review')
                        <button type="button" class="wp-ai-secondary" wire:click="restart" wire:confirm="Buang usulan dan kembali memilih sumber?">Ubah sumber</button>
                        <x-filament::button wire:click="preview" wire:loading.attr="disabled" x-bind:disabled="!$wire.selected.length">Tinjau pilihan ({{ count($selected) }})</x-filament::button>
                    @elseif ($step === 'preview')
                        <button type="button" class="wp-ai-secondary" wire:click="back">Ubah pilihan</button>
                        @if ($new)<x-filament::button wire:click="publish" wire:loading.attr="disabled" x-bind:disabled="!$wire.approved">Tambahkan ke portal ({{ count($new) }})</x-filament::button>@endif
                    @elseif ($step === 'saved')
                        <button type="button" class="wp-ai-secondary" wire:click="restart">Analisis baru</button>
                        <button type="button" class="wp-ai-copy" x-on:click="$dispatch('close-modal', { id: @js($modalId) })">Selesai</button>
                    @elseif ($canAnalyze && !$pending)
                        <span class="wp-ai-meta">{{ count($points) }} poin dipilih</span>
                        <x-filament::button wire:click="analyze" wire:loading.attr="disabled" x-bind:disabled="!$wire.consent || !$wire.points.length">{{ $step === 'failed' ? 'Coba lagi' : 'Analisis dengan AI' }}</x-filament::button>
                    @elseif ($pending)
                        <span class="wp-ai-meta">Belum ada perubahan di portal klien.</span>
                    @endif
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
