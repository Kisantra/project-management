@props(['label', 'value' => null])
<div class="client-profile-field">
    <dt>{{ $label }}</dt>
    <dd>
        @if ($slot->isNotEmpty())
            {{ $slot }}
        @elseif (filled($value))
            {{ $value }}
        @else
            <span class="client-profile-missing">Belum diisi</span>
        @endif
    </dd>
</div>
