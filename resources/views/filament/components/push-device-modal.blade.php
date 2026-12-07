@if (auth()->user()?->status === 'active' && ! auth()->user()->hasRole('client'))
    <div x-data="deviceNotifications(@js(route('push.device', absolute: false)))"
         x-on:open-modal.window="if ($event.detail.id === 'push-device') refresh()">
        <x-filament::modal id="push-device" icon="heroicon-o-bell" width="md" alignment="start">
            <x-slot name="heading">Notifikasi perangkat ini</x-slot>
            <x-slot name="description">Dapatkan pemberitahuan saat kertas kerja memerlukan tindakanmu.</x-slot>
            <div class="space-y-2" aria-live="polite" :aria-busy="busy">
                <p class="text-sm font-semibold text-gray-950 dark:text-white" x-text="busy ? 'Memproses…' : active ? 'Aktif di perangkat ini' : 'Belum aktif di perangkat ini'"></p>
                <p x-show="message" x-text="message" class="text-sm text-gray-600 dark:text-gray-400"></p>
                <p x-show="error" x-text="error" role="alert" class="text-sm text-danger-600 dark:text-danger-400"></p>
            </div>
            <x-slot name="footerActions">
                <x-filament::button x-show="ready || active" x-bind:disabled="busy" x-on:click="toggle()">
                    <span x-text="active ? 'Matikan notifikasi' : 'Aktifkan notifikasi'"></span>
                </x-filament::button>
                <x-filament::button x-show="error && !ready && !active" x-bind:disabled="busy" x-on:click="refresh()">Coba lagi</x-filament::button>
                <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'push-device' })">Tutup</x-filament::button>
            </x-slot>
        </x-filament::modal>
    </div>
@endif
