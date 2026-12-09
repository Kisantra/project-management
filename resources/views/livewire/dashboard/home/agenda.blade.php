@php($calendarDays = array_map(fn ($day) => \Illuminate\Support\Arr::only($day, ['dateLabel', 'entries', 'count']), $data['days']))
<section class="kis-card desk-agenda" x-data="{ day: null, days: @js($calendarDays) }">
    <header class="kis-card__head">
        <div><h2 class="kis-card__title">Agenda terdekat</h2><p class="kis-card__sub">14 hari ke depan</p></div>
        @if (\App\Filament\Pages\Calendar\Index::canAccess())
        <a class="desk-icon-link" href="{{ route('filament.admin.pages.kalender') }}" aria-label="Buka kalender" title="Buka kalender"><x-heroicon-o-calendar-days /></a>
        @endif
    </header>
    <div class="desk-calendar" role="group" aria-label="Pilih tanggal agenda">
        @foreach ($data['days'] as $index => $date)
            <button type="button" @class(['desk-day', 'is-today' => $date['today']])
                    x-on:click="day = day === {{ $index }} ? null : {{ $index }}" x-bind:aria-pressed="day === {{ $index }}"
                    aria-label="{{ $date['dateLabel'] }}, {{ $date['count'] }} agenda" @if ($date['today']) aria-current="date" @endif>
                <small>{{ $date['weekday'] }}</small><b>{{ $date['day'] }}</b>
                <span class="desk-day-marks">@foreach ($date['tones'] as $tone)<i style="background:{{ $data['colors'][$tone] }}"></i>@endforeach</span>
            </button>
        @endforeach
    </div>
    <div class="desk-agenda-focus">
        <h3 x-text="day === null ? 'Agenda berikutnya' : days[day].dateLabel">Agenda berikutnya</h3>
        <button type="button" x-show="day !== null" x-cloak x-on:click="day = null" class="kis-card__link">Semua tanggal</button>
    </div>
    <div x-show="day === null">
        @forelse ($data['list'] as $item)
            <div class="desk-event">
                <span class="desk-event-meta"><i style="background:{{ $data['colors'][$item['tone']] }}"></i>{{ $item['when'] }} · {{ $item['kind'] }}</span>
                <strong>{{ $item['title'] }}</strong><small>{{ $item['sub'] }}</small>
            </div>
        @empty
            <p class="desk-empty">Belum ada tenggat atau jadwal dalam 14 hari ini.</p>
        @endforelse
    </div>
    <div x-show="day !== null" x-cloak aria-live="polite">
        <template x-for="(item, index) in days[day]?.entries ?? []" :key="day + '-' + index">
            <div class="desk-event"><span class="desk-event-meta"><i x-bind:class="'tone-' + item.tone"></i><span x-text="item.kind"></span></span>
                <strong x-text="item.title"></strong><small x-text="item.sub"></small>
            </div>
        </template>
        <p class="desk-empty" x-show="day !== null && !days[day].count">Tidak ada agenda pada tanggal ini.</p>
    </div>
    <footer class="kis-card__foot">
        <span x-text="day === null ? @js($data['more'] ? count($data['list']).' dari '.$data['total'].' agenda' : $data['total'].' agenda') : (days[day].entries.length < days[day].count ? days[day].entries.length + ' dari ' : '') + days[day].count + ' agenda'">{{ $data['more'] ? count($data['list']).' dari ' : '' }}{{ $data['total'] }} agenda</span>
        @if (\App\Filament\Pages\Calendar\Index::canAccess())
        <a href="{{ route('filament.admin.pages.kalender') }}" class="kis-card__link">Lihat kalender <x-heroicon-m-arrow-right /></a>
        @endif
    </footer>
</section>
