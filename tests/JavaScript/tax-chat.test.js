import {strict as assert} from 'node:assert'
import {readFileSync} from 'node:fs'
import {test} from 'node:test'
import {runInNewContext} from 'node:vm'
import {renderAnswer} from '../../resources/js/kisantra-markdown.js'

const script = readFileSync(new URL('../../resources/js/kisantra-chat.js', import.meta.url), 'utf8')
const scopes = {
    auto: {group:'Pencarian', label:'Otomatis'},
    general: {group:'Umum', label:'Umum'},
    all: {group:'Portofolio', label:'Semua proyek saya'},
    'client:10': {group:'Klien', client:10, label:'PT Contoh'},
    'project:1': {group:'Proyek', project:1, label:'SP2DK Contoh (Demo)', detail:'PT Contoh'},
    'project:2': {group:'Proyek', project:2, label:'Kasus A', detail:'PT Contoh'},
    'project:3': {group:'Proyek', project:3, label:'Kasus A', detail:'PT Lain'},
    'sheet:1:X': {group:'Kertas kerja', project:1, sheet:'X', label:'X-1'},
    'sheet:1:T': {group:'Kertas kerja', project:1, sheet:'T', label:'T-1'},
}

async function open(project = null) {
    let create
    const history = {replaceState() {}}
    const location = new URL('https://example.test/projects/1?lembar=X#kertas-kerja')
    const window = {history, Alpine:{data:(_, factory) => { create = factory }}}
    runInNewContext(script, {window, location, history, URL})
    const chat = create(42, project, 1)
    chat.$refs = {shell:{clientWidth:500}}
    chat.focus = () => {}
    chat.request = async () => ({scopes, history:[]})
    await chat.load()
    assert.equal(chat.error, '')
    chat.request = async () => { throw Error('Unexpected request') }
    chat.send = async (key, reviewed = false) => { chat.sent = {key, reviewed} }
    return chat
}

test('automatic questions go straight to server search without a source picker', async () => {
    for (const question of [
        'Apa itu SP2DK?', 'Berapa eksposur di X-1?', 'Periksa kasus A',
        'Bagaimana PT Contoh?', 'Ada berapa project sekarang?', 'Cek semua proyek',
    ]) {
        const chat = await open()
        chat.draft = question
        await chat.preview(true)
        assert.equal(chat.overlay, '')
        assert.deepEqual(chat.sent, {key:'auto', reviewed:false})
    }
})

test('manual no-project mode never activates search', async () => {
    const chat = await open()
    chat.choose('general')
    chat.review = true
    chat.draft = 'Berapa eksposur di SP2DK Contoh?'
    await chat.preview(true)
    assert.deepEqual(chat.sent, {key:'general', reviewed:false})
})

test('project panel follows the open sheet and keeps the old conversation separate on a switch', async () => {
    const chat = await open(1)
    assert.equal(chat.scope, 'sheet:1:X')
    chat.chat = {id:'example', scope:chat.scope}
    chat.turns = [{question:'Cek eksposur.'}]
    chat.draft = 'Periksa T-1'
    await chat.preview(true)
    assert.equal(chat.overlay, '')
    assert.equal(chat.sent.key, 'sheet:1:X')
    chat.choose('sheet:1:T')
    assert.equal(chat.turns.length, 0)
    assert.equal(chat.chat, null)
    assert.equal(chat.draft, 'Periksa T-1')
})

test('history starts closed on all screens and docks only when opened on a wide chat', async () => {
    const chat = await open()
    assert.equal(chat.historyVisible, false)
    chat.$nextTick = callback => callback()
    chat.$refs.historyButton = chat.$refs.historySearch = chat.$refs.back = {focus() {}}
    chat.$refs.shell.clientWidth = 1090
    chat.measure()
    assert.equal(chat.historyVisible, false)
    assert.equal(chat.historyOpen, false)
    chat.draft = 'Lanjutkan'
    chat.openHistory()
    assert.equal(chat.historyVisible, true)
    assert.equal(chat.historyOpen, false)
    chat.closeHistory()
    assert.equal(chat.historyVisible, false)
    chat.openHistory()
    assert.equal(chat.historyVisible, true)
    chat.chat = {id:'abc'}
    await chat.read('abc')
    assert.equal(chat.historyVisible, true)
    assert.equal(chat.draft, 'Lanjutkan')
    chat.$refs.shell.clientWidth = 390
    chat.measure()
    assert.equal(chat.historyVisible, false)
    chat.openHistory()
    assert.equal(chat.historyOpen, true)
    chat.$refs.shell.clientWidth = 1090
    chat.measure()
    assert.equal(chat.historyVisible, true)
    assert.equal(chat.historyOpen, false)
    const panel = await open(1)
    panel.$refs.shell.clientWidth = 1024
    panel.measure()
    assert.equal(panel.historyVisible, false)
})

test('history groups results by pin and date and searches titles, projects and clients separately from archives', async () => {
    const chat = await open()
    const row = {title:'Periksa bukti', scope:'project:1', updated:new Date().toISOString(), pinned:false, archived:false}
    chat.history = [row, {...row, scope:'project:2', pinned:true}, {...row, scope:'sheet:1:X'}, {...row, archived:true, title:'Catatan awal'}]
    chat.historyOpen = true
    chat.search = ' pt CONTOH '
    assert.equal(chat.historyGroups.map(group => group.title).join(','), 'Disematkan,Hari ini')
    assert.equal(chat.historyGroups[1].rows.length, 2)
    chat.search = 'sp2dk'
    assert.equal(chat.historyGroups.length, 1)
    assert.equal(chat.historyGroups[0].rows[0], row)
    chat.search = 'catatan'
    assert.equal(chat.historyGroups.length, 0)
    chat.historyTab = 'archive'
    assert.equal(chat.historyGroups[0].rows[0].title, 'Catatan awal')
})

test('sidebar filters keep the query and draft and never mix archived pins with active pins', async () => {
    const chat = await open()
    const row = {scope:'auto', updated:new Date().toISOString(), pinned:true, archived:false}
    chat.history = [
        {...row, title:'Bukti proyek'},
        {...row, title:'Proyek lain', pinned:false},
        {...row, title:'Proyek lama', archived:true},
        {...row, title:'SP2DK'},
    ]
    chat.historyOpen = true
    chat.$refs.historyList = {scrollTop:250}
    chat.search = 'proyek'
    chat.draft = 'Periksa lagi'
    chat.filterHistory('pinned')
    assert.equal(chat.$refs.historyList.scrollTop, 0)
    assert.equal(chat.historyGroups.length, 1)
    assert.equal(chat.historyGroups[0].title, 'Hari ini')
    assert.equal(chat.historyGroups[0].rows.map(c => c.title).join(), 'Bukti proyek')
    chat.filterHistory('archive')
    assert.equal(chat.historyGroups[0].rows.map(c => c.title).join(), 'Proyek lama')
    chat.filterHistory('active')
    assert.equal(chat.historyGroups.length, 2)
    assert.equal(chat.historyGroups[0].title, 'Disematkan')
    assert.equal(chat.draft, 'Periksa lagi')
    assert.equal(chat.search, 'proyek')
})

test('returning from history to the same chat preserves the draft and Escape closes one layer at a time', async () => {
    const chat = await open()
    const focus = []
    chat.$nextTick = callback => callback()
    chat.$refs.back = {focus:() => focus.push('back')}
    chat.$refs.historyButton = {focus:() => focus.push('history')}
    chat.chat = {id:'existing', archived:false}
    chat.turns = [{question:'Apa saja buktinya?'}]
    chat.draft = 'Cek kembali'
    chat.wide = true
    chat.openHistory()
    await chat.read('existing')
    assert.equal(chat.historyOpen, false)
    assert.deepEqual(focus, ['back', 'history'])
    chat.openHistory()
    chat.overlay = 'actions'
    const event = {preventDefault() {}}
    chat.escape(event)
    assert.equal(chat.overlay, '')
    assert.equal(chat.historyOpen, true)
    chat.escape(event)
    assert.equal(chat.historyOpen, false)
    assert.equal(chat.wide, true)
    chat.escape(event)
    assert.equal(chat.wide, false)
    assert.equal(chat.draft, 'Cek kembali')
    assert.equal(chat.turns.length, 1)
    assert.equal(chat.error, '')
})

test('optional review includes the actual question and stops until explicitly approved', async () => {
    const chat = await open()
    chat.review = true
    chat.draft = 'Berapa eksposur X-1 proyek 1?'
    chat.request = async (path, method, payload) => {
        assert.equal(path, 'preview')
        assert.equal(method, 'POST')
        assert.equal(payload.scope, 'auto')
        assert.equal(payload.question, chat.draft)
        return {sources:{S1:{}}, fingerprint:'reviewed', search:'sealed'}
    }
    await chat.preview(true)
    assert.equal(chat.overlay, 'confirm')
    assert.equal(chat.sent, undefined)
    assert.equal(chat.context.fingerprint, 'reviewed')
    assert.equal(chat.context.search, 'sealed')
})

test('Markdown headings, emphasis and lists work while streaming and when reopening a turn', async () => {
    const chat = await open()
    chat.renderMarkdown = renderAnswer
    const text = '### 1. Selisih Desember\nPeriksa **tanggal** dan *bukti*.\n\n- BAST\n- Surat jalan\n\n1. Cek\n2. Catat'
    for (const html of [chat.format(text), chat.format(text, {})]) {
        assert.match(html, /<h3>1\. Selisih Desember<\/h3>/)
        assert.match(html, /<strong>tanggal<\/strong> dan <em>bukti<\/em>/)
        assert.match(html, /<ul>\s*<li>BAST<\/li>\s*<li>Surat jalan<\/li>/)
        assert.match(html, /<ol>\s*<li>Cek<\/li>/)
        assert.doesNotMatch(html, /###|\*\*/)
    }
    assert.equal(chat.format(''), '')
    assert.match(chat.format('### Judul\n\n- **Bukti'), /<h3>Judul<\/h3>/)
})

test('tables scroll locally and quotation and code formatting stay distinct', () => {
    const html = renderAnswer([
        '> Catatan', '', '| Pos | Nilai |', '|---|---:|', '| A | Rp150.000.000 |',
        '', '~~~text', '### Judul dalam kode', '~~~',
    ].join('\n'))
    assert.match(html, /<blockquote>/)
    assert.match(html, /<div class="ka-table"[^>]*><table>/)
    assert.match(html, /<td style="text-align:right">Rp150\.000\.000<\/td>/)
    assert.match(html, /<pre><code class="language-text">### Judul dalam kode/)
})

test('only server references to local projects can generate links', () => {
    const html = renderAnswer('Hasil [S2] [S3] [S4] [S5] [S6]', {
        S2: {url:'/projects/5?lembar=X#kertas-kerja', label:'X-1 "aman"'},
        S3: {url:'https://example.test/', label:'Luar'},
        S4: {url:'/projects/5#ringkasan" onclick="test', label:'Tidak valid'},
        S5: {url:'/projects', label:'Semua proyek'},
    })
    assert.equal(html.match(/<a /g).length, 2)
    assert.match(html, /href="\/projects\/5\?lembar=X#kertas-kerja"/)
    assert.match(html, /title="X-1 &quot;aman&quot;"/)
    assert.match(html, /\[S3\] \[S4\]/)
    assert.match(html, /\[S6\]/)
    assert.doesNotMatch(html, /onclick|example\.test/)
})

test('model output cannot inject markup, load images or create clickable URLs', () => {
    const html = renderAnswer([
        '<img src="bad" onerror="alert(1)">', '<script>alert(1)</script>',
        '<div x-init="alert(1)">', '![gambar](https://example.test/image)',
        '[pranala](https://example.test)', '<https://example.test>', '[klik](javascript:alert(1))',
    ].join('\n'))
    assert.doesNotMatch(html, /<(?:img|script|div|a)\b/i)
    assert.match(html, /&lt;img/)
    assert.match(html, /&lt;script&gt;/)
})
