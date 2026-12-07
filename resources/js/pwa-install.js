(() => {
    const standalone = window.matchMedia('(display-mode: standalone)')
    const isAndroid = /Android/i.test(navigator.userAgent)
    const isAppleMobile = /iPad|iPhone|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
    let installed = standalone.matches || navigator.standalone === true
    // Browser events must keep their native receiver when prompt() is called.
    let deferredPrompt = null
    const store = () => window.Alpine?.store('pwaInstall')

    window.addEventListener('beforeinstallprompt', (event) => {
        if (!isAndroid || installed || !document.querySelector('.kis-install-entry')) return
        event.preventDefault()
        deferredPrompt = event
        if (store()) store().canPrompt = true
    })

    function markInstalled() {
        installed = true
        deferredPrompt = null
        if (store()) Object.assign(store(), {
            installed: true,
            canPrompt: false,
            message: 'Kisantra sudah terpasang. Buka dari ikon di layar utama.',
        })
    }

    window.addEventListener('appinstalled', markInstalled)
    standalone.addEventListener?.('change', (event) => {
        if (event.matches) markInstalled()
    })

    function register() {
        if (store()) return
        window.Alpine.store('pwaInstall', {
            platform: isAppleMobile ? 'ios' : 'android',
            installed,
            canPrompt: Boolean(deferredPrompt),
            message: '',
            async install() {
                const prompt = deferredPrompt
                if (!prompt) return
                deferredPrompt = null
                this.canPrompt = false
                try {
                    await prompt.prompt()
                    const { outcome } = await prompt.userChoice
                    if (!this.installed) this.message = outcome === 'accepted'
                        ? 'Permintaan pemasangan sudah dikirim ke perangkat.'
                        : 'Pemasangan dibatalkan. Kamu bisa memasang lewat menu Chrome kapan saja.'
                } catch {
                    this.message = 'Gunakan langkah di atas untuk memasang lewat menu Chrome.'
                }
            },
        })
    }

    if (window.Alpine) register()
    document.addEventListener('alpine:init', register)
})()
