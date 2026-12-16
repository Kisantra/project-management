@php($linked = $this->hasCoretaxAccount())
<div class="client-edit-account">
    @if ($linked)
        <x-heroicon-o-link aria-hidden="true" />
        <div>
            <strong>Akun Coretax terhubung</strong>
            @if (($this->data['pic_is_self'] ?? null) === 'yes')
                {{ $this->useCoretaxAction }}
            @else
                <p>Pilih Ya untuk mengisi nama, NIK, dan kata sandi PIC setelah konfirmasi.</p>
            @endif
        </div>
    @elseif (($this->data['pic_is_self'] ?? null) === 'yes')
        <p>Belum ada akun Coretax aktif. Pilih PIC atau isi data PIC baru secara manual.</p>
    @else
        <p>Pilih Ya untuk menautkan PIC yang sudah terdaftar atau membuat PIC baru.</p>
    @endif
</div>
