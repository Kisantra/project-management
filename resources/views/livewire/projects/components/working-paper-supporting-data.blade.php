<section class="wp-data-section">
    @if ($table = $point['supporting_table'])
        @php
            $numeric = [];
            foreach ($table['columns'] as $i => $column) {
                $cells = collect($table['rows'])->pluck($i)->filter(fn ($cell) => filled($cell));
                $numeric[$i] = $cells->isNotEmpty() && $cells->every(fn ($cell) => preg_match('/^(?:Rp\s*)?[+−-]?\(?\d[\d.,\s]*\)?%?$/iu', trim($cell)));
            }
        @endphp
        <div class="wp-data-heading"><h4>{{ $table['title'] ?: 'Tabel pendukung' }}</h4>
            <small>{{ count($table['rows']) }} baris · {{ count($table['columns']) }} kolom</small></div>
        <div class="wp-tablewrap" tabindex="0" role="region" aria-label="Tabel pendukung">
            <table>
                <caption class="sr-only">{{ $table['title'] ?: 'Tabel pendukung' }}</caption>
                <thead><tr><th scope="col" class="wp-rownum">No.</th>
                    @foreach ($table['columns'] as $col)<th scope="col" @class(['wp-numeric' => $numeric[$loop->index]])>{{ $col }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach ($table['rows'] as $row)
                        <tr><th scope="row" class="wp-rownum">{{ $loop->iteration }}</th>
                            @foreach ($row as $cell)<td @class(['wp-numeric' => $numeric[$loop->index] ?? false])>{{ $cell }}</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="wp-data-heading"><h4>Tabel pendukung</h4></div>
        <p class="wp-muted">Belum ada tabel untuk poin ini.</p>
    @endif
</section>
<section class="wp-data-section">
    <div class="wp-data-heading"><h4>Bukti terkait</h4><small>{{ count($point['evidence']) }} berkas</small></div>
    @forelse ($point['evidence'] as $file)
        <button class="wp-file" wire:click="download({{ $file['id'] }})" wire:loading.attr="disabled">
            <b>{{ $file['index_code'] }}</b><span>{{ $file['name'] }}@if (filled($file['proves']))<small>{{ $file['proves'] }}</small>@endif</span>
            <x-heroicon-o-arrow-down-tray class="pd-ic"/><span class="sr-only">Unduh</span>
        </button>
    @empty <p class="wp-muted">Belum ada bukti yang ditautkan.</p>@endforelse
</section>
