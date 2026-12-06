@props(['status', 'label', 'context', 'editable'])

@if ($editable)
    <x-filament::dropdown placement="bottom-end" shift class="wp-status-menu"
        x-on:keydown.escape="$refs.badge.focus()"
        x-on:focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) close($event)">
        <x-slot name="trigger">
            <x-working-paper.status-badge :status="$status" selectable x-ref="badge"
                aria-label="{{ $context }} · {{ $label }}" aria-expanded="false" aria-haspopup="dialog"
                x-on:click.stop="toggle($event)"
                x-on:keydown.down.prevent="open($event); $nextTick(() => $focus.within($refs.panel).first())">{{ $label }}</x-working-paper.status-badge>
        </x-slot>
        <x-filament::dropdown.list role="group" :aria-label="$context"
            x-on:click="close($event); $refs.badge.focus()"
            x-on:keydown.down.prevent="$focus.within($el).wrap().next()"
            x-on:keydown.up.prevent="$focus.within($el).wrap().previous()">
            {{ $slot }}
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@else
    <x-working-paper.status-badge :status="$status">{{ $label }}</x-working-paper.status-badge>
@endif
