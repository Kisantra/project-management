<h3>{{ $source['base']['A-1']['Poin'] }}</h3>
<p class="td-question">{{ $source['base']['A-1']['Pertanyaan DJP'] }}</p>
<div class="td-overview"><span>{{ $source['base']['A-1']['Jenis nilai'] }} <b>{{ \App\Models\CaseIssue::rupiah($row['disputed_amount']) }}</b></span>
    <span>{{ $source['base']['T-1']['Sikap kantor'] ?? 'Belum ada tanggapan T-1' }}</span>
</div>
<section class="wp-ai-section">
    <h4>{{ isset($source['uncountable']) ? 'Bukti yang terkait' : 'Bukti yang mendukung' }}</h4>
    <p class="td-help">Pilih keterangan B yang relevan. @if ($source['canCount'])Isi hanya nominal yang sudah dicocokkan, satu kali per transaksi. Kosongkan untuk surat SP2DK dan bukti pendukung tanpa nominal.@else Nominal atau jenis nilai DJP belum lengkap. Perhitungan sisa dinonaktifkan.@endif</p>
    @forelse (array_filter($source['choices'], fn ($code) => str_starts_with($code, 'B-'), ARRAY_FILTER_USE_KEY) as $code => $item)
        <div class="td-option" wire:key="evidence-{{ $issueId }}-{{ $code }}">
            <label><input type="checkbox" wire:model.live="codes" value="{{ $code }}" aria-label="Gunakan {{ $code }}">
                <span><b>{{ $code }}@if (isset($item['Asal'])) · {{ $item['Asal'] }} · {{ $item['Lampiran'] }}@endif</b><span class="td-description">{{ $item['Keterangan bukti'] }}</span></span>
            </label>
            @if ($source['canCount'] && !in_array($code, $source['uncountable'] ?? [], true) && in_array($code, $codes, true))
                <label class="td-amount">Nominal {{ $code }} (Rp)
                    <input type="text" inputmode="decimal" maxlength="28" aria-label="Nominal {{ $code }}" wire:model="amounts.{{ $code }}" placeholder="Opsional" autocomplete="off">
                </label>
            @endif
        </div>
    @empty
        <p class="td-empty">Belum ada keterangan bukti B untuk poin ini. Anda bisa melanjutkan dengan data yang ada.</p>
    @endforelse
</section>
@if ($requests = array_filter($source['choices'], fn ($item) => isset($item['Permintaan'])))
    <section class="wp-ai-section">
        <h4>Permintaan data yang masih terbuka</h4>
        <p class="td-help">Pilih hanya permintaan D-1 yang berkaitan dengan poin ini.</p>
        @foreach ($requests as $code => $item)
            <div class="td-option" wire:key="request-{{ $issueId }}-{{ $code }}">
                <label><input type="checkbox" wire:model.live="codes" value="{{ $code }}">
                    <span><b>{{ $item['Permintaan'] }}</b><span class="td-description">{{ $code }} · {{ $item['Status'] }}</span></span>
                </label>
            </div>
        @endforeach
    </section>
@endif
<section class="wp-ai-section">
    <h4>Rekonsiliasi terkait</h4>
    <p class="td-help">Pilih masa E-1 atau pos K-1 yang menjelaskan poin ini. Selisih dipakai sebagai konteks dan tidak dijumlahkan dengan nominal bukti.</p>
    @forelse (array_filter($source['choices'], fn ($code) => isset($source['choices'][$code]['Cakupan']), ARRAY_FILTER_USE_KEY) as $code => $item)
        <div class="td-option" wire:key="account-{{ $issueId }}-{{ $code }}">
            <label><input type="checkbox" wire:model.live="codes" value="{{ $code }}" aria-label="Gunakan {{ $code }} {{ $item['Cakupan'] }}">
                <span><b>{{ $code }} · {{ $item['Cakupan'] }}</b><span class="td-description">{{ $item['Dasar perbandingan'] }}</span></span>
                <strong>{{ $item['Selisih'] }}</strong>
            </label>
            @if (in_array($code, $codes, true))
                <div class="td-details"><p>{{ $item['Nilai A'] }} − {{ $item['Nilai B'] }}</p>
                    @if ($item['Rincian staf'])<p>{{ $item['Rincian staf'] }}</p>@endif
                    @if ($item['Catatan'])<p>{{ $item['Catatan'] }}</p>@endif
                </div>
            @endif
        </div>
    @empty
        <p class="td-empty">Belum ada masa atau pos berisi angka untuk tahun pajak ini.</p>
    @endforelse
</section>
