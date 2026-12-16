<div class="ka-shade ka-cover" x-show="overlay" x-cloak x-on:click.self="overlay = ''" x-trap="overlay !== ''">
    <section role="dialog" aria-modal="true" aria-label="Pengaturan percakapan" class="ka-popup">
        <div class="ka-row">
            <h2 x-text="({scope:fileProject ? 'Pilih proyek untuk melihat berkas' : 'Pilih konteks',documents:'Berkas proyek',confirm:'Periksa sebelum mengirim',sources:'Sumber percakapan',actions:'Atur percakapan',remove:'Hapus percakapan?'})[overlay]"></h2>
            <button type="button" class="ka-icon" x-on:click="overlay = ''" x-bind:disabled="busy" aria-label="Tutup dialog"><x-heroicon-m-x-mark/></button>
        </div>
        <div x-show="overlay === 'scope'" class="ka-options">
            <p class="ka-muted" x-text="chat ? 'Mengganti konteks membuka chat baru. Percakapan ini tetap ada di riwayat.' : 'Dalam mode Otomatis, saya mencari data yang dapat Anda akses. Anda juga bisa membatasi sumber di sini.'"></p>
            <label class="ka-search"><x-heroicon-o-magnifying-glass/><input x-model="filter" type="search" x-ref="filter" placeholder="Cari klien, proyek, atau lembar…" aria-label="Cari konteks"></label>
            <div class="ka-filters" x-show="!fileProject">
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
        <div x-show="overlay === 'documents'" class="ka-options">
            <b x-text="context?.catalog?.project"></b>
            <p class="ka-muted" x-show="!context?.catalog">Pilih satu proyek untuk melihat dokumen yang dapat Anda akses.</p>
            <p class="ka-muted" x-show="context?.catalog && !context.catalog.files.length">Belum ada berkas yang dapat dibaca di proyek ini.</p>
            <p class="ka-muted">Pilih hingga 5 berkas PDF, XLSX, CSV, JPG atau PNG. Total maksimal 10 MB dan 20 halaman termasuk gambar.</p>
            <label class="ka-search" x-show="context?.catalog?.files.length">
                <x-heroicon-o-magnifying-glass/>
                <input type="search" x-model="fileFilter" placeholder="Cari nama berkas atau sumber…" aria-label="Cari berkas proyek">
            </label>
            <div class="ka-file-list" x-show="context?.catalog?.files.length">
                <template x-for="file in visibleFiles" x-bind:key="file.id">
                    <label class="ka-file-option">
                        <input type="checkbox" x-model="fileIds" x-bind:value="file.id"
                            x-bind:disabled="busy || (fileIds.length >= 5 && !fileIds.includes(file.id))">
                        <span><b x-text="file.name"></b><small x-text="file.source"></small></span>
                        <small x-text="file.format.toUpperCase()"></small>
                    </label>
                </template>
                <p class="ka-muted" x-show="!visibleFiles.length">Tidak ada berkas yang cocok.</p>
            </div>
            <p class="ka-error" role="alert" x-show="fileError" x-text="fileError"></p>
            <p class="ka-muted" role="status" x-text="busy ? 'Memeriksa berkas di server…' : fileIds.length + ' dari 5 dipilih. Isi berkas belum dikirim ke OpenAI.'"></p>
            <div class="ka-row ka-file-actions">
                <button type="button" class="ka-btn" x-show="fileQuestion" x-bind:disabled="busy" x-on:click="reviewFiles(true)">Lanjut tanpa berkas</button>
                <button type="button" class="ka-btn ka-primary" x-show="!context?.catalog || !context.catalog.files.length"
                    x-on:click="pickContext('Proyek', true)">Pilih proyek</button>
                <button type="button" class="ka-btn ka-primary" x-show="context?.catalog?.files.length"
                    x-bind:disabled="busy || !fileIds.length" x-on:click="reviewFiles()"
                    x-text="fileQuestion ? 'Tinjau pilihan' : 'Lampirkan berkas'"></button>
            </div>
        </div>
        <div x-show="['sources','confirm'].includes(overlay)" class="ka-options">
            <b x-text="context?.catalog?.project || [label,scopes[scope]?.detail].filter(Boolean).join(' · ')"></b>
            <p class="ka-muted">OpenAI menerima pertanyaan, hingga delapan tanya jawab terakhir, dan sumber di bawah ini. Periksa informasi sensitif sebelum mengirim.</p>
            <div class="ka-file-review" x-show="context?.attachments?.length">
                <template x-for="file in context?.attachments || []" x-bind:key="file.id">
                    <a x-bind:href="file.url" target="_blank" rel="noopener noreferrer">
                        <x-heroicon-o-document-text/>
                        <span><b x-text="file.name"></b><small x-text="file.scope"></small></span>
                        <x-heroicon-m-arrow-up-right/>
                    </a>
                </template>
            </div>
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
                    <p x-show="!context?.attachments?.length" class="ka-muted">Sumber akan diperiksa kembali saat Anda mengirim. Berkas asli tetap di aplikasi.</p>
                    <label x-show="context?.attachments?.length" class="ka-file-consent">
                        <input type="checkbox" x-model="fileApproval">
                        <span>Saya berwenang dan setuju mengirim PDF dan gambar lengkap serta isi tabel terpilih ke OpenAI untuk pertanyaan ini. Berkas dapat memuat identitas klien dan data keuangan.</span>
                    </label>
                    <div class="ka-row">
                        <button type="button" class="ka-btn" x-on:click="fileApproval = false; overlay = context?.attachments?.length ? 'documents' : ''">Kembali</button>
                        <button type="button" class="ka-btn ka-primary" x-bind:disabled="busy || (!!context?.attachments?.length && !fileApproval)" x-on:click="send(scope, true)">Setujui & kirim</button>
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
