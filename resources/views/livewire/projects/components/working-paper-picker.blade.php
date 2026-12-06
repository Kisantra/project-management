<x-filament::modal :id="'sheet-picker-'.$this->getId()" heading="Pilih kertas kerja"
    description="Centang lembar yang ingin ditampilkan di proyek. Kamu bisa menyembunyikan lembar dan membukanya kembali beserta isinya."
    width="4xl" display-classes="wp-modal wp-picker-modal" sticky-header sticky-footer :close-by-clicking-away="false"
    x-on:modal-closed="if ($wire.initialSheets !== null) $wire.closeSheetPicker()">
    @if ($initialSheets !== null)
        @php
            $definitions = \App\Models\WorkingPaper::SHEETS;
            $sop = $project->sop;
            $sopCodes = array_keys($sop?->workingPaperDefinitions() ?? []);
            $groups = collect($definitions)->groupBy(fn ($definition, $code) => match ($code) {
                'A', 'B', 'D', 'T', 'R', 'X' => 'Penanganan kasus',
                'L', 'S' => 'Laporan & simulasi',
                default => 'Pengujian data',
            }, preserveKeys: true);
            $keywords = collect($definitions)->map(fn ($definition) => mb_strtolower(implode(' ', [
                $definition['index'], $definition['label'], $definition['title'],
            ])));
        @endphp
        <form id="sheet-picker-form-{{ $this->getId() }}" wire:submit="saveSheetSelection" class="wp-picker"
            x-data="{
                query: '', keywords: @js($keywords), existing: @js($existingSheets),
                sopCodes: @js($sopCodes),
                chooseSop() {
                    const selected = $wire.selectedSheets
                    if (this.sopCodes.includes('L') && !selected.includes('L') && !this.existing.includes('L')) {
                        $wire.newSheetFramework = @js($sop?->working_paper_framework ?? \App\Services\Projects\FinancialStatementsPaper::FRAMEWORKS[0])
                    }
                    $wire.selectedSheets = [...new Set([...selected, ...this.sopCodes])]
                },
                matches(code) {
                    const term = this.query.toLocaleLowerCase('id').replace(/[-\s]/g, '')
                    return this.keywords[code].replace(/[-\s]/g, '').includes(term)
                },
                get creating() { return $wire.selectedSheets.filter(code => !this.existing.includes(code)) }
            }">
            @if ($errors->any())
                <div class="wp-form-error" role="alert">@foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach</div>
            @endif
            <div class="wp-picker-tools">
                <div class="wp-picker-search">
                    <label class="sr-only" for="sheet-search-{{ $this->getId() }}">Cari lembar</label>
                    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                        <x-filament::input id="sheet-search-{{ $this->getId() }}" type="search" x-model="query" autocomplete="off"
                            x-on:keydown.enter.prevent placeholder="Cari kode atau nama lembar"/>
                    </x-filament::input.wrapper>
                </div>
                <label class="wp-picker-year" x-show="creating.length" x-cloak>
                    <span>Tahun pajak lembar baru</span>
                    <x-filament::input.wrapper><x-filament::input type="text" inputmode="numeric" maxlength="4" placeholder="2023" wire:model="newSheetYear"/></x-filament::input.wrapper>
                </label>
            </div>
            @if ($sopCodes)
                <div class="wp-picker-template">
                    <span>SOP proyek <strong>{{ $sop->name }}</strong></span>
                    <x-filament::button type="button" color="gray" size="sm" x-on:click="chooseSop()"
                        x-bind:disabled="sopCodes.every(code => $wire.selectedSheets.includes(code))">
                        Pilih {{ count($sopCodes) }} lembar SOP
                    </x-filament::button>
                </div>
            @endif
            <fieldset class="wp-picker-framework" x-show="creating.includes('L')" x-cloak>
                <legend>Dasar penyusunan laporan keuangan</legend>
                <div>@foreach (\App\Services\Projects\FinancialStatementsPaper::FRAMEWORKS as $framework)
                    <label><x-filament::input.radio name="sheet-framework-{{ $this->getId() }}" value="{{ $framework }}" wire:model="newSheetFramework"/>{{ $framework }}</label>
                @endforeach</div>
            </fieldset>
            @foreach ($groups as $label => $group)
                <fieldset class="wp-picker-group" x-show="@js($group->keys()->values()).some(code => matches(code))">
                    <legend>{{ $label }}</legend>
                    <div class="wp-picker-grid">
                        @foreach ($group as $code => $definition)
                            <label class="wp-picker-option" x-show="matches(@js($code))">
                                <span class="wp-picker-index">{{ $definition['index'] }}</span>
                                <span>{{ $definition['title'] }}<small class="wp-picker-purpose">{{ trans('kisantra::working-papers.'.$code.'.summary', [], 'id') }}</small></span>
                                <x-filament::input.checkbox value="{{ $code }}" x-model="$wire.selectedSheets"/>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
            <div class="wp-picker-no-results" x-show="!Object.keys(keywords).some(code => matches(code))" x-cloak>
                <p>Lembar tidak ditemukan.</p>
                <button type="button" class="wp-edit-link" x-on:click="query = ''; $el.closest('form').querySelector('input[type=search]').focus()">Hapus pencarian</button>
            </div>
        </form>
    @endif
    <x-slot name="footer">
        @if ($initialSheets !== null)
            <div class="wp-picker-footer" x-data="{
                get added() { return $wire.selectedSheets.filter(code => !($wire.initialSheets ?? []).includes(code)).length },
                get removed() { return ($wire.initialSheets ?? []).filter(code => !$wire.selectedSheets.includes(code)).length }
            }">
                <span aria-live="polite"><b x-text="$wire.selectedSheets.length"></b> lembar dipilih</span>
                <x-filament::button type="button" color="gray" x-on:click="close()">Batal</x-filament::button>
                <x-filament::button type="submit" form-id="sheet-picker-form-{{ $this->getId() }}" x-bind:disabled="!added && !removed" wire:loading.attr="disabled" wire:target="saveSheetSelection">
                    <span x-text="added && !removed ? 'Tambahkan ' + added + ' lembar' : 'Simpan pilihan'">Simpan pilihan</span>
                </x-filament::button>
            </div>
        @endif
    </x-slot>
</x-filament::modal>
