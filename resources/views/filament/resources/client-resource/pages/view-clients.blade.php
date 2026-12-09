<x-filament-panels::page class="client-profile">
    <div class="client-profile-body" x-data="{ expanded: false }">
        <nav class="client-profile-nav" aria-label="Bagian klien"
            @click.outside="expanded = false"
            @keydown.escape="if (expanded) { expanded = false; $refs.trigger.focus() }">
            <button type="button" class="client-profile-nav__trigger" x-ref="trigger" :aria-expanded="expanded"
                aria-controls="client-profile-sections" @click="expanded = !expanded">
                <span>Bagian klien</span>
                <strong>{{ $tabs[$activeTab] }}</strong>
                <x-heroicon-m-chevron-down aria-hidden="true" />
            </button>
            <div id="client-profile-sections" class="client-profile-nav__items" :class="{ 'is-open': expanded }"
                role="tablist" aria-label="Bagian klien"
                @keydown.arrow-right.prevent="($event.target.nextElementSibling || $el.firstElementChild).focus()"
                @keydown.arrow-left.prevent="($event.target.previousElementSibling || $el.lastElementChild).focus()"
                @keydown.home.prevent="$el.firstElementChild.focus()" @keydown.end.prevent="$el.lastElementChild.focus()">
                @foreach ($tabs as $key => $label)
                    <button type="button" role="tab" id="client-tab-{{ $key }}" aria-controls="client-section"
                        aria-selected="{{ $key === $activeTab ? 'true' : 'false' }}"
                        tabindex="{{ $key === $activeTab ? '0' : '-1' }}"
                        :tabindex="expanded ? 0 : {{ $key === $activeTab ? 0 : -1 }}"
                        wire:click="$set('activeTab', '{{ $key }}')"
                        @click="if (expanded) { expanded = false; $refs.trigger.focus() }">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </nav>
        <div id="client-section" role="tabpanel" aria-labelledby="client-tab-{{ $activeTab }}" tabindex="0"
            class="client-profile-panel" wire:loading.class="is-loading" wire:target="activeTab">
            @livewire('client.management.'.$activeTab.'-tab', ['client' => $record], key('client-'.$record->getKey().'-'.$activeTab))
        </div>
    </div>
</x-filament-panels::page>
