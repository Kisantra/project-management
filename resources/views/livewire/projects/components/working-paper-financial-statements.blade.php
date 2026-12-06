@php
    use App\Services\Projects\FinancialStatementsPaper;
    $program = $financial['program'];
    $evidence = $financial['evidence'];
    $balances = $financial['balances'];
    $counts = $financial['counts'];
    $number = [\App\Services\Projects\CoretaxPaper::class, 'number'];
@endphp
<div class="wp-eq wp-lk" wire:key="lk-{{ $paper->id }}-{{ $revision?->id ?? 'draft' }}" x-data="{ page: 'program' }">
    <div class="wp-lk-overview">
        <div class="wp-lk-basis">
            <span>Dasar penyusunan</span>
            <div><strong>{{ $header['framework'] }}</strong>
                @if ($editable)<x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                    label="Ubah dasar penyusunan" wire:click="editFinancial('framework')"/>@endif
            </div>
        </div>
        <div class="wp-lk-progress">
            <span>Program kerja</span><strong>{{ $financial['finished'] }} dari {{ count($program) }} langkah tuntas</strong>
            <progress aria-label="Langkah tuntas, termasuk yang tidak relevan" value="{{ $financial['finished'] }}" max="{{ count($program) ?: 1 }}"></progress>
        </div>
    </div>
    <div class="wp-d-nav wp-lk-nav" role="group" aria-label="Bagian penyusunan laporan keuangan">
        @foreach (['program' => 'Program kerja', 'evidence' => 'Kelengkapan bukti', 'balance' => 'Rekonsiliasi pos'] as $key => $label)
            <button type="button" x-on:click="page = '{{ $key }}'" :aria-pressed="page === '{{ $key }}'"
                aria-controls="lk-{{ $this->getId() }}-{{ $key }}">{{ $label }}</button>
        @endforeach
    </div>
    <section x-show="page === 'program'" id="lk-{{ $this->getId() }}-program" aria-label="Program kerja">
        <table class="wp-eq-table wp-lk-table">
            <caption class="sr-only">Langkah penyusunan laporan keuangan</caption>
            <thead><tr><th scope="col">Langkah</th><th scope="col">Status</th><th scope="col">Dikerjakan oleh</th><th scope="col">Tanggal</th>
                @if ($editable)<th scope="col"><span class="sr-only">Ubah langkah</span></th>@endif</tr></thead>
            <tbody>@foreach ($program as $row)
                <tr wire:key="lk-step-{{ $row['id'] }}">
                    <th scope="row"><div class="wp-lk-step"><span>{{ $loop->iteration }}</span><div>{{ $row['label'] }}
                        @if (filled($row['note']))<small>{{ $row['note'] }}</small>@endif
                    </div></div></th>
                    <td data-label="Status">
                        <x-working-paper.status-menu :editable="$editable" :status="$row['status']"
                            :label="FinancialStatementsPaper::STATUSES[$row['status']]" :context="'Status langkah '.$loop->iteration">
                            @foreach (FinancialStatementsPaper::STATUSES as $key => $label)
                                <x-filament::dropdown.list.item :aria-pressed="$row['status'] === $key ? 'true' : 'false'"
                                    wire:click="setFinancialStatus('program', {{ $row['id'] }}, '{{ $key }}')">{{ $label }}</x-filament::dropdown.list.item>
                            @endforeach
                        </x-working-paper.status-menu>
                    </td>
                    <td data-label="Staf">{{ $row['assignee'] ?? '—' }}</td>
                    <td data-label="Tanggal">{{ $row['done_on'] ? \Illuminate\Support\Carbon::parse($row['done_on'])->locale('id')->translatedFormat('d M Y') : '—' }}</td>
                    @if ($editable)<td class="wp-lk-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                        label="Ubah langkah {{ $loop->iteration }}" wire:click="editFinancial('program', {{ $row['id'] }})"/></td>@endif
                </tr>
            @endforeach</tbody>
        </table>
    </section>
    <section x-cloak x-show="page === 'evidence'" id="lk-{{ $this->getId() }}-evidence" aria-label="Kelengkapan bukti">
        <div class="wp-eq-toolbar">
            <div><h3 class="pd-h">{{ $financial['assessed'] }} dari {{ count($evidence) }} jenis bukti dinilai</h3>
                <p class="wp-eq-empty">
                    {{ $counts['complete'] }} lengkap · {{ $counts['partial_bank'] + $counts['partial_client'] }} sebagian · {{ $counts['none'] }} tidak ada
                    @if ($counts['not_applicable'])
                        · {{ $counts['not_applicable'] }} tidak relevan
                    @endif
                </p>
            </div>
            @if ($editable)<x-filament::button size="sm" icon="heroicon-m-plus" wire:click="editFinancial('evidence')">Tambah jenis bukti</x-filament::button>@endif
        </div>
        @if ($evidence)
            <table class="wp-eq-table wp-lk-table">
                <caption class="sr-only">Penilaian kelengkapan bukti dan asumsi penyusunan</caption>
                <thead><tr><th scope="col">Jenis bukti</th><th scope="col">Kelengkapan dan perlakuan</th><th scope="col" class="num">Jumlah dokumen</th>
                    @if ($editable)<th scope="col"><span class="sr-only">Ubah jenis bukti</span></th>@endif</tr></thead>
                <tbody>@foreach ($evidence as $row)
                    @php
                        [$assessment, $method] = array_pad(explode(' · ', FinancialStatementsPaper::COMPLETENESS[$row['completeness']] ?? 'Belum dinilai', 2), 2, null);
                    @endphp
                    <tr wire:key="lk-proof-{{ $row['id'] }}"><th scope="row">{{ $row['name'] }}@if (filled($row['note']))<small>{{ $row['note'] }}</small>@endif</th>
                        <td data-label="Kelengkapan">
                            <div class="wp-lk-assessment">
                                <x-working-paper.status-menu :editable="$editable" :status="$row['completeness']"
                                    :label="$assessment" :context="'Kelengkapan '.$row['name']">
                                    @foreach (['' => 'Belum dinilai'] + FinancialStatementsPaper::COMPLETENESS as $key => $label)
                                        @php($value = \Illuminate\Support\Js::from($key === '' ? null : $key))
                                        <x-filament::dropdown.list.item :aria-pressed="($row['completeness'] ?? '') === $key ? 'true' : 'false'"
                                            wire:click="setFinancialStatus('evidence', {{ $row['id'] }}, {{ $value }})">{{ $label }}</x-filament::dropdown.list.item>
                                    @endforeach
                                </x-working-paper.status-menu>
                                @if ($method)<span class="wp-lk-method">{{ ucfirst($method) }}</span>@endif
                            </div>
                        </td>
                        <td data-label="Jumlah dokumen" class="num">{{ $number($row['doc_count']) }}</td>
                        @if ($editable)<td class="wp-lk-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                            label="Ubah bukti {{ $row['name'] }}" wire:click="editFinancial('evidence', {{ $row['id'] }})"/></td>@endif
                    </tr>
                @endforeach</tbody>
            </table>
        @else<p class="wp-register-empty">Belum ada jenis bukti untuk dinilai.</p>@endif
    </section>
    <section x-cloak x-show="page === 'balance'" id="lk-{{ $this->getId() }}-balance" aria-label="Rekonsiliasi pos">
        <div class="wp-eq-toolbar">
            <div><h3 class="pd-h">{{ $financial['compared'] }} dari {{ count($balances) }} pos dibandingkan</h3>
                <p class="wp-eq-empty">{{ $financial['different'] }} pos berselisih · Selisih = saldo buku − saldo sumber luar.</p>
            </div>
            @if ($editable)<x-filament::button size="sm" icon="heroicon-m-plus" wire:click="editFinancial('balance')">Tambah pos saldo</x-filament::button>@endif
        </div>
        @if ($balances)
            <table class="wp-eq-table wp-lk-table">
                <caption class="sr-only">Perbandingan saldo buku dan saldo sumber luar dalam rupiah</caption>
                <thead><tr><th scope="col">Pos</th><th scope="col" class="num">Saldo buku (Rp)</th><th scope="col" class="num">Sumber luar (Rp)</th><th scope="col" class="num">Selisih (Rp)</th>
                    @if ($editable)<th scope="col"><span class="sr-only">Ubah saldo</span></th>@endif</tr></thead>
                <tbody>@foreach ($balances as $row)
                    <tr wire:key="lk-balance-{{ $row['id'] }}"><th scope="row">{{ $row['label'] }}@if (filled($row['note']))<small>{{ $row['note'] }}</small>@endif</th>
                        @foreach (['amount_a' => 'Saldo buku (Rp)', 'amount_b' => 'Sumber luar (Rp)', 'difference' => 'Selisih (Rp)'] as $key => $label)
                            <td data-label="{{ $label }}" @class(['num', 'wp-lk-difference' => $key === 'difference' && $row[$key] !== null])>{{ $number($row[$key]) }}</td>
                        @endforeach
                        @if ($editable)<td class="wp-lk-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                            label="Ubah saldo {{ $row['label'] }}" wire:click="editFinancial('balance', {{ $row['id'] }})"/></td>@endif
                    </tr>
                @endforeach</tbody>
            </table>
        @else<p class="wp-register-empty">Belum ada pos untuk dibandingkan.</p>@endif
    </section>
    @include('livewire.projects.components.working-paper-history')
</div>
