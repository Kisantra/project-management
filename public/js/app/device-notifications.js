(() => {
    // Let the worker finish unsubscribing even as the logout form navigates away.
    document.addEventListener('submit', event => {
        if (!(event.target instanceof HTMLFormElement) || event.target.method.toLowerCase() !== 'post') return
        const action = new URL(event.target.action)
        if (action.origin === location.origin && ['/logout', '/klien/logout'].includes(action.pathname)) {
            navigator.serviceWorker?.controller?.postMessage('kis-device-logout')
        }
    }, true)

    const register = () => Alpine.data('deviceNotifications', url => ({
        busy: false, active: false, ready: false, message: '', key: '', error: '',
        async request(method, data) {
            const response = await fetch(url, {
                method, credentials: 'same-origin', cache: 'no-store',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: data ? JSON.stringify(data) : undefined,
            })
            if (!response.ok) {
                if ([401, 419].includes(response.status)) throw new Error('Sesi berakhir. Masuk kembali untuk mengubah pengaturan.')
                throw new Error('Pengaturan belum tersimpan. Periksa koneksi dan coba lagi.')
            }
            return response.json()
        },
        async refresh() {
            if (this.busy) return
            this.busy = true
            this.ready = this.active = false
            this.message = this.error = ''
            try {
                const ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
                if (ios && !navigator.standalone && !matchMedia('(display-mode: standalone)').matches) {
                    this.message = 'Buka menu Bagikan, pilih Tambah ke Layar Utama, lalu buka Kisantra dari ikon tersebut.'
                    return
                }
                if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                    this.message = 'Web Push belum tersedia di browser ini. Gunakan browser yang mendukung melalui HTTPS.'
                    return
                }
                const state = await this.request('GET')
                this.key = state.publicKey
                this.active = Boolean(state.endpoint)
                if (!this.key) {
                    this.message = 'Administrator belum menyiapkan pengiriman notifikasi.'
                    return
                }
                if (this.active) {
                    const registration = await navigator.serviceWorker.getRegistration('/')
                    const local = await registration?.pushManager.getSubscription()
                    if (state.endpoint !== local?.endpoint || Notification.permission !== 'granted') {
                        await this.request('DELETE')
                        this.active = false
                    }
                }
                if (Notification.permission === 'denied') {
                    this.message = 'Izinkan notifikasi Kisantra melalui pengaturan browser atau perangkat.'
                    return
                }
                this.ready = true
            } catch (error) {
                this.error = error instanceof DOMException ? 'Status perangkat belum dapat diperiksa. Coba lagi.' : error.message
            } finally {
                this.busy = false
            }
        },
        async toggle() {
            if (this.busy) return
            this.busy = true
            this.error = ''
            try {
                if (this.active) {
                    await this.request('DELETE')
                    this.active = false
                    const registration = await navigator.serviceWorker.getRegistration('/')
                    await (await registration?.pushManager.getSubscription())?.unsubscribe()
                    return
                }
                // Ask on the tap itself. iOS requires a direct user gesture.
                const permission = await Notification.requestPermission()
                if (permission !== 'granted') {
                    this.message = permission === 'denied' ? 'Izinkan notifikasi melalui pengaturan perangkat.' : 'Izin belum diberikan.'
                    this.ready = permission !== 'denied'
                    return
                }
                const registration = await window.kisantraPushWorker
                if (!registration) throw new Error('Pemasangan Kisantra belum selesai. Muat ulang halaman dan coba lagi.')
                if (!registration.active) {
                    const worker = registration.installing || registration.waiting
                    await new Promise((resolve, reject) => {
                        const timer = setTimeout(() => finish(false), 15000)
                        function finish(ok) {
                            clearTimeout(timer)
                            worker?.removeEventListener('statechange', check)
                            ok ? resolve() : reject(new Error('Pemasangan Kisantra belum selesai. Coba lagi.'))
                        }
                        function check() {
                            if (worker?.state === 'activated') finish(true)
                            if (!worker || worker.state === 'redundant') finish(false)
                        }
                        worker?.addEventListener('statechange', check)
                        check()
                    })
                }
                const previous = await registration.pushManager.getSubscription()
                if (previous) await previous.unsubscribe()
                const raw = atob(this.key.replace(/-/g, '+').replace(/_/g, '/'))
                const applicationServerKey = Uint8Array.from(raw, char => char.charCodeAt(0))
                let timeout
                const subscription = await Promise.race([
                    registration.pushManager.subscribe({userVisibleOnly: true, applicationServerKey}),
                    new Promise((_, reject) => {
                        timeout = setTimeout(() => reject(new Error('Layanan notifikasi belum merespons. Silakan coba lagi.')), 30000)
                    }),
                ]).finally(() => clearTimeout(timeout))
                await this.request('PUT', subscription.toJSON())
                this.active = true
                this.message = ''
            } catch (error) {
                this.error = error instanceof DOMException
                    ? 'Browser belum dapat mendaftarkan perangkat. Periksa izin notifikasi dan koneksi, lalu coba lagi.'
                    : error.message
            } finally {
                this.busy = false
            }
        },
    }))
    if (window.Alpine) register()
    document.addEventListener('alpine:init', register)
})()
