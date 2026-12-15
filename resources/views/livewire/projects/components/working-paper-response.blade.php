@php
    $rows = collect($response['responses']);
    $stances = \App\Models\WorkingPaperIssueResponse::STANCES;
    $money = static fn ($value) => $value === null ? '—' : $rupiah($value);
    $opening = $response['opening'] ?? null;
    $missing = $response['missing'] ?? 0;
@endphp
<div class="wp-eq wp-t">
    <dl class="wp-eq-summary wp-summary-figures">
        @foreach (['disputed' => ['Nilai menurut DJP', 'disputed_amount'], 'accepted' => ['Diakui kantor', 'accepted_amount'], 'denied' => ['Dibantah kantor', 'denied_amount']] as $key => [$label, $column])
            <div><dt>{{ $label }}</dt><dd>{{ $money($response[$key] ?? null) }}</dd><small>{{ $rows->whereNotNull($column)->count() }} dari {{ $rows->count() }} poin terhitung</small></div>
        @endforeach
    </dl>
    <div class="wp-eq-toolbar">
        <h3 class="pd-h">Pengantar tanggapan</h3>
        @if ($editable)<button type="button" class="wp-edit-link" wire:click="editResponseOpening"><x-heroicon-o-pencil-square class="pd-ic"/>Ubah pengantar</button>@endif
    </div>
    <p @class(['wp-t-opening', 'wp-muted' => blank($opening)])>{{ filled($opening) ? $opening : 'Belum ada kalimat pengantar.' }}</p>

    <div class="wp-eq-toolbar">
        <h3 class="pd-h">Tanggapan per poin <span class="wp-count">{{ $rows->count() }}</span></h3>
        @if ($editable && !$revision && $rows->isNotEmpty() && \App\Services\AI\WorkingPaperContext::enabled())
            <livewire:projects.components.response-draft-panel :paper-id="$paper->id"
                :key="'response-draft-'.$paper->id.'-'.$paper->lock_version" />
        @endif
        @if ($editable && $missing)
            <x-filament::button size="sm" icon="heroicon-m-arrow-down-tray" wire:click="pullResponsePoints" wire:loading.attr="disabled">
                Tarik {{ $missing }} poin dari A-1
            </x-filament::button>
        @elseif (!$revision)
            <a class="wp-edit-link" href="?lembar=A#kertas-kerja">Buka A-1<x-heroicon-m-arrow-up-right class="pd-ic"/></a>
        @endif
    </div>
    @if ($rows->isEmpty())
        <p class="wp-register-empty">{{ $missing ? 'Poin A-1 tersedia untuk ditanggapi.' : 'Belum ada poin dari A-1 untuk tahun pajak ini.' }}</p>
    @else
        <table class="wp-eq-table wp-lk-table">
            <caption class="sr-only">Sikap dan nilai tanggapan per poin DJP</caption>
            <thead><tr><th scope="col">Poin DJP</th><th scope="col">Sikap kantor</th><th scope="col" class="num">Nilai DJP</th>
                <th scope="col" class="num">Diakui</th><th scope="col" class="num">Dibantah</th>
                @if ($editable)<th scope="col"><span class="sr-only">Ubah tanggapan</span></th>@endif
            </tr></thead>
            @foreach ($rows as $row)
                @php
                    $number = $row['number'] ?? $loop->iteration;
                    $title = $row['title'] ?? 'Poin '.$number;
                    $stance = $row['stance'];
                    $detailId = 'response-detail-'.$this->getId().'-'.$row['case_issue_id'];
                @endphp
                <tbody wire:key="response-{{ $row['case_issue_id'] }}" x-data="{ expanded: false }">
                    <tr>
                        <th scope="row">
                            <button type="button" class="wp-t-disclosure" :aria-expanded="expanded.toString()" aria-controls="{{ $detailId }}" @click="expanded = !expanded">
                                <x-heroicon-m-chevron-right aria-hidden="true"/><span><small>Poin {{ $number }}</small>{{ $title }}</span>
                            </button>
                        </th>
                        <td data-label="Sikap kantor">
                            <div><x-working-paper.status-menu :editable="$editable" :status="$stance" :label="$stances[$stance]" :context="'Sikap poin '.$number">
                                @foreach ($stances as $key => $label)
                                    <x-filament::dropdown.list.item :aria-pressed="$stance === $key ? 'true' : 'false'"
                                        wire:click="setResponseStance({{ $row['id'] ?? 0 }}, '{{ $key }}')">{{ $label }}</x-filament::dropdown.list.item>
                                @endforeach
                            </x-working-paper.status-menu>
                            @if ($row['needs_confirmation'] ?? false)<small>Nilai DJP berubah. Periksa kembali.</small>@endif</div>
                        </td>
                        <td data-label="Nilai DJP" class="num">{{ $money($row['disputed_amount'] ?? null) }}</td>
                        <td data-label="Diakui" class="num">{{ $money($row['accepted_amount']) }}</td>
                        <td data-label="Dibantah" class="num">{{ $money($row['denied_amount'] ?? null) }}</td>
                        @if ($editable)<td class="wp-lk-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                            label="Ubah tanggapan poin {{ $number }}" wire:click="editResponse({{ $row['id'] }})"/></td>@endif
                    </tr>
                    <tr id="{{ $detailId }}" class="wp-t-detail" x-cloak x-show="expanded">
                        <td colspan="{{ $editable ? 6 : 5 }}">
                            <dl>
                                @foreach (['legal_basis' => 'Dasar hukum', 'argument' => 'Argumentasi ke DJP', 'internal_note' => 'Catatan internal'] as $field => $label)
                                    <div><dt>{{ $label }}</dt><dd @class(['wp-muted' => blank($row[$field] ?? null)])>{{ filled($row[$field] ?? null) ? $row[$field] : 'Belum diisi' }}</dd></div>
                                @endforeach
                            </dl>
                        </td>
                    </tr>
                </tbody>
            @endforeach
        </table>
        <details class="wp-history wp-t-preview">
            <summary>Pratinjau naskah tanggapan<x-heroicon-m-chevron-down class="wp-chevron"/></summary>
            <article aria-label="Naskah tanggapan ke DJP">
                @if (filled($opening))<p>{{ $opening }}</p>@endif
                @foreach ($rows as $row)
                    <h4>{{ $row['number'] ?? $loop->iteration }}. {{ $row['title'] ?? 'Poin kasus' }}</h4>
                    <p>{{ $stances[$row['stance']] }}@if ($row['accepted_amount'] !== null) · Diakui {{ $money($row['accepted_amount']) }}@endif</p>
                    @if (filled($row['legal_basis'] ?? null))<p>{{ $row['legal_basis'] }}</p>@endif
                    @if (filled($row['argument'] ?? null))<p>{{ $row['argument'] }}</p>@endif
                @endforeach
            </article>
        </details>
    @endif
    @include('livewire.projects.components.working-paper-history')
</div>
