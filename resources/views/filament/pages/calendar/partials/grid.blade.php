<div class="ag-month" wire:key="month-{{ array_key_first($days) }}" wire:loading.class.delay.short="ag-changing" wire:target="next,previous,today,setMode">
    <div class="ag-weekdays" aria-hidden="true">
        @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $name)<span>{{ substr($name, 0, 3) }}<span class="ag-weekday-tail">{{ substr($name, 3) }}</span></span>@endforeach
    </div>
    <div class="ag-grid" @keydown="
        const steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
        if (Object.hasOwn(steps, $event.key)) {
            const buttons = Array.from($el.querySelectorAll('.ag-date-target'));
            const current = $event.target.closest('.ag-cell')?.querySelector('.ag-date-target');
            $event.preventDefault();
            buttons[buttons.indexOf(current) + steps[$event.key]]?.focus();
        }
    ">
        @foreach ($days as $cell)
            @php
                $date = $cell['date'];
                $count = $cell['events']->count() + count($cell['keyDates']);
                $deadlines = array_slice($cell['keyDates'], 0, 2);
                $events = $cell['events']->take(2 - count($deadlines));
            @endphp
            <div wire:key="day-{{ $date }}" @class(['ag-cell', 'ag-outside' => ! $cell['inMonth'], 'ag-weekend' => $cell['weekend'], 'ag-picked' => $date === $cursor])
                 @dragover.prevent="if (dragging) over = '{{ $date }}'" @drop.prevent="drop('{{ $date }}')" :class="{ 'ag-drop': over === '{{ $date }}' }">
                <button type="button" class="ag-date-target" wire:click="selectDay('{{ $date }}')" tabindex="{{ $date === $cursor ? 0 : -1 }}"
                    aria-label="{{ $cell['fullLabel'] }}, {{ $count }} agenda" aria-pressed="{{ $date === $cursor ? 'true' : 'false' }}"
                    @if ($cell['isToday']) aria-current="date" @endif>
                    <span class="ag-number">{{ $cell['day'] }}</span>
                    <span class="ag-mobile-dots" aria-hidden="true">
                        @foreach ($deadlines as $kd)<i data-tone="{{ $kd['tone'] }}"></i>@endforeach
                        @foreach ($events as $event)<i data-tone="{{ $event->tone() }}"></i>@endforeach
                        @if ($count > 2)<small>+{{ $count - 2 }}</small>@endif
                    </span>
                </button>
                @if ($count)
                    <div class="ag-marks">
                        @foreach ($deadlines as $kd)
                            <button type="button" wire:click="selectDay('{{ $date }}')" class="ag-mark ag-deadline" data-tone="{{ $kd['tone'] }}" title="{{ $kd['type'] }} · {{ $kd['title'] }}">
                                <span class="ag-mark-time">
                                    @if ($kd['source'] === 'project')
                                        <x-heroicon-o-briefcase /> Proyek
                                    @else
                                        <x-heroicon-o-flag /> Pajak
                                    @endif
                                </span>
                                <span class="ag-mark-title">{{ $kd['label'] }}</span>
                            </button>
                        @endforeach
                        @foreach ($events as $event)
                            <button type="button" class="ag-mark" data-tone="{{ $event->tone() }}" @if ($event->status === 'done') data-done @endif
                                wire:click="open({{ $event->id }}, '{{ $date }}')" draggable="true" @dragstart="start($event, {{ $event->id }})" @dragend="end()"
                                aria-label="Buka {{ $event->title }}, {{ $event->timeLabel() }}" title="{{ $event->title }} · {{ $event->timeLabel() }}">
                                <span class="ag-mark-time"><i></i>{{ $event->all_day ? 'Seharian' : $event->starts_at->format('H:i') }}</span>
                                <span class="ag-mark-title">{{ $event->title }}</span>
                            </button>
                        @endforeach
                        @if ($count > 2)
                            <button type="button" class="ag-more" wire:click="selectDay('{{ $date }}')" aria-label="Lihat {{ $count }} agenda pada {{ $cell['fullLabel'] }}">+{{ $count - 2 }} lagi</button>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
