<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kertas kerja · {{ reset($sheets)['project'] }}</title>
    <style>
        @page { margin: 44mm 18mm 33mm; }
        body { margin: 0; font: 11pt/1.15 "{{ $layout::FONT_FAMILY }}", "DejaVu Sans", sans-serif; color: #111; }
        .letterhead { position: fixed; top: -44mm; left: -18mm; width: 210mm; height: 297mm; z-index: -1; }
        .sheet-start { page-break-before: always; }
        h1, h2, h3 { page-break-after: avoid; }
        h1 { margin: 0 0 4pt; font-size: 18pt; line-height: 1.15; }
        .project { margin: 0 0 2pt; }
        .meta { margin: 0; padding-bottom: 8pt; border-bottom: .6pt solid #777; font-size: 10pt; color: #454545; }
        h2 { margin: 12pt 0 4pt; font-size: 13.5pt; line-height: 1.2; }
        h3 { margin: 6pt 0 2pt; font-size: 11pt; }
        p, h1, h2 { overflow-wrap: break-word; }
        .field { margin: 0 0 6pt; }
        .field-label { font-weight: bold; }
        .compact { margin: 0 0 3pt; }
        .compact .field-label, .compact .value { display: inline-block; vertical-align: top; }
        .compact .field-label { width: 38%; }
        .compact .value { width: 60%; }
        .empty { margin: 2pt 0 6pt; color: #454545; font-style: italic; }
        table { width: 100%; border-collapse: collapse; table-layout: auto; margin: 2pt 0 8pt;
            font-size: {{ $layout::TABLE_FONT_PT }}pt; line-height: 1.2; }
        thead { display: table-header-group; }
        .short-table { page-break-inside: avoid; }
        thead tr { page-break-after: avoid; }
        tbody tr:first-child { page-break-before: avoid; }
        th, td { padding: 3pt 5pt; text-align: left; vertical-align: top; overflow-wrap: normal; }
        th { border-top: .7pt solid #707070; border-bottom: .5pt solid #888; }
        td { border-bottom: .3pt solid #ccc; }
        .number { text-align: right; }
        td.number { white-space: nowrap; }
        a { color: #205560; text-decoration: underline; }
    </style>
</head>
<body>
<img class="letterhead" src="{{ public_path('images/letterhead/kisantra-a4.jpg') }}" alt="">
@foreach ($sheets as $sheet)
    <div @class(['sheet-start' => !$loop->first])>
        <h1 data-sheet-footer="{{ $sheet['definition']['index'] }} · {{ $sheet['definition']['label'] }}">{{ $sheet['definition']['index'] }}. {{ $sheet['definition']['title'] }}</h1>
        <p class="project">{{ $sheet['project'] }}@if ($sheet['client'] && !str_contains($sheet['project'], $sheet['client'])) · {{ $sheet['client'] }}@endif</p>
        <p class="meta">{{ implode('   ·   ', array_filter([
            $sheet['year'] ? 'Tahun pajak '.$sheet['year'] : null, $sheet['status'], 'Revisi '.$sheet['revision'],
            $sheet['preparer'] ? 'Penyusun '.$sheet['preparer'] : null,
        ])) }}</p>
        @foreach ($sheet['sections'] as $section)
            <h2>{{ $section['title'] }}</h2>
            @forelse ($layout->blocks($section, $sheet['definition']['type']) as $block)
                @if ($block['kind'] === 'details')
                    @if ($block['label'])<h3>{{ $block['label'] }}</h3>@endif
                    @forelse ($block['fields'] as $field)
                        <p @class(['field', 'compact' => $block['compact']])><span class="field-label">{{ $field['label'] }}</span>@unless ($block['compact'])<br>@endunless
                            <span class="value">@if ($field['url'])<a href="{{ $field['url'] }}">{{ $field['text'] }}</a>@else{!! nl2br(e($field['text'])) !!}@endif</span></p>
                    @empty
                        <p class="empty">Belum ada data.</p>
                    @endforelse
                @else
                    <table @class(['short-table' => count($block['rows']) <= 4])>
                        <thead><tr>
                            @foreach ($block['columns'] as $key => $label)
                                <th @class(['number' => $block['rows'][0][$key]['numeric']])>{{ $label }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                        @foreach ($block['rows'] as $row)
                            <tr>@foreach ($block['columns'] as $key => $label)
                                @php $cell = $row[$key]; @endphp
                                <td @class(['number' => $cell['numeric']])>@if ($cell['url'])<a href="{{ $cell['url'] }}">{{ $cell['text'] }}</a>@elseif ($cell['text'] !== ''){!! nl2br(e($cell['text'])) !!}@else—@endif</td>
                            @endforeach</tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            @empty
                <p class="empty">Belum ada data.</p>
            @endforelse
        @endforeach
    </div>
@endforeach
</body>
</html>
