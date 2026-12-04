@php
    $notes = app(\App\Services\Projects\AnalysisNotes::class)->forDisplay($point);
    $groups = collect(\App\Models\WorkingPaperIssueExplanation::GROUPS)
        ->map(fn ($keys) => array_filter($keys, fn ($key) => filled($point[$key] ?? null)))
        ->filter();
@endphp
@forelse ($groups as $group => $keys)
    <section class="wp-note-group">
        <h4>{{ $group }}</h4>
        <dl>
            @foreach ($keys as $key)
                <div @class(['wp-note', 'wp-note-conclusion' => $key === 'preliminary_conclusion', 'wp-note-request' => $key === 'client_needs'])>
                    <dt>
                        @if ($key === 'client_needs')<x-heroicon-o-clock class="pd-ic"/>@endif
                        {{ $key === 'client_needs' ? 'Menunggu dari klien' : $fields[$key] }}
                    </dt>
                    <dd class="wp-prose">{!! $notes[$key] !!}</dd>
                </div>
            @endforeach
        </dl>
    </section>
@empty
    <p class="wp-muted">Belum ada catatan analisis untuk poin ini.</p>
@endforelse
