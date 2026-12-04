<button type="button" class="wp-preview-link" aria-haspopup="dialog"
    aria-label="Pratinjau {{ $file['index_code'] }} · {{ $file['name'] }}"
    title="{{ $file['name'] }}" data-url="{{ $file['url'] }}" data-name="{{ $file['name'] }}" data-index="{{ $file['index_code'] }}"
    x-on:click="$dispatch('preview-evidence', { modal: @js($previewId), ...$el.dataset })">
    <x-heroicon-o-eye class="pd-ic"/>{{ $compact ? $file['index_code'] : 'Pratinjau' }}
</button>
