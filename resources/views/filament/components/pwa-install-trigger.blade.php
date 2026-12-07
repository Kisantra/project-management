<button type="button" x-data x-cloak x-show="!$store.pwaInstall.installed"
        x-on:click="$store.pwaInstall.message = ''; $dispatch('open-modal', { id: 'pwa-install-guide' })"
        aria-haspopup="dialog" @class(['kis-install-entry', 'kis-install-entry--profile' => $inProfile ?? false])>
    <span class="kis-install-entry__icon"><x-heroicon-o-device-phone-mobile aria-hidden="true" /></span>
    <span class="kis-install-entry__text">
        <strong>Pasang di ponsel</strong>
        <span>Android dan iPhone</span>
    </span>
    <x-heroicon-m-chevron-right class="kis-install-entry__arrow" aria-hidden="true" />
</button>
