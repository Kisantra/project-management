@php
    $modalId = 'reconcile-'.$this->getId();
    $stage = match ($step) {
        'mapping' => '2 / 4 · Pemetaan kolom', 'results' => '3 / 4 · Hasil pencocokan',
        'preview' => '4 / 4 · Tinjau lembar', 'expired' => 'Draf tidak tersedia',
        default => '1 / 4 · Pilih sumber',
    };
    $money = static fn ($value) => $value === null ? '—' : (str_starts_with((string) $value, '-') ? '−Rp' : 'Rp').\App\Services\Projects\CoretaxPaper::number(ltrim((string) $value, '-'));
    $statusNames = \App\Services\Projects\TransactionMatcher::LABELS;
    $statusNames['only_a'] = 'Hanya di A';
    $statusNames['only_b'] = 'Hanya di B';
    $busy = (bool) $requestId;
    $newCount = $previewTotals['count'] ?? 0;
@endphp
<div class="wp-ai" x-data="{ wide: false, large: false, uploading: false, failed: false }"
    x-bind:class="{ 'wp-ai-wide': wide, 'wp-ai-large': large }"
    x-on:livewire-upload-start="uploading = true; failed = false"
    x-on:livewire-upload-finish="uploading = false" x-on:livewire-upload-cancel="uploading = false"
    x-on:livewire-upload-error="uploading = false; failed = true">
    <button type="button" class="wp-ai-toggle" wire:click="open" wire:loading.attr="disabled" aria-haspopup="dialog">
        <x-heroicon-o-sparkles/>Rekonsiliasi cerdas
    </button>
    <x-filament::modal :id="$modalId" :aria-labelledby="$modalId.'-title'" :close-button="false"
        :close-by-clicking-away="false" sticky-header sticky-footer width="7xl" display-classes="wp-ai-panel rc-panel" class="wp-ai-frame">
        <x-slot name="header">
            <div class="wp-ai-heading">
                <div>
                    <div class="wp-ai-meta">
                        <strong><x-heroicon-o-sparkles/>Kisantra AI</strong>
                        @if ($paper)<span>{{ $paper->index_code }} · {{ $paper->tax_year }} {{ ($draft['example'] ?? false) ? '· Simulasi' : '' }}</span>@endif
                    </div>
                    <h2 id="{{ $modalId }}-title">Rekonsiliasi cerdas</h2>
                </div>
                <div class="rc-stage">{{ $stage }}</div>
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
        @if ($paper)
            <div class="wp-ai-body rc-body rc-{{ $step }}" wire:key="rc-{{ $step }}">
                @if ($step === 'upload')
                    <h3>Bandingkan {{ $annual ? 'pos laporan keuangan dan SPT Tahunan' : 'transaksi per masa pajak' }}</h3>
                    <p class="rc-muted">Gunakan sumber dengan jenis nilai yang sebanding untuk {{ $paper->tax_year }}. Berkas di sisi yang sama akan digabung.</p>
                    <div class="rc-pair">
                        @foreach (['left' => 'a', 'right' => 'b'] as $field => $side)
                            <div>
                                <h4><span class="rc-letter">{{ strtoupper($side) }}</span>{{ $labels[$side] }}</h4>
                                <label class="rc-drop">
                                    <x-heroicon-o-arrow-up-tray/><b>Pilih atau tarik berkas</b><small>XLSX atau CSV · maks. 4 berkas</small>
                                    <input type="file" multiple wire:model="{{ $field }}" accept=".csv,.xlsx" aria-label="Unggah sumber {{ strtoupper($side) }}">
                                </label>
                                @foreach ($$field as $i => $upload)
                                    @if ($upload instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
                                        <div class="rc-filename"><span>{{ $upload->getClientOriginalName() }}</span>
                                            <button type="button" aria-label="Hapus berkas {{ $i + 1 }} dari {{ strtoupper($side) }}" wire:click="removeUpload('{{ $field }}', {{ $i }})"><x-heroicon-o-x-mark/></button>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    <p class="rc-muted">Maksimal 10 MB per berkas, 20 MB dan 10.000 baris secara keseluruhan. Pencocokan berlangsung di server aplikasi. Bantuan OpenAI bersifat opsional.</p>
                    <p x-show="uploading" x-cloak role="status">Mengunggah data…</p>
                    <p class="rc-warning" x-show="failed" x-cloak role="alert">Unggahan gagal. Periksa ukuran dan format berkas.</p>
                @elseif ($step === 'mapping')
                    @include('livewire.projects.components.reconciliation-mapping')
                @elseif ($step === 'results')
                    @include('livewire.projects.components.reconciliation-matches')
                @elseif ($step === 'preview')
                    <h3>{{ $newCount }} {{ $annual ? 'pos' : 'masa' }} baru untuk {{ $paper->index_code }}</h3>
                    <p class="rc-muted">Nilai kosong tetap kosong. Baris yang sudah ada dilewati dan penyebab selisih tetap perlu ditinjau staf.</p>
                    @if ($newCount && ($previewTotals['paired'] !== $newCount || $newCount !== $count))
                        <p class="rc-muted">Selisih seluruh sumber setelah pengecualian <b>{{ $money($report['totals']['difference']) }}</b>.
                            @if ($previewTotals['paired'])
                                Selisih yang ditambahkan ke {{ $paper->index_code }} dari {{ $previewTotals['paired'] }} baris baru dengan nilai di kedua sisi sebesar <b>{{ $money($previewTotals['difference']) }}</b>.
                            @else
                                Belum ada baris baru dengan nilai di kedua sisi untuk menghitung selisih di lembar.
                            @endif
                        </p>
                    @endif
                    @if ($draft['example'])<p class="rc-warning">Anda akan menyimpan angka simulasi ke proyek ini. Gunakan proyek latihan.</p>@endif
                    <div class="rc-scroll">
                        <table class="rc-table">
                            <thead><tr><th>{{ $annual ? 'Pos' : 'Masa' }}</th><th>A · {{ $labels['a'] }}</th><th>B · {{ $labels['b'] }}</th><th>Selisih A − B</th><th>Tindakan</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $target)
                                    <tr><td><b>{{ $target['label'] }}</b><small>{{ count($target['exceptions']) }} temuan</small></td>
                                        <td data-label="A · {{ $labels['a'] }}">{{ $money($target['a']) }}</td>
                                        <td data-label="B · {{ $labels['b'] }}">{{ $money($target['b']) }}</td>
                                        <td data-label="Selisih A − B">{{ $money($target['difference']) }}</td>
                                        <td data-label="Tindakan">{{ $target['exists'] ? 'Lewati · sudah ada' : 'Tambahkan' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="rc-muted">{{ count($excluded) }} baris dikecualikan. Lembar menyimpan angka dan catatan ringkas. Unduh rincian untuk menyimpan jejak setiap baris sebelum menutup draf.</p>
                    @if ($newCount)
                        <label class="rc-check"><input type="checkbox" wire:model="reviewed">Saya sudah memeriksa pemetaan, cakupan data, dan nominal yang akan disimpan.</label>
                    @endif
                @else
                    <p class="rc-warning">Lembar telah berubah atau draf 30 menit sudah berakhir. Muat ulang lembar dan periksa kembali sumber.</p>
                @endif
                @if (in_array($step, ['results', 'preview']) && $pages > 1)
                    <div class="rc-page">
                        <button type="button" wire:click="paginate({{ $pageNumber - 1 }})" @disabled($pageNumber === 1)>Sebelumnya</button>
                        <span>Halaman {{ $pageNumber }} / {{ $pages }}</span>
                        <button type="button" wire:click="paginate({{ $pageNumber + 1 }})" @disabled($pageNumber === $pages)>Berikutnya</button>
                    </div>
                @endif
            </div>
        @endif
        <x-slot name="footer">
            <div class="rc-foot">
                @if ($errors->any())<p class="rc-warning" role="alert">{{ $errors->first() }}</p>@endif
                @if ($busy && $step !== 'expired')
                    <div class="wp-ai-wait" wire:poll.2s="checkProgress" role="status"><x-filament::loading-indicator/>Menyiapkan saran AI…</div>
                @elseif ($message && $step !== 'expired')
                    <p class="rc-msg" role="status">{{ $message }}</p>
                @endif
                <div class="wp-ai-foot" wire:key="reconcile-footer-{{ $step }}">
                    @if ($step === 'upload')
                        @if (app()->environment('local', 'testing'))
                            <button type="button" class="rc-link" wire:click="example" wire:loading.attr="disabled" x-bind:disabled="uploading">Coba data simulasi</button>
                        @endif
                        <x-filament::button wire:click="prepare" wire:loading.attr="disabled" x-bind:disabled="uploading || !$wire.left.length || !$wire.right.length">Periksa kolom</x-filament::button>
                    @elseif ($step === 'mapping')
                        <button type="button" class="wp-ai-secondary" wire:click="restart" wire:confirm="Buang draf dan pilih berkas lain?">Ganti berkas</button>
                        <x-filament::button wire:click="compare" wire:loading.attr="disabled" :disabled="$busy">Cocokkan data</x-filament::button>
                    @elseif ($step === 'results' || $step === 'preview')
                        <button type="button" wire:click="downloadCsv()" class="rc-link" wire:loading.attr="disabled"><x-heroicon-o-arrow-down-tray/>Unduh CSV</button>
                        @if ($step === 'results')
                            <button type="button" class="wp-ai-secondary" wire:click="remap" @disabled($busy)
                                @if ($excluded) wire:confirm="Kembali ke pemetaan akan mengatur ulang pengecualian. Lanjutkan?" @endif>Ubah kolom</button>
                            <x-filament::button wire:click="preview" wire:loading.attr="disabled" :disabled="$busy || (bool) $report['issues']">Tinjau {{ $paper->index_code }}</x-filament::button>
                        @else
                            <button type="button" class="wp-ai-secondary" wire:click="back">Kembali</button>
                            @if ($newCount)<x-filament::button wire:click="save" wire:loading.attr="disabled" x-bind:disabled="!$wire.reviewed">Simpan ke {{ $paper->index_code }}</x-filament::button>@endif
                        @endif
                    @elseif ($step === 'expired')
                        <x-filament::button wire:click="restart">Mulai ulang</x-filament::button>
                    @endif
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
