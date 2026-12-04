@inject('analysisNotes', 'App\Services\Projects\AnalysisNotes')
@php
    $files = collect($register)->map(fn ($file) => $file + [
        'url' => $file['has_file'] ? route('projects.evidence.file', [
            'project' => $project, 'evidence' => $file['id'], 'revision' => $revision?->id,
        ]) : null,
    ]);
    $byIssue = $files->groupBy('issue_ids');
    $selected = $issues->get($filterIssue);
    $shownIssues = $selected ? $issues->only($selected['id']) : $issues;
    $visible = $selected ? $byIssue->get($selected['id'], collect()) : $files;
    $missing = $shownIssues->diffKeys($byIssue);
    $followUp = $shownIssues->filter(fn ($issue) => filled($issue['client_needs']) || $missing->has($issue['id']));
    $unknownPages = $visible->whereNull('pages')->count();
    $previewId = 'wp-preview-'.$this->getId();
@endphp
<div class="wp-register">
    <section aria-labelledby="wp-files-{{ $this->getId() }}">
        <div class="wp-register-heading">
            <div>
                <h3 id="wp-files-{{ $this->getId() }}">Indeks lampiran</h3>
                <p>
                    {{ $visible->count() }} dokumen · {{ number_format($visible->sum('pages'), 0, ',', '.') }} halaman tercatat
                    @if ($unknownPages)
                        · Jumlah halaman belum tercatat untuk {{ $unknownPages }} dokumen
                    @endif
                </p>
            </div>
            <div class="wp-actions">
                <x-filament::dropdown placement="bottom-end">
                    <x-slot name="trigger"><x-filament::button color="gray" size="sm" icon="heroicon-o-funnel">
                        {{ $selected ? 'Poin '.$selected['number'] : 'Semua poin' }}
                    </x-filament::button></x-slot>
                    <x-filament::dropdown.list>
                        <x-filament::dropdown.list.item wire:click="$set('filterIssue', null)">Semua poin</x-filament::dropdown.list.item>
                        @foreach ($issues as $issue)
                            <x-filament::dropdown.list.item wire:click="$set('filterIssue', {{ $issue['id'] }})">
                                Poin {{ $issue['number'] }} · {{ $issue['title'] }}
                            </x-filament::dropdown.list.item>
                        @endforeach
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
                @if ($editable)<x-filament::button size="sm" icon="heroicon-m-plus" wire:click="editEvidence">Tambah bukti</x-filament::button>@endif
            </div>
        </div>
        @if ($visible->isNotEmpty())
            <table class="wp-ledger wp-register-table" aria-label="Daftar lampiran">
                <colgroup>
                    <col class="wp-col-index"><col class="wp-col-document"><col><col class="wp-col-points"><col class="wp-col-actions">
                </colgroup>
                <thead><tr><th scope="col">Indeks</th><th scope="col">Dokumen</th><th scope="col">Keterangan bukti</th><th scope="col">Poin terkait</th><th scope="col">Tindakan</th></tr></thead>
                <tbody>@foreach ($visible as $file)
                    <tr wire:key="evidence-{{ $revision?->id ?? 'live' }}-{{ $file['id'] }}">
                        <th scope="row" class="wp-register-code">{{ $file['index_code'] }}</th>
                        <td class="wp-register-doc">
                            <strong>{{ $file['name'] }}</strong>
                            <span class="wp-file-meta">{{ \App\Models\CaseEvidence::ORIGINS[$file['origin']] ?? $file['origin'] }} · {{ $file['pages'] === null ? 'Jumlah halaman belum diisi' : $file['pages'].' halaman' }}</span>
                        </td>
                        <td class="wp-register-note">@if (filled($file['proves'])){{ $file['proves'] }}@else<span class="wp-no-note">—<span class="sr-only"> Belum ada keterangan</span></span>@endif</td>
                        <td class="wp-register-points">
                            @forelse ($issues->only($file['issue_ids']) as $issue)
                                <span title="{{ $issue['title'] }}">Poin {{ $issue['number'] }}</span>{{ $loop->last ? '' : ', ' }}
                            @empty <span class="wp-muted">Belum ditautkan</span>@endforelse
                        </td>
                        <td class="wp-register-controls"><div class="wp-register-actions">
                            @if ($file['url'])
                                @include('livewire.projects.components.working-paper-preview-link', ['compact' => false])
                                <x-filament::icon-button tag="a" :href="$file['url'].'?download=1'" :spa-mode="false" icon="heroicon-o-arrow-down-tray" color="gray" :label="'Unduh '.$file['index_code']" title="Unduh berkas" />
                            @else <small>Berkas belum tersedia</small>@endif
                            @if ($editable)<x-filament::icon-button icon="heroicon-o-pencil-square" color="gray" :label="'Ubah '.$file['index_code']" title="Ubah bukti" wire:click="editEvidence({{ $file['id'] }})" />@endif
                        </div></td>
                    </tr>
                @endforeach</tbody>
            </table>
        @else
            <p class="wp-register-empty">{{ $selected ? 'Belum ada bukti yang mendukung poin ini.' : 'Belum ada dokumen di register bukti proyek.' }}</p>
        @endif
    </section>

    <section class="wp-requests" aria-labelledby="wp-requests-{{ $this->getId() }}">
        <div class="wp-register-heading">
            <div>
                <h3 id="wp-requests-{{ $this->getId() }}">Data yang diminta dari klien</h3>
                <p>
                    Permintaan dari Lembar A-1
                    @if ($shownIssues->isNotEmpty())
                        · {{ $shownIssues->count() - $missing->count() }} dari {{ $shownIssues->count() }} poin memiliki bukti
                    @endif
                </p>
            </div>
        </div>
        @if ($followUp->isNotEmpty())
            <table class="wp-ledger wp-request-table" aria-label="Permintaan data per poin DJP">
                <thead><tr><th scope="col">Poin DJP</th><th scope="col">Data yang diminta</th><th scope="col">Bukti terkait</th></tr></thead>
                <tbody>@foreach ($followUp as $issue)
                    <tr wire:key="request-{{ $revision?->id ?? 'live' }}-{{ $issue['id'] }}">
                        <th scope="row"><span class="wp-request-number">Poin {{ $issue['number'] }}</span><strong>{{ $issue['title'] }}</strong></th>
                        <td class="wp-request-note" data-label="Data yang diminta">
                            @if (filled($issue['client_needs']))
                                <div class="wp-prose">{!! $analysisNotes->displayField($issue, 'client_needs') !!}</div>
                            @else <span class="wp-muted">Belum dicatat di A-1.</span>@endif
                        </td>
                        <td data-label="Bukti terkait"><div class="wp-request-links">
                            @forelse ($byIssue->get($issue['id'], []) as $file)
                                @if ($file['url'])@include('livewire.projects.components.working-paper-preview-link', ['compact' => true])
                                @else <span title="{{ $file['name'] }}">{{ $file['index_code'] }}</span>@endif
                            @empty <span class="wp-no-evidence"><x-heroicon-o-exclamation-circle class="pd-ic"/>Poin tanpa bukti</span>@endforelse
                        </div></td>
                    </tr>
                @endforeach</tbody>
            </table>
        @else
            <p class="wp-register-empty">Belum ada permintaan data yang tercatat{{ $selected ? ' untuk poin ini' : ' di Lembar A-1' }}.</p>
        @endif
    </section>
    @if ($paper)@include('livewire.projects.components.working-paper-history')@endif
    @include('livewire.projects.components.working-paper-document-preview')
</div>
