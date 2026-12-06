@php
    $papers = $record->workingPaperDefinitions();
    $steps = $record->steps;
    $tasks = $steps->sum(fn ($step) => $step->tasks->count());
    $documents = $steps->sum(fn ($step) => $step->requiredDocuments->count());
@endphp
<div class="sop-preview">
    <p class="sop-preview-meta">{{ $steps->count() }} tahapan <span>·</span> {{ $tasks }} tugas <span>·</span> {{ $documents }} dokumen <span>·</span> {{ count($papers) }} kertas kerja</p>
    @if ($steps->isEmpty())
        <p class="sop-preview-empty">Belum ada tahapan dalam SOP ini.</p>
    @else
        <ol class="sop-outline">
            @foreach ($steps as $step)
                <li>
                    <span class="sop-step-number" aria-hidden="true">{{ $loop->iteration }}</span>
                    <div><h3>{{ $step->name }}</h3>
                        @if ($step->tasks->isEmpty() && $step->requiredDocuments->isEmpty())
                            <p class="sop-preview-empty">Belum ada tugas atau dokumen.</p>
                        @else
                            <div class="sop-step-detail">
                                @if ($step->tasks->isNotEmpty())
                                    <div><h4>Tugas</h4><ul>@foreach ($step->tasks as $task)<li>{{ $task->title }}</li>@endforeach</ul></div>
                                @endif
                                @if ($step->requiredDocuments->isNotEmpty())
                                    <div><h4>Dokumen wajib</h4><ul>@foreach ($step->requiredDocuments as $document)<li>{{ $document->name }}</li>@endforeach</ul></div>
                                @endif
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
    @if ($papers)
        <section class="sop-paper-preview" aria-label="Kertas kerja bawaan">
            <h3>Kertas kerja bawaan</h3>
            <ul>@foreach ($papers as $code => $paper)
                <li><b>{{ $paper['index'] }}</b><span>{{ $paper['label'] }}@if ($code === 'L' && $record->working_paper_framework)<small>{{ $record->working_paper_framework }}</small>@endif</span></li>
            @endforeach</ul>
        </section>
    @endif
</div>
