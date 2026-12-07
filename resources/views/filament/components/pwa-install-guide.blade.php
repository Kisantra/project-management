<x-filament::modal id="pwa-install-guide" aria-labelledby="kis-install-heading" width="md">
    <x-slot name="header">
        <div class="kis-install-heading">
            <img src="{{ asset('images/pwa/project-blue/icon-192.png') }}" width="48" height="48" alt=""
                 x-bind:src="document.querySelector($store.pwaInstall.platform === 'ios' ? 'link[rel=apple-touch-icon]' : '#kis-pwa-icon')?.href || $el.src">
            <div>
                <h2 id="kis-install-heading">Pasang Project di ponsel</h2>
                <p>Buka langsung dari layar utama.</p>
            </div>
        </div>
    </x-slot>

    <div x-show="!$store.pwaInstall.installed">
        <fieldset class="kis-install-platform">
            <legend class="sr-only">Pilih perangkat</legend>
            @foreach (['android' => 'Android', 'ios' => 'iPhone / iPad'] as $platform => $label)
                <label>
                    <input class="sr-only" type="radio" name="kis-install-platform" value="{{ $platform }}" x-model="$store.pwaInstall.platform">
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </fieldset>
        <ol x-show="$store.pwaInstall.platform === 'android'" class="kis-install-steps" aria-label="Langkah di Android">
            <li>
                <strong>Buka Project di Chrome</strong>
                <p>Di ponsel, ketuk menu tiga titik di kanan atas Chrome.</p>
            </li>
            <li>
                <strong>Tambahkan ke layar utama</strong>
                <p>Pilih <b>Tambahkan ke layar utama</b> atau <b>Instal aplikasi</b>, lalu ikuti petunjuk Chrome.</p>
            </li>
        </ol>
        <ol x-cloak x-show="$store.pwaInstall.platform === 'ios'" class="kis-install-steps" aria-label="Langkah di iPhone dan iPad">
            <li>
                <strong>Buka Project di Safari</strong>
                <p>Ketuk ikon <b>Bagikan</b> (kotak dengan panah ke atas). Pada sebagian tampilan, ikon ini ada di menu tiga titik.</p>
            </li>
            <li>
                <strong>Pilih Tambah ke Layar Utama</strong>
                <p>Aktifkan <b>Buka sebagai App</b> jika tersedia, lalu ketuk <b>Tambah</b>.</p>
            </li>
        </ol>
    </div>
    <p x-cloak x-show="$store.pwaInstall.message" x-text="$store.pwaInstall.message" role="status" class="kis-install-message"></p>

    <x-slot name="footer">
        <div class="kis-install-actions">
            <button type="button" class="kis-btn kis-btn--outline" x-on:click="$dispatch('close-modal', { id: 'pwa-install-guide' })">Tutup</button>
            <button type="button" class="kis-btn kis-btn--primary" x-cloak
                    x-show="$store.pwaInstall.canPrompt && $store.pwaInstall.platform === 'android'"
                    x-on:click="$store.pwaInstall.install()">
                <x-heroicon-o-arrow-down-tray class="h-4 w-4" aria-hidden="true" /> Pasang aplikasi
            </button>
        </div>
    </x-slot>
</x-filament::modal>
