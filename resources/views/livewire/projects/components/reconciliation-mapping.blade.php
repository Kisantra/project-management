@php
    $tables = $draft['tables'];
    $current = $tables[$activeTable];
    $firstRows = array_slice($current['rows'], 0, 15, true);
    $header = is_int($maps[$activeTable]['header'] ?? null) ? $maps[$activeTable]['header'] : 0;
    $columns = $current['rows'][$header]['cells'] ?? [];
    $samples = array_slice(array_filter($current['rows'], fn ($n) => $n > $header, ARRAY_FILTER_USE_KEY), 0, 3, true);
@endphp
<div class="rc-intro">
    <div><h3>Periksa pemetaan setiap tabel</h3>
        <p class="rc-muted">Periksa baris judul di semua tabel yang digunakan. Hanya isi baris judul tabel tersebut yang dikirim ke OpenAI jika Anda memilih pemetaan AI. Pastikan tidak ada data klien di sana.</p>
    </div>
    <button type="button" class="wp-ai-toggle" wire:click="assist" wire:loading.attr="disabled" @disabled($busy)><x-heroicon-o-sparkles/>Petakan dengan AI</button>
</div>
<div class="rc-layout">
    <div class="rc-tables" aria-label="Tabel sumber">
        @foreach ($tables as $i => $table)
            <button type="button" wire:click="selectTable({{ $i }})" aria-pressed="{{ $i === $activeTable ? 'true' : 'false' }}">
                <span class="rc-letter">{{ strtoupper($table['side']) }}</span>
                <span><b>{{ $table['name'] }}</b><small>{{ $table['sheet'] }} · {{ ($maps[$i]['enabled'] ?? false) ? count($table['rows']).' baris' : 'Dilewati' }}</small></span>
            </button>
        @endforeach
    </div>
    <div class="rc-mapping-main" wire:key="rc-map-{{ $activeTable }}-{{ $header }}-{{ md5($message) }}">
        <div class="rc-intro">
            <h4>{{ $labels[$current['side']] }}</h4>
            <label class="rc-check"><input type="checkbox" wire:model.live="maps.{{ $activeTable }}.enabled" @disabled($busy)>Gunakan tabel</label>
        </div>
        <fieldset @disabled($busy || !($maps[$activeTable]['enabled'] ?? false))>
            <label>Baris judul
                <select wire:change="changeHeader($event.target.value)" aria-label="Baris judul">
                    @foreach ($firstRows as $n => $sample)
                        <option value="{{ $n }}" @selected((int) $header === $n)>{{ $n }} · {{ \Illuminate\Support\Str::limit(implode(' / ', $sample['cells']), 95) }}</option>
                    @endforeach
                </select>
            </label>
            <div class="rc-fields">
                @foreach (\App\Services\Projects\ReconciliationInput::fields($annual) as $field => $name)
                    <label>{{ $name }}
                        <select wire:model="maps.{{ $activeTable }}.{{ $field }}" aria-label="{{ $name }}">
                            <option value="">{{ in_array($field, ['ref', 'party', 'subtract']) ? 'Tidak digunakan' : 'Pilih kolom' }}</option>
                            @foreach ($columns as $letter => $text)
                                <option value="{{ $letter }}">{{ $letter }} · {{ \Illuminate\Support\Str::limit($text, 80) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <p class="rc-muted">{{ $annual ? 'Pos dicocokkan berdasarkan nama.' : 'Tanpa nomor, gunakan tanggal lengkap dan lawan transaksi.' }} Kolom pengurang bersifat opsional, misalnya kredit dikurangi debit.</p>
        <div class="rc-scroll">
            <table class="rc-table rc-sample" aria-label="Contoh baris asli">
                <thead><tr><th>Baris</th>@foreach ($columns as $letter => $text)<th>{{ $letter }} · {{ $text }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($samples as $n => $sample)<tr><td>{{ $n }}</td>
                    @foreach ($columns as $letter => $text)<td>{{ \Illuminate\Support\Str::limit($sample['cells'][$letter] ?? '—', 65) }}</td>@endforeach
                </tr>@endforeach</tbody>
            </table>
        </div>
    </div>
</div>
