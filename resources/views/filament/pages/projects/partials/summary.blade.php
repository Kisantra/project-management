@php
    $percentDone = $tot['items'] ? (int) round(100 * $tot['done'] / $tot['items']) : 0;
    $current = $steps->firstWhere('status', 'in_progress') ?? $steps->first(fn ($step) => $step->status !== 'completed');
    $others = $members->reject(fn ($member) => $member->id === $record->pic_id);
    $hasBrief = filled(trim(strip_tags((string) $record->description)));
    $queueLimit = 6;
    // Group adjacent items only so rejected documents and blocked tasks keep their priority.
    $queueGroups = $actionQueue->take($queueLimit)->chunkWhile(fn ($item, $key, $chunk) => $item['step']->id === $chunk->last()['step']->id);
@endphp
<div x-show="tab === 'ringkasan'" x-cloak role="tabpanel" id="pd-panel-ringkasan" aria-labelledby="pd-tab-ringkasan" tabindex="0" class="project-summary">
    <section class="summary-pulse" aria-label="Progres dan tenggat proyek">
        <div class="summary-completion">
            <h2 class="summary-caption">Progres checklist</h2>
            @if ($tot['items'])
                <div class="summary-measure">
                    <strong>{{ $percentDone }}<small>%</small></strong>
                    <span>{{ $tot['done'] }} dari {{ $tot['items'] }} item selesai</span>
                </div>
                <div class="pd-pbar" aria-hidden="true">
                    @foreach (['docsDone' => 'doc', 'tasksDone' => 'task', 'review' => 'review', 'open' => 'open'] as $key => $segment)
                        @if ($tot[$key])<i class="is-{{ $segment }}" style="flex: {{ $tot[$key] }}"></i>@endif
                    @endforeach
                </div>
                <div class="pd-legend">
                    @if ($tot['items'] > $tot['tasks'])<span><i class="is-doc"></i>{{ $tot['docsDone'] }} dokumen disetujui</span>@endif
                    @if ($tot['tasks'])<span><i class="is-task"></i>{{ $tot['tasksDone'] }} tugas selesai</span>@endif
                    @if ($tot['review'])<span><i class="is-review"></i>{{ $tot['review'] }} menunggu review</span>@endif
                    @if ($tot['open'])<span><i class="is-open"></i>{{ $tot['open'] }} terbuka</span>@endif
                </div>
            @else
                <p class="summary-value">Belum ada checklist</p>
            @endif
        </div>

        <div class="summary-milestone">
            <h2 class="summary-caption"><x-heroicon-o-queue-list />{{ match ($current?->status) { null => 'Tahapan proyek', 'in_progress' => 'Tahap berjalan', default => 'Tahap berikutnya' } }}</h2>
            @if ($current)
                <button type="button" class="summary-value summary-jump" x-on:click="goTo({{ $current->id }})">
                    <span>{{ $current->name }}</span><x-heroicon-m-arrow-up-right aria-hidden="true" />
                </button>
                <p class="summary-note">Tahap {{ $steps->search(fn ($step) => $step->id === $current->id) + 1 }} dari {{ $steps->count() }}</p>
            @else
                <p class="summary-value">{{ $steps->isEmpty() ? 'Belum ada tahapan' : 'Semua tahap selesai' }}</p>
            @endif
        </div>

        <div class="summary-deadline">
            <h2 class="summary-caption"><x-heroicon-o-calendar-days />Tenggat proyek</h2>
            @if ($record->due_date)
                <time class="summary-value" datetime="{{ $record->due_date->toDateString() }}">{{ $record->due_date->locale('id')->translatedFormat('j F Y') }}</time>
                @if ($dueText)<p class="summary-note pd-due-{{ $dueTone }}">{{ ucfirst($dueText) }}</p>@endif
            @else
                <p class="summary-value">Belum ditentukan</p>
            @endif
        </div>
    </section>

    <div class="summary-layout">
        <div class="summary-main">
            <section class="summary-panel" aria-labelledby="summary-queue-title">
                <header class="summary-head">
                    <h2 id="summary-queue-title">Perlu tindakan <span class="summary-count">{{ $actionQueue->count() }}</span></h2>
                    @if ($actionQueue->isNotEmpty())
                        <button type="button" class="summary-link" x-on:click="focusTab('alur', true); filter = 'open'; q = ''">
                            Buka checklist <x-heroicon-m-arrow-right />
                        </button>
                    @endif
                </header>
                @forelse ($queueGroups as $batch)
                    <div class="summary-batch">
                        <h3><span>{{ str_pad($batch->first()['step']->order, 2, '0', STR_PAD_LEFT) }}</span>{{ $batch->first()['step']->name }}</h3>
                        <ul>
                            @foreach ($batch as $item)
                                @php
                                    $isDoc = $item['kind'] === 'doc';
                                    $m = $item['model'];
                                    $name = $isDoc ? $m->name : $m->title;
                                @endphp
                                <li class="summary-item" wire:key="summary-{{ $item['kind'] }}-{{ $m->id }}">
                                    <span class="summary-item-name">
                                        <x-filament::icon :icon="$isDoc ? 'heroicon-o-document-text' : 'heroicon-o-clipboard-document-check'" aria-hidden="true" />
                                        <span>{{ $name }}</span>
                                    </span>
                                    <span class="pd-pill pd-badge pd-t-{{ $item['meta']['tone'] }}"><x-filament::icon :icon="$item['meta']['icon']" class="pd-pill-ic" />{{ $item['meta']['label'] }}</span>
                                    @if ($isDoc)
                                        <button type="button" class="pd-cta pd-cta-{{ $ctaVariant($item['action'], $item['step']->id) }}"
                                                aria-label="{{ $item['action'] }} dokumen {{ $name }}"
                                                x-on:click="$dispatch('open-modal', { id: 'document-modal-{{ $m->id }}' })">
                                            <x-filament::icon :icon="$cta[$item['action']]['icon']" class="pd-cta-ic" />{{ $item['action'] }}
                                        </button>
                                    @else
                                        <button type="button" class="pd-cta pd-cta-neutral" aria-label="Buka tugas {{ $name }}"
                                                x-on:click="goTo({{ $item['step']->id }}, 'pd-task-{{ $m->id }}')">Buka <x-heroicon-m-arrow-right class="pd-cta-ic" /></button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="summary-empty">
                        <x-filament::icon :icon="$tot['items'] ? 'heroicon-o-check-circle' : 'heroicon-o-clipboard-document-list'" />
                        {{ $tot['items'] ? 'Semua dokumen dan tugas sudah selesai.' : 'Belum ada dokumen atau tugas di proyek ini.' }}
                    </p>
                @endforelse
                @if ($actionQueue->count() > $queueLimit)
                    <button type="button" class="summary-more" x-on:click="focusTab('alur', true); filter = 'open'; q = ''">
                        Lihat {{ $actionQueue->count() - $queueLimit }} item lainnya di checklist <x-heroicon-m-arrow-right />
                    </button>
                @endif
            </section>

            @if ($groups)
                <section class="summary-panel" aria-labelledby="summary-stages-title">
                    <header class="summary-head">
                        <h2 id="summary-stages-title">Alur tahapan</h2>
                        <span class="summary-note">{{ $stepsDone }} dari {{ count($groups) }} tahap selesai</span>
                    </header>
                    <ol class="summary-stages">
                        @foreach ($groups as $g)
                            <li>
                                <button type="button" class="summary-stage" x-on:click="goTo({{ $g['step']->id }})">
                                    <span class="summary-node pd-t-{{ $g['meta']['tone'] }}">
                                        @if ($g['step']->status === 'completed')<x-heroicon-m-check />@else{{ str_pad($g['step']->order, 2, '0', STR_PAD_LEFT) }}@endif
                                    </span>
                                    <span class="summary-stage-text"><strong>{{ $g['step']->name }}</strong>
                                        @if ($g['block'])<small>{{ implode(' · ', $g['block']['parts']) }}</small>@endif
                                    </span>
                                    <span class="summary-stage-state">{{ $g['meta']['label'] }}@if ($g['total'])<small>{{ $g['done'] }}/{{ $g['total'] }} item</small>@endif</span>
                                    <x-heroicon-m-chevron-right class="summary-chevron" />
                                </button>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>

        <aside class="summary-side" aria-label="Rincian dan tim proyek">
            <section class="summary-panel summary-details">
                <header class="summary-head"><h2>Rincian proyek</h2></header>
                <dl class="summary-facts">
                    <div><dt>SOP</dt><dd>{{ $record->sop?->name ?? 'Tanpa SOP' }}</dd></div>
                    @if ($record->priority)
                        <div><dt>Prioritas</dt><dd>@if ($record->priority === 'urgent')<span class="pd-pill pd-t-bad">Mendesak</span>@else{{ $record->priority === 'low' ? 'Rendah' : ucfirst($record->priority) }}@endif</dd></div>
                    @endif
                    @if ($record->type)
                        <div><dt>Tipe</dt><dd>{{ ['single' => 'Satu kali', 'monthly' => 'Bulanan', 'yearly' => 'Tahunan'][$record->type] ?? ucwords(str_replace('_', ' ', $record->type)) }}</dd></div>
                    @endif
                    <div><dt>Departemen</dt><dd>{{ $record->department?->name ?? 'Belum ditentukan' }}</dd></div>
                    <div><dt>Dibuat</dt><dd>{{ $date($record->created_at) }}</dd></div>
                    <div><dt>Diperbarui</dt><dd>{{ $date($record->updated_at) }}</dd></div>
                </dl>
                <div class="summary-brief">
                    <h3>Brief proyek</h3>
                    @if ($hasBrief)<div class="prose prose-sm dark:prose-invert">{!! str($record->description)->sanitizeHtml() !!}</div>@endif
                    @unless ($isProjectLocked)
                        <a href="{{ \App\Filament\Resources\ProjectResource::getUrl('edit', ['record' => $record]) }}" class="summary-link">
                            <x-filament::icon :icon="$hasBrief ? 'heroicon-m-pencil-square' : 'heroicon-m-plus'" />{{ $hasBrief ? 'Edit brief' : 'Tambahkan brief' }}
                        </a>
                    @elseif (! $hasBrief)
                        <p class="summary-note">Belum ada brief.</p>
                    @endunless
                </div>
            </section>

            <section class="summary-panel">
                <header class="summary-head">
                    <h2>Tim proyek</h2>
                    <button type="button" class="summary-link" x-on:click="focusTab('tim', true)">Lihat tim <x-heroicon-m-arrow-right /></button>
                </header>
                <ul class="summary-people">
                    <li>
                        <span class="pd-av">@if ($record->pic)@include('livewire.projects.partials.avatar', ['user' => $record->pic])@else<x-heroicon-o-user />@endif</span>
                        <span><strong>{{ $record->pic?->name ?? 'Belum ditentukan' }}</strong><small>Penanggung jawab (PIC)</small></span>
                    </li>
                    @foreach ($others->take(5) as $member)
                        <li><span class="pd-av">@include('livewire.projects.partials.avatar', ['user' => $member])</span><span>{{ $member->name }}</span></li>
                    @endforeach
                </ul>
                @if ($others->count() > 5)
                    <button type="button" class="summary-more" x-on:click="focusTab('tim', true)">Lihat {{ $others->count() - 5 }} anggota lainnya <x-heroicon-m-arrow-right /></button>
                @endif
            </section>

            @if (! empty($deliverables))
                <section class="summary-panel">
                    <header class="summary-head">
                        <h2>Berkas hasil <span class="summary-count">{{ count($deliverables) }}</span></h2>
                        <button type="button" class="summary-link" x-on:click="focusTab('hasil', true)">Lihat semua <x-heroicon-m-arrow-right /></button>
                    </header>
                    <ul class="summary-files">
                        @foreach (array_slice($deliverables, 0, 3) as $file)
                            <li><x-heroicon-o-document />
                                <span>{{ $file['name'] }}@if ($file['size'])<small>{{ number_format($file['size'] / 1024, 0) }} KB</small>@endif</span>
                                @if ($file['url'])<a href="{{ $file['url'] }}" target="_blank" rel="noopener" class="summary-link" aria-label="Unduh {{ $file['name'] }}"><x-heroicon-m-arrow-down-tray /></a>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</div>
