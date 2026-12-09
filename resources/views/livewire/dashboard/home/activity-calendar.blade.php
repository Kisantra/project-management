@php($hint = $data['total'] ? 'Pilih tanggal untuk melihat rincian.' : 'Belum ada aktivitas tercatat dalam periode ini.')
{{-- Livewire keeps its lazy placeholder's div. Alpine belongs to the calendar inside it. --}}
<div>
<section class="kis-card desk-contributions" aria-labelledby="activity-calendar-title"
    style="--weeks: {{ $data['weeks'] }}" x-data="{
        date: '', label: '', readout: '', selection: '', detail: null, busy: false, failed: false, requestId: 0, requestedPage: 1,
        atStart: true, atEnd: true,
        init() {
            this.$wire.$hook('commit', ({commit, fail}) => {
                if (!commit.calls.some(call => call.method === 'activityDay')) return;
                const id = this.requestId;
                fail(() => {
                    if (id !== this.requestId) return;
                    this.busy = false;
                    this.failed = true;
                });
            });
        },
        edges() {
            const scroller = this.$refs.scroller;
            this.atStart = scroller.scrollLeft <= 1;
            this.atEnd = scroller.scrollLeft + scroller.clientWidth >= scroller.scrollWidth - 1;
        },
        scroll(direction) {
            const scroller = this.$refs.scroller;
            scroller.scrollBy({left: direction * scroller.clientWidth * .85,
                behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
        },
        point(button) {
            this.readout = button?.getAttribute('aria-label') ?? '';
        },
        focusDay(button) {
            this.$refs.days.querySelector('[tabindex=\'0\']')?.setAttribute('tabindex', '-1');
            button.tabIndex = 0;
            this.point(button);
        },
        navigate(event) {
            const buttons = Array.from(this.$refs.days.querySelectorAll('button'));
            const index = buttons.indexOf(event.target);
            const destination = { ArrowLeft: index - 7, ArrowRight: index + 7, ArrowUp: index - 1,
                ArrowDown: index + 1, Home: 0, End: buttons.length - 1 }[event.key];
            if (destination === undefined || index < 0) return;
            event.preventDefault();
            buttons[Math.max(0, Math.min(destination, buttons.length - 1))].focus();
        },
        select(button) {
            if (!button) return;
            if (this.date === button.dataset.date) {
                this.close();
                return;
            }
            this.$refs.days.querySelector('[aria-pressed=true]')?.setAttribute('aria-pressed', 'false');
            button.setAttribute('aria-pressed', 'true');
            this.date = button.dataset.date;
            this.label = button.dataset.label;
            this.selection = button.getAttribute('aria-label');
            this.detail = null;
            this.load(1);
        },
        async load(page) {
            const id = ++this.requestId;
            this.requestedPage = page;
            this.failed = false;
            this.busy = true;
            try {
                const result = await this.$wire.activityDay(this.date, page);
                if (id === this.requestId) {
                    this.detail = result;
                    this.failed = !result;
                }
            } catch {
                if (id === this.requestId) this.failed = true;
            } finally {
                if (id === this.requestId) this.busy = false;
            }
        },
        close() {
            this.requestId++;
            const cell = this.$refs.days.querySelector('[aria-pressed=true]');
            cell?.setAttribute('aria-pressed', 'false');
            cell?.focus({preventScroll: true});
            this.date = '';
            this.selection = '';
            this.detail = null;
            this.busy = false;
        }
    }" x-init="$nextTick(() => { $refs.scroller.scrollLeft = $refs.scroller.scrollWidth; edges() })">
    <header class="kis-card__head">
        <div>
            <h2 class="kis-card__title" id="activity-calendar-title">{{ $mine ? 'Aktivitas saya' : 'Aktivitas ruang kerja' }}</h2>
            <p class="kis-card__sub">{{ $data['range'] }}</p>
        </div>
        <p class="desk-contribution-total"><strong>{{ number_format($data['total'], 0, ',', '.') }}</strong> aktivitas <span>· {{ $data['activeDays'] }} hari aktif</span></p>
    </header>

    <div class="desk-contribution-chart">
        <div class="desk-contribution-axis" aria-hidden="true">
            @foreach (['Sen', '', 'Rab', '', 'Jum', '', 'Min'] as $day)<span>{{ $day }}</span>@endforeach
        </div>
        <div class="desk-contribution-scroll" x-ref="scroller" @scroll.passive="edges()" x-resize="if (atEnd) $el.scrollLeft = $el.scrollWidth; edges()">
            <div class="desk-contribution-plot">
                <div class="desk-contribution-months" aria-hidden="true">
                    @foreach ($data['months'] as $col => $month)<span @class(['is-last' => $col === $data['weeks']]) style="grid-column: {{ $col }}">{{ $month }}</span>@endforeach
                </div>
                <div class="desk-contribution-days" role="group" aria-label="Aktivitas per hari" x-ref="days"
                    @keydown="navigate($event)" @focusin="focusDay($event.target)" @focusout="point(null)"
                    @mouseover="point($event.target.closest('button'))" @mouseleave="point(null)"
                    @click="select($event.target.closest('button'))">
                    @foreach ($data['days'] as $day)
                        @if ($day)
                            <button type="button" data-date="{{ $day['date'] }}" data-label="{{ $day['label'] }}" data-level="{{ $day['level'] }}"
                                aria-label="{{ $day['label'] }} · {{ number_format($day['count'], 0, ',', '.') }} aktivitas"
                                aria-pressed="false" aria-controls="activity-day-detail" tabindex="{{ $day['date'] === $data['today'] ? 0 : -1 }}"
                                @if ($day['date'] === $data['today']) aria-current="date" @endif></button>
                        @else
                            <span aria-hidden="true"></span>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="desk-contribution-footer">
        <div class="desk-contribution-scroll-actions" x-show="!atStart || !atEnd" x-cloak>
            <button type="button" @click="scroll(-1)" :disabled="atStart" aria-label="Geser ke minggu sebelumnya"><x-heroicon-m-chevron-left /></button>
            <button type="button" @click="scroll(1)" :disabled="atEnd" aria-label="Geser ke minggu berikutnya"><x-heroicon-m-chevron-right /></button>
        </div>
        <span class="desk-contribution-readout" x-text="readout || selection || $el.dataset.default" data-default="{{ $hint }}">{{ $hint }}</span>
        <div class="desk-contribution-legend" role="img" aria-label="Lima tingkat aktivitas per hari. Nol, 1–3, 4–9, 10–24, dan 25 atau lebih.">
            Sedikit
            @foreach (['0', '1–3', '4–9', '10–24', '25 atau lebih'] as $level => $range)
                <i data-level="{{ $level }}" title="{{ $range }} aktivitas" aria-hidden="true"></i>
            @endforeach
            Banyak
        </div>
    </div>

    <div id="activity-day-detail" class="desk-contribution-detail" x-show="date" x-cloak>
        <div class="desk-contribution-detail-head">
            <div>
                <h3 x-text="label"></h3>
                @unless ($mine)
                    <p class="desk-contribution-summary" x-show="!busy && !failed && detail?.total"
                       x-text="detail ? detail.total.toLocaleString('id-ID') + ' aktivitas dari ' + detail.userCount.toLocaleString('id-ID') + ' pengguna' : ''"></p>
                @endunless
            </div>
            <button type="button" @click="close()" aria-label="Tutup rincian aktivitas"><x-heroicon-m-x-mark /></button>
        </div>
        <div aria-live="polite" :aria-busy="busy">
            <p class="desk-empty" x-show="busy">Memuat aktivitas…</p>
            <div class="desk-empty" x-show="!busy && failed">Rincian belum bisa dimuat. <button type="button" class="kis-card__link" @click="load(requestedPage)">Coba lagi</button></div>
            <p class="desk-empty" x-show="!busy && !failed && detail?.total === 0">Tidak ada aktivitas tercatat pada tanggal ini.</p>
            <ol x-show="!busy && !failed && detail?.total" @class(['desk-contribution-people' => ! $mine])>
                <template x-for="row in detail?.rows ?? []" :key="row.id">
                    @if ($mine)
                        <li><time x-text="row.time"></time><div><b x-text="row.user"></b><p x-text="row.text"></p></div></li>
                    @else
                        <li>
                            <span class="desk-avatar" aria-hidden="true" x-text="row.initials"></span>
                            <b x-text="row.user"></b>
                            <span class="desk-contribution-count"><b x-text="row.count.toLocaleString('id-ID')"></b> aktivitas</span>
                        </li>
                    @endif
                </template>
            </ol>
        </div>
        <nav class="desk-contribution-pager" aria-label="Halaman aktivitas harian" x-show="detail?.lastPage > 1 && !failed">
            <span x-text="'Halaman ' + detail?.page + ' dari ' + detail?.lastPage"></span>
            <button type="button" aria-label="Halaman sebelumnya" @click="load(detail.page - 1)" :disabled="busy || detail?.page <= 1"><x-heroicon-m-chevron-left /></button>
            <button type="button" aria-label="Halaman berikutnya" @click="load(detail.page + 1)" :disabled="busy || detail?.page >= detail?.lastPage"><x-heroicon-m-chevron-right /></button>
        </nav>
    </div>
</section>
</div>
