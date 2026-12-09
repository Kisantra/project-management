<div>
    <div class="desk-portfolio" x-data="kisProjectPortfolio(@js($data))">
        <section class="kis-card desk-portfolio-card" aria-labelledby="desk-completion-title">
            <header class="desk-portfolio-head">
                <div>
                    <h2 id="desk-completion-title">Penyelesaian proyek</h2>
                    <p>{{ $mine ? 'Proyek saya' : 'Proyek workspace' }} · Klien aktif</p>
                </div>
                <x-heroicon-o-chart-pie class="desk-portfolio-icon" />
            </header>
            @if ($data['total'])
                <div class="desk-completion-body">
                    <div class="desk-completion-ring">
                        <svg viewBox="0 0 144 144" aria-hidden="true" x-on:mouseleave="inspected = null">
                            <circle class="desk-ring-track" cx="72" cy="72" r="59" />
                            @foreach ($data['labels'] as $key => $label)
                                @php($index = $loop->index)
                                <circle class="desk-ring-segment" data-status="{{ $key }}" cx="72" cy="72" r="59" pathLength="100" transform="rotate(-90 72 72)"
                                        x-bind:style="{ display: segments[{{ $index }}].count ? null : 'none' }"
                                        x-bind:stroke-dasharray="segments[{{ $index }}].share + ' 100'"
                                        x-bind:stroke-dashoffset="-segments[{{ $index }}].offset"
                                        x-bind:class="{ 'is-muted': (inspected || status) && (inspected || status) !== '{{ $key }}', 'is-emphasized': (inspected || status) === '{{ $key }}' }"
                                        x-on:mouseenter="inspected = '{{ $key }}'" x-on:click="selectStatus('{{ $key }}')" />
                            @endforeach
                        </svg>
                        <div class="desk-ring-center" aria-hidden="true">
                            <strong x-text="percent(center.share)"></strong>
                            <span x-text="center.label"></span>
                        </div>
                    </div>
                    <div class="desk-completion-key">
                        <p class="desk-portfolio-total" aria-live="polite"><strong x-text="number(statusBase)">{{ number_format($data['total'], 0, ',', '.') }}</strong> proyek<span class="sr-only" x-text="selectedSop ? ' dengan SOP ' + selectedSop.name : ', semua SOP'"></span></p>
                        <div class="desk-completion-options" role="group" aria-label="Filter distribusi SOP menurut status">
                            @foreach ($data['labels'] as $key => $label)
                                <button type="button" data-status="{{ $key }}" x-bind:disabled="!segments[{{ $loop->index }}].count"
                                        x-bind:aria-pressed="status === '{{ $key }}'" x-on:click="selectStatus('{{ $key }}')"
                                        x-on:mouseenter="inspected = '{{ $key }}'" x-on:mouseleave="inspected = null"
                                        x-on:focus="inspected = '{{ $key }}'" x-on:blur="inspected = null">
                                    <i aria-hidden="true"></i><span>{{ $label }}</span>
                                    <b x-text="number(segments[{{ $loop->index }}].count)"></b>
                                    <span class="sr-only" x-text="'proyek, ' + percent(segments[{{ $loop->index }}].share)"></span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
                <footer class="desk-portfolio-foot">
                    <span class="desk-chart-hint" x-show="sop === null"><x-heroicon-o-cursor-arrow-rays />Pilih status untuk memfilter SOP</span>
                    <button type="button" class="desk-filter-clear" x-show="sop !== null" x-cloak x-on:click="selectSop(sop)" aria-label="Hapus filter SOP">
                        <span x-text="selectedSop?.name"></span><x-heroicon-m-x-mark />
                    </button>
                </footer>
            @else
                <p class="desk-portfolio-empty">{{ $mine ? 'Belum ada proyek klien aktif yang ditugaskan kepada Anda di workspace ini.' : 'Belum ada proyek klien aktif dalam cakupan akses Anda.' }}</p>
            @endif
        </section>

        <section class="kis-card desk-portfolio-card" aria-labelledby="desk-sop-title">
            <header class="desk-portfolio-head">
                <div>
                    <h2 id="desk-sop-title">Distribusi SOP</h2>
                    <p aria-live="polite"><span x-text="statusLabel">Semua status</span> · <span x-text="number(sopBase)">{{ number_format($data['total'], 0, ',', '.') }}</span> proyek</p>
                </div>
                @if ($data['total'])
                    <div class="desk-range" role="group" aria-label="Satuan distribusi SOP">
                        <button type="button" x-bind:aria-pressed="unit === 'count'" x-on:click="unit = 'count'">Jumlah</button>
                        <button type="button" aria-label="Persentase" x-bind:aria-pressed="unit === 'percent'" x-on:click="unit = 'percent'">%</button>
                    </div>
                @endif
            </header>
            @if ($data['total'])
                <div class="desk-sop-list" role="group" aria-label="Filter penyelesaian proyek menurut SOP">
                    <template x-for="row in visibleRows" :key="row.id">
                        <button type="button" class="desk-sop-row" x-bind:aria-pressed="sop === row.id" x-on:click="selectSop(row.id)"
                                x-bind:title="row.name + ' · ' + number(row.count) + ' proyek (' + percent(row.count / sopBase * 100) + ')'">
                            <span class="desk-sop-name" x-text="row.name"></span>
                            <strong x-text="unit === 'count' ? number(row.count) : percent(row.count / sopBase * 100)"></strong>
                            <span class="desk-sop-track" aria-hidden="true"><i x-bind:style="{ width: (row.count / sopBase * 100) + '%' }"></i></span>
                        </button>
                    </template>
                </div>
                <footer class="desk-portfolio-foot desk-sop-foot">
                    <button type="button" class="desk-filter-clear" x-show="status" x-cloak x-on:click="selectStatus(status)" aria-label="Hapus filter status">
                        <span x-text="statusLabel"></span><x-heroicon-m-x-mark />
                    </button>
                    <span class="desk-chart-hint" x-show="!status"><x-heroicon-o-adjustments-horizontal />Pilih SOP untuk melihat status</span>
                    <button type="button" class="desk-portfolio-more" x-show="distribution.length > 4" x-cloak
                            x-bind:aria-expanded="expanded" x-on:click="expanded = !expanded">
                        <span x-text="expanded ? 'Ringkas' : '+' + (distribution.length - 4) + ' lainnya'"></span><x-heroicon-m-chevron-down />
                    </button>
                </footer>
            @else
                <p class="desk-portfolio-empty">Distribusi SOP akan muncul setelah ada proyek dalam lingkup ini.</p>
            @endif
        </section>
    </div>
</div>
