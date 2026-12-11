<section class="dt-chart" aria-label="Distribusi status tugas" wire:poll.30s>
    <header class="dt-chart-head"><div><h2>Distribusi status</h2><p>Proporsi tugas per status</p></div><x-heroicon-o-chart-pie /></header>
    <div class="dt-distribution" wire:key="distribution-{{ md5($counts->toJson()) }}" x-data="{ active: null }">
        <div class="dt-ring">
            <svg viewBox="0 0 112 112" aria-hidden="true">
                <circle class="dt-track" cx="56" cy="56" r="44" />
                @php($offset = 0)
                @foreach ($statuses as $key => $label)
                    @if ($count = $counts[$key] ?? 0)
                        @php($part = 100 * $count / $total)
                        <circle data-segment="{{ $key }}" cx="56" cy="56" r="44" pathLength="100"
                            stroke-dasharray="{{ $part }} {{ 100 - $part }}" stroke-dashoffset="{{ -$offset }}"
                            transform="rotate(-90 56 56)" :class="{ muted: active && active !== '{{ $key }}' }" />
                        @php($offset += $part)
                    @endif
                @endforeach
            </svg>
            <div class="dt-ring-label"><strong x-text="active ? (@js($counts))[active] || 0 : {{ $total }}">{{ $total }}</strong>
                <span x-text="active ? (@js($statuses))[active] : 'Total tugas'">Total tugas</span></div>
        </div>
        <div class="dt-ring-legend" @mouseleave="active = null">
            @foreach ($statuses as $key => $label)
                <button type="button" @mouseenter="active = '{{ $key }}'" @focus="active = '{{ $key }}'" @blur="active = null" @click="active = '{{ $key }}'" @keydown.escape="active = null"
                    :class="{ chosen: active === '{{ $key }}' }" aria-label="{{ $label }}, {{ $counts[$key] ?? 0 }} tugas">
                    <i data-segment="{{ $key }}"></i><span>{{ $label }}</span><b>{{ $counts[$key] ?? 0 }}</b>
                </button>
            @endforeach
        </div>
    </div>
</section>
