@php use App\Livewire\Dashboard\Home\Section; @endphp

<x-filament-panels::page>
    <div class="home-desk" x-data="{ view: '{{ $canSeeProjects ? 'proyek' : 'pajak' }}' }">
        <header class="desk-header">
            <div class="desk-identity">
                @if ($workspace)
                    <x-workspace-avatar :workspace="$workspace" />
                @endif
                <div>
                    <p class="desk-identity-label">Workspace aktif</p>
                    <h1>{{ $workspace?->name ?? 'Belum ada workspace' }}</h1>
                    <p class="desk-identity-meta">
                        <span>{{ $greeting }}, {{ $firstName }}</span>
                        <span class="desk-date"><x-heroicon-o-calendar-days />{{ $dateLabel }}</span>
                    </p>
                </div>
            </div>
            <div class="desk-switch" role="group" aria-label="Lingkup dashboard">
                @foreach (['kantor' => ['heroicon-o-building-office-2', 'Ruang kerja'], 'saya' => ['heroicon-o-user', 'Saya']] as $key => [$icon, $label])
                    <button type="button" wire:click="setScope('{{ $key }}')" wire:loading.attr="disabled" wire:target="setScope"
                            aria-pressed="{{ $this->scope === $key ? 'true' : 'false' }}">
                        <x-filament::icon :icon="$icon" />{{ $label }}
                    </button>
                @endforeach
            </div>
        </header>

        @if ($home['cards'])
        <section aria-label="Prioritas hari ini" class="desk-metrics" style="--metric-count: {{ count($home['cards']) }}">
            @foreach (collect($home['cards'])->sortByDesc('alert') as $card)
                <a href="{{ $card['url'] }}" wire:key="metric-{{ $card['key'] }}-{{ $this->scope }}"
                   @class(['desk-metric', 'is-alert' => $card['alert']])>
                    <span class="desk-metric-label"><x-filament::icon :icon="$card['icon']" />{{ $card['label'] }}</span>
                    <span class="desk-metric-value"><strong>{{ number_format($card['value'], 0, ',', '.') }}</strong> {{ $card['unit'] }}</span>
                    <span class="desk-metric-note" title="{{ $card['sub'] }}">{{ $card['sub'] }}</span>
                    <x-heroicon-m-arrow-up-right class="desk-metric-link" />
                </a>
            @endforeach
        </section>
        @endif

        @if ($canSeeProjects)
            @livewire(Section::class, ['section' => 'portfolio', 'scope' => $this->scope], key('portfolio-' . $workspace?->id . '-' . $this->scope))
        @endif

        @livewire(Section::class, ['section' => 'activity-calendar', 'scope' => $this->scope], key('activity-calendar-' . $this->scope))

        <div class="desk-layout" wire:loading.class="is-updating" wire:target="setScope">
            @if ($canSeeProjects || $canSeeTax)
            <div class="desk-analysis">
                <div class="desk-analysis-nav">
                @if ($canSeeTax && $canSeeProjects)
                    <div class="desk-tabs" role="tablist" aria-label="Bidang analisis"
                         x-on:keydown.arrow-left.prevent="view = view === 'proyek' ? 'pajak' : 'proyek'; $refs[view].focus()"
                         x-on:keydown.arrow-right.prevent="view = view === 'proyek' ? 'pajak' : 'proyek'; $refs[view].focus()">
                        @foreach (['proyek' => ['heroicon-o-briefcase', 'Proyek'], 'pajak' => ['heroicon-o-receipt-percent', 'Perpajakan']] as $key => [$icon, $label])
                            <button type="button" role="tab" x-ref="{{ $key }}" id="desk-tab-{{ $key }}" aria-controls="desk-{{ $key }}"
                                    x-bind:aria-selected="view === '{{ $key }}'" x-bind:tabindex="view === '{{ $key }}' ? 0 : -1" x-on:click="view = '{{ $key }}'">
                                <x-filament::icon :icon="$icon" />{{ $label }}
                            </button>
                        @endforeach
                    </div>
                @endif
                    <a href="#desk-schedule" class="desk-agenda-jump"><x-heroicon-o-calendar-days />Agenda</a>
                </div>
                <div class="desk-views">
                    @if ($canSeeProjects)
                    <div id="desk-proyek" class="desk-view" @if ($canSeeTax) role="tabpanel" aria-labelledby="desk-tab-proyek" @endif
                         x-show="view === 'proyek'" x-bind:inert="view !== 'proyek'" x-transition:enter="desk-enter" x-transition:enter-start="desk-initial"
                         x-transition:leave="desk-exit" x-transition:leave-end="desk-dismiss">
                        @livewire(Section::class, ['section' => 'flow', 'scope' => $this->scope], key('flow-' . $this->scope))
                        @livewire(Section::class, ['section' => 'status', 'scope' => $this->scope], key('status-' . $this->scope))
                        @if ($canSeeTeam)
                            @livewire(Section::class, ['section' => 'workload', 'scope' => $this->scope], key('workload-' . $this->scope))
                        @endif
                    </div>
                    @endif
                    @if ($canSeeTax)
                        <div id="desk-pajak" class="desk-view" @if ($canSeeProjects) role="tabpanel" aria-labelledby="desk-tab-pajak" @endif x-show="view === 'pajak'" x-bind:inert="view !== 'pajak'" x-cloak
                             x-transition:enter="desk-enter" x-transition:enter-start="desk-initial"
                             x-transition:leave="desk-exit" x-transition:leave-end="desk-dismiss">
                            @foreach (['compliance', 'ontime', 'ppn', 'clients'] as $section)
                                @livewire(Section::class, ['section' => $section, 'scope' => $this->scope], key($section . '-' . $this->scope))
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
            @endif
            <aside @if (! $canSeeProjects && ! $canSeeTax) style="grid-column: 1 / -1" @endif id="desk-schedule" tabindex="-1" class="desk-rail" aria-label="Agenda dan aktivitas"
                   x-resize="$el.style.setProperty('--desk-rail-height', $height + 'px')">
                @livewire(Section::class, ['section' => 'agenda', 'scope' => $this->scope], key('agenda-' . $this->scope))
                @livewire(Section::class, ['section' => 'activity', 'scope' => $this->scope], key('activity-' . $this->scope))
            </aside>
        </div>
    </div>
</x-filament-panels::page>
