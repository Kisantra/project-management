<x-filament-panels::page>
    <div class="ka-page" wire:ignore x-data="kisTaxChat({{ auth()->user()->activeWorkspace()->id }}, null, {{ auth()->id() }})">
        @include('filament.chat.workspace')
    </div>
</x-filament-panels::page>
