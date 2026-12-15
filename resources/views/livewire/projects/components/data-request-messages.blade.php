<div class="dr-messages" x-data="{
    channel: 'whatsapp',
    feedback: '',
    async copy(field) {
        try {
            await navigator.clipboard.writeText(this.$refs[field].value)
            this.feedback = field === 'subject' ? 'Subjek tersalin' : 'Pesan tersalin'
        } catch {
            this.$refs[field].focus()
            this.$refs[field].select()
            this.feedback = 'Salin teks yang dipilih secara manual.'
        }
    }
}">
    <div class="dr-channels" role="group" aria-label="Jenis draf">
        <button type="button" x-on:click="channel = 'whatsapp'; feedback = ''" x-bind:aria-pressed="channel === 'whatsapp'">WhatsApp</button>
        <button type="button" x-on:click="channel = 'email'; feedback = ''" x-bind:aria-pressed="channel === 'email'">Email</button>
    </div>
    <p class="dr-muted">Sunting dan salin pesan untuk dikirim sendiri. Perubahan draf tidak mengubah daftar di portal.</p>
    <div x-show="channel === 'email'" x-cloak>
        <div class="dr-copy">
            <strong>Subjek</strong>
            <button type="button" class="wp-ai-copy" x-on:click="copy('subject')"><x-heroicon-o-clipboard/>Salin subjek</button>
        </div>
        <input type="text" aria-label="Subjek email" x-ref="subject" wire:model="messages.subject" x-on:input="feedback = ''">
    </div>
    <div class="dr-copy">
        <strong x-text="channel === 'email' ? 'Isi email' : 'Pesan singkat'"></strong>
        <button type="button" class="wp-ai-copy" x-on:click="copy(channel)"><x-heroicon-o-clipboard/>Salin pesan</button>
    </div>
    <div role="status" class="dr-feedback" x-show="feedback" x-text="feedback"></div>
    <textarea x-show="channel === 'whatsapp'" aria-label="Draf WhatsApp" x-ref="whatsapp" wire:model="messages.whatsapp" rows="14" x-on:input="feedback = ''"></textarea>
    <textarea x-show="channel === 'email'" x-cloak aria-label="Draf email" x-ref="email" wire:model="messages.email" rows="17" x-on:input="feedback = ''"></textarea>
    <button type="button" class="dr-show-message" x-on:click="showSources = false"><x-heroicon-m-arrow-left/>Kembali ke daftar</button>
</div>
