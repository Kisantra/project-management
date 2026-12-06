@php($active = (bool) $getState())
<button type="button" class="legal-sop-status kis-badge kis-badge--dot {{ $active ? 'kis-badge--green' : 'kis-badge--neutral' }}"
        role="switch" aria-checked="{{ $active ? 'true' : 'false' }}" aria-label="Aktif di checklist untuk {{ $getRecord()->name }}"
        title="{{ $active ? 'Nonaktifkan' : 'Aktifkan' }} dokumen"
        @disabled($isDisabled()) wire:loading.attr="disabled"
        wire:click.stop="updateTableColumnState('is_active', '{{ $getRecord()->getKey() }}', {{ $active ? 'false' : 'true' }})">
    {{ $active ? 'Aktif' : 'Nonaktif' }}
</button>
