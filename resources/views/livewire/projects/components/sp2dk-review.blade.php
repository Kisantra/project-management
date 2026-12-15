@if ($step === 0 || $finish)
    @if (strcasecmp(trim($form['taxpayer'] ?? ''), trim($clientName)) !== 0)
        <p role="alert" class="sp-warn">Nama wajib pajak berbeda dari nama klien proyek, {{ $clientName }}. Cocokkan kembali dengan surat asli.</p>
    @endif
@endif
@if ($step === 0)
    <h3>Identitas surat</h3>
    <p class="sp-muted">AI menemukan {{ $count }} poin. Cocokkan data ini dengan PDF, termasuk tahun pajak yang diperiksa.</p>
    <div class="sp-grid">
        <label class="sp-full">Wajib pajak<input type="text" wire:model="form.taxpayer"></label>
        <label class="sp-full">Nomor surat<input type="text" wire:model="form.number"></label>
        <label>Tanggal surat<input type="date" wire:model="form.date"></label>
        <label>Tahun pajak<input inputmode="numeric" wire:model="form.year" maxlength="4"></label>
        <label class="sp-full">Ringkasan surat<textarea wire:model="form.summary" rows="5"></textarea></label>
    </div>
    @if ($form['warnings'])
        <div class="sp-warn"><strong>Perlu diperiksa</strong>
            @foreach ($form['warnings'] as $warning)<p>{{ $warning }}</p>@endforeach
        </div>
    @endif
@elseif ($finish)
    <h3>{{ $count }} poin · Tahun pajak {{ $form['year'] }}</h3>
    <p>{{ $form['taxpayer'] }} · {{ $form['number'] }} · {{ $form['date'] }}</p>
    <p class="sp-muted">Poin akan ditambahkan ke A-1 dan PDF asli disimpan sebagai bukti di B. Lembar kosong mengikuti tahun surat. Poin yang sudah ada tetap tersimpan.</p>
    <ol class="sp-list">
        @foreach ($form['points'] as $i => $point)
            <li>
                <button type="button" wire:click="goToStep({{ $i + 1 }})">
                    <span>{{ $i + 1 }}. {{ $point['title'] }}</span>
                    <small>{{ \App\Models\CaseIssue::rupiah($point['amount']) }} · Hlm. {{ $point['page'] }}</small>
                </button>
            </li>
        @endforeach
    </ol>
    @if ($count < \App\Services\AI\Sp2dkExtractor::POINT_LIMIT)
        <button type="button" class="sp-link" wire:click="addPoint"><x-heroicon-o-plus/>Tambah poin yang terlewat</button>
    @endif
    <h4>Lembar tambahan</h4>
    <label class="sp-check"><input type="checkbox" wire:model="response"><span><b>T-1 · Tanggapan</b><small>Tambahkan poin dengan status Dalam kajian.</small></span></label>
    <label class="sp-check"><input type="checkbox" wire:model="risk"><span><b>X-1 · Peta risiko</b><small>Tambahkan poin tanpa menetapkan nilai eksposur.</small></span></label>
    <label class="sp-check"><input type="checkbox" wire:model="requests"><span><b>D-1 · Permintaan data</b><small>Daftar dokumen yang Anda tinjau dapat dilihat klien di portal.</small></span></label>
    <label class="sp-check sp-accept"><input type="checkbox" wire:model="reviewed"><span>Saya sudah mencocokkan wajib pajak, tahun, poin, dan nominal dengan PDF asli.</span></label>
@else
    @php
        $point = $form['points'][$step - 1];
        $path = 'form.points.'.($step - 1);
    @endphp
    <h3>Poin {{ $step }} dari {{ $count }}</h3>
    <div class="sp-source">
        <div>
            @foreach (['page' => 'Pertanyaan', 'detail_page' => 'Lampiran'] as $field => $caption)
                @if ($point[$field])
                    <button type="button" class="sp-link" x-on:click="showPage($wire.get(@js($path.'.'.$field))); showPdf = true">
                        <x-heroicon-o-document-text/>{{ $caption }} · Hlm. {{ $point[$field] }}
                    </button>
                @endif
            @endforeach
        </div>
        <label>Kutipan surat<textarea rows="3" wire:model="{{ $path }}.quote"></textarea></label>
        <div class="sp-grid">
            <label>Hal. pertanyaan<input type="number" min="1" max="{{ $pages }}" wire:model="{{ $path }}.page"></label>
            <label>Hal. lampiran<input type="number" min="1" max="{{ $pages }}" placeholder="Opsional" wire:model="{{ $path }}.detail_page"></label>
        </div>
    </div>
    <div class="sp-grid">
        <label class="sp-full">Judul poin<input wire:model="{{ $path }}.title" maxlength="255"></label>
        <label class="sp-full">Pertanyaan DJP<textarea rows="3" wire:model="{{ $path }}.question"></textarea></label>
        <label>Jenis pajak<input wire:model="{{ $path }}.tax"></label>
        <label>Masa pajak<input wire:model="{{ $path }}.period"></label>
        <label>Jenis nilai<select wire:model="{{ $path }}.type">
            @foreach (\App\Models\CaseIssue::AMOUNTS as $type => $name)
                <option value="{{ $type === 'unspecified' ? '' : $type }}">{{ $name }}</option>
            @endforeach
        </select></label>
        <label>Nominal (Rp)<input inputmode="decimal" placeholder="Tidak tercantum" wire:model="{{ $path }}.amount"></label>
    </div>
    <small>Gunakan angka tanpa pemisah ribuan. Kosongkan jika nominal tidak tercantum.</small>
    @if ($point['rows'])<h4>Rincian tabel</h4>@endif
    @foreach ($point['rows'] as $i => $row)
        <div class="sp-row" wire:key="sp-row-{{ $step }}-{{ $i }}-{{ count($point['rows']) }}">
            <input aria-label="Uraian baris {{ $i + 1 }}" placeholder="Uraian" wire:model="{{ $path }}.rows.{{ $i }}.label">
            <input aria-label="Nilai baris {{ $i + 1 }}" placeholder="Nilai" wire:model="{{ $path }}.rows.{{ $i }}.value">
            <button type="button" wire:click="editList('rows', {{ $i }})" aria-label="Hapus baris {{ $i + 1 }}"><x-heroicon-o-x-mark/></button>
        </div>
    @endforeach
    <button type="button" class="sp-link" wire:click="editList('rows')"><x-heroicon-o-plus/>Tambah baris tabel</button>
    <h4>Analisis awal</h4>
    @foreach (['facts' => 'Fakta menurut surat', 'hypothesis' => 'Kemungkinan penyebab', 'procedure' => 'Langkah pemeriksaan', 'risk' => 'Indikasi risiko'] as $field => $name)
        <label>{{ $name }}<textarea wire:model="{{ $path }}.{{ $field }}" rows="4"></textarea></label>
    @endforeach
    <h4>Dokumen yang dibutuhkan</h4>
    @foreach ($point['documents'] as $i => $document)
        <div class="sp-row" wire:key="sp-doc-{{ $step }}-{{ $i }}-{{ count($point['documents']) }}">
            <input aria-label="Dokumen {{ $i + 1 }}" wire:model="{{ $path }}.documents.{{ $i }}">
            <button type="button" wire:click="editList('documents', {{ $i }})" aria-label="Hapus dokumen {{ $i + 1 }}"><x-heroicon-o-x-mark/></button>
        </div>
    @endforeach
    <button type="button" class="sp-link" wire:click="editList('documents')"><x-heroicon-o-plus/>Tambah dokumen</button>
    @if ($count > 1)
        <button type="button" class="sp-link sp-remove" wire:click="removePoint" wire:confirm="Hapus poin ini dari hasil impor?"><x-heroicon-o-trash/>Hapus poin ini</button>
    @endif
@endif
