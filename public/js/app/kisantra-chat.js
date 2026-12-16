(() => {
    const byDate = (a, b) => b.updated.localeCompare(a.updated)
    const byPinAndDate = (a, b) => Number(b.pinned) - Number(a.pinned) || byDate(a, b)

    function kisTaxChat(workspace, project, user) {
        const preference = 'kisantra:review:' + workspace + ':' + user
        return {
            project, scopes: {}, history: [], chat: null, turns: [], scope: 'auto',
            ready: false, busy: false, controller: null, search: '', historyTab: 'active',
            historyOpen: false, docked: false, collapsed: true, narrow: false,
            overlay: '', filter: '', group: '', selected: null, newTitle: '', draft: '', error: '',
            context: null, review: false, pending: '', partial: '', unfinished: false, copied: null,
            attached: [], fileIds: [], fileFilter: '', fileError: '', fileApproval: false, fileQuestion: '', fileProject: false,
            wide: false, stick: true, resize: null, renderMarkdown: null, copyAnswer: null, partialSources: null,
            init() {
                try { this.review = localStorage.getItem(preference) === 'true' } catch {}
                this.$watch('review', value => {
                    try { localStorage.setItem(preference, String(value)) } catch {}
                })
                this.resize = new ResizeObserver(() => this.measure())
                this.resize.observe(this.$refs.shell)
                this.measure()
                if (!project) this.load()
            },
            measure() {
                const width = this.$refs.shell.clientWidth
                if (!width) return
                this.narrow = width < 640
                this.docked = !project && width >= 920
                if (this.docked && this.historyOpen) {
                    this.historyOpen = this.collapsed = false
                }
            },
            destroy() {
                this.controller?.abort()
                this.resize?.disconnect()
            },
            async request(path, method = 'GET', body = null, signal = undefined) {
                const response = await fetch('/tax-chat/' + path, {
                    method, signal, credentials: 'same-origin', cache: 'no-store',
                    headers: {
                        'Accept': 'application/json', 'Content-Type': 'application/json',
                        'X-Chat-Workspace': workspace, 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: body ? JSON.stringify(body) : null,
                })
                if (!response.ok || response.redirected) {
                    const info = await response.json().catch(() => ({}))
                    const errors = {
                        401: 'Masuk kembali untuk melanjutkan.',
                        403: 'Akses ke percakapan atau sumber ini tidak tersedia.',
                        404: 'Percakapan sudah dihapus atau tidak bisa diakses.',
                        409: 'Percakapan, workspace, atau data berubah. Muat ulang sebelum melanjutkan.',
                        419: 'Sesi berakhir. Muat ulang halaman.',
                        422: Object.values(info.errors || {}).flat()[0] || 'Periksa isian Anda.',
                        429: 'Terlalu banyak permintaan. Coba lagi dalam satu menit.',
                        503: 'Pencarian otomatis belum tersedia. Coba lagi atau pilih sumber secara manual.',
                    }
                    throw new Error(errors[response.status] || 'Kisantra AI belum dapat dihubungi. Coba lagi.')
                }
                return path === 'stream' ? response : response.json()
            },
            async launch() {
                this.$refs.drawer.showModal()
                if (!this.ready) await this.load()
                else if (!this.historyOpen && !this.chat && !this.draft && !this.busy) this.reset(this.projectScope())
            },
            projectScope() {
                const paper = new URL(location.href).searchParams.get('lembar')
                const key = 'sheet:' + project + ':' + paper
                return location.hash === '#kertas-kerja' && this.scopes[key] ? key : 'project:' + project
            },
            async load() {
                this.busy = true
                this.error = ''
                try {
                    const url = this.$refs.shell.dataset?.markdownUrl
                    const [data, renderer] = await Promise.all([
                        this.request('sessions'),
                        url ? import(url).catch(() => null) : null,
                    ])
                    this.renderMarkdown = renderer?.renderAnswer
                    this.copyAnswer = renderer?.copyAnswer
                    this.scopes = data.scopes
                    this.history = data.history
                    const params = new URL(location.href).searchParams
                    const scope = project ? this.projectScope() : params.get('konteks') || 'auto'
                    this.ready = true
                    this.measure()
                    const id = !project && params.get('obrolan')
                    if (id) await this.read(id)
                    else if (this.scopes[scope]) this.reset(scope)
                    else this.error = 'Konteks ini tidak tersedia. Pilih konteks lain.'
                } catch (e) { this.error = e.message }
                finally { this.busy = false }
            },
            syncUrl() {
                if (project) return
                const url = new URL(location.href)
                url.searchParams.delete('obrolan')
                url.searchParams.delete('konteks')
                if (this.chat) url.searchParams.set('obrolan', this.chat.id)
                else if (this.scope !== 'auto') url.searchParams.set('konteks', this.scope)
                window.history.replaceState(history.state, '', url)
            },
            get historyVisible() { return this.docked ? !this.collapsed : this.historyOpen },
            openHistory() {
                if (this.docked) this.collapsed = false
                else this.historyOpen = true
                this.$nextTick(() => {
                    if (!this.narrow) this.$refs.historySearch.focus()
                    else this.$refs.back.focus()
                })
            },
            closeHistory() {
                const button = this.$refs.historyButton
                if (this.docked) this.collapsed = true
                this.historyOpen = false
                this.$nextTick(() => button.focus())
            },
            filterHistory(tab) {
                this.historyTab = tab
                this.$refs.historyList.scrollTop = 0
            },
            escape(event) {
                if (this.overlay) this.overlay = ''
                else if (this.historyOpen) this.closeHistory()
                else if (this.wide) this.wide = false
                else return
                event.preventDefault()
            },
            get historyGroups() {
                if (!this.historyVisible) return []
                const query = this.search.toLowerCase().trim()
                const groups = new Map()
                const today = new Date()
                today.setHours(0, 0, 0, 0)
                const yesterday = new Date(today)
                yesterday.setDate(today.getDate() - 1)
                const rows = this.history.filter(c => {
                    if (c.archived !== (this.historyTab === 'archive')) return false
                    if (this.historyTab === 'pinned' && !c.pinned) return false
                    if (!query) return true
                    const source = this.scopes[c.scope]
                    const client = source?.sheet && this.scopes['project:' + source.project]?.detail
                    return [c.title, source?.label, source?.detail, client]
                        .join(' ').toLowerCase().includes(query)
                }).sort(this.historyTab === 'active' ? byPinAndDate : byDate)
                for (const chat of rows) {
                    const date = new Date(chat.updated)
                    const title = this.historyTab === 'active' && chat.pinned ? 'Disematkan' : date >= today ? 'Hari ini' :
                        date >= yesterday ? 'Kemarin' : date.toLocaleDateString('id-ID', {month:'long',year:'numeric'})
                    if (!groups.has(title)) groups.set(title, [])
                    groups.get(title).push(chat)
                }
                return Array.from(groups, ([title, rows]) => ({title, rows}))
            },
            stamp(iso) {
                const date = new Date(iso)
                return date.toDateString() === new Date().toDateString() ?
                    date.toLocaleTimeString('id-ID', {hour:'2-digit',minute:'2-digit'}) :
                    date.toLocaleDateString('id-ID', {day:'numeric',month:'short'})
            },
            get choices() {
                const q = this.filter.trim().toLowerCase()
                return Object.entries(this.scopes)
                    .filter(([,s]) => (!this.group || this.group === s.group) && [s.label, s.detail, s.group].join(' ').toLowerCase().includes(q))
                    .sort(([,a],[,b]) => Number(b.project === project) - Number(a.project === project))
            },
            get label() {
                return this.scope === 'general' ? 'Tanpa data proyek' : this.scopes[this.scope]?.label
            },
            get examples() {
                const sheet = this.scopes[this.scope]?.sheet
                if (sheet === 'X') return [
                    'Berapa total eksposur dari risiko yang sudah dinilai?',
                    'Poin mana yang nilai pokok atau sanksinya belum lengkap?',
                    'Risiko mana yang perlu saya periksa lebih dulu? Jelaskan alasannya.',
                ]
                if (sheet) return [
                    'Ringkas isi lembar ini dengan bahasa sederhana.',
                    'Data apa yang masih kosong atau perlu dikonfirmasi?',
                    'Apa langkah berikutnya berdasarkan temuan di lembar ini?',
                ]
                if (this.scope === 'all' || this.scopes[this.scope]?.client) return [
                    'Berapa jumlah proyek per status?',
                    'Proyek mana yang tenggatnya paling dekat?',
                    'Bandingkan eksposur antar proyek. Tandai data risiko yang belum lengkap.',
                ]
                if (this.scope === 'auto') return [
                    'Berapa jumlah proyek yang masih aktif?',
                    'Proyek mana yang tenggatnya paling dekat?',
                    'Bandingkan eksposur proyek yang sudah memiliki penilaian risiko.',
                ]
                if (this.scope === 'general') return [
                    'Apa yang perlu saya periksa sebelum menanggapi SP2DK?',
                    'Jelaskan perbedaan DPP dan pokok pajak dengan contoh.',
                    'Bagaimana cara menyiapkan daftar bukti untuk rekonsiliasi?',
                ]
                return [
                    'Apa yang perlu saya periksa sebelum menanggapi SP2DK?',
                    'Bukti apa yang masih kurang untuk mendukung tanggapan?',
                    'Berapa total eksposur di X-1 dan apa risiko terbesarnya?',
                ]
            },
            get active() { return this.turns.length > 0 || !!this.pending },
            reset(scope = project && this.scopes[this.projectScope()] ? this.projectScope() : 'auto') {
                this.scope = scope
                this.turns = []
                this.chat = this.context = null
                this.attached = this.fileIds = []
                this.fileApproval = this.fileProject = false
                this.partialSources = null
                this.overlay = this.pending = this.partial = this.draft = this.error = ''
                this.unfinished = false
                this.historyTab = 'active'
                this.stick = true
                this.historyOpen = false
                this.search = ''
                this.syncUrl()
                this.focus()
            },
            focus() {
                const input = this.$refs.input
                this.$nextTick(() => {
                    this.autosize(input)
                    if (!this.narrow && !this.historyOpen && !this.chat?.archived) input?.focus({preventScroll:true})
                })
            },
            async read(id) {
                if (this.chat?.id === id) {
                    if (this.historyOpen) this.closeHistory()
                    else this.focus()
                    return
                }
                this.busy = true
                try {
                    const result = await this.request('sessions/' + id)
                    // The narrow history drawer unmounts its rows when a chat opens.
                    const list = this.$refs.list
                    const search = this.search
                    const tab = this.historyTab
                    this.reset(result.chat.scope)
                    this.search = search
                    this.chat = result.chat
                    if (result.chat.archived) this.historyTab = 'archive'
                    else if (tab === 'pinned' && result.chat.pinned) this.historyTab = 'pinned'
                    this.turns = result.turns
                    this.syncUrl()
                    this.$nextTick(() => requestAnimationFrame(() => {
                        const question = list.querySelectorAll('[data-saved] .ka-question')[result.turns.length - 1]
                        if (!question) return
                        const scroller = this.scrollContainer(list)
                        scroller.scrollTop += question.getBoundingClientRect().top - scroller.getBoundingClientRect().top - 16
                    }))
                } catch (e) { this.error = e.message }
                finally { this.busy = false }
            },
            pickContext(group = '', forFiles = false) {
                this.fileProject = forFiles
                this.group = group
                this.filter = ''
                this.overlay = 'scope'
                this.$nextTick(() => this.$refs.filter.focus())
            },
            choose(key) {
                const browse = this.fileProject
                if (key !== this.scope) {
                    const draft = this.draft
                    this.reset(key)
                    this.draft = draft
                }
                this.overlay = ''
                if (browse) return this.preview(false, true)
                this.focus()
            },
            more(c) {
                this.selected = c
                this.newTitle = c.title
                this.overlay = 'actions'
            },
            async update(changes) {
                const id = this.selected.id
                this.busy = true
                try {
                    const data = await this.request('sessions/' + id, changes ? 'PATCH' : 'DELETE', changes)
                    this.history = this.history.filter(h => h.id !== id)
                    if (changes) this.history.unshift(data)
                    if (id === this.chat?.id) {
                        if (!changes || changes.archived) {
                            const { historyOpen, historyTab, search } = this
                            this.reset()
                            this.historyOpen = historyOpen
                            this.historyTab = historyTab
                            this.search = search
                        } else this.chat = data
                    }
                    if (changes?.archived === false) this.filterHistory('active')
                } catch(e) { this.error = e.message }
                finally { this.overlay = ''; this.busy = false }
            },
            get visibleFiles() {
                const query = this.fileFilter.trim().toLowerCase()
                return (this.context?.catalog?.files || []).filter(file =>
                    (file.name + ' ' + file.source).toLowerCase().includes(query))
            },
            async preview(submit = false, browse = false) {
                if (this.busy || !this.ready || (submit && (!this.draft.trim() || this.chat?.archived))) return
                const key = this.scope
                const question = this.draft.trim()
                if (browse && !this.scopes[key]?.project && (key !== 'auto' || !question)) {
                    return this.pickContext('Proyek', true)
                }
                if (key === 'auto' && !this.draft.trim()) return
                const explicit = /\b(?:berkas|file|lampiran|pdf|xlsx|excel|csv|jpg|jpeg|png|scan|pindai|unggahan)\b/i.test(question)
                const suggest = key !== 'general' && (explicit || /\b(?:progres|progress|kemajuan|dokumen|bukti|surat|jurnal|lampirkan|mutasi|invoice|faktur|neraca|kontrak|jelasin|rincikan)\b/i.test(question))
                const ids = this.attached.map(file => file.id)
                if (submit && (key === 'general' || (!this.review && !suggest && !ids.length))) return this.send(key)
                this.busy = true
                this.error = this.fileError = this.fileFilter = ''
                this.fileApproval = false
                this.fileQuestion = question
                try {
                    this.context = await this.request('preview', 'POST', {
                        scope:key, question, conversation:this.chat?.id || null,
                        include_documents:browse || suggest || !!ids.length,
                        documents:submit && ids.length ? ids : undefined,
                    })
                    this.fileIds = ids
                    if (this.context.attachments?.length) this.overlay = 'confirm'
                    else if (browse || (submit && suggest && (this.context.catalog?.files.length || explicit))) this.overlay = 'documents'
                    else if (submit && (!this.review || !Object.keys(this.context.sources).length)) await this.send(key, true)
                    else this.overlay = submit ? 'confirm' : 'sources'
                } catch(e) { this.error = e.message }
                finally { this.busy = false }
            },
            async reviewFiles(without = false) {
                if (this.busy) return
                const ids = without ? [] : this.fileIds
                this.fileError = ''
                this.fileApproval = false
                if (!this.fileQuestion) {
                    this.attached = this.context.catalog.files.filter(file => ids.includes(file.id))
                    this.overlay = ''
                    this.focus()
                    return
                }
                this.busy = true
                try {
                    if (ids.length || this.context.attachments?.length) {
                        this.context = await this.request('preview', 'POST', {
                            scope:this.scope, question:this.fileQuestion, conversation:this.chat?.id || null,
                            search:this.context.search || undefined, include_documents:true,
                            documents:ids.length ? ids : undefined,
                        })
                    }
                    this.fileIds = ids
                    this.attached = this.context.attachments || []
                    this.overlay = 'confirm'
                } catch (e) { this.fileError = e.message }
                finally { this.busy = false }
            },
            async send(key, reviewed = false) {
                if (!this.draft.trim() || this.controller || (reviewed && !this.context)) return
                const files = reviewed && this.context.attachments
                if (files?.length && (!this.fileApproval || this.draft.trim() !== this.fileQuestion)) return
                const delivery = reviewed
                    ? {delivery:'review', confirmed:true, fingerprint:this.context.fingerprint, search:this.context.search || undefined}
                    : {delivery:'direct'}
                if (files?.length) {
                    delivery.documents = files.map(file => file.id)
                    delivery.documents_confirmed = true
                }
                this.fileApproval = false
                this.overlay = this.error = this.partial = ''
                this.partialSources = null
                this.busy = this.stick = true
                this.unfinished = false
                this.pending = this.draft.trim()
                this.controller = new AbortController()
                this.draft = ''
                this.$nextTick(() => this.autosize())
                this.scroll()
                let received = '', lastPaint = 0
                try {
                    const response = await this.request('stream', 'POST', {
                        conversation: this.chat?.id || null, version: this.chat?.version || 0,
                        question: this.pending, ...(!this.chat ? {scope:key} : {}), ...delivery,
                    }, this.controller.signal)
                    const reader = response.body.getReader()
                    const decoder = new TextDecoder()
                    let buffer = ''
                    while (true) {
                        const {done, value} = await reader.read()
                        if (done) break
                        buffer += decoder.decode(value, {stream:true})
                        const lines = buffer.split('\n')
                        buffer = lines.pop()
                        for (const line of lines) {
                            if (!line.trim()) continue
                            const event = JSON.parse(line)
                            if (event.type === 'start') this.partialSources = event.sources
                            if (event.type === 'error') throw new Error('Jawaban belum selesai. Periksa koneksi atau muat ulang percakapan.')
                            if (event.type === 'delta') {
                                received += event.text
                                // Batch tokens so the entire Markdown tree isn't rebuilt for every token.
                                const now = performance.now()
                                if (!this.partial || now - lastPaint >= 50) {
                                    this.partial = received
                                    lastPaint = now
                                    this.scroll()
                                }
                            }
                            if (event.type === 'done') {
                                this.chat = event.chat
                                this.scope = event.chat.scope
                                this.context = null
                                this.attached = this.fileIds = []
                                this.turns.push(event.turn)
                                this.history = [event.chat, ...this.history.filter(h => h.id !== event.chat.id)]
                                if (this.historyTab === 'archive' || !event.chat.pinned) this.historyTab = 'active'
                                this.partial = this.pending = ''
                                this.partialSources = null
                                this.syncUrl()
                                this.scroll()
                                return
                            }
                        }
                    }
                    throw new Error('Koneksi terputus sebelum jawaban selesai.')
                } catch (e) {
                    this.partial = received
                    this.unfinished = true
                    this.draft = this.pending
                    this.error = e.name === 'AbortError' ? 'Jawaban dihentikan.' : e.message
                    if (!this.partial) this.pending = ''
                    this.scroll()
                } finally {
                    this.controller = null
                    this.busy = false
                    this.focus()
                }
            },
            autosize(el = this.$refs.input) {
                if (!el) return
                el.style.height = 'auto'
                if (el.value) el.style.height = Math.min(el.scrollHeight, 158) + 'px'
            },
            scrollContainer(list) {
                // On short screens the input and the thread scroll together.
                return getComputedStyle(list).overflowY === 'visible' ? list.parentElement : list
            },
            scroll() {
                if (this.stick) this.$nextTick(() => requestAnimationFrame(() => {
                    const list = this.$refs.list
                    if (!list) return
                    const scroller = this.scrollContainer(list)
                    scroller.scrollTop = scroller.scrollHeight
                }))
            },
            async copy(turn) {
                try {
                    await navigator.clipboard.writeText(this.copyAnswer?.(turn.answer, turn.sources) ?? turn.answer)
                    this.copied = turn.id
                    setTimeout(() => { this.copied = null }, 1600)
                } catch { this.error = 'Tidak dapat menyalin otomatis. Pilih teks jawaban untuk menyalinnya.' }
            },
            fill(text) {
                this.draft = text
                this.$nextTick(() => { this.autosize(); this.$refs.input.focus() })
            },
            fields(data) {
                const titles = {
                    title:'Judul', number:'Poin', djp_question:'Pertanyaan DJP', amount_type:'Jenis nilai',
                    disputed_amount:'Dipersoalkan', accepted_amount:'Diakui', denied_amount:'Ditolak', accepted:'Diakui', disputed:'Dipersoalkan',
                    facts:'Fakta', assumptions:'Asumsi', client_needs:'Kebutuhan data', preliminary_conclusion:'Simpulan sementara',
                    exposure:'Eksposur', potential_principal:'Potensi pokok', potential_penalty:'Potensi sanksi',
                    risk_count:'Jumlah risiko', assessed_risks:'Risiko terhitung', survival_chance:'Peluang bertahan',
                    recommendation:'Rekomendasi', stance:'Sikap', argument:'Argumentasi', needs_confirmation:'Perlu konfirmasi',
                    index_code:'Indeks', origin:'Asal', proves:'Keterangan bukti', pages:'Halaman', has_file:'Berkas tertaut',
                    percent:'Persentase', name:'Nama', is_required:'Wajib', received_at:'Diterima', receipt:'Penerimaan',
                    required_open:'Permintaan wajib terbuka', complete:'Lengkap', compared:'Dibandingkan', open:'Belum tuntas',
                    month:'Bulan', label:'Pos', difference:'Selisih', remaining:'Sisa', state:'Status', amount_a:'Nilai A', amount_b:'Nilai B',
                    tax_period:'Masa pajak', principal:'Pokok', interest:'Bunga', months:'Jumlah bulan',
                }
                const money = ['exposure','potential_principal','potential_penalty','disputed_amount','accepted_amount','denied_amount','accepted','disputed','amount_a','amount_b','principal','interest']
                const rows = []
                const append = (object, parent = '') => {
                    Object.entries(object).forEach(([key, value], index) => {
                        const label = Array.isArray(object) ? parent + ' ' + (index + 1) :
                            titles[key] || key.replaceAll('_', ' ').replace(/^./, char => char.toUpperCase())
                        if (value && typeof value === 'object') {
                            if (!Object.keys(value).length) rows.push({label, text:'Belum ada'})
                            else if (key === 'poin_terkait') rows.push({label, text:value.join(', ')})
                            else {
                                if (key !== 'data' && !Array.isArray(value)) rows.push({label, group:true})
                                append(value, label)
                            }
                        } else {
                            let text = value ?? 'Belum diisi'
                            if (typeof value === 'boolean') text = value ? 'Ya' : 'Tidak'
                            if (money.includes(key) && /^-?\d+(\.\d+)?$/.test(value)) {
                                const [whole, fraction] = String(value).split('.')
                                text = 'Rp' + whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (Number(fraction) ? ',' + fraction : '')
                            }
                            rows.push({label, text})
                        }
                    })
                }
                append(data)
                return rows
            },
            day(iso) {
                return new Date(iso).toLocaleDateString('id-ID', {
                    day:'numeric', month:'short', year:'numeric', timeZone:this.$refs.shell.dataset?.timezone,
                })
            },
            format(value, sources) {
                if (!value) return ''
                if (this.renderMarkdown) return this.renderMarkdown(value, sources)
                // Keep answers readable if the optional asset fails to load.
                const el = document.createElement('span')
                el.textContent = value
                return el.innerHTML.replace(/\n/g, '<br>')
            },
        }
    }
    const register = () => window.Alpine.data('kisTaxChat', kisTaxChat)
    if (window.Alpine) register()
    else document.addEventListener('alpine:init', register, {once: true})
})()
