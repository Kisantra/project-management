<section class="kis-card desk-flow" x-data="{ range: 12, point: null }" aria-label="Arus proyek">
    <header class="kis-card__head">
        <div><h2 class="kis-card__title">Arus proyek</h2><p class="kis-card__sub">Proyek masuk dan selesai per bulan</p></div>
        <div class="desk-range" role="group" aria-label="Rentang grafik">
            @foreach ([6, 12] as $length)
                <button type="button" x-bind:aria-pressed="range === {{ $length }}" x-on:click="range = {{ $length }}; point = null">{{ $length }} bulan</button>
            @endforeach
        </div>
    </header>

    <div class="desk-chart-views">
        @foreach ([12, 6] as $length)
            @php
                $months = array_slice($data['months'], -$length);
                $arrivals = array_column($months, 'in');
                $finishes = array_column($months, 'out');
                $peak = max(1, max($arrivals), max($finishes));
                $step = max(1, (10 ** floor(log10($peak))) / 2);
                $half = max(1, (int) ceil(ceil($peak / 2 / $step) * $step));
                $ceiling = $peak === 1 ? 1 : 2 * $half;
                $x = fn ($index) => ($index + .5) * 100 / $length;
                $y = fn ($value) => 100 - $value * 100 / $ceiling;
                $points = collect($finishes)->map(fn ($v, $i) => $x($i).','.$y($v))->implode(' ');
            @endphp
            <div class="desk-range-view" x-data="{ months: @js($months) }" x-show="range === {{ $length }}" x-bind:inert="range !== {{ $length }}" @if ($length !== 12) x-cloak @endif
                 x-transition:enter="desk-enter" x-transition:enter-start="desk-initial" x-transition:leave="desk-exit" x-transition:leave-end="desk-dismiss">
                <div class="desk-flow-stats">
                    <div><strong>{{ number_format(array_sum($arrivals), 0, ',', '.') }}</strong><span><i class="desk-key-bar"></i> Masuk</span></div>
                    <div><strong>{{ number_format(array_sum($finishes), 0, ',', '.') }}</strong><span><i class="desk-key-line"></i> Selesai</span></div>
                </div>
                @if (max($arrivals) || max($finishes))
                <div class="desk-flow-chart" role="group" aria-label="Grafik bulanan, pilih bulan untuk melihat jumlah proyek">
                    <div class="desk-flow-plot" x-on:mouseleave="if (!$el.contains(document.activeElement)) point = null" x-on:focusout="if (!$el.contains($event.relatedTarget)) point = null">
                        @foreach (array_unique([$ceiling, $half, 0]) as $tick)
                            <div class="desk-gridline" style="top:{{ $y($tick) }}%"><span>{{ $tick }}</span></div>
                        @endforeach
                        @foreach ($months as $i => $month)
                            <button type="button" class="desk-band" style="left:{{ $i * 100 / $length }}%; width:{{ 100 / $length }}%"
                                    aria-label="{{ $month['title'] }}, {{ $month['in'] }} masuk, {{ $month['out'] }} selesai"
                                    x-on:focus="point = {{ $i }}" x-on:mouseenter="point = {{ $i }}" x-on:click="point = {{ $i }}"
                                    x-on:keydown.escape="point = null" x-bind:class="{ 'is-inspected': point === {{ $i }} }">
                                @if ($month['in'] > 0)<i class="desk-column" style="height:{{ $month['in'] / $ceiling * 100 }}%"></i>@endif
                                <span class="desk-month">{{ $month['label'] }}</span>
                            </button>
                        @endforeach
                        <svg class="desk-flow-line" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                            <polyline points="{{ $points }}" fill="none" stroke="currentColor" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round" />
                        </svg>
                        @foreach ($months as $i => $month)
                            <i class="desk-point" aria-hidden="true" style="left:{{ $x($i) }}%;top:{{ $y($month['out']) }}%" x-bind:class="{ 'is-inspected': point === {{ $i }} }"></i>
                        @endforeach
                    </div>
                </div>
                @else
                    <p class="desk-flow-empty">Belum ada proyek masuk atau selesai dalam {{ $length }} bulan ini.</p>
                @endif
                <div class="desk-chart-foot">
                    <span class="desk-readout" aria-live="off">
                        <b x-text="months[point]?.title ?? months.at(-1).title">{{ end($months)['title'] }}</b>
                        <span x-text="(months[point] ?? months.at(-1)).in + ' masuk'">{{ end($months)['in'] }} masuk</span>
                        <span x-text="(months[point] ?? months.at(-1)).out + ' selesai'">{{ end($months)['out'] }} selesai</span>
                    </span>
                    <a class="kis-card__link" href="{{ $data['url'] }}">Lihat proyek <x-heroicon-m-arrow-right /></a>
                </div>
            </div>
        @endforeach
    </div>
</section>
