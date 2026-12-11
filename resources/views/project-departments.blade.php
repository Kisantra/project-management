<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Departemen proyek · Kisantra</title>
    <link rel="icon" href="{{ asset('images/pwa/project-blue/icon-192.png') }}">
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/project-departments.css') }}?v={{ substr(hash_file('sha256', public_path('css/project-departments.css')), 0, 12) }}">
    <script defer src="{{ asset('js/project-departments.js') }}?v={{ substr(hash_file('sha256', public_path('js/project-departments.js')), 0, 12) }}"></script>
</head>
<body>
    @php($total = $groups->sum(fn ($projects) => $projects->count()))
    @if($total)<a class="skip" href="#roster">Langsung ke daftar proyek</a>@endif
    <header class="mast">
        <div class="frame mast-inner">
            <div class="brand">
                <img width="34" height="34" alt="" src="{{ asset('images/pwa/project-blue/icon-192.png') }}">
                <strong>Kisantra</strong>
                <span class="product">Project Management</span>
            </div>
            <span class="share"><x-heroicon-o-link aria-hidden="true"/>Tautan bersama</span>
        </div>
    </header>
    <main class="frame">
        <div class="intro">
            <h1>Departemen proyek</h1>
            <p>Atur departemen penanggung jawab untuk setiap proyek klien aktif.</p>
        </div>
        <noscript>Aktifkan JavaScript untuk memilih dan menerapkan departemen.</noscript>
        @if($total)
            <div class="workspace">
                <aside class="index" aria-label="Kelompok SOP">
                    <div class="index-heading"><h2>Kelompok SOP</h2><x-heroicon-o-rectangle-stack aria-hidden="true"/></div>
                    <button type="button" id="sop-toggle" aria-controls="sop-nav" aria-expanded="false">
                        <x-heroicon-o-rectangle-stack aria-hidden="true"/><span>Kelompok SOP</span>
                        <strong id="sop-selection">Semua SOP</strong><x-heroicon-m-chevron-down aria-hidden="true"/>
                    </button>
                    <nav id="sop-nav" aria-label="Filter kelompok SOP">
                        <button type="button" data-scope="all" aria-pressed="true">
                            <x-heroicon-o-squares-2x2 aria-hidden="true"/><span>Semua SOP</span><b>{{ $total }}</b>
                        </button>
                        @foreach($groups as $id => $projects)
                            <button type="button" data-scope="sop-{{ $id }}" aria-pressed="false">
                                <x-heroicon-o-folder aria-hidden="true"/><span>{{ $projects->first()->sop_name ?? 'Tanpa SOP' }}</span><b>{{ $projects->count() }}</b>
                            </button>
                        @endforeach
                    </nav>
                </aside>
                <div class="roster" id="roster" tabindex="-1">
                    <div class="tools">
                        <label class="search">
                            <x-heroicon-o-magnifying-glass aria-hidden="true"/>
                            <span class="sr">Cari proyek, klien, atau SOP</span>
                            <input id="search" type="search" autocomplete="off" placeholder="Cari proyek, klien, atau SOP">
                        </label>
                        <button id="filter" class="picker filter" type="button" value="all" data-picker
                            aria-haspopup="dialog" aria-controls="department-menu" aria-expanded="false" disabled>
                            <x-heroicon-o-adjustments-horizontal aria-hidden="true"/>
                            <span class="sr">Filter departemen saat ini, </span><span data-label>Semua departemen</span>
                            <x-heroicon-m-chevron-down class="chevron" aria-hidden="true"/>
                        </button>
                    </div>
                    <div class="roster-meta">
                        <div class="roster-heading"><h2>Daftar proyek</h2><span id="visible-count">{{ $total }} proyek</span></div>
                        <label class="select-results"><input id="select-results" type="checkbox" disabled>Pilih semua hasil</label>
                    </div>
                    @foreach($groups as $id => $projects)
                        @php($sopName = $projects->first()->sop_name ?? 'Tanpa SOP')
                        <section data-group="sop-{{ $id }}" data-sop="{{ $sopName }}" aria-labelledby="title-{{ $id }}">
                            <header class="group-title">
                                <label class="check-target"><input type="checkbox" data-select-group disabled><span class="sr">Pilih semua hasil dalam {{ $sopName }}</span></label>
                                <x-heroicon-o-folder-open aria-hidden="true"/>
                                <h3 id="title-{{ $id }}">{{ $sopName }}</h3><span><b data-count>{{ $projects->count() }}</b> proyek</span>
                            </header>
                            <div class="fields ledger-grid" aria-hidden="true"><span>Proyek &amp; klien</span><span>Departemen saat ini</span><span>Departemen pilihan</span></div>
                            @foreach($projects as $project)
                                @php($department = $departments[$project->department_id] ?? 'Tanpa departemen')
                                <article class="ledger-grid" data-project="{{ $project->id }}" data-original="{{ $project->department_id }}">
                                    <div class="ident">
                                        <label class="check-target"><input type="checkbox" data-select-row disabled><span class="sr">Pilih {{ $project->name }}, {{ $project->client_name }}</span></label>
                                        <div><h4>{{ $project->name }}</h4><p>{{ $project->client_name }}</p></div>
                                    </div>
                                    <div class="original"><span class="mobile-label">Saat ini</span><span data-current>{{ $department }}</span></div>
                                    <div class="edit">
                                        <button type="button" class="picker" value="{{ $project->department_id }}" data-picker
                                            aria-haspopup="dialog" aria-controls="department-menu" aria-expanded="false" disabled>
                                            <span class="sr">Departemen pilihan untuk {{ $project->name }}, {{ $project->client_name }}, </span>
                                            <span data-label>{{ $department }}</span>
                                            <x-heroicon-m-chevron-up-down class="chevron" aria-hidden="true"/>
                                        </button>
                                        <small data-draft hidden>Belum diterapkan</small>
                                    </div>
                                </article>
                            @endforeach
                        </section>
                    @endforeach
                    <div id="empty" hidden>
                        <x-heroicon-o-magnifying-glass aria-hidden="true"/>
                        <h3>Proyek tidak ditemukan</h3>
                        <button type="button" id="clear-filters">Hapus pencarian dan filter</button>
                    </div>
                </div>
            </div>
        @else
            <div id="empty"><x-heroicon-o-folder-open aria-hidden="true"/><h2>Belum ada proyek untuk klien aktif</h2></div>
        @endif
    </main>
    @if($total)
        <footer class="action-bar">
            <div id="bulk-bar" hidden>
                <div class="frame bulk-inner">
                    <div class="bulk-selection">
                        <span class="bulk-icon" aria-hidden="true"><x-heroicon-o-rectangle-stack /></span>
                        <div role="status"><strong id="selection-count"></strong><small id="selection-hidden" hidden></small></div>
                        <button type="button" id="clear-selection" aria-label="Kosongkan pilihan proyek" title="Kosongkan pilihan proyek"><x-heroicon-m-x-mark aria-hidden="true"/></button>
                    </div>
                    <button type="button" id="bulk-department" class="picker bulk-picker" data-picker
                        aria-haspopup="dialog" aria-controls="department-menu" aria-expanded="false" disabled>
                        <x-heroicon-o-pencil-square aria-hidden="true"/>Ubah departemen<x-heroicon-m-chevron-down class="chevron" aria-hidden="true"/>
                    </button>
                </div>
            </div>
            <div class="frame action-inner">
            <div class="action-status" role="status" aria-live="polite">
                <span class="status-icon" aria-hidden="true"><x-heroicon-o-check-circle class="ready-icon"/><x-heroicon-o-pencil-square class="draft-icon"/><x-heroicon-o-exclamation-circle class="error-icon"/></span>
                <div><strong id="pending">Belum ada perubahan</strong><span id="result">Perubahan disimpan setelah kamu klik Apply.</span></div>
            </div>
            <div class="actions">
                <button type="button" id="reset" disabled>Batalkan perubahan</button>
                <button type="button" id="apply" disabled><x-heroicon-m-check aria-hidden="true"/><span>Apply</span></button>
            </div>
        </div></footer>
        <div class="menu" id="department-menu" role="dialog" aria-labelledby="menu-title" hidden>
            <strong id="menu-title">Pilih departemen</strong>
            <label class="menu-search">
                <x-heroicon-o-magnifying-glass aria-hidden="true"/>
                <input id="menu-search" type="text" role="combobox" aria-label="Cari departemen" aria-autocomplete="list"
                    aria-expanded="true" aria-controls="department-options" autocomplete="off" placeholder="Cari departemen…">
            </label>
            <ul role="listbox" id="department-options" aria-labelledby="menu-title">
                @foreach(['all' => 'Semua departemen', '' => 'Tanpa departemen'] + $departments->all() as $value => $label)
                    <li id="department-option-{{ $loop->index }}" role="option" data-value="{{ $value }}" aria-selected="false">
                        <span>{{ $label }}</span><x-heroicon-m-check aria-hidden="true"/>
                    </li>
                @endforeach
            </ul>
            <p id="no-options" role="status" hidden>Departemen tidak ditemukan.</p>
        </div>
    @endif
</body>
</html>
