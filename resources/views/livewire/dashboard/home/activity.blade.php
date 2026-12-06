<x-kis.card title="Aktivitas terbaru" :subtitle="$mine ? 'Riwayat Anda' : 'Riwayat tim'" class="desk-activity">
    @if (empty($data))
        <p class="desk-empty">Belum ada aktivitas tercatat.</p>
    @else
        <ol>
            @foreach ($data as $item)
                <li><span class="desk-avatar" aria-hidden="true">{{ $item['initials'] }}</span>
                    <div><span>{{ $item['text'] }}</span><small>{{ $item['when'] }}</small></div>
                </li>
            @endforeach
        </ol>
    @endif
</x-kis.card>
