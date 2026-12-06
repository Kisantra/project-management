<section class="pd-team" aria-labelledby="pd-team-title">
    <header class="pd-team-head">
        <div class="pd-team-heading">
            <h2 id="pd-team-title">Tim proyek</h2>
            <span class="pd-team-count">{{ $members->count() }} anggota</span>
        </div>
        @if ($canManage)
            <x-filament::button type="button" icon="heroicon-m-plus" wire:click="mountAction('addMembers')">
                Tambah anggota
            </x-filament::button>
        @endif
    </header>

    <div class="pd-team-layout">
        <livewire:projects.components.project-person-in-charge :project="$project" />

        <section class="pd-team-directory" aria-labelledby="pd-roster-title" x-data="{ query: '' }">
            <header class="pd-team-toolbar">
                <h3 id="pd-roster-title">Anggota tim</h3>
                @if ($members->count() > 1)
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" inline-prefix class="pd-roster-search">
                        <x-filament::input type="search" inline-prefix x-model="query"
                            aria-label="Cari anggota tim berdasarkan nama, email, atau peran" placeholder="Cari anggota tim" />
                    </x-filament::input.wrapper>
                @endif
            </header>
            @if ($members->isEmpty())
                <p class="pd-team-empty"><x-heroicon-o-users aria-hidden="true" />Belum ada anggota tim di proyek ini.</p>
            @else
                <ul class="pd-team-grid" aria-label="Anggota tim">
                    @foreach ($members as $assignments)
                        @php
                            $user = $assignments->first();
                            $roles = $assignments->pluck('pivot.role')->filter()->unique()
                                ->map(fn ($role) => ucfirst(str_replace(['_', '-'], ' ', $role)))->join(' · ');
                            $roleLabel = $roles ?: ($user->displayTitle() ?: 'Anggota tim');
                        @endphp
                        <li class="pd-team-card" wire:key="project-member-{{ $user->id }}"
                            data-search="{{ mb_strtolower($user->name.' '.$user->email.' '.$roleLabel) }}"
                            :hidden="{{ $members->count() }} > 1 && !$el.dataset.search.includes(query.trim().toLowerCase())">
                            <div class="pd-team-person">
                                <span class="pd-av pd-team-avatar" aria-hidden="true">@include('livewire.projects.partials.avatar', ['user' => $user])</span>
                                <div class="pd-team-identity">
                                    <h4 class="pd-team-name">{{ $user->name }}</h4>
                                    <p class="pd-team-role">{{ $roleLabel }}</p>
                                </div>
                                @if ($canManage)
                                    <x-filament::dropdown placement="bottom-end">
                                        <x-slot name="trigger">
                                            <x-filament::icon-button icon="heroicon-m-ellipsis-horizontal" color="gray" :label="'Opsi anggota '.$user->name" />
                                        </x-slot>
                                        <x-filament::dropdown.list>
                                            <x-filament::dropdown.list.item icon="heroicon-o-user-minus" color="danger"
                                                wire:click="mountAction('removeMember', { user: {{ $user->id }} })">
                                                Keluarkan dari tim
                                            </x-filament::dropdown.list.item>
                                        </x-filament::dropdown.list>
                                    </x-filament::dropdown>
                                @endif
                            </div>
                            <a class="pd-team-contact" href="mailto:{{ $user->email }}">
                                <x-heroicon-o-envelope aria-hidden="true" /><span>{{ $user->email }}</span>
                            </a>
                            @if ($user->last_comment_at)
                                <p class="pd-team-last">Komentar terakhir <time datetime="{{ $user->last_comment_at->toAtomString() }}">{{ $user->last_comment_at->locale('id')->diffForHumans() }}</time></p>
                            @endif
                            <footer class="pd-team-stats">
                                <span><x-heroicon-o-chat-bubble-left aria-hidden="true" />{{ $user->comments_count }} komentar</span>
                                <span><x-heroicon-o-document-text aria-hidden="true" />{{ $user->submitted_documents_count }} dokumen</span>
                            </footer>
                        </li>
                    @endforeach
                </ul>
                <div class="pd-team-no-results" role="status">
                    <p>Anggota tidak ditemukan.</p>
                    <button type="button" class="pd-team-link" x-on:click="query = ''; $el.closest('section').querySelector('input[type=search]').focus()">Hapus pencarian</button>
                </div>
            @endif
        </section>
    </div>

    <x-filament-actions::modals />
</section>
