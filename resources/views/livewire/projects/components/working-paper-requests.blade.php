@php
    $receiptLabels = \App\Services\Projects\DataRequestPaper::RECEIPTS + [
        'waived' => 'Dikecualikan', 'expired' => 'Kedaluwarsa', 'review' => 'Menunggu review', 'rejected' => 'Ditolak',
        'approved_without_document' => 'Disetujui tanpa berkas',
    ];
    $receiptBadges = [
        'pending' => ['info', 'heroicon-m-paper-airplane'],
        'fulfilled' => ['ok', 'heroicon-m-check-circle'],
        'partial' => ['warn', 'heroicon-m-chart-pie'],
        'unavailable' => ['none', 'heroicon-m-minus-circle'],
        'waived' => ['none', 'heroicon-m-forward'],
        'expired' => ['bad', 'heroicon-m-calendar-days'],
        'review' => ['warn', 'heroicon-m-clock'],
        'rejected' => ['bad', 'heroicon-m-x-circle'],
        'approved_without_document' => ['ok', 'heroicon-m-check-badge'],
    ];
    $letterLabels = \App\Services\Projects\DataRequestPaper::LETTERS;
    $date = fn ($value) => \App\Support\TaxPeriod::date($value) ?? '—';
    $days = $requests['days_left'];
    $rows = $requests['rows'];
    $canReviewUploads = $editable && !$revision && \App\Services\AI\WorkingPaperContext::enabled();
    $previewId = 'wp-request-preview-'.$this->getId();
    $canOpenClient = !$revision && $project->client_id && \App\Support\Access\PathPermission::allows(auth()->user(), 'clients/'.$project->client_id);
    $clientUrl = $canOpenClient ? route('filament.admin.resources.clients.view', ['record' => $project->client_id, 'tab' => 'dokumen']) : null;
@endphp
<div class="wp-d" wire:key="d-{{ $paper->id }}-{{ $revision?->id ?? 'draft' }}"
     x-data="{ section: 'documents', requiredOnly: false }">
    <div class="wp-d-nav" role="group" aria-label="Bagian permintaan data">
        <button type="button" :aria-pressed="section === 'documents'" x-on:click="section = 'documents'">Dokumen <span>{{ count($rows) }}</span></button>
        <button type="button" :aria-pressed="section === 'schedule'" x-on:click="section = 'schedule'">Jadwal &amp; surat</button>
    </div>

    <section x-show="section === 'documents'" aria-label="Daftar permintaan">
        <div class="wp-d-toolbar">
            <div class="wp-d-heading">
                <h3>{{ $requests['group']['name'] ?: 'Daftar permintaan' }}</h3>
                <div class="wp-d-summaryline">
                    <progress max="100" value="{{ $requests['percent'] }}" aria-label="{{ $requests['percent'] }}% lengkap"></progress>
                    <span>{{ $requests['complete'] }} dari {{ count($rows) }} diterima</span>
                    @if ($requests['group']['due_date'])<span>Tenggat {{ $date($requests['group']['due_date']) }}</span>@endif
                </div>
            </div>
            @if ($editable)<div class="wp-d-actions">
                @if (!$revision && \App\Services\AI\WorkingPaperContext::enabled())
                    <livewire:projects.components.data-request-assistant-panel :paper-id="$paper->id"
                        :key="'request-assistant-'.$paper->id"/>
                @endif
                <x-filament::button size="sm" icon="heroicon-o-link" wire:click="editRequest('links')">Tautkan permintaan</x-filament::button>
                <x-filament::dropdown placement="bottom-end">
                    <x-slot name="trigger"><x-filament::icon-button icon="heroicon-m-ellipsis-horizontal" color="gray" label="Opsi permintaan" /></x-slot>
                    <x-filament::dropdown.list x-on:click="close($event)">
                        <x-filament::dropdown.list.item icon="heroicon-m-plus" wire:click="editRequest('item')">Tambah dokumen</x-filament::dropdown.list.item>
                        <x-filament::dropdown.list.item icon="heroicon-o-rectangle-stack" wire:click="editRequest('package')">Muat paket</x-filament::dropdown.list.item>
                        @if ($requests['packages'])<x-filament::dropdown.list.item icon="heroicon-o-arrow-uturn-left" wire:click="editRequest('undo')">Batalkan muat paket</x-filament::dropdown.list.item>@endif
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            </div>@endif
        </div>
        @if ($rows)
            <div class="wp-d-filterline">
                <button class="wp-d-filter" type="button" :aria-pressed="requiredOnly" x-on:click="requiredOnly = !requiredOnly">
                    <x-heroicon-o-funnel class="pd-ic"/>Wajib belum lengkap <b>{{ $requests['required_open'] }}</b>
                </button>
            </div>
            <table class="wp-d-table"><thead><tr><th>Dokumen</th><th>Status</th><th>Tanggal diterima</th><th><span class="sr-only">Tindakan</span></th></tr></thead><tbody>
            @foreach ($rows as $row)
                @php
                    $isChecklist = isset($row['step_id']);
                    [$tone, $icon] = $receiptBadges[$row['receipt']];
                    $source = $row['source'] ?? null;
                    $previewFiles = [];
                    foreach ($row['files'] as $file) {
                        if (isset($file['id']) && (!$revision || isset($file['archive']['path']))) {
                            $previewFiles[] = [
                                'name' => $file['name'], 'index' => $file['index'],
                                'url' => route('projects.requests.file', ['project' => $project, 'source' => $isChecklist ? 'checklist' : 'client',
                                    'document' => $file['id'], 'revision' => $revision?->id]),
                            ];
                        }
                    }
                    $hasDetail = $row['description'] || $row['admin_notes'] || $row['files'] || $source || isset($row['review']) || isset($row['upload_review']);
                @endphp
                <tr wire:key="d-row-{{ $isChecklist ? 'step' : 'req' }}-{{ $row['id'] }}" @if (!$row['is_required'] || in_array($row['receipt'], ['fulfilled','waived','approved_without_document'])) x-show="!requiredOnly" @endif>
                    <th scope="row">
                        @if ($hasDetail)
                            <details class="wp-d-detail"><summary><x-heroicon-m-chevron-right aria-hidden="true"/><span>{{ $row['name'] }}</span></summary>
                                <dl>
                                    @if ($source)<div><dt>Sumber</dt><dd>{{ $isChecklist ? 'Checklist proyek' : 'Dokumen klien' }}@if ($source !== 'Dokumen klien') · {{ $source }}@endif</dd></div>@endif
                                    @if ($row['description'])<div><dt>Keterangan</dt><dd>{{ $row['description'] }}</dd></div>@endif
                                    @if (isset($row['review']))
                                        <div><dt>Tinjauan tim</dt><dd>Prioritas {{ $row['review']['priority'] }} · {{ $row['review']['points'] }}<br>{{ $row['review']['reason'] }}</dd></div>
                                    @endif
                                    @if (isset($row['upload_review']))
                                        <div><dt>Pemeriksaan unggahan terakhir · {{ $date(substr($row['upload_review']['reviewed_at'], 0, 10)) }}</dt>
                                            <dd class="in-note">{{ $row['upload_review']['note'] }}</dd>
                                            @foreach ($row['upload_review']['sources'] as $entry)
                                                <dd>{{ $entry['name'] }} · {{ implode(', ', $entry['refs']) }}</dd>
                                            @endforeach
                                        </div>
                                    @endif
                                    @if ($row['admin_notes'])<div><dt>Catatan internal</dt><dd>{{ $row['admin_notes'] }}</dd></div>@endif
                                    @if ($row['files'])<div><dt>Berkas</dt><dd>@foreach ($row['files'] as $file)
                                        <div>{{ $file['name'] }} @if ($revision && empty($file['archive']['path']))<small>Pratinjau belum tersedia pada revisi ini.</small>@endif @if ($file['index'])@if ($revision)<span>{{ $file['index'] }}</span>@else<a class="wp-d-index" href="?lembar=B#kertas-kerja">{{ $file['index'] }}</a>@endif @endif</div>
                                    @endforeach</dd></div>@endif
                                </dl>
                            </details>
                        @else<span class="wp-d-name">{{ $row['name'] }}</span>@endif
                        @if (!$row['is_required'])<small class="wp-d-optional">Opsional</small>@endif
                        @if ($canReviewUploads && $previewFiles && $row['receipt'] !== 'waived')
                            @php
                                $unreviewed = array_diff(array_column($row['files'], 'id'), array_column($row['upload_review']['sources'] ?? [], 'id'));
                            @endphp
                            <button type="button" class="wp-preview-link in-open" aria-haspopup="dialog"
                                aria-label="Periksa unggahan {{ $row['name'] }}"
                                x-on:click="$dispatch('open-upload-review-{{ $paper->id }}', { key: @js(\App\Services\Projects\DataRequestPaper::rowKey($row)) })">
                                <x-heroicon-o-sparkles class="pd-ic"/>
                                @if ($unreviewed && isset($row['upload_review']))
                                    Periksa unggahan · {{ count($unreviewed) }} belum ditinjau
                                @else
                                    {{ $unreviewed ? 'Periksa unggahan' : 'Periksa ulang' }} · {{ count($previewFiles) }} berkas
                                @endif
                            </button>
                        @endif
                    </th>
                    <td>
                        <span class="pd-pill pd-badge pd-t-{{ $tone }} wp-d-state" data-status="{{ $row['receipt'] }}">
                            <x-filament::icon :icon="$icon" class="pd-pill-ic" aria-hidden="true"/>
                            <span>{{ $receiptLabels[$row['receipt']] }}</span>
                        </span>
                    </td>
                    <td @class(['wp-d-date', 'is-empty' => !$row['received_at']])>{{ $date($row['received_at']) }}</td>
                    <td class="wp-d-controls"><div class="wp-d-row-actions">
                        @if ($previewFiles)
                            <button type="button" class="wp-preview-link wp-d-preview" aria-haspopup="dialog"
                                aria-label="Pratinjau {{ $row['name'] }} ({{ count($previewFiles) }} berkas)"
                                title="Pratinjau {{ $row['name'] }}"
                                x-on:click="$dispatch('preview-evidence', { modal: @js($previewId), files: @js($previewFiles) })">
                                <x-heroicon-o-eye class="pd-ic"/><span>Pratinjau</span>
                            </button>
                        @endif
                        @if (!$revision && $isChecklist)
                            <x-filament::icon-button icon="heroicon-o-arrow-top-right-on-square" color="gray" size="sm" label="Buka {{ $row['name'] }} di checklist proyek" x-on:click="goTo({{ $row['step_id'] }}, 'pd-doc-{{ $row['id'] }}')"/>
                        @elseif ($source && $clientUrl)
                            <x-filament::icon-button tag="a" :href="$clientUrl.'#permintaan-'.$row['id']" icon="heroicon-o-arrow-top-right-on-square" color="gray" size="sm" label="Buka {{ $row['name'] }} di Dokumen klien"/>
                        @elseif (!$source && $editable && $row['receipt'] !== 'waived')
                            <x-filament::icon-button icon="heroicon-o-pencil-square" color="gray" size="sm" label="Ubah permintaan {{ $row['name'] }}" wire:click="editRequest('item', {{ $row['id'] }})"/>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody></table>
            @if (!$requests['required_open'])<p x-cloak x-show="requiredOnly" class="wp-register-empty">Semua dokumen wajib sudah ditangani.</p>@endif
        @else<p class="wp-register-empty">Belum ada permintaan di lembar ini.@if ($editable) Tautkan permintaan dari dokumen klien atau checklist proyek.@endif</p>@endif
    </section>

    <section x-cloak x-show="section === 'schedule'" aria-label="Jadwal dan surat">
        <div class="wp-d-section-heading"><h3>Jadwal permintaan</h3>@if ($editable)<button type="button" class="wp-edit-link" wire:click="editRequest('schedule')">Ubah jadwal</button>@endif</div>
        <dl class="wp-d-dates">
            <div><dt>Diminta pada</dt><dd>{{ $date($requests['group']['requested_at']) }}</dd></div>
            <div><dt>Tenggat klien</dt><dd>{{ $date($requests['group']['due_date']) }}</dd>
                @if ($days !== null)<small>{{ $days < 0 ? abs($days).' hari lewat' : ($days === 0 ? 'Hari ini' : $days.' hari lagi') }}</small>@endif</div>
            <div><dt>Tenggat KPP</dt><dd>{{ $date($requests['group']['kpp_due_date']) }}</dd></div>
        </dl>
        <div class="wp-d-section-heading"><h3>Register surat</h3>
            @if ($editable)<x-filament::button size="sm" color="gray" icon="heroicon-m-plus" wire:click="editRequest('letter')">Catat surat</x-filament::button>@endif</div>
        @forelse ($requests['letters'] as $letter)
            <div class="wp-d-letter"><x-heroicon-o-envelope class="pd-ic"/><div><b>{{ $letterLabels[$letter['kind']] }}</b><small>{{ $letter['letter_number'] }} · {{ $date($letter['letter_date']) }}</small></div>
                @if ($letter['external_url'])<a class="wp-edit-link" href="{{ $letter['external_url'] }}" target="_blank" rel="noopener noreferrer">Buka surat</a>@endif
                @if ($editable)<x-filament::icon-button icon="heroicon-o-pencil-square" size="sm" color="gray" label="Ubah surat {{ $letter['letter_number'] }}" wire:click="editRequest('letter', {{ $letter['id'] }})"/>@endif
            </div>
        @empty<p class="wp-register-empty">Belum ada surat yang dicatat.</p>@endforelse
        @if ($requests['packages'])<p class="wp-d-packages">Paket permintaan · {{ implode(', ', $requests['packages']) }}</p>@endif
    </section>
    @include('livewire.projects.components.working-paper-document-preview')
    @if ($canReviewUploads && collect($rows)->contains(fn ($row) => !empty($row['files'])))
        <livewire:projects.components.incoming-review-panel :paper-id="$paper->id" :key="'incoming-review-'.$paper->id"/>
    @endif
    @include('livewire.projects.components.working-paper-history')
</div>
