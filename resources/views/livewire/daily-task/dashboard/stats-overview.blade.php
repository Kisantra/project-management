<section class="dt-metrics" aria-label="Ringkasan tugas" wire:poll.30s>
    @foreach ($this->getStats() as $stat)
        <div class="dt-metric" @if ($stat->getColor() === 'danger') data-alert @endif>
            <div class="dt-metric-label"><x-dynamic-component :component="$stat->getIcon()" />{{ $stat->getLabel() }}</div>
            <strong>{{ $stat->getValue() }}</strong>
            <span>{{ $stat->getDescription() }}</span>
        </div>
    @endforeach
</section>
