@php
    $late = $task->task_date?->isBefore(today()) && ! in_array($task->status, ['completed', 'cancelled'], true);
    $priority = ['urgent' => 'Mendesak', 'high' => 'Tinggi', 'normal' => 'Normal', 'low' => 'Rendah'][$task->priority] ?? $task->priority;
@endphp
<article class="dt-record" wire:key="status-task-{{ $task->id }}">
    <button type="button" class="dt-record-title" wire:click="$dispatch('openTaskDetailModal', { taskId: {{ $task->id }} })">
        <strong>{{ $task->title }}</strong>
        @if ($task->project)<small>{{ $task->project->client?->name ?? $task->project->name }}</small>@endif
    </button>
    <span class="dt-record-meta">
        @if ($task->comments_count)<span aria-label="{{ $task->comments_count }} komentar"><x-heroicon-o-chat-bubble-left />{{ $task->comments_count }}</span>@endif
        @if ($task->subtasks->isNotEmpty())<span title="Subtugas selesai"><x-heroicon-o-list-bullet />{{ $task->subtasks->where('status', 'completed')->count() }}/{{ $task->subtasks->count() }}</span>@endif
        <span class="dt-assignees" aria-label="{{ $task->assignedUsers->pluck('name')->join(', ') }}">
            @foreach ($task->assignedUsers->take(3) as $member)
                <span title="{{ $member->name }}">@if ($member->avatar_url)<img src="{{ $member->avatar_url }}" alt="">@else{{ mb_substr($member->name, 0, 1) }}@endif</span>
            @endforeach
            @if ($task->assignedUsers->count() > 3)<small>+{{ $task->assignedUsers->count() - 3 }}</small>@endif
        </span>
    </span>
    <span class="dt-priority" data-level="{{ $task->priority }}"><x-heroicon-o-flag />{{ $priority }}</span>
    <span class="dt-due" @if ($late) data-late @endif>{{ $late ? 'Terlambat · ' : '' }}{{ $task->task_date?->locale('id')->translatedFormat('j M') ?? 'Tanpa tenggat' }}</span>
    <select class="dt-status" data-status="{{ $task->status }}" aria-label="Status {{ $task->title }}" wire:change="changeTaskStatus({{ $task->id }}, $event.target.value)">
        @foreach ($statusOptions as $key => $option)<option value="{{ $key }}" @selected($task->status === $key)>{{ $option['label'] }}</option>@endforeach
    </select>
</article>
