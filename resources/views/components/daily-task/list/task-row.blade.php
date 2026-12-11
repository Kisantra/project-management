@php
    $completed = $task->status === 'completed';
    $late = $task->task_date?->isBefore(today()) && !in_array($task->status, ['completed', 'cancelled'], true);
@endphp
<div class="dt-task-row">
    <button type="button" class="dt-check" aria-label="Tugas selesai · {{ $task->title }}" aria-pressed="{{ $completed ? 'true' : 'false' }}" wire:click="toggleTaskComplete({{ $task->id }})">
        @if ($completed)<x-heroicon-m-check />@endif
    </button>
    <button type="button" class="dt-record-title" wire:click="openTaskDetail({{ $task->id }})">
        <strong>{{ $task->title }}</strong>@if ($task->description)<small>{{ strip_tags($task->description) }}</small>@endif
    </button>
    <span class="dt-status" data-status="{{ $task->status }}">{{ ['pending' => 'Menunggu', 'in_progress' => 'Dikerjakan', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'][$task->status] ?? $task->status }}</span>
    <span class="dt-priority" data-level="{{ $task->priority }}"><x-heroicon-o-flag />{{ ['urgent' => 'Mendesak', 'high' => 'Tinggi', 'normal' => 'Normal', 'low' => 'Rendah'][$task->priority] ?? $task->priority }}</span>
    <span class="dt-row-members" title="{{ $task->assignedUsers->pluck('name')->join(', ') }}"><i class="dt-initial" aria-hidden="true">{{ $task->assignedUsers->isEmpty() ? '–' : mb_strtoupper(mb_substr($task->assignedUsers->first()->name, 0, 1)) }}</i>{{ $task->assignedUsers->count() > 1 ? $task->assignedUsers->count().' orang' : ($task->assignedUsers->first()?->name ?? 'Belum ditugaskan') }}</span>
    <span class="dt-row-project" title="{{ $task->project?->name }}"><x-heroicon-o-folder />{{ $task->project?->name ?? 'Tanpa proyek' }}</span>
    <span class="dt-due" @if ($late) data-late @endif><x-heroicon-o-calendar-days />{{ $late ? 'Terlambat · ' : '' }}{{ $task->task_date?->locale('id')->translatedFormat('j M') ?? 'Tanpa tenggat' }}</span>
</div>
