<div class="ka-scrim" x-cloak x-show="historyOpen" x-on:click="closeHistory()"></div>
<aside class="ka-history" x-show="historyVisible" x-cloak x-trap.noautofocus="historyOpen" aria-label="Riwayat percakapan">
    <div class="ka-history-head">
        <button type="button" x-ref="back" class="ka-icon" x-on:click="closeHistory()" title="Sembunyikan riwayat" aria-label="Sembunyikan riwayat">
            <svg x-show="docked" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                <rect x="2.75" y="4" width="18.5" height="16" rx="3"/><path d="M9 4v16"/>
            </svg>
            <x-heroicon-o-x-mark x-show="!docked"/>
        </button>
        <h2>Percakapan</h2>
        <button type="button" class="ka-btn ka-primary ka-new" x-on:click="reset()" x-bind:disabled="busy || !ready"
            title="Chat baru" aria-label="Chat baru"><x-heroicon-m-plus/> Baru</button>
    </div>
    <label class="ka-search">
        <x-heroicon-o-magnifying-glass/>
        <input type="search" x-model="search" x-ref="historySearch" x-on:input="$refs.historyList.scrollTop = 0"
            x-bind:placeholder="narrow ? 'Cari judul, proyek, klien' : 'Cari judul, proyek, atau klien'" aria-label="Cari percakapan" autocomplete="off">
    </label>
    <div class="ka-history-tabs" role="group" aria-label="Filter percakapan">
        <button type="button" x-on:click="filterHistory('active')" x-bind:aria-pressed="historyTab === 'active'">Aktif</button>
        <button type="button" x-on:click="filterHistory('pinned')" x-bind:aria-pressed="historyTab === 'pinned'">Disematkan</button>
        <button type="button" x-on:click="filterHistory('archive')" x-bind:aria-pressed="historyTab === 'archive'" aria-label="Arsip percakapan">Arsip</button>
    </div>
    <div class="ka-history-list" x-ref="historyList">
        <p class="ka-error" x-show="historyOpen && error" x-text="error" role="alert"></p>
        <template x-for="period in historyGroups" x-bind:key="period.title">
            <section class="ka-period">
                <h3><x-heroicon-s-star x-show="period.title === 'Disematkan'"/><span x-text="period.title"></span></h3>
                <template x-for="c in period.rows" x-bind:key="c.id">
                    <div class="ka-entry" x-bind:class="{'ka-current': chat?.id === c.id}">
                        <button type="button" class="ka-read" x-on:click="read(c.id)" x-bind:disabled="busy"
                            x-bind:aria-current="chat?.id === c.id ? 'true' : null"
                            x-bind:title="[c.title, scopes[c.scope]?.label, scopes[c.scope]?.detail].filter(Boolean).join(' · ')">
                            <span class="ka-kind" aria-hidden="true">
                                <x-heroicon-o-chat-bubble-left x-show="c.scope === 'auto'"/>
                                <x-heroicon-o-chat-bubble-left-right x-show="c.scope === 'general'"/>
                                <x-heroicon-o-square-2-stack x-show="c.scope === 'all'"/>
                                <x-heroicon-o-folder x-show="scopes[c.scope]?.project && !scopes[c.scope]?.sheet"/>
                                <x-heroicon-o-document-text x-show="scopes[c.scope]?.sheet"/>
                                <x-heroicon-o-building-office x-show="scopes[c.scope]?.client"/>
                            </span>
                            <span class="ka-subject" x-text="c.title"></span>
                            <span x-bind:class="['auto','general'].includes(c.scope) ? 'sr-only' : 'ka-origin'"
                                x-text="scopes[c.scope]?.label"></span>
                            <time x-bind:datetime="c.updated" x-bind:title="day(c.updated)" x-text="stamp(c.updated)"></time>
                        </button>
                        <button type="button" class="ka-icon ka-more" x-on:click="more(c)" x-bind:disabled="busy"
                            x-bind:aria-label="'Atur ' + c.title" title="Atur percakapan"><x-heroicon-m-ellipsis-horizontal/></button>
                    </div>
                </template>
            </section>
        </template>
        <p class="ka-muted ka-empty" role="status" x-show="ready && !historyGroups.length"
            x-text="search.trim() ? 'Tidak ada percakapan yang cocok.' : historyTab === 'archive' ? 'Belum ada percakapan yang diarsipkan.' : historyTab === 'pinned' ? 'Pilih Sematkan di menu tiga titik pada percakapan yang sering Anda buka.' : 'Percakapan tersimpan di sini setelah jawaban pertama.'"></p>
    </div>
</aside>
