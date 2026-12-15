@foreach ($review['files'] as $code => $file)
    @php $url = $fileUrl($manifest[$code]['id']); @endphp
    <section class="in-evidence" tabindex="-1" x-ref="{{ $code }}">
        <h3>{{ $code }} · {{ $manifest[$code]['name'] }}</h3>
        @foreach ($file['citations'] as $citation)
            @if (isset($citation['page']))
                <a class="in-link" href="{{ $url }}#page={{ $citation['page'] }}" target="_blank" rel="noopener noreferrer">
                    {{ $citation['label'] }} <x-heroicon-m-arrow-up-right/>
                </a>
                @if ($citation['scan'])<small>Hasil baca visual. Cocokkan di berkas asli.</small>@endif
                <blockquote>{{ $citation['quote'] ?: 'Halaman tidak dapat dibaca.' }}</blockquote>
            @else
                <a class="in-link" href="{{ $url }}?download=1" download>{{ $citation['label'] }} <x-heroicon-o-arrow-down-tray/></a>
                <dl>
                    @foreach ($citation['cells'] as $column => $value)
                        <dt>{{ $citation['heading']['labels'][$column] ?? 'Kolom '.$column }}</dt>
                        <dd>{{ $value }}</dd>
                    @endforeach
                </dl>
            @endif
        @endforeach
    </section>
@endforeach
<button class="dr-show-message" type="button" x-on:click="showSources = false"><x-heroicon-m-arrow-left/>Kembali</button>
