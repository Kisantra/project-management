@php
    $options = \App\Models\Workspace::availableTo($user)->select(['id', 'name', 'avatar_path'])
        ->withCount('members')->orderBy('name')->orderBy('id')->get();
    $active = $user->activeWorkspace();
    $canManage = $user->canManageWorkspaces();
@endphp

@if ($options->isEmpty() && ! $canManage)
    <a {{ \Filament\Support\generate_href_html(filament()->getHomeUrl()) }}>
        <x-filament-panels::logo />
    </a>
@else
    <div
        class="kis-workspace-picker"
        x-data="{
            open: false,
            show() {
                this.open = true
                this.$nextTick(() => (this.$refs.panel.querySelector('[aria-current=true]') ?? this.$refs.panel.querySelector('button, a'))?.focus())
            },
            dismiss() {
                this.open = false
                this.$refs.trigger.focus()
            }
        }"
        x-id="['workspace-options']"
        x-on:click.outside="open = false"
        x-on:focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) open = false"
        x-on:keydown.escape="if (open) { $event.stopPropagation(); dismiss() }"
        x-effect="if (! $store.sidebar.isOpen) open = false"
    >
        <button
            type="button"
            class="kis-workspace-trigger"
            x-ref="trigger"
            aria-label="Ganti workspace{{ $active ? ', workspace aktif '.$active->name : '' }}"
            x-bind:aria-expanded="open.toString()"
            x-bind:aria-controls="$id('workspace-options')"
            x-on:click="open ? dismiss() : show()"
            x-on:keydown.down.prevent="show()"
        >
            @include('filament.brand.logo', ['workspaceLabel' => $active?->name ?? 'Belum ditetapkan', 'switchable' => true])
        </button>

        <div
            x-cloak x-show="open" x-ref="panel"
            x-bind:id="$id('workspace-options')"
            x-on:keydown.down.prevent="$focus.wrap().next()"
            x-on:keydown.up.prevent="$focus.wrap().previous()"
            x-on:keydown.home.prevent="$focus.first()"
            x-on:keydown.end.prevent="$focus.last()"
            x-transition.opacity.duration.100ms
            class="kis-workspace-options"
            role="group"
            aria-label="Pilih workspace"
        >
            @if ($options->isNotEmpty())
                <p class="kis-workspace-caption">Pilih workspace</p>
                <form method="POST" class="kis-workspace-list">
                    @csrf
                    @foreach ($options as $option)
                        <button
                            class="kis-workspace-option"
                            aria-label="{{ $option->name }}"
                            aria-describedby="workspace-members-{{ $option->id }}"
                            @if ($option->is($active))
                                type="button" aria-current="true" x-on:click="dismiss()"
                            @else
                                type="submit" formaction="{{ route('workspace.switch', $option) }}"
                            @endif
                        >
                            <x-workspace-avatar :workspace="$option" />
                            <span class="flex min-w-0 flex-1 flex-col items-start">
                                <span class="kis-workspace-option-name">{{ $option->name }}</span>
                                <span id="workspace-members-{{ $option->id }}" class="kis-workspace-members">{{ number_format($option->members_count, 0, ',', '.') }} anggota</span>
                            </span>
                            @if ($option->is($active))
                                <x-filament::icon icon="heroicon-m-check" aria-hidden="true" class="h-4 w-4 shrink-0" />
                            @endif
                        </button>
                    @endforeach
                </form>
            @endif
            @if ($canManage)
                <div class="kis-workspace-settings">
                    <a class="kis-workspace-option" href="{{ \App\Filament\Resources\WorkspaceResource::getUrl() }}">
                        <x-filament::icon icon="heroicon-o-adjustments-horizontal" aria-hidden="true" class="h-4 w-4 shrink-0" />
                        Atur Workspace
                    </a>
                </div>
            @endif
        </div>
    </div>
@endif
