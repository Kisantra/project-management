<div class="wp-grid-editor" x-data="{
    grid: $wire.$entangle(@js($getStatePath())),
    removed: null,
    cellHint(column) {
        const label = (column || '').trim()
        if (!label) return 'Isi sesuai nama kolom'
        if (/\b(nilai|jumlah rupiah|nominal|saldo|dpp|rp)\b/i.test(label)) return 'Mis. 1.250.000,00'
        if (/\b(tanggal|tgl)\b/i.test(label)) return 'Mis. 29/12/2023'
        if (/\b(sumber|dokumen)\b/i.test(label)) return 'Mis. rekening koran B-2'
        if (/\b(uraian|keterangan|catatan)\b/i.test(label)) return 'Mis. uang muka pelanggan'
        return 'Isi ' + label
    },
    start() {
        this.removed = null
        this.grid = { title: '', columns: ['Uraian', 'Nilai (Rp)'], rows: [['', '']] }
    },
    addColumn() {
        this.grid.columns.push('')
        this.grid.rows.forEach(row => row.push(''))
        this.$nextTick(() => this.$refs.tableGrid.querySelectorAll('[data-column-title]')[this.grid.columns.length - 1]?.focus())
    },
    removeColumn(index) {
        this.grid.columns.splice(index, 1)
        this.grid.rows.forEach(row => row.splice(index, 1))
    },
    addRow() {
        this.grid.rows.push(this.grid.columns.map(() => ''))
        this.$nextTick(() => this.$refs.tableGrid.querySelector('tbody tr:last-of-type input')?.focus())
    },
    removeTable() {
        this.removed = this.grid
        this.grid = null
    },
    restoreTable() {
        this.grid = this.removed
        this.removed = null
    }
}">
    <template x-if="!grid">
        <div class="wp-grid-empty">
            <x-heroicon-o-table-cells class="wp-grid-symbol"/>
            <h4>Tabel pendukung</h4>
            <p>Bandingkan angka dari beberapa sumber atau rincikan transaksi untuk poin ini.</p>
            <div>
                <x-filament::button color="gray" icon="heroicon-m-plus" x-on:click="start()">Buat tabel</x-filament::button>
                <x-filament::link tag="button" type="button" x-show="removed" x-on:click="restoreTable()">Urungkan penghapusan</x-filament::link>
            </div>
        </div>
    </template>
    <template x-if="grid">
        <div>
            <label class="wp-grid-title"><span>Judul tabel</span><x-filament::input.wrapper>
                <x-filament::input x-model="grid.title" maxlength="255" placeholder="Misalnya, perbandingan peredaran bulan Desember" />
            </x-filament::input.wrapper></label>
            <div class="wp-grid-heading"><h4>Rincian data</h4><small x-text="grid.rows.length + ' baris · ' + grid.columns.length + ' kolom'"></small></div>
            <p class="wp-grid-hint">Beri nama setiap kolom, lalu isi satu transaksi atau sumber per baris.</p>
            <div class="wp-grid-scroll" x-ref="tableGrid" tabindex="0" role="region" aria-label="Isi tabel pendukung">
                <table>
                    <thead><tr>
                        <th scope="col" class="wp-grid-number">No.</th>
                        <template x-for="(column, c) in grid.columns" :key="c">
                            <th scope="col" class="wp-grid-column"><div>
                                <x-filament::input.wrapper><x-filament::input data-column-title x-model="grid.columns[c]" maxlength="255" x-bind:aria-label="'Judul kolom ' + (c + 1)" x-bind:placeholder="['Mis. Sumber', 'Mis. Nilai (Rp)'][c] || 'Mis. Keterangan'"/></x-filament::input.wrapper>
                                <x-filament::icon-button icon="heroicon-m-x-mark" size="sm" color="gray" label="Hapus kolom" x-bind:aria-label="'Hapus kolom ' + (c + 1)" x-bind:disabled="grid.columns.length === 1" x-on:click="removeColumn(c)"/>
                            </div></th>
                        </template>
                        <th scope="col" class="wp-grid-delete"><span class="sr-only">Aksi baris</span></th>
                    </tr></thead>
                    <tbody>
                        <template x-for="(row, r) in grid.rows" :key="r">
                            <tr>
                                <th scope="row" class="wp-grid-number" x-text="r + 1"></th>
                                <template x-for="(cell, c) in row" :key="c">
                                    <td class="wp-grid-cell"><x-filament::input.wrapper>
                                        <x-filament::input x-model="grid.rows[r][c]" x-bind:aria-label="'Baris ' + (r + 1) + ', kolom ' + (c + 1)" x-bind:placeholder="cellHint(grid.columns[c])"/>
                                    </x-filament::input.wrapper></td>
                                </template>
                                <td class="wp-grid-delete"><x-filament::icon-button icon="heroicon-m-trash" size="sm" color="gray" label="Hapus baris" x-bind:aria-label="'Hapus baris ' + (r + 1)" x-bind:disabled="grid.rows.length === 1" x-on:click="grid.rows.splice(r,1)"/></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="wp-grid-actions">
                <x-filament::button size="sm" color="gray" icon="heroicon-m-plus" x-on:click="addRow()">Tambah baris</x-filament::button>
                <x-filament::button size="sm" color="gray" icon="heroicon-m-plus" x-on:click="addColumn()">Tambah kolom</x-filament::button>
                <x-filament::link color="danger" tag="button" type="button" x-on:click="removeTable()">Hapus tabel</x-filament::link>
            </div>
        </div>
    </template>
</div>
