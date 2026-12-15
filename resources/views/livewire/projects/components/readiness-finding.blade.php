@php
    $sheet = $finding['sheet'];
    $index = $report['scope'][$sheet]['index_code'] ?? $definitions[$sheet]['index'];
@endphp
<div class="cr-finding">
    <span @class(['cr-code', 'cr-urgent' => $finding['priority']])>{{ $index }}</span>
    <div><strong>{{ $finding['title'] }}</strong><p>{{ $finding['action'] }}</p></div>
</div>
