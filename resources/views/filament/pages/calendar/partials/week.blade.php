<ol class="ag-week" aria-label="Jadwal mingguan" wire:key="week-{{ array_key_first($days) }}">
    @foreach ($days as $cell)
        <li @class(['ag-week-day', 'ag-picked' => $cell['date'] === $cursor]) wire:key="week-day-{{ $cell['date'] }}"
            @dragover.prevent="if (dragging) over = '{{ $cell['date'] }}'" @drop.prevent="drop('{{ $cell['date'] }}')" :class="{ 'ag-drop': over === '{{ $cell['date'] }}' }">
            <button type="button" class="ag-week-date" wire:click="selectDay('{{ $cell['date'] }}')" aria-pressed="{{ $cell['date'] === $cursor ? 'true' : 'false' }}" aria-label="{{ $cell['fullLabel'] }}" @if ($cell['isToday']) aria-current="date" @endif>
                {{ $cell['label'] }}
            </button>
            <div class="ag-week-items">
                @foreach ($cell['keyDates'] as $kd)
                    <button type="button" class="ag-week-entry" wire:click="selectDay('{{ $cell['date'] }}')" data-tone="{{ $kd['tone'] }}"><small>Seharian</small><span>@if ($kd['source'] === 'project')<x-heroicon-o-briefcase />@else<x-heroicon-o-flag />@endif{{ $kd['title'] }}</span></button>
                @endforeach
                @foreach ($cell['events'] as $event)
                    <button class="ag-week-entry" type="button" wire:click="open({{ $event->id }}, '{{ $cell['date'] }}')" data-tone="{{ $event->tone() }}"
                        draggable="true" @dragstart="start($event, {{ $event->id }})" @dragend="end()">
                        <small>{{ $event->timeLabel() }}</small><span @if ($event->status === 'done') class="line-through" @endif><i></i>{{ $event->title }}</span>
                    </button>
                @endforeach
                @if (! $cell['keyDates'] && $cell['events']->isEmpty())
                    <button type="button" class="ag-week-add" aria-label="Tambah agenda pada {{ $cell['fullLabel'] }}" wire:click="openCreate('{{ $cell['date'] }}')"><x-heroicon-m-plus />Tambah agenda</button>
                @endif
            </div>
        </li>
    @endforeach
</ol>
