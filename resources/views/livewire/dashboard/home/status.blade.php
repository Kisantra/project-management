<x-kis.card title="Proyek per status" :subtitle="$data['total'].' proyek · '.($mine ? 'Lingkup saya' : 'Klien aktif')" class="desk-status">
    @if ($data['total'])
        <ul class="desk-status-list">
            @foreach ($data['rows'] as $row)
                <li><a href="{{ $row['url'] }}">
                    <span class="desk-status-name">{{ $row['label'] }}</span>
                    <span class="desk-status-track" aria-hidden="true"><i style="width:{{ $row['percent'] }}%;background:{{ $row['color'] }}"></i></span>
                    <strong>{{ $row['count'] }}</strong><small>{{ $row['percent'] }}%</small>
                </a></li>
            @endforeach
        </ul>
    @else
        <p class="desk-empty">Belum ada proyek dalam lingkup ini.</p>
    @endif
    <x-slot name="footer">
        <div class="desk-status-facts">
            @foreach ($data['facts'] as $fact)
                <span><b>{{ $fact['value'] }}</b> {{ $fact['label'] }}</span>
            @endforeach
        </div>
    </x-slot>
</x-kis.card>
