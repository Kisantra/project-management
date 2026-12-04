<details class="wp-history" @if ($archived) open @endif>
    <summary><x-heroicon-o-clock class="pd-ic"/>Riwayat review <span class="wp-count">{{ $history->count() }}</span><x-heroicon-m-chevron-down class="wp-chevron"/></summary>
    @forelse ($history as $past)
        <div><button class="wp-edit-link" wire:click="showRevision({{ $past->id }})">Buka revisi {{ $past->revision_number }}</button>
            <small>Diajukan {{ $past->submitted_at->format('d/m/Y H:i') }}</small>
            @foreach ($past->reviews as $review)<p><b>{{ $statuses[$review->action] }}</b> · {{ $review->reviewer?->name ?? 'Reviewer' }}<br>{{ $review->acted_at->format('d/m/Y H:i') }} {{ $review->note }}</p>@endforeach
        </div>
    @empty <p>Belum ada pengajuan review.</p>@endforelse
</details>
