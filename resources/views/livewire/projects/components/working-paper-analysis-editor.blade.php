@php
    $editors = collect($getChildComponentContainer()->getComponents())->keyBy(fn ($editor) => $editor->getName());
@endphp
<div class="wp-analysis-editor" x-data="{ field: 'facts' }">
    <nav class="wp-analysis-nav" aria-label="Pilih catatan analisis">
        @foreach (\App\Models\WorkingPaperIssueExplanation::GROUPS as $group => $keys)
            <div class="wp-analysis-nav-group">
                <h4>{{ $group }}</h4>
                @foreach ($keys as $key)
                    <button type="button" x-on:click="field = @js($key)" x-bind:aria-pressed="field === @js($key)">
                        {{ $editors[$key]->getLabel() }}
                        @error($editors[$key]->getStatePath())
                            <x-heroicon-o-exclamation-circle class="wp-note-error-icon"/><span class="sr-only">Perlu diperiksa</span>
                        @enderror
                    </button>
                @endforeach
            </div>
        @endforeach
    </nav>
    <div class="wp-analysis-compose">
        @foreach ($editors as $key => $editor)
            <div x-show="field === @js($key)" @if ($key !== 'facts') x-cloak @endif wire:key="wp-note-{{ $getLivewire()->getId() }}-{{ $key }}">
                {{ $editor }}
            </div>
        @endforeach
    </div>
</div>
