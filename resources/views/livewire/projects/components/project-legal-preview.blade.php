<div class="pd-legal-preview">
    <strong>{{ $file->file_name }}</strong>
    @php
        $disk = Storage::disk('public');
        $ext = strtolower(pathinfo($file->file_path, PATHINFO_EXTENSION));
    @endphp
    @if (! $disk->fileExists($file->file_path))
        <p>Berkas tidak ditemukan di penyimpanan.</p>
    @elseif ($ext === 'pdf')
        <iframe src="{{ $url }}" title="Pratinjau {{ $file->file_name }}"></iframe>
    @elseif (in_array($ext, ['png', 'jpeg', 'jpg', 'webp', 'gif'], true))
        <img src="{{ $url }}" alt="{{ $file->file_name }}">
    @else
        <p>Pratinjau tidak tersedia untuk format ini.</p>
    @endif
</div>
