@php($sections = array_values($getChildComponentContainer()->getComponents()))
<div class="workflow-editor"
     x-data="{
        current: @js($sections[0]->getId()),
        sync() {
            const panels = [...this.$refs.body.querySelectorAll(':scope > section')];
            const reached = panels.filter(panel => panel.getBoundingClientRect().top <= 170);
            const atEnd = window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2;
            this.current = (atEnd ? panels[panels.length - 1] : reached.pop() || panels[0]).id;
        },
        go(id) {
            const section = document.getElementById(id);
            section.focus({preventScroll: true});
            section.scrollIntoView({behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
            this.current = id;
        }
     }" x-init="$nextTick(() => sync())" x-on:scroll.window.throttle.100ms="sync()">
    <nav class="workflow-index" aria-label="Bagian formulir">
        <p>Bagian formulir</p>
        @foreach ($sections as $section)
            <a href="#{{ $section->getId() }}" x-on:click.prevent="go(@js($section->getId()))"
               x-bind:aria-current="current === @js($section->getId()) ? 'location' : null">
                <x-filament::icon :icon="$section->getIcon()" class="workflow-nav-icon"/>
                <span>{{ $section->getHeading() }}</span>
            </a>
        @endforeach
    </nav>
    <div class="workflow-body" x-ref="body">
        @foreach ($sections as $section)
            <section id="{{ $section->getId() }}" tabindex="-1" aria-labelledby="{{ $section->getId() }}-heading">
                <header>
                    <h2 id="{{ $section->getId() }}-heading">{{ $section->getHeading() }}</h2>
                    @if (filled($description = $section->getDescription()))<p>{{ $description }}</p>@endif
                </header>
                {{ $section->getChildComponentContainer() }}
            </section>
        @endforeach
    </div>
</div>
