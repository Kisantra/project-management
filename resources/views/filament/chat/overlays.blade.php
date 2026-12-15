<div class="ka-shade ka-cover" x-show="overlay" x-cloak x-on:click.self="overlay = ''" x-trap="overlay !== ''">
    <section role="dialog" aria-modal="true" aria-label="Pengaturan percakapan" class="ka-popup">
        <div class="ka-row">
            <h2 x-text="({scope:'Pilih konteks',confirm:'Periksa sebelum mengirim',sources:'Sumber percakapan',actions:'Atur percakapan',remove:'Hapus percakapan?'})[overlay]"></h2>
            <button type="button" class="ka-icon" x-on:click="overlay = ''" aria-label="Tutup dialog"><x-heroicon-m-x-mark/></button>
        </div>
        <div x-show="overlay === 'scope'" class="ka-options">
            <p class="ka-muted" x-text="chat ? 'Mengganti konteks membuka chat baru. Percakapan ini tetap ada di riwayat.' : 'Dalam mode Otomatis, saya mencari data yang dapat Anda akses. Anda juga bisa membatasi sumber di sini.'"></p>
            <label class="ka-search"><x-heroicon-o-magnifying-glass/><input x-model="filter" type="search" x-ref="filter" placeholder="Cari klien, proyek, atau lembar…" aria-label="Cari konteks"></label>
            <div class="ka-filters">
                <template x-for="name in ['', 'Klien', 'Proyek', 'Kertas kerja']">
                    <button type="button" x-text="name || 'Semua'" x-bind:aria-pressed="group === name" x-on:click="group = name"></button>
                </template>
            </div>
            <div class="ka-choices">
                <template x-for="[key,option] in choices" x-bind:key="key">
                    <button type="button" x-on:click="choose(key)" x-bind:aria-pressed="scope === key">
                        <span><b x-text="key === 'general' ? 'Tanpa data proyek' : option.label"></b><small x-text="option.detail || (key === 'general' ? 'Tanya tentang pajak dan aplikasi tanpa mengambil data proyek.' : key === 'all' ? 'Ringkasan status dan risiko proyek' : option.group)"></small></span>
                        <x-heroicon-m-check x-show="scope === key"/>
                    </button>
                </template>
                <p x-show="!choices.length" class="ka-muted">Tidak ada konteks yang cocok.</p>
            </div>
        </div>
        <div x-show="['sources','confirm'].includes(overlay)" class="ka-options">
            <b x-text="[label,scopes[scope]?.detail].filter(Boolean).join(' · ')"></b>
            <p class="ka-muted">OpenAI menerima pertanyaan, hingga delapan tanya jawab terakhir, dan data di bawah ini. Periksa informasi sensitif dalam teks bebas. Berkas asli tetap di aplikasi.</p>
            <div class="ka-choices ka-sources">
                <p x-show="context && !Object.keys(context.sources).length" class="ka-muted">Tidak ada data proyek yang akan disertakan.</p>
                <template x-for="[code, source] in Object.entries(context?.sources || {})" x-bind:key="code">
                    <details x-data="{ opened: false }" x-on:toggle="opened = $el.open">
                        <summary x-text="code + ' · ' + source.label"></summary>
                        <template x-if="opened">
                            <dl class="ka-data">
                                <template x-for="(field, index) in fields(source.data)" x-bind:key="index">
                                    <div x-bind:class="{'ka-group': field.group}">
                                        <dt x-text="field.label"></dt><dd x-show="!field.group" x-text="field.text"></dd>
                                    </div>
                                </template>
                            </dl>
                        </template>
                        <a x-bind:href="source.url" target="_blank" rel="noopener">Buka sumber <x-heroicon-m-arrow-up-right/></a>
                    </details>
                </template>
            </div>
            <template x-if="overlay === 'confirm'">
                <div class="ka-approve">
                    <p class="ka-muted">Sumber akan diperiksa kembali saat Anda mengirim. Jika datanya berubah, Anda perlu meninjaunya lagi.</p>
                    <div class="ka-row">
                        <button type="button" class="ka-btn" x-on:click="overlay = ''">Kembali</button>
                        <button type="button" class="ka-btn ka-primary" x-on:click="send(scope, true)">Setujui & kirim</button>
                    </div>
                </div>
            </template>
        </div>
        <form class="ka-options ka-actions" x-show="overlay === 'actions'" x-on:submit.prevent="update({title:newTitle.trim()})">
            <div class="ka-edit">
                <label class="ka-search"><input type="text" maxlength="100" required aria-label="Judul percakapan" x-model="newTitle"></label>
                <button type="submit" class="ka-btn ka-primary" x-bind:disabled="!newTitle.trim() || busy">Simpan judul</button>
            </div>
            <button type="button" class="ka-btn ka-manage" x-on:click="update({pinned:!selected.pinned})" x-bind:disabled="busy"><x-heroicon-o-star/><span x-text="selected?.pinned ? 'Lepas sematan' : 'Sematkan'"></span></button>
            <button type="button" class="ka-btn ka-manage" x-on:click="update({archived:!selected.archived})" x-bind:disabled="busy"><x-heroicon-o-archive-box/><span x-text="selected?.archived ? 'Pulihkan' : 'Arsipkan'"></span></button>
            <button type="button" class="ka-btn ka-manage ka-danger" x-on:click="overlay = 'remove'"><x-heroicon-o-trash/>Hapus percakapan</button>
        </form>
        <div class="ka-options" x-show="overlay === 'remove'">
            <p>Semua pesan dalam “<span x-text="selected?.title"></span>” akan dihapus permanen.</p>
            <div class="ka-row"><button type="button" class="ka-btn" x-on:click="overlay = ''">Batal</button>
                <button type="button" class="ka-btn ka-danger" x-bind:disabled="busy" x-on:click="update(null)">Hapus permanen</button></div>
        </div>
    </section>
</div>
