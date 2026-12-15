@php $options = $context->receipts($review); @endphp
<p class="dr-muted">Saat ini · {{ $receipt }}<br>Saran AI · {{ $status }}</p>
<div class="dr-edit">
    @if (count($options) > 1)
        <label>Status penerimaan di portal
            <select wire:model="form.receipt" aria-label="Status penerimaan">
                @foreach ($options as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
        </label>
        <label x-show="$wire.form.receipt !== 'keep'" x-cloak>Tanggal diterima
            <input type="date" wire:model="form.date" max="{{ today()->toDateString() }}">
        </label>
    @else
        <p>{{ $context->own ? 'Periksa ketidaksesuaian sebelum mengubah status penerimaan secara manual.' : 'Status dikelola di sumber tertaut. Keputusan ini hanya mencatat pemeriksaan di kertas kerja.' }}</p>
    @endif
    @if (isset($row['upload_review']))
        <details><summary>Catatan sebelumnya akan diganti</summary><p>{{ $row['upload_review']['note'] }}</p></details>
    @endif
    <label>Catatan tim di D-1
        <textarea wire:model="form.note" rows="4" maxlength="2400" aria-label="Catatan tim"></textarea>
    </label>
</div>
<h4>Daftar bukti B</h4>
@if ($context->canIndex())
    <p class="dr-muted">Pilih berkas untuk mencatat bukti. Catatan dan tautan lama dipertahankan.</p>
    @foreach ($review['files'] as $code => $file)
        @php $index = $context->files[$code]['index']; @endphp
        <section class="in-file" wire:key="in-file-{{ $code }}">
            <label class="dr-check">
                <input type="checkbox" value="{{ $code }}" wire:model.live="form.evidence" aria-label="Catat {{ $code }} di B" @disabled(!$context->canLink($code))>
                <span>{{ $manifest[$code]['name'] }}
                    <small>{{ !$context->canLink($code) ? 'Periksa asal dan status berkas secara manual.' : ($index ? 'Tambahkan catatan ke '.$index : 'Tambahkan sebagai bukti baru') }}</small>
                </span>
            </label>
            @if (in_array($code, $form['evidence'], true))
                <div class="dr-edit">
                    <label>Tambahan catatan untuk B
                        <textarea rows="4" wire:model="form.notes.{{ $code }}" aria-label="Catatan {{ $code }}" maxlength="3000"></textarea>
                    </label>
                    @if ($input['poin'])<strong>Tautkan ke poin yang didukung</strong>@endif
                    @foreach ($input['poin'] as $key => $point)
                        <label class="dr-check">
                            <input type="checkbox" value="{{ $key }}" wire:model="form.links.{{ $code }}">
                            <span>Poin {{ substr($key,1) }} · {{ $point['judul'] }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
        </section>
    @endforeach
@else
    <p class="dr-muted">Lembar B yang dapat disunting untuk tahun ini belum tersedia. Catatan D-1 tetap bisa disimpan.</p>
@endif
<label class="dr-check dr-approve"><input type="checkbox" wire:model="approved">Saya sudah mencocokkan berkas asli dan menyetujui catatan, status serta tautan yang dipilih. Persetujuan ini tidak memvalidasi berkas di portal.</label>
