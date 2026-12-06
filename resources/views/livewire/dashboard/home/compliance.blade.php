{{-- Filing state of the period billed this month: headline rate, one 100% bar per obligation, this month's deadlines. --}}
@php
    $tones = ['done' => 'var(--kis-ramp-b3)', 'pending' => 'var(--kis-bar-track)', 'late' => 'var(--kis-bar-red)'];
    $spine = $data['spine'];
@endphp

<x-kis.card title="Kepatuhan pajak" :subtitle="'Masa ' . $data['period'] . ' · ditagih ' . $data['anchor']" class="desk-compliance">
    <x-slot name="aside">
        <div class="kis-legend">
            <span><i style="background: {{ $tones['done'] }}"></i>Sudah</span>
            <span><i style="background: {{ $tones['pending'] }}"></i>Belum</span>
            <span><i style="background: {{ $tones['late'] }}"></i>Lewat tenggat</span>
        </div>
    </x-slot>

    @if ($data['total'] === 0)
        <p class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada kewajiban pajak untuk masa {{ $data['period'] }}.</p>
    @else
        <div class="flex flex-wrap items-end gap-x-5 gap-y-2">
            <div class="text-[2.5rem] font-extrabold leading-none tracking-tight tabular-nums text-gray-950 dark:text-white">{{ $data['pct'] }}<span class="text-lg text-gray-400">%</span></div>
            <div class="pb-1 text-[13px] font-semibold text-gray-700 dark:text-gray-300">
                <b class="tabular-nums text-gray-950 dark:text-white">{{ $data['done'] }} dari {{ $data['total'] }}</b> kewajiban lapor masa ini sudah selesai
            </div>
            @if ($data['previous']['pct'] !== null)
                <span class="mb-1 inline-flex h-[22px] items-center rounded-[7px] bg-gray-100 px-2 text-xs font-bold text-gray-600 dark:bg-white/5 dark:text-gray-300">Masa {{ $data['previous']['label'] }}: {{ $data['previous']['pct'] }}%</span>
            @endif
        </div>
    @endif

    <div class="mt-5 grid gap-3">
        @foreach ($data['types'] as $type)
            <div class="desk-compliance-row">
                <div class="font-bold text-gray-950 dark:text-white">
                    {{ $type['label'] }}
                    <small class="block text-[11.5px] font-semibold text-gray-500 dark:text-gray-400">{{ $type['sub'] }}</small>
                </div>
                @if ($type['total'] === 0)
                    <div class="text-xs font-semibold text-gray-400">{{ $type['key'] === 'payment' ? 'Tidak ada kurang bayar' : 'Tidak ada kewajiban' }}</div>
                    <div></div>
                @else
                    <div class="kis-bar100">
                        @foreach (['done' => 'Sudah', 'pending' => 'Belum', 'late' => 'Lewat tenggat'] as $part => $partLabel)
                            @if ($type[$part] > 0)
                                <i style="width: {{ $type[$part] / $type['total'] * 100 }}%; background: {{ $tones[$part] }}"
                                   data-kis-tip="{{ json_encode(['t' => $type['label'], 'r' => [[$tones[$part], $partLabel, $type[$part] . ' klien']]]) }}"></i>
                            @endif
                        @endforeach
                    </div>
                    <div class="text-right font-extrabold tabular-nums text-gray-950 dark:text-white">
                        {{ (int) round($type['done'] / $type['total'] * 100) }}%
                        @if ($type['late'] > 0)
                            <small class="block text-[11.5px] font-bold text-danger-700 dark:text-danger-300">{{ $type['late'] }} lewat tenggat</small>
                        @else
                            <small class="block text-[11.5px] font-semibold text-gray-500 dark:text-gray-400">{{ $type['done'] }} / {{ $type['total'] }}</small>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="desk-deadlines">
        <h3>Tenggat {{ $spine['month'] }}</h3>
        <ul>@foreach ($spine['marks'] as $mark)
            <li @class(['is-late' => $mark['late']])><b>{{ $mark['day'] }}</b><span>{{ $mark['label'] }}<small>{{ $mark['sub'] }}</small></span></li>
        @endforeach</ul>
    </div>

    <x-slot name="footer">
        <span>Per klien, masa, dan jenis pajak</span>
        <a href="{{ $data['listUrl'] }}" class="kis-card__link">Lihat laporan pajak →</a>
    </x-slot>
</x-kis.card>
