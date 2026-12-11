<x-filament-panels::page class="daily-desk dt-worklist">
    <div class="dt-dashboard" x-data x-init="if (matchMedia('(max-width: 1023px)').matches) $store.sidebar.close()">
        <header class="dt-work-heading">
            <div class="dt-work-title">
                <span class="dt-work-mark" aria-hidden="true"><x-heroicon-o-clipboard-document-check /></span>
                <div>
                    <h1>Tugas harian</h1>
                    <p><span>{{ auth()->user()->sidebarWorkspaceLabel() }}</span><span>{{ today()->locale('id')->translatedFormat('l, j F Y') }}</span></p>
                </div>
            </div>
            <x-filament-actions::actions :actions="$this->getCachedHeaderActions()" />
        </header>
        <livewire:daily-task.components.daily-task-list-component />
    </div>
</x-filament-panels::page>
