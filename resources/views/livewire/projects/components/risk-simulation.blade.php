@php
    $cases = \App\Services\Projects\RiskSimulation::SCENARIOS;
    $existing = $source['existing'][$target] ?? null;
@endphp
<h3>Bandingkan tiga skenario</h3>
<p class="td-help xr-intro">Eksposur adalah pokok pajak ditambah sanksi. Gunakan angka yang sudah diperiksa tim. Isi 0 bila memang nihil atau biarkan kedua kolom kosong jika belum diketahui.</p>
@if ($source['penalties'])
    <p class="td-help">Pastikan simulasi S-1 yang dipilih sesuai dengan poin dan masa pajak ini.</p>
@endif
@foreach ($cases as $key => [$label, $description])
    @php
        $preset = $source['penalties'][$scenarios[$key]['source'] ?? ''] ?? null;
        $exposure = $simulation[$key]['exposure'] ?? null;
    @endphp
    <section class="xr-scenario" wire:key="scenario-{{ $key }}">
        <header>
            <div><h4>{{ $label }}</h4><small>{{ $description }}</small></div>
            <strong @class(['xr-empty' => $exposure === null])>{{ $money($exposure) }}</strong>
        </header>
        @if ($source['penalties'])
            <select aria-label="Sumber {{ $label }}" wire:model.live="scenarios.{{ $key }}.source">
                <option value="">Isi nominal sendiri</option>
                @foreach ($source['penalties'] as $id => $option)
                    <option value="{{ $id }}">S-1 · {{ $option['name'] }} · Pokok {{ $money($option['principal']) }}</option>
                @endforeach
            </select>
        @endif
        <div class="xr-pair" wire:key="amounts-{{ $key }}-{{ $scenarios[$key]['source'] ?? 'manual' }}">
            @foreach (['principal' => 'Pokok', 'penalty' => 'Sanksi'] as $field => $caption)
                <label>{{ $caption }} (Rp)
                    @if ($preset)
                        <strong>{{ $money($preset[$field]) }}</strong>
                    @else
                        <input type="text" inputmode="decimal" autocomplete="off" maxlength="28" placeholder="Belum diisi"
                            aria-label="{{ $caption }} {{ $label }}" wire:model.live.debounce.450ms="scenarios.{{ $key }}.{{ $field }}">
                    @endif
                </label>
            @endforeach
        </div>
    </section>
@endforeach
<section class="wp-ai-section xr-decision">
    <h4>Keputusan tim untuk X-1</h4>
    @if (count($source['existing']) > 1)
        <label>Risiko yang diperbarui
            <select wire:model.live="target">
                <option value="">Pilih baris risiko</option>
                @foreach ($source['existing'] as $id => $old)
                    <option value="{{ $id }}">#{{ $id }} · {{ $money($old['potential_principal']) }} + {{ $money($old['potential_penalty']) }} · {{ $strategies[$old['recommendation']] ?? 'Belum dinilai' }}</option>
                @endforeach
            </select>
        </label>
    @endif
    @if ($existing)
        <p class="td-help">Saat ini di X-1 · {{ $money($existing['potential_principal']) }} pokok + {{ $money($existing['potential_penalty']) }} sanksi · Peluang {{ $levels[$existing['survival_chance']] ?? 'belum dinilai' }} · {{ $strategies[$existing['recommendation']] ?? 'Belum ada rekomendasi' }}</p>
    @endif
    <div class="xr-pair">
        <label>Peluang bertahan
            <select wire:model.live="chance">
                <option value="">Belum dinilai</option>
                @foreach (\App\Services\Projects\RiskPaper::CHANCES as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Rekomendasi
            <select wire:model.live="strategy">
                @foreach ($strategies as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <label>Nominal untuk X-1
        <select wire:model.live="selected">
            <option value="">{{ $source['existing'] ? 'Pertahankan nominal yang ada' : 'Simpan tanpa nominal' }}</option>
            @foreach ($cases as $key => [$label])
                <option value="{{ $key }}" @disabled(!isset($simulation[$key]['exposure']))>{{ $label }} · {{ $money($simulation[$key]['exposure'] ?? null) }}</option>
            @endforeach
        </select>
    </label>
    <p class="td-help">Semua simulasi yang lengkap tersimpan di catatan. Hanya pokok dan sanksi dari skenario pilihan yang masuk ke perhitungan X-1 dan ringkasan R-1 yang terhubung.</p>
</section>
<div class="td-confirm">
    @if ($source['existing'])
        <label><input type="checkbox" wire:model.live="replace">Perbarui baris risiko yang dipilih beserta catatan penilaiannya.</label>
    @endif
    <label><input type="checkbox" wire:model="reviewed">Saya sudah memeriksa rujukan, strategi, dan nominal yang akan disimpan.</label>
</div>
