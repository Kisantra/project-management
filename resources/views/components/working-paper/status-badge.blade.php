@props(['status', 'selectable' => false])

@php
    [$tone, $icon] = match ($status) {
        'done', 'complete', 'approved', 'matched', 'accept' => ['ok', 'check-circle'],
        'in_progress' => ['info', 'clock'],
        'submitted' => ['info', 'paper-airplane'],
        'reviewed' => ['info', 'shield-check'],
        'partial_bank', 'partial_client', 'partial' => ['warn', 'document-minus'],
        'discrepancy', 'needs_confirmation' => ['warn', 'exclamation-circle'],
        'returned' => ['warn', 'arrow-uturn-left'],
        'high' => ['ok', 'shield-check'],
        'medium' => ['warn', 'minus-circle'],
        'low' => ['bad', 'exclamation-circle'],
        'none' => ['bad', 'exclamation-circle'],
        'not_applicable' => ['none', 'no-symbol'],
        'reject' => ['info', 'shield-check'],
        'under_review' => ['none', 'clock'],
        'draft' => ['none', 'pencil-square'],
        default => ['none', 'ellipsis-horizontal'],
    };
@endphp

@php($tag = $selectable ? 'button' : 'span')
<{{ $tag }} @if ($selectable) type="button" @endif {{ $attributes->class(['wp-status', 'pd-t-'.$tone]) }} data-status="{{ $status ?? 'unassessed' }}">
    <x-filament::icon :icon="'heroicon-m-'.$icon" aria-hidden="true" />
    <span>{{ $slot }}</span>
    @if ($selectable)<x-heroicon-m-chevron-down class="wp-status-chevron" aria-hidden="true" />@endif
</{{ $tag }}>
