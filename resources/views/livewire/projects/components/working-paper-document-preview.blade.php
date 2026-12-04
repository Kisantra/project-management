<div x-data="{
    files: [],
    position: 0,
    file: null,
    state: '',
    open(detail) {
        this.files = detail.files ?? [detail]
        this.selectFile(0)
        this.$dispatch('open-modal', { id: detail.modal })
    },
    selectFile(index) {
        this.position = index
        this.preview(this.files[index])
    },
    async preview(item) {
        this.file = item
        this.state = 'loading'
        try {
            const result = await fetch(item.url, { method: 'HEAD', headers: { Accept: 'application/json' } })
            if (this.file?.url !== item.url) return
            if (result.status === 415) this.state = 'unsupported'
            else if (result.status === 404) this.state = 'missing'
            else if (!result.ok || result.redirected) this.state = 'error'
            else {
                const type = result.headers.get('Content-Type') || ''
                this.state = type.startsWith('image/') ? 'image' : 'document'
            }
        } catch {
            if (this.file?.url === item.url) this.state = 'error'
        }
    }
}" x-on:preview-evidence.window="if ($event.detail.modal === @js($previewId)) open($event.detail)">
    <x-filament::modal :id="$previewId" width="6xl" display-classes="wp-modal wp-document-preview"
        x-on:modal-closed="state = ''; file = null; files = []; position = 0">
        <x-slot name="heading"><span class="wp-preview-title" x-text="file?.name"></span></x-slot>
        <x-slot name="description"><span x-text="file?.index ? 'Pratinjau lampiran ' + file.index : 'Pratinjau dokumen'"></span></x-slot>
        <template x-if="files.length > 1">
            <div class="wp-preview-pages" role="group" aria-label="Pilih berkas">
                <x-filament::icon-button icon="heroicon-m-chevron-left" color="gray" label="Berkas sebelumnya" x-bind:disabled="position === 0" x-on:click="selectFile(position - 1)"/>
                <span aria-live="polite" x-text="'Berkas ' + (position + 1) + ' dari ' + files.length"></span>
                <x-filament::icon-button icon="heroicon-m-chevron-right" color="gray" label="Berkas berikutnya" x-bind:disabled="position === files.length - 1" x-on:click="selectFile(position + 1)"/>
            </div>
        </template>

        <template x-if="state === 'document'"><iframe class="wp-preview-frame" :src="file?.url" :title="'Pratinjau ' + (file?.name || '')"></iframe></template>
        <template x-if="state === 'image'"><div class="wp-preview-image"><img :src="file?.url" :alt="file?.name" x-on:error="if (file) state = 'error'"></div></template>
        <div class="wp-preview-message" role="status" x-show="['loading', 'unsupported', 'missing', 'error'].includes(state)">
            <span x-show="state === 'loading'">Memuat pratinjau…</span>
            <span x-show="state === 'unsupported'">Format ini belum mendukung pratinjau. Unduh berkas untuk membukanya.</span>
            <span x-show="state === 'missing'">Berkas lampiran ini belum tersedia.</span>
            <span x-show="state === 'error'">Pratinjau gagal dimuat.</span>
            <button type="button" class="wp-preview-link" x-show="state === 'error'" x-on:click="preview(file)">Coba lagi</button>
        </div>
        <x-slot name="footer">
            <div class="wp-preview-footer">
                <x-filament::button color="gray" x-on:click="close()">Tutup</x-filament::button>
                <div>
                    <a class="wp-preview-link" x-show="['document','image'].includes(state)" :href="file?.url" target="_blank" rel="noopener"><x-heroicon-o-arrow-top-right-on-square class="pd-ic"/>Buka penuh</a>
                    <x-filament::button tag="a" size="sm" icon="heroicon-o-arrow-down-tray" x-show="['document','image','unsupported'].includes(state)" x-bind:href="file?.url + '?download=1'">Unduh berkas</x-filament::button>
                </div>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
