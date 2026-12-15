@php
    $items = $risk['items'] ?? [];
    $totals = $risk['totals'] ?? \App\Services\Projects\RiskPaper::totals($items);
    $chances = \App\Services\Projects\RiskPaper::CHANCES;
    $recommendations = \App\Services\Projects\RiskPaper::RECOMMENDATIONS;
    $money = static fn ($value) => $value === null ? '—' : $rupiah($value);
@endphp
<div class="wp-eq wp-risk">
    <dl class="wp-eq-summary wp-summary-figures">
        <div><dt>Eksposur terhitung</dt><dd>{{ $money($totals['exposure']) }}</dd>
            @if ($items)<small>{{ $totals['assessed_risks'] }} dari {{ $totals['risk_count'] }} risiko terhitung</small>@endif
        </div>
        <div><dt>Potensi pokok pajak</dt><dd>{{ $money($totals['potential_principal']) }}</dd></div>
        <div><dt>Potensi sanksi</dt><dd>{{ $money($totals['potential_penalty']) }}</dd></div>
    </dl>
    @if ($totals['assessed_risks'] < $totals['risk_count'])
        <p class="wp-inventory-formula">Ringkasan hanya menjumlahkan risiko yang nilai pokok dan sanksinya sudah diisi.</p>
    @endif
    <div class="wp-eq-toolbar">
        <h3 class="pd-h">Daftar risiko <span class="wp-count">{{ count($items) }}</span></h3>
        @if ($editable)<x-filament::button size="sm" icon="heroicon-m-plus" wire:click="editRisk">Tambah risiko</x-filament::button>@endif
    </div>
    @if ($items)
        <table class="wp-eq-table wp-lk-table">
            <caption class="sr-only">Eksposur, peluang bertahan, dan rekomendasi per isu</caption>
            <thead><tr><th scope="col">Isu</th><th scope="col" class="num">Potensi pokok</th><th scope="col" class="num">Potensi sanksi</th>
                <th scope="col" class="num">Eksposur</th><th scope="col">Peluang bertahan</th><th scope="col">Rekomendasi</th>
                @if ($editable)<th scope="col"><span class="sr-only">Ubah risiko</span></th>@endif
            </tr></thead>
            <tbody>
                @foreach ($items as $item)
                    @php
                        $title = $item['title'] ?? 'Risiko tanpa judul';
                        $chance = $item['survival_chance'] ?? null;
                        $label = $chances[$chance] ?? 'Belum dinilai';
                    @endphp
                    <tr wire:key="risk-{{ $item['id'] ?? $loop->index }}">
                        <th scope="row"><small>{{ isset($item['number']) ? 'A-1 · Poin '.$item['number'] : (isset($item['case_issue_id']) ? 'Poin tidak tersedia' : 'Risiko mandiri') }}</small>{{ $title }}</th>
                        <td class="num" data-label="Potensi pokok">{{ $money($item['potential_principal'] ?? null) }}</td>
                        <td class="num" data-label="Potensi sanksi">{{ $money($item['potential_penalty'] ?? null) }}</td>
                        <td class="num" data-label="Eksposur"><strong>{{ $money($item['exposure'] ?? \App\Services\Projects\RiskPaper::exposure($item)) }}</strong></td>
                        <td data-label="Peluang bertahan">
                            <x-working-paper.status-menu :editable="$editable" :status="$chance" :label="$label" :context="'Peluang bertahan untuk '.$title">
                                @if ($editable)
                                    @foreach ($chances as $value => $option)
                                        <x-filament::dropdown.list.item :aria-pressed="$value === $chance ? 'true' : 'false'"
                                            wire:click="setRiskChance({{ $item['id'] }}, '{{ $value }}')">{{ $option }}</x-filament::dropdown.list.item>
                                    @endforeach
                                @endif
                            </x-working-paper.status-menu>
                        </td>
                        <td data-label="Rekomendasi">{{ $recommendations[$item['recommendation'] ?? ''] ?? 'Belum ditetapkan' }}</td>
                        @if ($editable)<td class="wp-lk-edit"><x-filament::icon-button size="sm" color="gray" icon="heroicon-o-pencil-square"
                            label="Ubah risiko {{ $title }}" wire:click="editRisk({{ $item['id'] }})"/></td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @foreach ($items as $item)
            @if ($review = $item['review'] ?? null)
                @php $analysis = $review['analysis']; @endphp
                <details class="xr-saved" wire:key="risk-note-{{ $item['id'] }}">
                    <summary>Catatan penilaian · Poin {{ $item['number'] }} · {{ $item['title'] }} · {{ $review['date'] }}</summary>
                    <div>
                        <p><b>Usulan AI saat ditinjau</b> · Risiko {{ \App\Services\AI\RiskAssistant::LEVELS[$analysis['level']] }} · Peluang {{ \App\Services\AI\RiskAssistant::LEVELS[$analysis['chance']] }} · {{ $recommendations[$analysis['strategy']] }}</p>
                        @if (isset($review['figures']['[[BUKTI]]']))
                            <p>Dipersoalkan {{ $review['figures']['[[DJP]]'] }} · Dipadankan {{ $review['figures']['[[BUKTI]]'] }} · Sisa {{ $review['figures']['[[SISA]]'] }}</p>
                        @endif
                        @foreach (\App\Services\AI\RiskAssistant::PARTS as $key => $label)
                            <p><b>{{ $label }}</b> · {{ $analysis[$key]['text'] }}</p>
                            <blockquote>{{ $analysis[$key]['source'] }} · “{{ $analysis[$key]['quote'] }}”</blockquote>
                        @endforeach
                        @foreach ($review['scenarios'] as $key => $scenario)
                            <p><b>{{ \App\Services\Projects\RiskSimulation::SCENARIOS[$key][0] }}</b> · {{ $scenario['origin'] }} · {{ $money($scenario['potential_principal']) }} + {{ $money($scenario['potential_penalty']) }} = {{ $money($scenario['exposure']) }} @if ($review['selected'] === $key) · Dipilih saat ditinjau @endif</p>
                        @endforeach
                    </div>
                </details>
            @endif
        @endforeach
    @else
        <p class="wp-register-empty">Belum ada risiko. @if ($editable)Tambahkan risiko mandiri atau pilih poin dari A-1.@endif</p>
    @endif
    @include('livewire.projects.components.working-paper-history')
</div>
