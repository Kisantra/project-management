<section class="pd-legal" aria-labelledby="pd-legal-title" x-data="{ query: '' }" x-on:project-legal-opened.window="$wire.$refresh()">
    <header class="pd-legal-head">
        <div>
            <h2 id="pd-legal-title">Dokumen legal klien</h2>
            <p>{{ $project->client->name }}</p>
        </div>
        {{ $this->uploadAction }}
    </header>

    <div class="pd-legal-switch" role="group" aria-label="Tampilan dokumen">
        <button type="button" wire:click="$set('section', 'requests')" aria-pressed="{{ $section !== 'files' ? 'true' : 'false' }}">
            <x-heroicon-o-inbox-stack aria-hidden="true" />Perlu dilengkapi <span>{{ $outstanding->count() }}</span>
        </button>
        <button type="button" wire:click="$set('section', 'files')" aria-pressed="{{ $section === 'files' ? 'true' : 'false' }}">
            <x-heroicon-o-folder-open aria-hidden="true" />Berkas klien <span>{{ $fileCount }}</span>
        </button>
    </div>

    @if ($section !== 'files')
        <section class="pd-legal-panel" aria-labelledby="pd-legal-requests">
            <div class="pd-legal-toolbar">
                <div>
                    <h3 id="pd-legal-requests">Menunggu dari klien</h3>
                    @if ($outstanding->isNotEmpty())
                        @php
                            $requestCount = $outstanding->keys()->filter(fn ($key) => str_starts_with($key, 'req:'))->count();
                        @endphp
                        <small>{{ $requestCount }} permintaan dokumen · {{ $outstanding->count() - $requestCount }} persyaratan SOP</small>
                    @endif
                </div>
                @if ($outstanding->isNotEmpty())
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" inline-prefix class="pd-legal-search">
                        <x-filament::input inline-prefix type="search" x-model="query" aria-label="Cari persyaratan atau grup" placeholder="Cari persyaratan atau grup" />
                    </x-filament::input.wrapper>
                @endif
            </div>
            @if ($outstanding->isEmpty())
                <div class="pd-legal-empty"><x-heroicon-o-check-circle aria-hidden="true" /><p>Tidak ada dokumen yang menunggu dari klien.</p></div>
            @else
                <table class="pd-legal-table">
                    <thead><tr><th scope="col">Dokumen dan sumber</th><th scope="col">Status</th><th scope="col">Tenggat</th><th scope="col"><span class="sr-only">Tindakan</span></th></tr></thead>
                    <tbody>
                        @foreach ($outstanding as $target => $item)
                            @php
                                [$label, $tone] = match ($item['status']) {
                                    'partial' => ['Sebagian diterima', 'warn'],
                                    'rejected' => ['Perlu unggah ulang', 'bad'],
                                    'expired' => ['Perlu diperbarui', 'bad'],
                                    default => ['Belum diterima', 'warn'],
                                };
                                $due = $item['due'];
                            @endphp
                            <tr wire:key="legal-need-{{ $target }}" data-search="{{ mb_strtolower($item['name'].' '.$item['source']) }}"
                                :hidden="!$el.dataset.search.includes(query.trim().toLowerCase())">
                                <th scope="row"><strong>{{ $item['name'] }}</strong>
                                    <small>{{ $item['source'] }} <span aria-hidden="true">·</span> {{ $item['required'] ? 'Wajib' : 'Opsional' }}</small>
                                    @if (filled($item['description']) || filled($item['note']))
                                        <details class="pd-legal-details"><summary>Lihat rincian</summary>
                                            @if (filled($item['description']))<p>{{ $item['description'] }}</p>@endif
                                            @if (filled($item['note']))<p><b>Catatan tim</b> {{ $item['note'] }}</p>@endif
                                        </details>
                                    @endif
                                </th>
                                <td><span class="pd-pill pd-t-{{ $tone }}"><span class="pd-dot"></span>{{ $label }}</span></td>
                                <td class="pd-legal-date">
                                    @if ($due)
                                        <time datetime="{{ $due->toDateString() }}">{{ $due->locale('id')->translatedFormat('d M Y') }}</time>
                                        @if ($due->lt(today()))<small class="pd-legal-overdue">Lewat tenggat</small>@endif
                                    @else
                                        <span class="pd-legal-muted">Tanpa tenggat</span>
                                    @endif
                                </td>
                                <td class="pd-legal-action">@if ($canEdit)<button type="button" class="pd-cta pd-cta-neutral"
                                    aria-label="Unggah berkas untuk {{ $item['name'] }}" wire:click="mountAction('upload', { target: '{{ $target }}' })">
                                    <x-heroicon-o-arrow-up-tray class="pd-cta-ic" aria-hidden="true" />Unggah
                                </button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="pd-legal-no-match" role="status">Tidak ada persyaratan yang cocok. <button type="button" x-on:click="query = ''">Hapus pencarian</button></div>
            @endif
        </section>
    @else
        <section class="pd-legal-panel" aria-label="Berkas yang diterima">
            <div class="pd-legal-toolbar">
                <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" inline-prefix class="pd-legal-search">
                    <x-filament::input inline-prefix type="search" wire:model.live.debounce.300ms="search" aria-label="Cari berkas" placeholder="Cari nama berkas" />
                </x-filament::input.wrapper>
                <div class="pd-legal-filters">
                    <x-filament::dropdown placement="bottom-end">
                        <x-slot name="trigger"><button type="button" class="pd-cta pd-cta-neutral">{{ $this::FILE_TYPES[$fileTypeFilter] ?? 'Semua format' }}<x-heroicon-m-chevron-down class="pd-cta-ic" /></button></x-slot>
                        <x-filament::dropdown.list x-on:click="close">
                            @foreach (['' => 'Semua format'] + $this::FILE_TYPES as $key => $format)
                                <x-filament::dropdown.list.item :icon="$fileTypeFilter === $key ? 'heroicon-m-check' : null" wire:click="$set('fileTypeFilter', '{{ $key }}')">{{ $format }}</x-filament::dropdown.list.item>
                            @endforeach
                        </x-filament::dropdown.list>
                    </x-filament::dropdown>
                    <x-filament::dropdown placement="bottom-end">
                        <x-slot name="trigger"><button type="button" class="pd-cta pd-cta-neutral">{{ $uploaders->firstWhere('id', $uploaderFilter)?->name ?? 'Semua pengunggah' }}<x-heroicon-m-chevron-down class="pd-cta-ic" /></button></x-slot>
                        <x-filament::dropdown.list x-on:click="close">
                            <x-filament::dropdown.list.item wire:click="$set('uploaderFilter', '')">Semua pengunggah</x-filament::dropdown.list.item>
                            @foreach ($uploaders as $uploader)
                                <x-filament::dropdown.list.item :icon="(string) $uploader->id === $uploaderFilter ? 'heroicon-m-check' : null"
                                    wire:click="$set('uploaderFilter', '{{ $uploader->id }}')">{{ $uploader->name }}</x-filament::dropdown.list.item>
                            @endforeach
                        </x-filament::dropdown.list>
                    </x-filament::dropdown>
                </div>
            </div>
            @if ($documents->isNotEmpty() || $selectedDocuments)
                <div class="pd-legal-bulk">
                    @if ($documents->isNotEmpty())<button type="button" wire:click="selectAllDocuments">Pilih halaman ini</button>@endif
                    @if ($selectedDocuments)
                        <span>{{ count($selectedDocuments) }} dipilih</span>
                        <button type="button" wire:click="mountAction('downloadZip')">Unduh ZIP</button>
                        <button type="button" wire:click="$set('selectedDocuments', [])">Batal</button>
                    @endif
                </div>
            @endif
            <ul class="pd-legal-files">
                @forelse ($documents as $file)
                    @php
                        $ext = strtolower(pathinfo($file->file_path, PATHINFO_EXTENSION));
                        $image = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true);
                        $status = $file->status !== 'rejected' && $file->expired_at?->lt(today()) ? 'expired' : $file->status;
                        [$review, $tone] = match ($status) {
                            'valid' => ['Valid', 'ok'], 'rejected' => ['Ditolak', 'bad'], 'expired' => ['Kedaluwarsa', 'bad'],
                            'pending_review' => ['Menunggu pemeriksaan', 'info'], default => ['Diterima', 'ok'],
                        };
                    @endphp
                    <li wire:key="legal-file-{{ $file->id }}">
                        <x-filament::input.checkbox wire:model.live="selectedDocuments" :value="$file->id" :aria-label="'Pilih '.$file->file_name" />
                        <span class="pd-legal-file-icon"><x-filament::icon :icon="$image ? 'heroicon-o-photo' : 'heroicon-o-document-text'" aria-hidden="true" /></span>
                        <div class="pd-legal-file-name">
                            <strong>{{ $file->file_name }}</strong>
                            <small>{{ $file->requirement?->name ?? $file->sopLegalDocument?->name ?? 'Berkas tambahan' }}</small>
                            <small>{{ strtoupper($ext) }} · {{ $file->display_size }} · Diunggah oleh {{ $file->user?->name ?? 'Sistem' }} · {{ $file->created_at?->locale('id')->translatedFormat('d M Y') }}</small>
                        </div>
                        <span class="pd-pill pd-t-{{ $tone }}"><span class="pd-dot"></span>{{ $review }}</span>
                        <div class="pd-legal-file-actions">
                            @if ($ext === 'pdf' || $image)
                                <button type="button" class="pd-cta pd-cta-quiet" wire:click="mountAction('preview', { document: {{ $file->id }} })">
                                    <x-heroicon-o-eye class="pd-cta-ic" />Pratinjau
                                </button>
                            @endif
                            <x-filament::icon-button icon="heroicon-o-arrow-down-tray" color="gray" :label="'Unduh '.$file->file_name" wire:click="downloadDocument({{ $file->id }})" />
                            @if ($canEdit)
                            <x-filament::dropdown placement="bottom-end">
                                <x-slot name="trigger"><x-filament::icon-button icon="heroicon-m-ellipsis-horizontal" color="gray" :label="'Opsi '.$file->file_name" /></x-slot>
                                <x-filament::dropdown.list x-on:click="close"><x-filament::dropdown.list.item color="danger" icon="heroicon-o-trash" wire:click="mountAction('delete', { document: {{ $file->id }} })">Hapus berkas</x-filament::dropdown.list.item></x-filament::dropdown.list>
                            </x-filament::dropdown>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="pd-legal-empty"><x-heroicon-o-folder-open /><p>{{ $fileCount ? 'Tidak ada berkas yang cocok dengan filter.' : 'Belum ada berkas klien yang diterima.' }}</p></li>
                @endforelse
            </ul>
            @if ($documents->hasPages())<div class="pd-legal-pagination">{{ $documents->links() }}</div>@endif
        </section>
    @endif
    <x-filament-actions::modals />
</section>
