<ul class="wp-point-sources">
    @foreach ($sourceFiles as $file)
        <li>
            <button type="button" class="wp-source-name" aria-haspopup="dialog"
                aria-label="Pratinjau {{ $file['index_code'] }} · {{ $file['name'] }}"
                data-url="{{ $file['url'] }}" data-name="{{ $file['name'] }}" data-index="{{ $file['index_code'] }}"
                x-on:click="$dispatch('preview-evidence', { modal: @js($previewId), ...$el.dataset })">
                <span class="wp-source-index">{{ $file['index_code'] }}</span>
                <span class="wp-source-title">{{ $file['name'] }}</span>
                <x-heroicon-o-eye class="wp-source-eye" aria-hidden="true"/>
            </button>
            @if ($details)
                <a class="wp-source-download" href="{{ $file['url'].'?download=1' }}" aria-label="Unduh {{ $file['name'] }}" title="Unduh berkas">
                    <x-heroicon-o-arrow-down-tray class="pd-ic" aria-hidden="true"/>
                </a>
                @if (filled($file['proves'] ?? null))<p>{{ $file['proves'] }}</p>@endif
            @endif
        </li>
    @endforeach
</ul>
