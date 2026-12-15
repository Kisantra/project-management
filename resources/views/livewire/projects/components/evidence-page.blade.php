@php
    $page = $source['page'];
    $preview = route('projects.evidence.page', [
        'project' => $context->paper->project_id, 'evidence' => $doc['id'], 'page' => $page, 'v' => $doc['digest'] ?? null,
    ], false);
@endphp
<div class="ev-pdf" wire:ignore
    x-data="{
        zoom: 100, state: 'loading',
        resize(next) {
            const view = this.$refs.pageView
            const scale = next / this.zoom
            const x = (view.scrollLeft + view.clientWidth / 2) * scale - view.clientWidth / 2
            const y = (view.scrollTop + view.clientHeight / 2) * scale - view.clientHeight / 2
            this.zoom = next
            this.$nextTick(() => view.scrollTo(next === 100 ? 0 : x, next === 100 ? 0 : y))
        }
    }">
    <div class="ev-page-tools">
        <a href="{{ $url }}#page={{ $page }}" aria-label="Buka PDF halaman {{ $page }}" target="_blank" rel="noopener noreferrer">
            <x-heroicon-o-arrow-top-right-on-square/>Buka PDF
        </a>
        <div role="group" aria-label="Ukuran pratinjau PDF" x-show="state === 'ready'" x-cloak>
            <button type="button" aria-label="Perkecil halaman" title="Perkecil" x-on:click="resize(zoom - 25)" x-bind:disabled="zoom <= 50"><x-heroicon-m-minus/></button>
            <button type="button" aria-label="Sesuaikan lebar halaman" title="Sesuaikan lebar" x-on:click="resize(100)" x-text="zoom + '%'"></button>
            <button type="button" aria-label="Perbesar halaman" title="Perbesar" x-on:click="resize(zoom + 25)" x-bind:disabled="zoom >= 400"><x-heroicon-m-plus/></button>
        </div>
    </div>
    <div class="ev-page-view" x-ref="pageView" tabindex="0" role="region"
        aria-label="Pratinjau {{ $source['code'] }} halaman {{ $page }}" x-bind:aria-busy="state === 'loading' ? 'true' : 'false'">
        <div class="ev-page-status" role="status" x-show="state === 'loading'">
            <x-filament::loading-indicator/>Memuat halaman {{ $page }}…
        </div>
        <div class="ev-page-status" role="alert" x-show="state === 'failed'" x-cloak>
            <p>Pratinjau halaman {{ $page }} belum tersedia. Periksa berkas asli melalui Buka PDF.</p>
            <button type="button" x-on:click="state = 'loading'; $refs.image.src = $refs.image.dataset.preview">
                <x-heroicon-m-arrow-path/>Coba lagi
            </button>
        </div>
        <img x-ref="image" data-preview="{{ $preview }}" alt="{{ $doc['name'] }} · Halaman {{ $page }}"
            loading="lazy" decoding="async" draggable="false"
            x-on:load="state = 'ready'" x-on:error="state = 'failed'"
            x-effect="if (active === {{ $position }}) {
                if (!$el.hasAttribute('src')) $el.src = $el.dataset.preview
                zoom = 100
                $nextTick(() => $refs.pageView.scrollTo(0, 0))
            }"
            x-bind:style="{ width: zoom + '%' }" x-bind:class="{ 'ev-page-waiting': state !== 'ready' }">
    </div>
</div>
