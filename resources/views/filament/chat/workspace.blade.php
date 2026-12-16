<div class="ka" x-ref="shell" x-bind:class="{'ka-active': active, 'ka-docked': docked}"
    data-markdown-url="{{ \Illuminate\Support\Facades\Vite::asset('resources/js/kisantra-markdown.js') }}"
    data-timezone="{{ config('app.timezone') }}"
    x-on:keydown.escape.stop="escape($event)">
    @include('filament.chat.history')
    <section class="ka-main" aria-label="Kisantra AI">
        <header class="ka-header">
            <h1><x-heroicon-o-sparkles/> Kisantra AI</h1>
            <span class="ka-model">{{ config('services.openai.model') }}</span>
            <div class="ka-tools">
                <button type="button" x-show="!docked || collapsed" x-ref="historyButton" class="ka-action" x-on:click="openHistory()"
                    x-bind:disabled="!ready" title="Riwayat percakapan" aria-label="Riwayat percakapan">
                    <x-heroicon-o-clock/><span>Riwayat</span>
                </button>
                <button type="button" x-show="!docked || collapsed" class="ka-action ka-fresh"
                    title="Chat baru" aria-label="Chat baru" x-on:click="reset()" x-bind:disabled="busy || !ready">
                    <x-heroicon-o-pencil-square/><span>Chat baru</span>
                </button>
                <template x-if="project">
                    <div class="ka-tools">
                        <button type="button" class="ka-icon ka-expand" x-on:click="wide = !wide" x-bind:aria-pressed="wide"
                            aria-label="Perbesar panel" x-bind:title="wide ? 'Kembali ke ukuran semula' : 'Perbesar panel'">
                            <x-heroicon-o-arrows-pointing-out x-show="!wide"/><x-heroicon-o-arrows-pointing-in x-show="wide"/>
                        </button>
                        <a class="ka-icon" x-show="chat" x-bind:href="'/tax-chat?obrolan=' + chat?.id" title="Buka di halaman chat" aria-label="Buka di halaman chat"><x-heroicon-o-arrow-top-right-on-square/></a>
                        <button type="button" class="ka-icon" x-on:click="$refs.drawer.close()" aria-label="Tutup panel AI"><x-heroicon-m-x-mark/></button>
                    </div>
                </template>
            </div>
        </header>
        <div class="ka-body">
            <div class="ka-scroll" x-ref="list" x-show="active" x-cloak
                x-on:scroll.passive="stick = $el.scrollHeight - $el.clientHeight - $el.scrollTop < 90">
                <div class="ka-thread ka-width" x-show="active" x-cloak>
                    <template x-for="turn in turns" x-bind:key="turn.id">
                        <article class="ka-turn" data-saved>
                            <div class="ka-question">
                                <h2 class="ka-user" x-bind:class="{'ka-long':turn.question.length > 160}" x-text="turn.question"></h2>
                            </div>
                            <div class="ka-author"><x-heroicon-o-sparkles/> Kisantra AI <time x-bind:datetime="turn.date" x-text="day(turn.date)"></time></div>
                            <div class="ka-answer" x-html="format(turn.answer, turn.sources)"></div>
                            <details class="ka-refs" x-show="Object.keys(turn.sources).length"
                                x-bind:open="Object.keys(turn.sources).length <= 2">
                                <summary x-show="Object.keys(turn.sources).length > 2" x-text="Object.keys(turn.sources).length + ' sumber'"></summary>
                                <div class="ka-links">
                                    <template x-for="[key, item] in Object.entries(turn.sources)" x-bind:key="key">
                                        <a x-bind:href="item.url" target="_blank" rel="noopener">
                                            <span><span x-text="key + ' · ' + item.label"></span><x-heroicon-m-arrow-up-right/></span>
                                            <small x-show="item.deadline" x-text="item.deadline"></small>
                                        </a>
                                    </template>
                                </div>
                            </details>
                            <div class="ka-inline">
                                <button type="button" x-on:click="copy(turn)"><x-heroicon-o-square-2-stack/><span x-text="copied === turn.id ? 'Tersalin' : 'Salin'"></span></button>
                                <button type="button" x-on:click="fill(turn.question)" x-bind:disabled="busy" x-show="!chat?.archived"><x-heroicon-o-pencil/>Tanya ulang</button>
                            </div>
                        </article>
                    </template>
                    <article x-show="pending" class="ka-turn">
                        <div class="ka-question">
                            <h2 class="ka-user" x-bind:class="{'ka-long':pending.length > 160}" x-text="pending"></h2>
                        </div>
                        <div class="ka-author"><x-heroicon-o-sparkles/> Kisantra AI</div>
                        <div class="ka-answer" x-html="format(partial, partialSources)"></div>
                        <p class="ka-muted" x-show="!partial && !unfinished" role="status" x-text="scope === 'auto' ? 'Memeriksa pertanyaan dan mencari data yang sesuai…' : 'Menyiapkan jawaban…'"></p>
                        <p class="ka-muted" x-show="unfinished">Jawaban terputus · Belum disimpan</p>
                    </article>
                </div>
            </div>
            <div class="ka-bottom ka-width">
                <p class="ka-error" x-show="error" x-cloak role="alert"><span x-text="error"></span>
                    <button type="button" x-on:click="window.location.reload()">Muat ulang</button>
                </p>
                <p class="ka-muted" role="status" x-show="!ready && !error">Memuat percakapan…</p>
                <div x-show="chat?.archived" class="ka-inline" x-cloak>
                    Percakapan diarsipkan.
                    <button type="button" x-on:click="selected = chat; update({archived:false})">Pulihkan untuk membalas</button>
                </div>
                <div class="ka-welcome" x-cloak x-show="!active && ready">
                    <h2 x-show="scope === 'auto'">Apa yang ingin Anda periksa<span>, {{ \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ') }}?</span></h2>
                    <h2 x-show="scope !== 'auto'" x-text="scope === 'general' ? 'Apa yang ingin Anda tanyakan?' : label"></h2>
                    <p class="ka-intro"
                        x-text="scope === 'auto' ? 'Tanya seputar pajak atau sebut nama proyek. Jika belum jelas, saya akan bertanya dulu.' : scope === 'general' ? 'Tanyakan konsep pajak atau cara memakai Kisantra tanpa membuka data proyek.' : scopes[scope]?.detail"></p>
                </div>
                <form class="ka-composer" x-bind:class="{'ka-with-data':!['general','auto'].includes(scope), 'ka-counting':draft.length > 3200}" x-show="ready && !chat?.archived" x-cloak x-on:submit.prevent="preview(true)">
                    <div class="ka-attached" x-show="attached.length" aria-label="Berkas terpilih">
                        <template x-for="file in attached" x-bind:key="file.id">
                            <button type="button" x-bind:disabled="busy" x-on:click="attached = attached.filter(f => f.id !== file.id)"
                                x-bind:aria-label="'Lepas ' + file.name" x-bind:title="'Lepas ' + file.name">
                                <x-heroicon-o-document-text/><span x-text="file.name"></span><x-heroicon-m-x-mark/>
                            </button>
                        </template>
                    </div>
                    <textarea rows="1" maxlength="4000" x-ref="input" x-model="draft" x-on:input="autosize()"
                        x-on:keydown.enter="if (!$event.shiftKey && !$event.isComposing && !narrow) { $event.preventDefault(); preview(true) }"
                        x-bind:disabled="busy" x-bind:placeholder="active ? 'Tulis pertanyaan lanjutan…' : 'Tulis pertanyaan Anda…'" aria-label="Pertanyaan"></textarea>
                    <div class="ka-row">
                        <button type="button" class="ka-context" x-on:click="pickContext()" x-bind:disabled="busy"
                            x-bind:title="[label, scopes[scope]?.detail].filter(Boolean).join(' · ')" aria-label="Pilih konteks">
                            <x-heroicon-o-sparkles x-show="scope === 'auto'"/>
                            <x-heroicon-o-folder-open x-show="!['general','auto'].includes(scope)"/>
                            <x-heroicon-o-chat-bubble-left x-show="scope === 'general'"/>
                            <b x-text="label"></b>
                            <x-heroicon-m-chevron-down/>
                        </button>
                        <button type="button" class="ka-review" x-show="!['general','auto'].includes(scope)" x-bind:disabled="busy" x-on:click="preview()" aria-label="Periksa sumber" title="Periksa sumber">
                            <x-heroicon-o-eye/><span>Sumber</span>
                        </button>
                        <button type="button" class="ka-review ka-files-button" x-show="scope !== 'general'" x-bind:disabled="busy"
                            x-on:click="preview(false, true)" aria-label="Pilih berkas proyek" title="Pilih berkas proyek">
                            <x-heroicon-o-paper-clip/><span>Berkas</span>
                        </button>
                        <button type="button" class="ka-check" x-bind:aria-checked="review" role="switch" x-show="scope !== 'general'"
                            x-on:click="review = !review" x-bind:disabled="busy" aria-label="Tinjau sumber sebelum kirim" title="Tinjau sumber sebelum kirim">
                            <span class="ka-switch"></span><span>Tinjau dulu</span>
                        </button>
                        <span class="ka-count" x-show="draft.length > 3200" x-text="draft.length + '/4000'"></span>
                        <button type="submit" class="ka-send" aria-label="Kirim pertanyaan" x-show="!controller" x-bind:disabled="busy || !draft.trim()"><x-heroicon-m-arrow-up/></button>
                        <button type="button" class="ka-send" x-show="controller" x-on:click="controller.abort()" aria-label="Hentikan jawaban"><x-heroicon-m-stop/></button>
                    </div>
                </form>
                <p class="ka-hint" x-show="scope === 'auto' && review && ready && !controller" x-cloak aria-live="polite"
                    x-text="busy ? 'Mencari sumber untuk ditinjau…' : 'OpenAI membaca pertanyaan untuk menentukan pencarian. Anda bisa meninjau hasilnya sebelum dikirim ke AI.'"></p>
                <section class="ka-suggestions" x-show="!active && ready" x-cloak>
                    <h2>Contoh pertanyaan</h2>
                    <template x-for="(question, index) in examples" x-bind:key="question">
                        <button type="button" class="ka-example" x-on:click="fill(question)" x-bind:disabled="busy">
                            <x-heroicon-o-document-text x-show="index === 0"/>
                            <x-heroicon-o-document-magnifying-glass x-show="index === 1"/>
                            <x-heroicon-o-scale x-show="index === 2"/>
                            <span x-text="question"></span><x-heroicon-m-arrow-up-left/>
                        </button>
                    </template>
                </section>
                <p class="ka-disclosure" x-show="ready" x-cloak>Pertanyaan dan riwayat terbaru dikirim ke OpenAI. Isi berkas hanya dikirim setelah Anda setujui.</p>
            </div>
        </div>
    </section>
    @include('filament.chat.overlays')
</div>
