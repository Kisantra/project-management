@php $pdfId = 'wp-pdf-'.$this->getId(); @endphp
<div wire:key="pdf-picker-{{ implode('', $listedSheets) }}"
    x-data="{ codes: @js($listedSheets), selected: [] }"
    x-on:open-modal.window="if ($event.detail.id === @js($pdfId)) selected = codes.includes($wire.sheet) ? [$wire.sheet] : []">
    <x-filament::modal :id="$pdfId" heading="Ekspor kertas kerja ke PDF"
        description="Pilih lembar untuk mengunduh revisi aktifnya dalam satu PDF berkop Kisantra."
        width="lg" display-classes="wp-modal" sticky-header sticky-footer>
        <form id="{{ $pdfId }}-form" method="get" action="{{ route('projects.working-papers.pdf', $project) }}"
            x-on:submit="if (!selected.length) $event.preventDefault(); else $dispatch('close-modal', { id: @js($pdfId) })">
            <fieldset>
                <legend class="sr-only">Lembar yang akan diekspor</legend>
                <label class="wp-pdf-all">
                    <x-filament::input.checkbox x-bind:checked="selected.length === codes.length"
                        x-effect="$el.indeterminate = selected.length > 0 && selected.length < codes.length"
                        x-on:change="selected = $event.target.checked ? [...codes] : []"/>
                    Pilih semua lembar
                </label>
                <div class="wp-pdf-list">
                    @foreach ($listedSheets as $code)
                        @php $entry = \App\Models\WorkingPaper::SHEETS[$code]; @endphp
                        <label class="wp-pdf-choice">
                            <x-filament::input.checkbox name="sheets[]" value="{{ $code }}" x-model="selected"/>
                            <span class="wp-picker-index">{{ $entry['index'] }}</span><span>{{ $entry['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </form>
        <x-slot name="footer">
            <div class="wp-picker-footer">
                <span aria-live="polite"><b x-text="selected.length">0</b> lembar dipilih</span>
                <x-filament::button color="gray" x-on:click="close()">Batal</x-filament::button>
                <x-filament::button type="submit" form-id="{{ $pdfId }}-form" icon="heroicon-o-arrow-down-tray"
                    x-bind:disabled="!selected.length">Unduh PDF</x-filament::button>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
