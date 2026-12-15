<div class="wp-workspace" x-data="kisWorkingPaperNavigation(@js(array_keys(\App\Models\WorkingPaper::SHEETS)))"
    x-on:click="follow($event)" x-on:popstate.window="restore($event)"
    x-on:worksheet-selected="writeUrl($event.detail.code, 'replaceState')">
    <nav class="wp-sheets" aria-label="Pilih lembar kerja">
        @if ($listedSheets)
            <div class="wp-sheet-rail" wire:key="sheet-navigation-{{ implode('', $listedSheets) }}"
                x-data="{
                    overflow: false, atStart: true, atEnd: true, observer: null,
                    measure() {
                        const list = this.$refs.list
                        if (!list) return
                        this.overflow = list.scrollWidth > this.$el.clientWidth + 1
                        this.atStart = list.scrollLeft < 2
                        this.atEnd = list.scrollLeft + list.clientWidth >= list.scrollWidth - 2
                    },
                    init() {
                        this.$nextTick(() => {
                            const list = this.$refs.list
                            if (!list) return
                            this.observer = new ResizeObserver(() => this.measure())
                            this.observer.observe(list)
                        })
                    },
                    reveal(code) {
                        const list = this.$refs.list
                        const active = list?.querySelector('[data-code=' + code + ']')
                        if (!active) return
                        const left = active.offsetLeft
                        if (left < list.scrollLeft) list.scrollLeft = left
                        else if (left + active.offsetWidth > list.scrollLeft + list.clientWidth) list.scrollLeft = left + active.offsetWidth - list.clientWidth
                    },
                    destroy() { this.observer?.disconnect() },
                    scroll(direction) {
                        const list = this.$refs.list
                        list.scrollBy({left: direction * list.clientWidth * .8, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'})
                    }
                }" x-effect="const code = $wire.sheet; $nextTick(() => reveal(code))">
                <button class="wp-rail-arrow" type="button" x-cloak x-show="overflow" :disabled="atStart" x-on:click="scroll(-1)" aria-label="Geser daftar lembar ke kiri"><x-heroicon-m-chevron-left/></button>
                <div class="wp-sheets-list" x-ref="list" x-on:scroll.passive="measure()">
                    @foreach ($listedSheets as $code)
                        @php $definition = \App\Models\WorkingPaper::SHEETS[$code]; @endphp
                        <a data-code="{{ $code }}" wire:key="sheet-link-{{ $code }}" :class="{ 'is-pending': busy && destination === @js($code) }"
                            href="?lembar={{ $code }}#kertas-kerja"
                            @if ($sheet === $code) aria-current="page" @endif><b>{{ $definition['index'] }}</b>{{ $definition['label'] }}</a>
                    @endforeach
                </div>
                <button class="wp-rail-arrow" type="button" x-cloak x-show="overflow" :disabled="atEnd" x-on:click="scroll(1)" aria-label="Geser daftar lembar ke kanan"><x-heroicon-m-chevron-right/></button>
            </div>
        @endif
        @if ($canWrite)
            @if (\App\Services\AI\WorkingPaperContext::enabled() && $project->client)
                <livewire:projects.components.sp2dk-intake-panel :project-id="$project->id" :key="'sp2dk-intake-'.$project->id" />
            @endif
            <button type="button" class="wp-sheet-add" aria-haspopup="dialog" :disabled="busy" wire:click="openSheetPicker" wire:loading.attr="disabled" wire:target="openSheetPicker">
                <x-heroicon-m-plus aria-hidden="true"/>Tambah lembar
            </button>
        @endif
        @if ($listedSheets)
            <x-filament::dropdown placement="bottom-end" class="wp-export-menu">
                <x-slot name="trigger">
                    <button class="wp-workbook-export" type="button" aria-haspopup="true"><x-heroicon-o-arrow-down-tray aria-hidden="true"/>Ekspor<x-heroicon-m-chevron-down aria-hidden="true"/></button>
                </x-slot>
                <x-filament::dropdown.list>
                    <x-filament::dropdown.list.item icon="heroicon-o-document-text" :data-modal-id="'wp-pdf-'.$this->getId()"
                        x-on:click="close($event); $dispatch('open-modal', { id: $el.dataset.modalId })">Ekspor PDF</x-filament::dropdown.list.item>
                    <x-filament::dropdown.list.item icon="heroicon-o-table-cells" tag="a" :href="route('projects.working-papers.export', $project)" download x-on:click="close($event)">Ekspor Excel</x-filament::dropdown.list.item>
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        @endif
    </nav>
    @if ($listedSheets)
        @include('livewire.projects.components.working-paper-pdf-picker')
    @endif
    @php
        $guideId = 'working-paper-guide-'.$this->getId();
        $purpose = trans('kisantra::working-papers.'.$sheet.'.summary', [], 'id');
    @endphp
    <livewire:projects.components.working-paper-guide :modal-id="$guideId" :key="$guideId" />
    @if ($canWrite)
        @include('livewire.projects.components.working-paper-picker')
    @endif
    <p class="wp-error" role="alert" x-show="failed" x-cloak>Lembar gagal dimuat. Pilih kembali lembar yang ingin dibuka.</p>
    <section class="wp-sheet" wire:key="sheet-content-{{ $sheet }}" :aria-busy="busy" :inert="busy" x-data="{ uploading: false }" aria-label="{{ $showSheet ? \App\Models\WorkingPaper::SHEETS[$sheet]['title'] : 'Kertas kerja proyek' }}">
        @php
            $fields = \App\Models\WorkingPaperIssueExplanation::FIELDS;
            $amountTypes = \App\Models\CaseIssue::AMOUNTS;
            $statuses = \App\Models\WorkingPaper::STATUSES;
            $rupiah = \App\Models\CaseIssue::rupiah(...);
        @endphp
        @if (!$showSheet)
            <div class="wp-empty wp-empty-project">
                <x-heroicon-o-document-duplicate class="wp-empty-icon" aria-hidden="true"/>
                @if ($directSheet)
                    <h2>{{ \App\Models\WorkingPaper::SHEETS[$sheet]['title'] }}</h2>
                    <p>{{ $purpose }}</p>
                    <p>@if ($canWrite)Buat lembar {{ \App\Models\WorkingPaper::SHEETS[$sheet]['index'] }} melalui <strong>Tambah lembar</strong>.@else Lembar ini belum ditambahkan ke proyek.@endif</p>
                @else
                    <h2>Belum ada lembar yang ditampilkan</h2>
                    @if ($canWrite)<p>Pilih <strong>Tambah lembar</strong> untuk menyusun kertas kerja proyek ini.</p>@endif
                @endif
                <button type="button" class="wp-guide-link" aria-haspopup="dialog"
                    x-on:click="$dispatch('open-modal', { id: @js($guideId), sheet: @js($directSheet ? $sheet : null) })">
                    <x-heroicon-o-book-open aria-hidden="true"/>Panduan kertas kerja
                </button>
            </div>
        @else
            @php
                $archived = $revisionId !== null;
                $status = $archived ? ($history->firstWhere('id', $revisionId)?->reviews->last()?->action ?? 'submitted') : $paper?->status;
                $canReview = $canWrite && (($status === 'submitted' && auth()->user()->hasAnyRole(\App\Services\Projects\ExplanationPaper::VERIFY_ROLES))
                    || ($status === 'reviewed' && auth()->user()->hasAnyRole(\App\Services\Projects\ExplanationPaper::APPROVE_ROLES)));
                $reviewAction = $status === 'submitted' ? 'Selesai verifikasi' : 'Setujui lembar';
                $reviewOptions = match (true) {
                    $archived => [],
                    (bool) $editable => ['submit' => 'Ajukan review'],
                    $canReview => ['editReview' => $reviewAction, 'editReview(true)' => 'Kembalikan'],
                    $canWrite && $status === 'approved' => ['revise' => 'Buka revisi baru'],
                    default => [],
                };
            @endphp
            <header class="wp-head wp-guided-head">
                <div class="wp-identity">
                    <span class="wp-index">{{ $paper?->index_code ?? 'B' }}</span>
                    <div>
                        <h2>{{ $paper?->title ?? \App\Services\Projects\EvidenceIndex::TITLE }}</h2>
                        <p class="wp-guide-purpose">{{ $purpose }}</p>
                        <div class="wp-guide-meta">
                            @if ($paper)<p>Tahun pajak {{ $header['tax_year'] ?? $paper->tax_year }} <span>·</span> Revisi {{ $revision?->revision_number ?? $paper->revision_number }}
                                @if ($paper->preparer)<span>·</span> {{ $paper->preparer->name }}@endif</p>@endif
                            <button type="button" class="wp-guide-link" aria-haspopup="dialog"
                                x-on:click="$dispatch('open-modal', { id: @js($guideId), sheet: @js($sheet) })">
                                <x-heroicon-o-book-open aria-hidden="true"/>Panduan lembar
                            </button>
                        </div>
                    </div>
                </div>
                <div class="wp-actions">
                    @if ($sheet === 'X' && $paper && $editable && !$archived && \App\Services\AI\WorkingPaperContext::enabled())
                        <livewire:projects.components.risk-review-panel :paper-id="$paper->id" :key="'risk-review-'.$paper->id.'-'.$paper->lock_version" />
                    @endif
                    @if (in_array($sheet, ['E', 'K']) && $paper && $editable && !$archived && \App\Services\AI\WorkingPaperContext::enabled())
                        <livewire:projects.components.reconciliation-panel :paper-id="$paper->id"
                            :key="'reconciliation-'.$paper->id.'-'.$paper->lock_version" />
                    @endif
                    @if ($sheet === 'B' && $paper && $editable && !$archived && \App\Services\AI\WorkingPaperContext::enabled())
                        <livewire:projects.components.evidence-review-panel :paper-id="$paper->id" :initial-issue="$filterIssue"
                            :key="'wp-evidence-'.$paper->id.'-'.$paper->lock_version.'-'.($filterIssue ?? 0)" />
                    @endif
                    @if ($paper && !$archived && $canWrite && isset(\App\Services\AI\WorkingPaperContext::ACTIONS[$paper->index_code]) && \App\Services\AI\WorkingPaperContext::enabled())
                        <livewire:projects.components.working-paper-assistant-panel
                            :paper-id="$paper->id" :point-id="$sheet === 'A' ? ($point['id'] ?? null) : null"
                            :key="'wp-ai-'.$paper->id.'-'.$paper->lock_version.'-'.($issueId ?? 0)" />
                    @endif
                    @if ($status)
                        <x-working-paper.status-menu :editable="(bool) $reviewOptions" :status="$status" :label="$statuses[$status]" context="Status review lembar">
                            @foreach ($reviewOptions as $action => $label)
                                <x-filament::dropdown.list.item :wire:click="$action">{{ $label }}</x-filament::dropdown.list.item>
                            @endforeach
                        </x-working-paper.status-menu>
                    @endif
                    @if ($archived)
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
            @elseif ($sheet === 'X')
                @include('livewire.projects.components.working-paper-risk')
            @elseif ($sheet === 'T')
                @include('livewire.projects.components.working-paper-response')
            @elseif ($sheet === 'S')
                @include('livewire.projects.components.working-paper-penalty')
            @elseif ($sheet === 'R')
                @include('livewire.projects.components.working-paper-summary')
            @elseif ($sheet === 'U')
                @include('livewire.projects.components.working-paper-cash')
            @elseif ($sheet === 'P')
                @include('livewire.projects.components.working-paper-inventory')
            @elseif ($sheet === 'L')
                @include('livewire.projects.components.working-paper-financial-statements')
            @elseif ($sheet === 'K')
                @include('livewire.projects.components.working-paper-reconciliation')
            @elseif ($sheet === 'E')
                @include('livewire.projects.components.working-paper-equalization')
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
                    <aside class="wp-rail" aria-label="Daftar poin DJP" x-data="{ expanded: false }">
                        <div class="wp-rail-head"><h3>Poin DJP <span class="wp-count">{{ $points->count() }}</span></h3>
                            @if ($editable)<button class="wp-plus" aria-label="Tambah poin DJP" title="Tambah poin DJP" wire:click="editPoint"><x-heroicon-m-plus class="pd-ic"/></button>@endif
                        </div>
                        @if ($point)
                            <button type="button" class="wp-mobile-points" x-ref="pointMenu" x-on:click="expanded = !expanded"
                                aria-label="Pilih poin DJP, saat ini poin {{ $point['number'] }} · {{ $point['title'] }}"
                                :aria-expanded="expanded" aria-controls="wp-choices-{{ $this->getId() }}">
                                <span class="wp-point-number">{{ $point['number'] }}</span><strong>{{ $point['title'] }}</strong>
                                <x-heroicon-m-chevron-down class="wp-chevron" aria-hidden="true"/>
                            </button>
                        @endif
                        <div class="wp-choices" id="wp-choices-{{ $this->getId() }}" :class="{ 'is-expanded': expanded }">
                            @forelse ($points as $item)
                                <button type="button" wire:key="wp-pick-{{ $item['id'] }}" wire:click="selectPoint({{ $item['id'] }})"
                                    x-on:click="if (expanded) { expanded = false; $refs.pointMenu.focus() }"
                                    aria-pressed="{{ $item['id'] === ($point['id'] ?? null) ? 'true' : 'false' }}" class="wp-pick">
                                    <span class="wp-point-number"><span class="sr-only">Poin </span>{{ $item['number'] }}</span>
                                    <span class="wp-pick-text"><strong>{{ $item['title'] }}</strong><small>{{ $rupiah($item['disputed_amount']) }}</small></span>
                                    <x-heroicon-m-chevron-right class="wp-pick-chevron" aria-hidden="true"/>
                                </button>
                            @empty <p class="wp-muted">Belum ada poin.</p>@endforelse
                        </div>
                        @include('livewire.projects.components.working-paper-history')
                    </aside>
                    <div class="wp-body">
                        @if ($point)
                            @php
                                $previewId = 'wp-analysis-preview-'.$this->getId();
                                $sourceFiles = collect($point['evidence'] ?? [])->sortBy('index_code', SORT_NATURAL)
                                    ->map(fn ($file) => $file + ['url' => route('projects.explanation.file', [
                                        $project, $point['id'], $file['id'], $revision?->id,
                                    ])]);
                            @endphp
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
                            @include('livewire.projects.components.working-paper-document-preview')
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
            $editingResponse = $responseId ? collect($response['responses'] ?? [])->firstWhere('id', $responseId) : null;
            $modalTitle = match ($editor) {
                'x_year' => 'Buat lembar X-1', 'x_item' => $riskItemId ? 'Ubah risiko' : 'Tambah risiko', 'x_remove' => 'Hapus risiko',
                'u_year' => 'Buat lembar U-1', 'u_account' => $cashRowId ? 'Ubah rekening' : 'Tambah rekening', 'u_reference' => 'Pilih pos pembanding K-1', 'u_remove' => 'Hapus rekening',
                't_setup' => 'Buat lembar T-1', 't_opening' => 'Ubah pengantar', 't_point' => 'Tanggapan untuk poin '.($editingResponse['number'] ?? ''), 't_remove' => 'Hapus tanggapan',
                's_year' => 'Buat lembar S-1', 's_scenario' => $penaltyScenarioId ? 'Ubah skenario' : 'Tambah skenario', 's_remove' => 'Hapus skenario',
                'r_year' => 'Buat lembar R-1', 'r_notes' => 'Ubah ringkasan pimpinan',
                'p_year' => 'Buat lembar P-1', 'p_item' => $inventoryRowId ? 'Ubah arus barang' : 'Tambah barang', 'p_remove' => 'Hapus barang',
                'l_setup' => 'Buat lembar L-1', 'l_framework' => 'Ubah dasar penyusunan',
                'l_program' => collect($financial['program'])->firstWhere('id', $financialRowId)['label'] ?? 'Ubah langkah kerja',
                'l_evidence' => $financialRowId ? 'Ubah jenis bukti' : 'Tambah jenis bukti',
                'l_balance' => $financialRowId ? 'Ubah pos saldo' : 'Tambah pos saldo',
                'l_evidence_remove' => 'Hapus jenis bukti', 'l_balance_remove' => 'Hapus pos saldo',
                'k_year' => 'Buat lembar K-1', 'k_position' => $positionId ? 'Ubah pos rekonsiliasi' : 'Tambah pos rekonsiliasi',
                'k_remove' => 'Hapus pos rekonsiliasi',
                'e_year' => 'Buat lembar E-1', 'e_import' => 'Ambil angka dari sumber', 'e_labels' => 'Judul kolom ekualisasi',
                'e_month' => 'Ekualisasi · '.\App\Support\TaxPeriod::label($equalizationMonth, $paper->tax_year),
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
                'x_year', 'x_item', 'x_remove' => 'saveRisk',
                'u_year', 'u_account', 'u_reference', 'u_remove' => 'saveCashTest',
                't_setup', 't_opening', 't_point', 't_remove' => 'saveResponse',
                's_year', 's_scenario', 's_remove' => 'savePenalty',
                'r_year', 'r_notes' => 'saveSummary',
                'p_year', 'p_item', 'p_remove' => 'saveInventory',
                'l_setup', 'l_framework', 'l_program', 'l_evidence', 'l_balance', 'l_evidence_remove', 'l_balance_remove' => 'saveFinancial',
                'k_year', 'k_position', 'k_remove' => 'saveReconciliation',
                'e_year', 'e_month', 'e_labels', 'e_import' => 'saveEqualization',
                'd_links', 'd_schedule', 'd_package', 'd_undo', 'd_item', 'd_letter' => 'saveRequest',
                'ct_year', 'ct_comparison', 'ct_source', 'ct_import', 'ct_remove' => 'saveCoretax', 'evidence' => 'saveEvidence', 'point' => 'savePoint', 'header' => 'saveHeader', 'return' => 'review(true)', default => 'review',
            };
            $saveLabel = match ($editor) {
                'x_year' => 'Buat lembar', 'x_item' => 'Simpan risiko', 'x_remove' => 'Hapus risiko',
                'u_year' => 'Buat lembar', 'u_account' => 'Simpan rekening', 'u_reference' => 'Simpan pembanding', 'u_remove' => 'Hapus rekening',
                't_setup' => 'Buat lembar', 't_opening' => 'Simpan pengantar', 't_point' => 'Simpan tanggapan', 't_remove' => 'Hapus tanggapan',
                's_year' => 'Buat lembar', 's_scenario' => 'Simpan skenario', 's_remove' => 'Hapus skenario',
                'r_year' => 'Buat lembar', 'r_notes' => 'Simpan ringkasan',
                'p_year' => 'Buat lembar', 'p_item' => 'Simpan barang', 'p_remove' => 'Hapus barang',
                'l_setup' => 'Buat lembar', 'l_framework' => 'Simpan dasar', 'l_program' => 'Simpan langkah',
                'l_evidence' => 'Simpan bukti', 'l_balance' => 'Simpan saldo', 'l_evidence_remove' => 'Hapus jenis bukti', 'l_balance_remove' => 'Hapus pos saldo',
                'k_year' => 'Buat lembar', 'k_position' => 'Simpan pos', 'k_remove' => 'Hapus pos',
                'e_year' => 'Buat lembar', 'e_month' => 'Simpan masa', 'e_labels' => 'Simpan judul', 'e_import' => 'Ambil angka',
                'd_links' => 'Simpan tautan', 'd_schedule' => 'Simpan jadwal', 'd_package' => 'Muat paket', 'd_undo' => 'Batalkan muat paket', 'd_item' => 'Simpan permintaan', 'd_letter' => 'Simpan surat',
                'ct_year' => 'Buat lembar', 'ct_import' => 'Salin transaksi', 'ct_comparison' => 'Simpan pembanding', 'ct_source' => 'Simpan sumber', 'ct_remove' => 'Hapus baris', 'evidence' => 'Simpan bukti', 'point' => 'Simpan poin', 'header' => 'Simpan identitas', 'return' => 'Kembalikan lembar', default => $reviewAction ?? 'Simpan',
            };
        @endphp
        <x-filament::modal :id="'working-paper-'.$this->getId()" :heading="$modalTitle"
            :width="match ($editor) { 'point', 'evidence', 'ct_source' => '6xl', 'header', 'd_links', 'd_schedule', 'd_item', 'd_letter', 'e_month', 'k_position', 'l_program', 'l_evidence', 'l_balance', 'p_item', 'r_notes', 's_scenario', 't_point', 't_opening', 'u_account', 'x_item' => '5xl', default => '3xl' }"
            display-classes="wp-modal" sticky-header sticky-footer :close-by-clicking-away="false"
            x-on:modal-closed="uploading = false; if ($wire.editor) $wire.dismiss()">
            @if ($editor)
                <form id="wp-entry-{{ $this->getId() }}" x-on:form-processing-started="uploading = true" x-on:form-processing-finished="uploading = false"
                    x-on:submit.capture="if (uploading) { $event.preventDefault(); $event.stopImmediatePropagation() }" wire:submit="{{ $saveAction }}" wire:key="wp-editor-{{ $editor }}-{{ $editingEvidenceId ?? $editingIssueId ?? $ctEditId ?? $requestEditId ?? $equalizationMonth ?? $positionId ?? $financialRowId ?? $inventoryRowId ?? $penaltyScenarioId ?? $responseId ?? $cashRowId ?? $riskItemId }}" novalidate
                    @if ($editor === 'evidence' || str_starts_with($editor, 'ct_') || str_starts_with($editor, 'd_') || str_starts_with($editor, 'e_') || str_starts_with($editor, 'k_') || str_starts_with($editor, 'l_') || in_array($editor, ['r_notes', 's_scenario', 't_point', 'x_item'], true))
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
                    @elseif ($editor === 'u_reference')
                        class="wp-cash-reference"
                    @endif
                >
                    @if ($errors->any())
                        <div class="wp-form-error" role="alert">
                            @foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach
                            @if ($errors->has('paper'))<x-filament::link tag="button" type="button" wire:click="reloadPaper">Muat ulang lembar</x-filament::link>@endif
                        </div>
                    @endif
                    @if ($editor === 'l_evidence_remove')<p>Hapus <strong>{{ collect($financial['evidence'])->firstWhere('id', $financialRowId)['name'] ?? '' }}</strong> dari daftar bukti L-1?</p>@endif
                    @if ($editor === 'l_balance_remove')<p>Hapus <strong>{{ collect($financial['balances'])->firstWhere('id', $financialRowId)['label'] ?? '' }}</strong> dari rekonsiliasi saldo L-1?</p>@endif
                    @if ($editor === 't_point' && $editingResponse)
                        <div class="wp-t-context"><strong>{{ $editingResponse['title'] }}</strong><p>Nilai menurut DJP · {{ $rupiah($editingResponse['disputed_amount']) }}</p></div>
                    @endif
                    @if ($editor === 't_remove')<p>Hapus tanggapan untuk <strong>{{ $editingResponse['title'] ?? 'poin ini' }}</strong> dari T-1? Poin sumber tetap tersedia di A-1.</p>@endif
                    @if ($editor === 's_remove')<p>Hapus <strong>{{ collect($penalty['scenarios'])->firstWhere('id', $penaltyScenarioId)['name'] ?? '' }}</strong> dari simulasi?</p>@endif
                    @if ($editor === 'x_remove')<p>Hapus <strong>{{ collect($risk['items'])->firstWhere('id', $riskItemId)['title'] ?? 'risiko ini' }}</strong> dari perhitungan eksposur X-1?</p>@endif
                    @if ($editor === 'u_remove')<p>Hapus <strong>{{ collect($cash['rows'])->firstWhere('id', $cashRowId)['bank'] ?? '' }}</strong> dari perhitungan U-1?</p>@endif
                    @if ($editor === 'p_remove')<p>Hapus <strong>{{ collect($inventory['rows'])->firstWhere('id', $inventoryRowId)['item'] ?? '' }}</strong> dari uji arus barang ini?</p>@endif
                    @if ($editor === 'k_remove')<p>Hapus pos <strong>{{ collect($reconciliation['rows'])->firstWhere('id', $positionId)['label'] ?? '' }}</strong> beserta rincian selisihnya dari draf ini?</p>@endif
                    @if ($editor === 'ct_remove')<p>Hapus baris yang dipilih dari draf C-1?</p>@endif
                    @if (in_array($editor, ['point','header','evidence']) || str_starts_with($editor, 'ct_') || str_starts_with($editor, 'd_') || str_starts_with($editor, 'e_') || str_starts_with($editor, 'k_') || str_starts_with($editor, 'l_') || str_starts_with($editor, 'p_') || str_starts_with($editor, 'r_') || str_starts_with($editor, 's_') || str_starts_with($editor, 't_') || str_starts_with($editor, 'u_') || str_starts_with($editor, 'x_')) {{ $this->paperEditor }} @else {{ $this->reviewEditor }} @endif
                </form>
            @endif
            <x-slot name="footer">
                <div class="wp-modal-actions" wire:key="wp-actions-{{ $this->getId() }}-{{ $editor }}">
                    @if ($editor === 't_point')<x-filament::button class="me-auto" color="danger" outlined wire:click="confirmResponseRemoval">Hapus tanggapan</x-filament::button>@endif
                    @if ($editor === 's_scenario' && $penaltyScenarioId)<x-filament::button class="me-auto" color="danger" outlined wire:click="confirmPenaltyRemoval">Hapus skenario</x-filament::button>@endif
                    @if ($editor === 'x_item' && $riskItemId)<x-filament::button class="me-auto" color="danger" outlined wire:click="confirmRiskRemoval">Hapus risiko</x-filament::button>@endif
                    @if ($editor === 'u_account' && $cashRowId)<x-filament::button class="me-auto" color="danger" outlined wire:click="confirmCashRemoval">Hapus rekening</x-filament::button>@endif
                    @if ($editor === 'p_item' && $inventoryRowId)<x-filament::button class="me-auto" color="danger" outlined wire:click="confirmInventoryRemoval">Hapus barang</x-filament::button>@endif
                    @if ($financialRowId && in_array($editor, ['l_evidence', 'l_balance'], true))
                        <x-filament::button class="me-auto" color="danger" outlined wire:click="confirmFinancialRemoval">Hapus</x-filament::button>
                    @endif
                    @if ($editor === 'k_position' && $positionId)<x-filament::button class="me-auto" color="danger" outlined wire:click="editReconciliation('remove', {{ $positionId }})">Hapus pos</x-filament::button>@endif
                    <x-filament::button color="gray" wire:click="dismiss">{{ $editor === 'ct_import' && ! $this->coretaxReportOptions ? 'Tutup' : 'Batal' }}</x-filament::button>
                    @unless ($editor === 'ct_import' && ! $this->coretaxReportOptions)
                    <x-filament::button :color="in_array($editor, ['k_remove', 'l_evidence_remove', 'l_balance_remove', 'p_remove', 's_remove', 't_remove', 'u_remove', 'x_remove'], true) ? 'danger' : 'primary'" type="submit" form-id="wp-entry-{{ $this->getId() }}" x-bind:disabled="uploading" wire:loading.attr="disabled"><span x-text="uploading ? 'Mengunggah…' : @js($saveLabel)">{{ $saveLabel }}</span></x-filament::button>
                    @endunless
                </div>
            </x-slot>
        </x-filament::modal>
    </section>
</div>
