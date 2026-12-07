<aside class="ag-agenda" x-ref="agenda" aria-label="Agenda harian">
    <div wire:key="agenda-for-{{ $cursor }}" class="ag-day-content" wire:loading.class.delay.short="ag-changing" wire:target="selectDay,next,previous,today">
        <div class="ag-date-head" aria-live="polite" aria-atomic="true">
            <time class="ag-rail-number" datetime="{{ $cursor }}">{{ $focusDate->format('d') }}</time>
            <div class="ag-rail-date">
                <h2 tabindex="-1" aria-label="{{ $focusDay['fullLabel'] }}">{{ $focusDate->translatedFormat('l') }}@if ($focusDay['isToday'])<small>Hari ini</small>@endif</h2>
                <p>{{ $focusDate->translatedFormat('F Y') }}</p>
            </div>
            <button type="button" class="ag-add-day" wire:click="openCreate" aria-label="Tambah agenda pada {{ $focusDate->translatedFormat('j F') }}" title="Tambah agenda pada {{ $focusDate->translatedFormat('j F') }}"><x-heroicon-m-plus /></button>
        </div>
        @if ($focusDay['keyDates'] || $focusDay['events']->isNotEmpty())
            <ol class="ag-list">
                @foreach ($focusDay['keyDates'] as $deadline)
                    <li data-tone="{{ $deadline['tone'] }}"><span class="ag-clock">@if ($deadline['source'] === 'project')<x-heroicon-o-briefcase />@else<x-heroicon-o-flag />@endif<small>Seharian</small></span>
                        <div><span class="ag-type">{{ $deadline['type'] }}</span>
                            @if (isset($deadline['url']))
                                <a class="ag-event-name" href="{{ $deadline['url'] }}">{{ $deadline['title'] }} <span aria-hidden="true">↗</span></a>
                                <span class="ag-related">{{ $deadline['client'] }}</span>
                            @else<strong>{{ $deadline['title'] }}</strong>@endif
                        </div>
                    </li>
                @endforeach
                @foreach ($focusDay['events'] as $event)
                    <li data-tone="{{ $event->tone() }}">
                        <span class="ag-clock">
                            @if ($event->all_day)<small>Seharian</small>@else
                                {{ $event->starts_at->format('H:i') }}
                                @if ($event->ends_at)<small>{{ $event->ends_at->format('H:i') }}</small>@endif
                            @endif
                        </span>
                        <div>
                            <span class="ag-type"><i></i>{{ $event->kindLabel() }}</span>
                            <button type="button" wire:click="open({{ $event->id }})" class="ag-event-name">{{ $event->title }}</button>
                            @if ($event->project || $event->client)
                                <div class="ag-related">
                                    @if ($event->project && \App\Filament\Resources\ProjectResource::canAccess())
                                        <a href="{{ \App\Filament\Resources\ProjectResource::getUrl('view', ['record' => $event->project]) }}">{{ $event->project->name }} ↗</a>
                                    @elseif ($event->project)<span>{{ $event->project->name }}</span>@endif
                                    @if ($event->client)<span>{{ $event->client->name }}</span>@endif
                                </div>
                            @endif
                            @if ($event->status === 'done')<small class="ag-state">Selesai</small>
                            @elseif ($event->isScheduled() && $event->isPast())<small class="ag-state ag-late">Terlewat</small>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @else
            <div class="ag-empty">
                <x-heroicon-o-calendar-days />
                <div><p>{{ $hasFilters ? 'Tidak ada agenda yang cocok' : 'Belum ada agenda pada tanggal ini' }}</p>
                    @if ($hasFilters)<button type="button" wire:click="clearFilters" class="ag-link">Hapus filter</button>
                    @else<button type="button" wire:click="openCreate" class="ag-link">Jadwalkan acara</button>@endif
                </div>
            </div>
        @endif
        <section class="ag-upcoming" aria-labelledby="agenda-mendatang">
            <h3 id="agenda-mendatang">Agenda berikutnya</h3>
            <p>30 hari setelah {{ $focusDate->translatedFormat('j M') }}</p>
            @if ($upcomingDays)
                <ol @click="fromUpcoming = true">
                    @foreach ($upcomingDays as $item)
                        <li wire:key="upcoming-{{ $item['date']->toDateString() }}">
                            <button type="button" wire:click="selectDay('{{ $item['date']->toDateString() }}')" data-tone="{{ $item['tone'] }}">
                                <time datetime="{{ $item['date']->toDateString() }}"><b>{{ $item['date']->format('d') }}</b>{{ $item['date']->translatedFormat('M') }}</time>
                                <span class="ag-upcoming-item">
                                    <small><i></i>{{ $item['meta'] }}</small>
                                    <strong>{{ $item['title'] }}</strong>
                                    @if ($item['count'] > 1)<em>+{{ $item['count'] - 1 }} agenda lain</em>@endif
                                </span>
                                <x-heroicon-m-chevron-right />
                            </button>
                        </li>
                    @endforeach
                </ol>
            @else
                <p class="ag-no-upcoming">{{ $hasFilters ? 'Tidak ada jadwal yang cocok dalam periode ini.' : 'Belum ada jadwal berikutnya dalam periode ini.' }}</p>
            @endif
        </section>
    </div>
</aside>
