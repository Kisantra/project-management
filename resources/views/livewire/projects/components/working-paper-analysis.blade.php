@php
    $notes = app(\App\Services\Projects\AnalysisNotes::class)->forDisplay($point);
    $groups = collect(\App\Models\WorkingPaperIssueExplanation::GROUPS)
        ->map(fn ($keys) => array_filter($keys, fn ($key) => filled($point[$key] ?? null) || ($key === 'source_note' && $sourceFiles->isNotEmpty())))
        ->filter();
@endphp
@forelse ($groups as $group => $keys)
    <section @class(['wp-note-group', 'wp-note-basis' => in_array('source_note', $keys) && in_array('facts', $keys)])>
        <h4>{{ $group }}</h4>
        <dl>
            @foreach ($keys as $key)
                <div @class(['wp-note', 'wp-note-sources' => $key === 'source_note'])>
                    <dt>
                        {{ $key === 'client_needs' ? 'Menunggu dari klien' : $fields[$key] }}
                    </dt>
                    @if ($key === 'source_note' && $sourceFiles->isNotEmpty())
                        <dd>
                            @include('livewire.projects.components.working-paper-point-sources', ['details' => false])
                            @if (filled($point['source_note'] ?? null))
                                <details class="wp-source-note">
                                    <summary><x-heroicon-m-chevron-right class="wp-chevron" aria-hidden="true"/>Catatan sumber</summary>
                                    <div class="wp-prose">{!! $notes[$key] !!}</div>
                                </details>
                            @endif
                        </dd>
                    @else
                        <dd class="wp-prose">{!! $notes[$key] !!}</dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </section>
@empty
    <p class="wp-muted">Belum ada catatan analisis untuk poin ini.</p>
@endforelse
