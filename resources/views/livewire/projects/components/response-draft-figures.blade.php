<div class="td-figures" aria-label="Perhitungan aplikasi">
    <div><span>Nilai menurut DJP</span><b>{{ $input['angka']['[[DJP]]'] ?? 'Belum disebutkan' }}</b></div>
    @foreach ($input['angka'] as $token => $value)
        @if (str_starts_with($token, '[[B-'))
            <div><span>{{ trim($token, '[]') }} · Dikaitkan staf</span><b>{{ $value }}</b></div>
        @endif
    @endforeach
    @if (isset($input['angka']['[[BUKTI]]']))
        <div><span>Total bukti yang dihitung</span><b>{{ $input['angka']['[[BUKTI]]'] }}</b></div>
        <div class="td-balance"><span>Belum dipadankan</span><b>{{ $input['angka']['[[SISA]]'] }}</b></div>
    @else
        <small>Sisa belum dihitung karena belum ada nominal bukti yang dikonfirmasi.</small>
    @endif
    @if (isset($input['angka']['[[DIAKUI]]']))
        <div><span>Diakui kantor</span><b>{{ $input['angka']['[[DIAKUI]]'] }}</b></div>
    @endif
</div>
