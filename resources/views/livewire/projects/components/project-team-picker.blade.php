@php $path = $getStatePath(); @endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="pd-team-picker" x-data="{ query: '' }">
        @if ($people->isEmpty())
            <p class="pd-team-empty">{{ $multiple ? 'Tidak ada pengguna yang tersedia untuk ditambahkan.' : 'Belum ada pengguna yang ditugaskan ke klien ini.' }}</p>
        @else
            <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" inline-prefix>
                <x-filament::input type="search" :id="$getId()" inline-prefix x-model="query" x-on:keydown.enter.prevent
                    aria-label="Cari nama atau email" placeholder="Cari nama atau email" />
            </x-filament::input.wrapper>
            <div class="pd-team-options" role="{{ $multiple ? 'group' : 'radiogroup' }}" aria-label="{{ $getLabel() }}">
                @foreach ($people as $person)
                    <label class="pd-team-option" wire:key="{{ $getId() }}-{{ $person->id }}"
                        data-search="{{ mb_strtolower($person->name.' '.$person->email) }}"
                        :hidden="!$el.dataset.search.includes(query.trim().toLowerCase())">
                        <span class="pd-av pd-picker-avatar" aria-hidden="true">@include('livewire.projects.partials.avatar', ['user' => $person])</span>
                        <span class="pd-team-option-info">
                            <strong>{{ $person->name }}</strong>
                            <span>{{ $person->email }}</span>
                            @if (! $multiple && $person->roles->isNotEmpty())
                                <small>{{ $person->roles->pluck('name')->join(' · ') }}</small>
                            @endif
                        </span>
                        <x-dynamic-component :component="$multiple ? 'filament::input.checkbox' : 'filament::input.radio'"
                            :name="$getId()" :value="$person->id" wire:model="{{ $path }}" wire:loading.attr="disabled"
                            wire:target="callMountedAction" :valid="! $errors->has($path)" />
                    </label>
                @endforeach
            </div>
            <p class="pd-team-no-results" role="status">Tidak ada pengguna yang cocok dengan pencarian.</p>
            @if ($multiple)
                <p class="pd-picker-count" aria-live="polite" x-text="($wire.$get(@js($path))?.length ?? 0) + ' anggota dipilih'"></p>
            @endif
        @endif
    </div>
</x-dynamic-component>
