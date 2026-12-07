<x-filament-panels::page>
    <div class="ag-workspace" x-data="{
        dragging: null, over: null, fromUpcoming: false,
        start(e, id) { this.dragging = id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(id)); },
        end() { this.dragging = null; this.over = null; },
        drop(date) { if (this.dragging) $wire.move(this.dragging, date); this.end(); },
        revealAgenda() {
            const panel = this.$refs.agenda;
            const bounds = panel.getBoundingClientRect();
            const jump = this.fromUpcoming;
            this.fromUpcoming = false;
            if (jump) panel.querySelector('h2').focus({ preventScroll: true });
            if ((jump && bounds.top < 64) || (bounds.top >= this.$refs.calendar.getBoundingClientRect().bottom && bounds.top > window.innerHeight - 180)) {
                panel.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
            }
        }
    }" @calendar-day-selected.window="$nextTick(() => revealAgenda())">
        <section class="ag-calendar" x-ref="calendar" aria-label="Kalender {{ $rangeLabel }}">
            <div class="ag-toolbar">
                <div class="ag-range">
                    <h2 aria-live="polite">{{ $rangeLabel }}</h2>
                    <div class="ag-stepper">
                        <button type="button" wire:click="today" class="ag-today">Hari ini</button>
                        <button type="button" wire:click="previous" aria-label="Periode sebelumnya"><x-heroicon-m-chevron-left /></button>
                        <button type="button" wire:click="next" aria-label="Periode berikutnya"><x-heroicon-m-chevron-right /></button>
                    </div>
                </div>
                @include('filament.pages.calendar.partials.filters')
            </div>
            @if ($mode === 'week')
                @include('filament.pages.calendar.partials.week')
            @else
                @include('filament.pages.calendar.partials.grid')
            @endif
            <div class="ag-calendar-key" aria-label="Jumlah agenda pada {{ $rangeLabel }}">
                <span><x-heroicon-o-calendar-days /><b>{{ $sourceCounts['team'] }}</b> acara tim</span>
                @if ($sourceCounts['tax'])<span data-tone="violet"><x-heroicon-o-flag /><b>{{ $sourceCounts['tax'] }}</b> tenggat pajak</span>@endif
                @if ($sourceCounts['project'])<span data-tone="amber"><x-heroicon-o-briefcase /><b>{{ $sourceCounts['project'] }}</b> tenggat proyek</span>@endif
            </div>
        </section>
        @include('filament.pages.calendar.partials.day-agenda')
    </div>

    {{-- ================= NEW EVENT DIALOG (over the grid; the month stays visible) ================= --}}
    <div x-data="{ open: @entangle('dialogOpen').live }" x-show="open" x-cloak
         x-trap.inert.noscroll="open" class="ag-editor fixed inset-0 z-40 flex items-end justify-center p-0 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" aria-labelledby="acara-baru-judul"
         x-on:keydown.escape.window="open && (open = false)">
        <div x-show="open" x-transition.opacity.duration.200ms class="absolute inset-0 bg-gray-950/40 backdrop-blur-[1px]" x-on:click="open = false"></div>
        <div x-show="open"
             x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-4 opacity-0 sm:translate-y-0 sm:scale-[.98]" x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
             x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             class="relative flex max-h-[calc(100dvh-1rem)] w-full flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl ring-1 ring-gray-950/10 sm:max-h-[calc(100dvh-2rem)] sm:max-w-xl sm:rounded-xl dark:bg-gray-900 dark:ring-white/10">
            <div class="ag-editor-heading">
                <h2 id="acara-baru-judul" class="text-base font-bold tracking-tight text-gray-950 dark:text-white">Agenda baru</h2>
            </div>
            <form wire:submit="save" class="flex min-h-0 flex-1 flex-col">
                <div class="ag-form-body min-h-0 flex-1 overflow-y-auto px-5 py-4 sm:px-6">
                    @if ($dialogOpen)
                        {{ $this->form }}
                    @endif
                </div>
                <div class="flex items-center gap-3 border-t border-gray-100 px-5 py-3.5 justify-end sm:px-6 dark:border-white/5">
                    <div class="flex flex-1 gap-2 sm:flex-none">
                        <x-filament::button color="gray" type="button" class="flex-1 sm:flex-none" x-on:click="open = false">Batal</x-filament::button>
                        <x-filament::button type="submit" class="flex-1 sm:flex-none" wire:loading.attr="disabled" wire:target="save">Simpan agenda</x-filament::button>
                    </div>
                </div>
            </form>
            <button type="button" class="ag-dismiss" aria-label="Tutup formulir" @click="open = false"><x-heroicon-m-x-mark /></button>
        </div>
    </div>

    {{-- ================= RECORD PANEL (floats in from the right; edit happens in place) ================= --}}
    <div x-data="{ open: @entangle('panelOpen').live }" x-show="open" x-cloak x-trap.inert.noscroll="open && ! $wire.deleteOpen" class="ag-editor fixed inset-0 z-40" role="dialog" aria-modal="true" aria-label="Rincian agenda"
         x-on:keydown.escape.window="if (open && ! $wire.deleteOpen) { $wire.panelMode === 'edit' ? $wire.cancelEdit() : $wire.closePanel() }">
        <div x-show="open" x-transition.opacity.duration.200ms class="absolute inset-0 bg-gray-950/30" x-on:click="$wire.panelMode === 'edit' ? $wire.cancelEdit() : $wire.closePanel()"></div>
        <div x-show="open"
             x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-x-8 opacity-0" x-transition:enter-end="translate-x-0 opacity-100"
             x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-x-0 opacity-100" x-transition:leave-end="translate-x-8 opacity-0"
             class="absolute inset-y-3 right-3 flex w-[calc(100%-1.5rem)] flex-col overflow-hidden rounded-xl bg-white shadow-2xl ring-1 ring-gray-950/10 sm:inset-y-4 sm:right-4 sm:w-[36rem] dark:bg-gray-900 dark:ring-white/10">
            @if ($selected)
                @if ($panelMode === 'edit')
                    {{-- the same card, turned into the form --}}
                    <div class="flex items-center gap-2 border-b border-gray-100 px-3 py-2.5 sm:px-4 dark:border-white/5">
                        <button type="button" wire:click="cancelEdit" class="grid h-9 w-9 place-items-center rounded-md text-gray-600 transition-colors hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-white/5" aria-label="Kembali ke rincian">
                            <x-filament::icon icon="heroicon-m-arrow-left" class="h-4 w-4" />
                        </button>
                        <p class="text-[0.8438rem] font-bold text-gray-900 dark:text-gray-100">Edit agenda</p>
                    </div>
                    <form wire:submit="update" class="flex min-h-0 flex-1 flex-col">
                        <div class="ag-form-body min-h-0 flex-1 overflow-y-auto px-5 py-4 sm:px-6">
                            {{ $this->editForm }}
                        </div>
                        <div class="flex items-center justify-end gap-2 border-t border-gray-100 px-4 py-3 sm:px-5 dark:border-white/5">
                            <x-filament::button color="gray" type="button" wire:click="cancelEdit">Batal</x-filament::button>
                            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="update">Simpan perubahan</x-filament::button>
                        </div>
                    </form>
                @else
                    @include('filament.pages.calendar.partials.record', ['selected' => $selected, 'canManage' => $canManage, 'isParticipant' => $isParticipant, 'history' => $history, 'context' => 'calendar'])
                @endif
            @else
                <div class="flex flex-1 items-center justify-center p-8 text-sm text-gray-500">Acara tidak ditemukan.</div>
            @endif
        </div>
    </div>

    {{-- ================= DELETE DIALOG ================= --}}
    <div x-data="{ open: @entangle('deleteOpen').live }" x-show="open" x-cloak x-trap.inert.noscroll="open" class="ag-editor fixed inset-0 z-50 flex items-center justify-center p-4" role="alertdialog" aria-modal="true" aria-labelledby="hapus-acara-judul"
         x-on:keydown.escape.window="open && (open = false)">
        <div x-show="open" x-transition.opacity.duration.150ms class="absolute inset-0 bg-gray-950/40" x-on:click="open = false"></div>
        <div x-show="open" x-transition.duration.150ms class="relative w-full max-w-md rounded-xl bg-white p-5 shadow-2xl ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10">
            <h2 id="hapus-acara-judul" class="text-base font-bold tracking-tight text-gray-950 dark:text-white">Hapus acara</h2>
            <p class="mt-1 text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                {{ $selected?->title }} akan hilang dari kalender beserta pengingatnya.
                @if ($selected && $selected->participants->count() > 1) {{ $selected->participants->count() - 1 }} peserta lain tidak diberi tahu; sampaikan sendiri bila perlu. @endif
                Jejaknya tetap tercatat di log aktivitas.
            </p>
            <div class="mt-5 flex justify-end gap-2">
                <x-filament::button color="gray" type="button" x-on:click="open = false">Batal</x-filament::button>
                {{-- not red: red is reserved for lateness. Deleting is a decision, so it reads in ink. --}}
                <button type="button" wire:click="delete" wire:loading.attr="disabled" wire:target="delete"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-gray-950 px-3 py-2 text-sm font-semibold text-white transition-colors hover:bg-gray-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-950/40 disabled:opacity-60 dark:bg-white dark:text-gray-900 dark:hover:bg-gray-200">
                    <x-filament::icon icon="heroicon-m-trash" class="h-4 w-4" />Hapus acara
                </button>
            </div>
        </div>
    </div>
</x-filament-panels::page>
