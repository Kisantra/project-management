@php
    $calendarContext = $context === 'calendar';
    $calendarUrl = \App\Filament\Pages\Calendar\Index::getUrl(['cursor' => $selected->starts_at->toDateString(), 'event' => $selected->id]);
@endphp
<div class="ag-record-bar">
    <button type="button" wire:click="closePanel" aria-label="Tutup rincian"><x-heroicon-m-x-mark /></button>
    <div>
        @unless ($calendarContext)<a href="{{ $calendarUrl }}">Buka kalender</a>@endunless
        @if ($canManage)
            @if ($calendarContext)
                <button type="button" wire:click="startEdit"><x-heroicon-o-pencil-square />Edit agenda</button>
                <button type="button" wire:click="askDelete" aria-label="Hapus agenda"><x-heroicon-o-trash /></button>
            @else
                <a href="{{ $calendarUrl }}&amp;edit=1">Edit agenda</a>
            @endif
        @endif
    </div>
</div>
<div class="ag-record-body" wire:key="record-body-{{ $selected->id }}" data-tone="{{ $selected->tone() }}">
    <div class="ag-record-kinds">
        @if ($canManage)
            <x-filament::dropdown placement="bottom-start" max-height="18rem">
                <x-slot name="trigger"><button type="button" class="ag-type"><i></i>{{ $selected->kindLabel() }} <x-heroicon-m-chevron-down /></button></x-slot>
                <x-filament::dropdown.list>
                    @foreach (\App\Models\CalendarEvent::KINDS as $key => $meta)
                        <x-filament::dropdown.list.item x-on:click="close" wire:click="setKind({{ $selected->id }}, '{{ $key }}')" :color="$key === $selected->kind ? 'primary' : 'gray'">{{ $meta['label'] }}</x-filament::dropdown.list.item>
                    @endforeach
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        @else<span class="ag-type"><i></i>{{ $selected->kindLabel() }}</span>@endif
    </div>
    <h2>{{ $selected->title }}</h2>
    <p class="ag-when">{{ $selected->dateLabel() }} <span>·</span> {{ $selected->timeLabel() }}</p>
    <dl class="ag-facts">
        <dt>Status</dt><dd>
            @if ($canManage || $isParticipant)
                <x-filament::dropdown placement="bottom-start">
                    <x-slot name="trigger"><button type="button" class="ag-status" data-status="{{ $selected->status }}">{{ $selected->statusLabel() }} <x-heroicon-m-chevron-down /></button></x-slot>
                    <x-filament::dropdown.list>
                        @foreach (\App\Models\CalendarEvent::STATUSES as $key => $label)
                            <x-filament::dropdown.list.item x-on:click="close" :disabled="! $canManage && $key !== 'done'" wire:click="setStatus({{ $selected->id }}, '{{ $key }}')">{{ $label }}</x-filament::dropdown.list.item>
                        @endforeach
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            @else<span class="ag-status" data-status="{{ $selected->status }}">{{ $selected->statusLabel() }}</span>@endif
            @if ($selected->isScheduled() && $selected->isPast())<small class="ag-state ag-late">Terlewat</small>@endif
        </dd>
        @if ($selected->location)
            <dt>Lokasi</dt><dd>
                @if (\Illuminate\Support\Str::startsWith($selected->location, ['https://', 'http://']))
                    <a href="{{ $selected->location }}" target="_blank" rel="noopener">{{ $selected->location }} ↗</a>
                @else{{ $selected->location }}@endif
            </dd>
        @endif
        @if ($selected->client)
            <dt>Klien</dt><dd><a href="{{ \App\Filament\Resources\ClientResource::getUrl('view', ['record' => $selected->client_id]) }}">{{ $selected->client->name }} ↗</a></dd>
        @endif
        @if ($selected->project)
            <dt>Proyek</dt><dd><a href="{{ \App\Filament\Resources\ProjectResource::getUrl('view', ['record' => $selected->project_id]) }}">{{ $selected->project->name }} ↗</a></dd>
        @endif
        @if ($selected->participants->isNotEmpty())
            <dt>Peserta</dt><dd>{{ $selected->participants->pluck('name')->join(', ') }}</dd>
        @endif
        @if ($selected->reminders->isNotEmpty())
            <dt>Pengingat</dt><dd>
                @foreach ($selected->reminders as $reminder)
                    <div>{{ $reminder->label() }}<small> · {{ $reminder->remind_at->locale('id')->translatedFormat('d M, H:i') }}{{ $reminder->sent_at ? ' · terkirim' : '' }}</small></div>
                @endforeach
            </dd>
        @endif
        @if ($selected->creator)<dt>Penyelenggara</dt><dd>{{ $selected->creator->name }}</dd>@endif
    </dl>
    @if ($selected->description)
        <section class="ag-notes"><h3>Catatan</h3><p>{{ $selected->description }}</p></section>
    @endif
    <details class="ag-history">
        <summary>Riwayat agenda <x-heroicon-m-chevron-down /></summary>
        <p>Dibuat {{ $selected->created_at?->locale('id')->translatedFormat('j F Y, H:i') }}</p>
        @foreach ($history as $row)
            <div><strong>{{ $row->description }}</strong><small>{{ $row->user?->name ?? 'Sistem' }} · {{ $row->created_at->locale('id')->translatedFormat('j M Y, H:i') }}</small></div>
        @endforeach
    </details>
</div>
