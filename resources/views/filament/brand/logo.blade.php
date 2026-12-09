{{-- App logo from the Kisantra family system (Kisantra Platform DESIGN.md §4):
     the shared white K on the Project Management tile, arm in the deeper shade.
     $title names the panel: "Project Management" for staff, "Portal Klien" for clients. --}}
<span class="flex h-full min-w-0 items-center gap-x-3">
    <svg viewBox="0 0 160 160" class="kis-logo-tile h-full w-auto shrink-0" aria-hidden="true">
        <rect width="160" height="160" rx="40" fill="#1790b5" />
        <path fill="#fff" d="M40 40.1A6.5 6.5 0 0 1 46.5 33.6L62.4 33.6A6.5 6.5 0 0 1 68.9 40.1L68.9 60.6A23.4 23.4 0 0 0 92.3 84L116 84A4 4 0 0 1 120 88L120 122.04A4.4 4.4 0 0 1 115.6 126.44L82.4 126.44A4.4 4.4 0 0 1 78 122.04L78 97A9.1 12.3 0 0 0 68.9 84.7L68.9 101.7A25.5 25.5 0 0 1 49.58 126.44L42.5 126.44A2.5 2.5 0 0 1 40 123.94Z" />
        <path fill="#10657f" d="M81.33 37.1A3.5 3.5 0 0 1 84.83 33.6L114.12 33.6Q118.12 33.6 118.06 37.6A37.5 37.5 0 0 1 86.33 72.17Q81.33 72.55 81.33 67.55Z" />
    </svg>
    <span class="flex min-w-0 flex-col text-start leading-tight">
        @if (isset($workspaceLabel))
            <span class="truncate text-xs font-medium text-gray-600 dark:text-gray-400">{{ $title ?? 'Project Management' }}</span>
            <span class="mt-0.5 truncate text-[15px] font-bold leading-5 text-gray-950 dark:text-white" title="{{ $workspaceLabel }}">{{ $workspaceLabel }}</span>
        @else
            <span class="truncate text-sm font-extrabold tracking-[-0.015em] text-gray-950 dark:text-white">{{ $title ?? 'Project Management' }}</span>
            <span class="text-xs font-semibold text-gray-500 dark:text-gray-400">Kisantra</span>
        @endif
    </span>
    @if ($switchable ?? false)
        <x-filament::icon icon="heroicon-m-chevron-up-down" aria-hidden="true" class="kis-workspace-caret" />
    @endif
</span>
