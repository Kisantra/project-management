@props(['items'])
<dl class="client-stat-strip">
    @foreach ($items as $label => $value)
        <div><dt>{{ $label }}</dt><dd>{{ number_format($value, 0, ',', '.') }}</dd></div>
    @endforeach
</dl>
