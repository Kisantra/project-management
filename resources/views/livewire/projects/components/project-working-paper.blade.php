<div class="wp-workspace">
    <nav class="wp-sheets" aria-label="Pilih lembar kerja">
        @foreach (\App\Models\WorkingPaper::SHEETS as $code => $definition)
            <a href="{{ route('filament.admin.resources.projects.view', ['record' => $project, 'lembar' => $code]).'#kertas-kerja' }}"
                @if ($sheet === $code) aria-current="page" @endif><b>{{ $definition['index'] }}</b>{{ $definition['label'] }}</a>
        @endforeach
    </nav>
    <section class="wp-sheet" x-data="{ uploading: false }" aria-label="{{ \App\Models\WorkingPaper::SHEETS[$sheet]['title'] }}">
        @php
            $fields = \App\Models\WorkingPaperIssueExplanation::FIELDS;
            $amountTypes = \App\Models\CaseIssue::AMOUNTS;
            $statuses = \App\Models\WorkingPaper::STATUSES;
            $rupiah = static function ($value) {
                if ($value === null || $value === '') return 'Belum disebutkan';
                [$integer, $decimal] = array_pad(explode('.', (string) $value, 2), 2, '00');
                return 'Rp'.preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integer).((int) $decimal ? ','.$decimal : '');
            };
        @endphp
        @if (!$paper && $sheet !== 'B')
            <div class="wp-empty">
                <x-heroicon-o-document-text class="wp-empty-icon"/>
                <h2>{{ \App\Models\WorkingPaper::SHEETS[$sheet]['title'] }}</h2><p>{{ match ($sheet) { 'D' => 'Buat checklist untuk meminta dokumen dan mencatat kelengkapannya.', 'C' => 'Pilih tahun pajak untuk mulai membandingkan arsip transaksi dengan SPT klien.', default => 'Belum ada lembar penjelasan kasus untuk proyek ini.' } }}</p>
                @if ($canWrite)<button class="pd-cta pd-cta-primary" wire:click="createPaper" wire:loading.attr="disabled">Buat lembar {{ \App\Models\WorkingPaper::SHEETS[$sheet]['index'] }}</button>@endif
            </div>
        @else
            @php
                $archived = $revisionId !== null;
                $status = $archived ? ($history->firstWhere('id', $revisionId)?->reviews->last()?->action ?? 'submitted') : $paper?->status;
                $canReview = $canWrite && (($status === 'submitted' && auth()->user()->hasAnyRole(\App\Services\Projects\ExplanationPaper::VERIFY_ROLES))
                    || ($status === 'reviewed' && auth()->user()->hasAnyRole(\App\Services\Projects\ExplanationPaper::APPROVE_ROLES)));
                $reviewAction = $status === 'submitted' ? 'Selesai verifikasi' : 'Setujui lembar';
            @endphp
            <header class="wp-head">
                <div class="wp-identity">
                    <span class="wp-index">{{ $paper?->index_code ?? 'B' }}</span>
                    <div>
                        <h2>{{ $paper?->title ?? \App\Services\Projects\EvidenceIndex::TITLE }}</h2>
                        @if ($paper)<p>Tahun pajak {{ $header['tax_year'] ?? $paper->tax_year }} <span>·</span> Revisi {{ $revision?->revision_number ?? $paper->revision_number }}
                            @if ($paper->preparer)<span>·</span> {{ $paper->preparer->name }}@endif</p>@endif
                    </div>
                </div>
                <div class="wp-actions">
                    @if ($status)<span class="wp-status" data-status="{{ $status }}"><i></i>{{ $statuses[$status] }}</span>@endif
                    @if (!$paper && $canWrite)
                        <button class="pd-cta pd-cta-primary" wire:click="createPaper">Buat lembar B</button>
                    @elseif ($archived)
                        <button class="pd-btn is-accent" wire:click="showRevision">Kembali ke lembar aktif</button>
                    @elseif ($editable)
                        <button class="pd-cta pd-cta-primary" wire:click="submit" wire:loading.attr="disabled"><x-heroicon-m-paper-airplane class="pd-cta-ic"/>Ajukan review</button>
                    @elseif ($canReview)
                        <button class="pd-btn" wire:click="editReview(true)">Kembalikan</button>
                        <button class="pd-cta pd-cta-primary" wire:click="editReview">{{ $reviewAction }}</button>
                    @elseif ($canWrite && $status === 'approved')
                        <button class="pd-cta pd-cta-primary" wire:click="revise">Buka revisi baru</button>
                    @endif
                </div>
            </header>
            @if ($notice && !$editor)<p class="wp-feedback" role="status">{{ $notice }}</p>@endif
            @if ($errors->any() && !$editor)
                <div class="wp-error" role="alert">{{ $errors->first() }}
                    @if ($errors->has('paper'))<button class="pd-btn" wire:click="reloadPaper">Muat ulang lembar</button>@endif
                </div>
            @endif
            @if (!$archived && $status === 'returned')
                <p class="wp-feedback"><strong>Catatan perbaikan</strong> · {{ $history->first()?->reviews->last()?->note }}</p>
            @endif
            @if ($sheet === 'B')
                @include('livewire.projects.components.working-paper-evidence-index')
            @elseif ($sheet === 'D')
                @include('livewire.projects.components.working-paper-requests')
            @elseif ($sheet === 'C')
                @include('livewire.projects.components.working-paper-coretax')
            @else
                <div class="wp-overview">
                    <details class="wp-context">
                        <summary><x-heroicon-o-document-magnifying-glass class="pd-ic"/>Ringkasan surat dan pengujian<x-heroicon-m-chevron-down class="wp-chevron"/></summary>
                        <dl>@foreach ($this::HEADER_LABELS as $key => $label)
                            <div><dt>{{ $label }}</dt><dd>{{ filled($header[$key] ?? null) ? $header[$key] : 'Belum diisi' }}</dd></div>
                        @endforeach</dl>
                    </details>
                    @if ($editable)<button type="button" class="wp-edit-link" wire:click="editHeader"><x-heroicon-o-pencil-square class="pd-ic"/>Ubah identitas</button>@endif
                </div>
                <div class="wp-layout">
                    <aside class="wp-rail" aria-label="Daftar poin DJP">
                        <div class="wp-rail-head"><h3>Poin DJP <span class="wp-count">{{ $points->count() }}</span></h3>
                            @if ($editable)<button class="wp-plus" aria-label="Tambah poin DJP" title="Tambah poin DJP" wire:click="editPoint"><x-heroicon-m-plus class="pd-ic"/></button>@endif
                        </div>
                        <div class="wp-choices">
                            @forelse ($points as $item)
                                <button type="button" wire:key="wp-pick-{{ $item['id'] }}" wire:click="selectPoint({{ $item['id'] }})"
                                    aria-pressed="{{ $item['id'] === ($point['id'] ?? null) ? 'true' : 'false' }}" class="wp-pick">
                                    <span>Poin {{ $item['number'] }}</span><strong>{{ $item['title'] }}</strong><small>{{ $rupiah($item['disputed_amount']) }}</small>
                                </button>
                            @empty <p class="wp-muted">Belum ada poin.</p>@endforelse
                        </div>
                        @include('livewire.projects.components.working-paper-history')
                    </aside>
                    <div class="wp-body">
                        @if ($point)
                            <article wire:key="wp-point-{{ $revision?->id ?? 'draft' }}-{{ $point['id'] }}" class="wp-point" x-data="{ panel: 'analysis' }">
                                <div class="wp-point-top">
                                    <div><div class="wp-point-label">Poin {{ $point['number'] }} <span>·</span> {{ $amountTypes[$point['amount_type']] }}</div>
                                        <h3>{{ $point['title'] }}</h3></div>
                                    @if ($editable)<button class="pd-btn" wire:loading.attr="disabled" wire:target="selectPoint" wire:click="editPoint({{ $point['id'] }})"><x-heroicon-o-pencil-square class="pd-ic"/>Ubah poin</button>@endif
                                </div>
                                <div class="wp-question">
                                    <div><h4>Pertanyaan DJP</h4><p>{{ $point['djp_question'] }}</p></div>
                                    <div class="wp-amount"><small>Nilai dipersoalkan</small><strong>{{ $rupiah($point['disputed_amount']) }}</strong></div>
                                </div>
                                <div class="wp-switch" role="group" aria-label="Bagian poin">
                                    <button type="button" x-on:click="panel = 'analysis'" x-bind:aria-pressed="panel === 'analysis'">Analisis</button>
                                    <button type="button" x-on:click="panel = 'data'" x-bind:aria-pressed="panel === 'data'">Data &amp; bukti</button>
                                </div>
                                <div x-show="panel === 'analysis'">
                                    @include('livewire.projects.components.working-paper-analysis')
                                </div>
                                <div x-cloak x-show="panel === 'data'" class="wp-data">
                                    @include('livewire.projects.components.working-paper-supporting-data')
                                </div>
                            </article>
                        @else
                            <div class="wp-empty"><h3>Belum ada poin DJP</h3><p>Tambahkan pertanyaan pertama dari surat untuk memulai analisis.</p>
                                @if ($editable)<button class="pd-cta pd-cta-primary" wire:click="editPoint">Tambah poin pertama</button>@endif</div>
                        @endif
                    </div>
                </div>
            @endif
        @endif
        @php
            $selectedRow = $ctEditId && in_array($editor, ['ct_comparison', 'ct_remove'], true)
                ? collect($coretax[$ctTab === 'withholding_received' ? 'slips' : 'months'])->firstWhere('id', $ctEditId)
                : null;
            $period = $selectedRow ? implode(' · ', array_filter([\App\Support\TaxPeriod::label($selectedRow['month'], $paper->tax_year), $selectedRow['tax_type']])) : '';
            $modalTitle = match ($editor) {
                'd_links' => 'Tautkan permintaan', 'd_schedule' => 'Jadwal permintaan data', 'd_package' => 'Muat paket permintaan', 'd_undo' => 'Batalkan muat paket',
                'd_item' => $requestEditId ? 'Ubah permintaan dokumen' : 'Tambah permintaan dokumen',
                'd_letter' => $requestEditId ? 'Ubah rujukan surat' : 'Catat surat',
                'ct_year' => 'Buat lembar C-1', 'ct_import' => 'Ambil transaksi dari laporan pajak',
                'ct_source' => 'Sumber data · '.(\App\Services\Projects\CoretaxPaper::STREAMS[$ctTab] ?? ''),
                'ct_comparison' => 'Pembanding SPT · '.$period,
                'ct_remove' => 'Hapus baris · '.$period,
                'evidence' => $editingEvidenceId ? 'Ubah bukti' : 'Tambah bukti',
                'point' => $editingIssueId ? 'Ubah poin DJP' : 'Tambah poin DJP',
                'header' => 'Identitas dan pengujian',
                'return' => 'Kembalikan untuk perbaikan',
                'review' => $reviewAction ?? 'Review lembar',
                default => 'Kertas kerja '.\App\Models\WorkingPaper::SHEETS[$sheet]['index'],
            };
            $saveAction = match ($editor) {
                'd_links', 'd_schedule', 'd_package', 'd_undo', 'd_item', 'd_letter' => 'saveRequest',
                'ct_year', 'ct_comparison', 'ct_source', 'ct_import', 'ct_remove' => 'saveCoretax', 'evidence' => 'saveEvidence', 'point' => 'savePoint', 'header' => 'saveHeader', 'return' => 'review(true)', default => 'review',
            };
            $saveLabel = match ($editor) {
                'd_links' => 'Simpan tautan', 'd_schedule' => 'Simpan jadwal', 'd_package' => 'Muat paket', 'd_undo' => 'Batalkan muat paket', 'd_item' => 'Simpan permintaan', 'd_letter' => 'Simpan surat',
                'ct_year' => 'Buat lembar', 'ct_import' => 'Salin transaksi', 'ct_comparison' => 'Simpan pembanding', 'ct_source' => 'Simpan sumber', 'ct_remove' => 'Hapus baris', 'evidence' => 'Simpan bukti', 'point' => 'Simpan poin', 'header' => 'Simpan identitas', 'return' => 'Kembalikan lembar', default => $reviewAction ?? 'Simpan',
            };
        @endphp
        <x-filament::modal :id="'working-paper-'.$this->getId()" :heading="$modalTitle"
            :width="match ($editor) { 'point', 'evidence', 'ct_source' => '6xl', 'header', 'd_links', 'd_schedule', 'd_item', 'd_letter' => '5xl', default => '3xl' }"
            display-classes="wp-modal" sticky-header sticky-footer :close-by-clicking-away="false"
            x-on:modal-closed="uploading = false; if ($wire.editor) $wire.dismiss()">
            @if ($editor)
                <form id="wp-entry-{{ $this->getId() }}" x-on:form-processing-started="uploading = true" x-on:form-processing-finished="uploading = false"
                    x-on:submit.capture="if (uploading) { $event.preventDefault(); $event.stopImmediatePropagation() }" wire:submit="{{ $saveAction }}" wire:key="wp-editor-{{ $editor }}-{{ $editingEvidenceId ?? $editingIssueId ?? $ctEditId ?? $requestEditId }}" novalidate
                    @if ($editor === 'evidence' || str_starts_with($editor, 'ct_') || str_starts_with($editor, 'd_'))
                        class="wp-select-editor"
                        x-data="{
                            fitMenu() {
                                const field = this.$el.querySelector('.choices.is-open')
                                if (!field) return
                                const body = this.$el.closest('.fi-modal-content').getBoundingClientRect()
                                const trigger = field.getBoundingClientRect()
                                const gap = 8
                                const below = body.bottom - trigger.bottom - gap * 2
                                const above = trigger.top - body.top - gap * 2
                                const upwards = below < 192 && above > below
                                field.toggleAttribute('data-open-above', upwards)
                                field.style.setProperty('--wp-menu-height', Math.max(0, upwards ? above : below) + 'px')
                            }
                        }"
                        x-on:show-dropdown.camel="fitMenu()"
                        x-on:change="$nextTick(() => fitMenu())"
                        x-on:resize.window.debounce="fitMenu()"
                        x-on:scroll.window.capture.passive="if ($event.target === $el.closest('.fi-modal-content')) fitMenu()"
                    @endif
                >
                    @if ($errors->any())
                        <div class="wp-form-error" role="alert">
                            @foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach
                            @if ($errors->has('paper'))<x-filament::link tag="button" type="button" wire:click="reloadPaper">Muat ulang lembar</x-filament::link>@endif
                        </div>
                    @endif
                    @if ($editor === 'ct_remove')<p>Hapus baris yang dipilih dari draf C-1?</p>@endif
                    @if (in_array($editor, ['point','header','evidence']) || str_starts_with($editor, 'ct_') || str_starts_with($editor, 'd_')) {{ $this->paperEditor }} @else {{ $this->reviewEditor }} @endif
                </form>
            @endif
            <x-slot name="footer">
                <div class="wp-modal-actions">
                    <x-filament::button color="gray" wire:click="dismiss">{{ $editor === 'ct_import' && ! $this->coretaxReportOptions ? 'Tutup' : 'Batal' }}</x-filament::button>
                    @unless ($editor === 'ct_import' && ! $this->coretaxReportOptions)
                    <x-filament::button type="submit" form-id="wp-entry-{{ $this->getId() }}" x-bind:disabled="uploading" wire:loading.attr="disabled"><span x-text="uploading ? 'Mengunggah…' : @js($saveLabel)">{{ $saveLabel }}</span></x-filament::button>
                    @endunless
                </div>
            </x-slot>
        </x-filament::modal>
    </section>
</div>
