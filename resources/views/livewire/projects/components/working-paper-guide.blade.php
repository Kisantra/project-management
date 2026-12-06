<div x-data="{
        catalog: @js($catalog), code: null,
        get guide() { return this.catalog[this.code] },
        read(code) {
            this.code = code
            this.$nextTick(() => document.getElementById(@js($modalId.'-title'))?.focus())
        },
        browse() {
            const previous = this.code
            this.code = null
            this.$nextTick(() => document.getElementById(@js($modalId.'-entry-') + previous)?.focus())
        }
    }"
    x-on:open-modal.window="if ($event.detail.id === @js($modalId)) code = $event.detail.sheet ?? null">
    <x-filament::modal :id="$modalId" heading="Panduan kertas kerja" width="2xl" sticky-header sticky-footer display-classes="wp-modal wp-guide-modal">
        <template x-if="guide">
            <article class="wp-guide-article">
                <header>
                    <h3 tabindex="-1" id="{{ $modalId }}-title"><span x-text="guide.index"></span><span x-text="guide.title"></span></h3>
                    <p x-text="guide.summary"></p>
                </header>
                <section><h4>Kapan digunakan</h4><p x-text="guide.when"></p></section>
                <section><h4>Cara menggunakan</h4>
                    <ol><template x-for="step in guide.steps" :key="step"><li x-text="step"></li></template></ol>
                </section>
                <section><h4>Hasil yang diperoleh</h4><p x-text="guide.result"></p></section>
                <section class="wp-guide-example"><h4>Contoh</h4><p x-text="guide.example"></p></section>
            </article>
        </template>
        <template x-if="!guide">
            <div class="wp-guide-directory">
                <p>Pilih lembar untuk melihat kegunaan, cara mengisi, dan contohnya.</p>
                <ul>
                    <template x-for="(entry, key) in catalog" :key="key">
                        <li><button type="button" :id="@js($modalId.'-entry-') + key" :data-guide="key" x-on:click="read(key)">
                            <span class="wp-guide-index" x-text="entry.index"></span>
                            <span><strong x-text="entry.title"></strong><small x-text="entry.summary"></small></span>
                            <x-heroicon-m-chevron-right aria-hidden="true"/>
                        </button></li>
                    </template>
                </ul>
            </div>
        </template>
        <x-slot name="footer">
            <div class="wp-guide-footer">
                <button type="button" x-show="guide" class="wp-guide-link" x-on:click="browse()">
                    <x-heroicon-o-book-open aria-hidden="true"/>Semua lembar
                </button>
                <x-filament::button color="gray" x-on:click="close()">Tutup</x-filament::button>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
