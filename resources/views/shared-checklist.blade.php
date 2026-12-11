<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Pembagian departemen proyek · Kisantra</title>
    <link rel="stylesheet" href="{{ $stylesheet ?? asset('css/shared-checklist.css') }}">
    <script defer src="{{ $script ?? asset('js/shared-checklist.js') }}"></script>
</head>
<body>
<header class="mast"><div class="mast-inner"><span class="mark" aria-hidden="true">K</span><strong>Kisantra</strong><span class="product">Project Management</span></div></header>
<main>
    <div class="intro">
        <div><h1>Pembagian departemen proyek</h1><p>Pilih departemen untuk setiap proyek klien aktif. Pilihan tersimpan otomatis untuk seluruh tim.</p></div>
        <a class="export" href="{{ $exportUrl ?? route('shared-checklist.export', $token, false) }}">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>Ekspor Excel
        </a>
    </div>
    <div class="tools">
        <label class="search"><span class="sr">Cari proyek, klien, atau SOP</span>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg>
            <input id="search" type="search" placeholder="Cari proyek, klien, atau SOP" autocomplete="off">
        </label>
        <div class="filters" aria-label="Filter departemen" role="group">
            <button type="button" data-filter="" aria-pressed="true">Semua <b>{{ $total }}</b></button>
            @foreach($options as $option)
                <button type="button" data-filter="{{ $option }}" aria-pressed="false">{{ $option }} <b>{{ $counts[$option] ?? 0 }}</b></button>
            @endforeach
        </div>
    </div>
    <noscript>Aktifkan JavaScript untuk mengubah pilihan departemen.</noscript>
    <div id="groups" data-update-method="{{ $updateMethod ?? 'PATCH' }}">
        @foreach($groups as $sop => $rows)
            <section data-group="{{ $sop }}">
                <header class="group-title"><h2>{{ $sop }}</h2><span><strong data-group-count>{{ $rows->count() }}</strong> proyek</span></header>
                <div class="fields" aria-hidden="true"><span>Proyek &amp; klien</span><span>Data di server</span><span>Departemen pilihan</span></div>
                @foreach($rows as $row)
                    <article data-project data-choice="{{ $row['choice'] }}" data-version="{{ $row['version'] }}" data-url="{{ isset($updateUrlFor) ? $updateUrlFor($row['id']) : route('shared-checklist.update', [$token, $row['id']], false) }}">
                        <div class="ident"><h3>{{ $row['name'] }}</h3><p>{{ $row['client'] }}</p><small>#{{ $row['id'] }} · {{ $row['status'] }} · Jatuh tempo {{ $row['due'] }}</small></div>
                        <div class="original"><span class="mobile-label">Di server</span>{{ $row['department'] }}</div>
                        <div class="edit">
                            <label class="sr" for="p-{{ $row['id'] }}">Departemen untuk {{ $row['name'] }}, {{ $row['client'] }}, proyek {{ $row['id'] }}</label>
                            <select id="p-{{ $row['id'] }}" autocomplete="off" disabled>
                                @foreach($options as $option)<option @selected($option === $row['choice'])>{{ $option }}</option>@endforeach
                            </select>
                            <span class="feedback" role="status" aria-live="polite"></span>
                        </div>
                    </article>
                @endforeach
            </section>
        @endforeach
    </div>
    <p id="empty" @if($total) hidden @endif>Tidak ada proyek yang cocok.</p>
</main>
</body>
</html>
