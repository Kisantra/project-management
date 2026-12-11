<section class="dt-chart" aria-label="Beban tugas per anggota" wire:poll.30s>
    <header class="dt-chart-head"><div><h2>Beban tugas per anggota</h2><p>{{ $total }} tugas · {{ $members->count() }} anggota dengan penugasan</p></div><x-heroicon-o-users /></header>
    @if ($members->isEmpty())
        <div class="dt-empty"><x-heroicon-o-users /><strong>Belum ada penugasan</strong><span>Pilih periode atau tim lain.</span></div>
    @else
        <div class="dt-ranks">
            @foreach ($members as $id => $member)
                <details wire:key="member-{{ $id }}">
                    <summary aria-label="{{ $member['name'] }}, {{ $member['total'] }} tugas, lihat rincian">
                        <span class="dt-rank-name">{{ $member['name'] }}</span>
                        <span class="dt-bar">@foreach ($statuses as $key => $label)<i data-segment="{{ $key }}" style="width:{{ 100 * ($member['counts'][$key] ?? 0) / $maximum }}%"></i>@endforeach</span>
                        <strong>{{ $member['total'] }}</strong><x-heroicon-m-chevron-down class="dt-caret" />
                    </summary>
                    <div class="dt-rank-breakdown">@foreach ($statuses as $key => $label)<span><i data-segment="{{ $key }}"></i>{{ $label }} <b>{{ $member['counts'][$key] ?? 0 }}</b></span>@endforeach</div>
                </details>
            @endforeach
        </div>
        <div class="dt-legend">@foreach ($statuses as $key => $label)<span><i data-segment="{{ $key }}"></i>{{ $label }}</span>@endforeach</div>
    @endif
</section>
