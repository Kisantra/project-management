@php
    $members = $task->assignedUsers;
    $subtasks = $task->subtasks->count();
    $done = $task->subtasks->where('status', 'completed')->count();
    $late = $task->task_date?->isBefore(today()) && !in_array($task->status, ['completed', 'cancelled'], true);
    $excerpt = Str::squish(html_entity_decode(strip_tags(str_ireplace(['</p>', '<br>', '<br/>', '<br />', '</li>'], ' ', $task->description ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $projectLabel = implode(' · ', array_filter([$task->project?->name, $task->project?->client?->name]));
@endphp
<article class="dt-ticket" data-task-id="{{ $task->id }}" wire:key="ticket-{{ $task->id }}-{{ $status }}">
    <div class="dt-ticket-top">
        <span class="dt-ticket-status">{{ $config['title'] }}</span>
        <span class="dt-grip" title="Seret untuk memindahkan tugas" aria-hidden="true"></span>
    </div>
    <div class="dt-ticket-copy">
        <button type="button" class="dt-ticket-title" wire:click="openTaskDetail({{ $task->id }})">{{ $task->title }}</button>
        @if ($excerpt !== '')<p class="dt-ticket-excerpt">{{ Str::limit($excerpt, 180) }}</p>@endif
        @if ($projectLabel !== '')
            <p class="dt-ticket-project" title="{{ $projectLabel }}"><x-heroicon-o-folder /><span>{{ $projectLabel }}</span></p>
        @endif
    </div>
    <div class="dt-ticket-owners">
        <span>Penanggung jawab</span>
        <x-filament::dropdown placement="bottom-end" :shift="true" max-height="16rem" wire:key="members-{{ $task->id }}">
            <x-slot name="trigger">
                <button type="button" class="dt-member" aria-label="Penanggung jawab {{ $task->title }}"
                    title="{{ $members->isEmpty() ? 'Pilih penanggung jawab' : $members->pluck('name')->join(', ') }}">
                    @forelse ($members->take(3) as $member)
                        <span class="dt-avatar" data-tone="{{ $member->id % 5 }}" wire:key="avatar-{{ $task->id }}-{{ $member->id }}">
                            {{ \App\Support\Ui\ClientAvatar::initials($member->name) }}
                            @if ($member->avatar_url)<img src="{{ $member->avatar_url }}" alt="" loading="lazy" x-on:error="$el.hidden = true">@endif
                        </span>
                    @empty
                        <x-heroicon-o-user-plus /> Tugaskan
                    @endforelse
                    @if ($members->count() > 3)<span class="dt-avatar dt-avatar-extra">+{{ $members->count() - 3 }}</span>@endif
                    <x-heroicon-m-chevron-down class="dt-owner-arrow" />
                </button>
            </x-slot>
            <div class="dt-menu-options" role="group" aria-label="Penanggung jawab">
                @foreach ($assignableUsers as $id => $name)
                    @php($assigned = $members->contains($id))
                    <button type="button" aria-pressed="{{ $assigned ? 'true' : 'false' }}" wire:click="{{ $assigned ? 'unassignUser' : 'assignUser' }}({{ $task->id }}, {{ $id }})">
                        {{ $name }} @if ($assigned)<x-heroicon-m-check />@endif
                    </button>
                @endforeach
            </div>
        </x-filament::dropdown>
    </div>
    <div class="dt-ticket-facts">
        <span class="dt-due" @if ($late) data-late @endif>
            <x-heroicon-o-calendar-days />
            @if ($task->task_date)
                <time datetime="{{ $task->task_date->toDateString() }}">{{ $late ? 'Terlambat · ' : '' }}{{ $task->task_date->locale('id')->translatedFormat('j M Y') }}</time>
            @else
                Tanpa tenggat
            @endif
        </span>
        <span class="dt-priority" data-level="{{ $task->priority }}">{{ ['low' => 'Rendah', 'normal' => 'Normal', 'high' => 'Tinggi', 'urgent' => 'Mendesak'][$task->priority] ?? $task->priority }}</span>
    </div>
    <footer>
        <button type="button" class="dt-ticket-comments" aria-label="{{ $task->comments_count }} komentar · {{ $task->title }}" wire:click="openTaskDetail({{ $task->id }})">
            <x-heroicon-o-chat-bubble-left-right />{{ $task->comments_count }} komentar
        </button>
        <span class="dt-subtask-total" title="{{ $done }} dari {{ $subtasks }} subtugas selesai">
            <x-heroicon-o-clipboard-document-check />{{ $subtasks ? "$done/$subtasks" : '0' }} subtugas
        </span>
    </footer>
</article>
