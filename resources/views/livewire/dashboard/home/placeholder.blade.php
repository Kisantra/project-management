{{-- Skeleton while a lazy dashboard block loads: same card chrome, no spinner. --}}
@php
    $height = match ($section) {
        'compliance', 'agenda' => 'h-[27rem]',
        'flow', 'status' => 'h-[23rem]',
        'workload', 'ontime' => 'h-[25rem]',
        'ppn', 'clients' => 'h-[23rem]',
        default => 'h-56',
    };
@endphp
<div>
@if ($section === 'portfolio')
    <div class="desk-portfolio" aria-busy="true" aria-label="Memuat grafik proyek">
        @foreach ([1, 2] as $card)
            <div class="kis-card desk-portfolio-card h-64 p-5">
                <div class="h-4 w-40 animate-pulse rounded bg-gray-100 dark:bg-white/5"></div>
                <div class="mt-6 h-32 animate-pulse rounded-lg bg-gray-50 dark:bg-white/[.03]"></div>
            </div>
        @endforeach
    </div>
@else
    <div class="kis-card {{ $height }} p-5" aria-busy="true">
        <div class="h-4 w-40 animate-pulse rounded bg-gray-100 dark:bg-white/5"></div>
        <div class="mt-2 h-3 w-64 max-w-full animate-pulse rounded bg-gray-100 dark:bg-white/5"></div>
        <div class="mt-8 h-[60%] animate-pulse rounded-[11px] bg-gray-50 dark:bg-white/[.03]"></div>
    </div>
@endif
</div>
