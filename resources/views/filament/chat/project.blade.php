<div wire:ignore class="ka-project" x-data="kisTaxChat({{ auth()->user()->activeWorkspace()->id }}, {{ $record->id }}, {{ auth()->id() }})">
    <button type="button" class="ka-launch" x-on:click="launch()" aria-haspopup="dialog">
        <x-heroicon-o-sparkles/> Tanya Kisantra AI
    </button>
    <dialog class="ka-drawer" x-ref="drawer" x-bind:class="{'ka-wide': wide}" aria-label="Kisantra AI"
        x-on:cancel="if (overlay) { $event.preventDefault(); overlay = '' }"
        x-on:click.self="$refs.drawer.close()">
        @include('filament.chat.workspace')
    </dialog>
</div>
