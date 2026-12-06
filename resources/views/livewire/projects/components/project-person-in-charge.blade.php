<aside class="pd-team-lead" aria-labelledby="pd-lead-title">
    <h3 id="pd-lead-title"><x-heroicon-o-identification aria-hidden="true" />Penanggung jawab</h3>
    <div class="pd-lead-person">
        <span @class(['pd-av pd-lead-avatar', 'is-vacant' => ! $project->pic]) aria-hidden="true">
            @if ($project->pic)
                @include('livewire.projects.partials.avatar', ['user' => $project->pic])
            @else
                <x-heroicon-o-user />
            @endif
        </span>
        <div class="pd-team-identity">
            <p class="pd-lead-name">{{ $project->pic?->name ?? 'PIC belum ditentukan' }}</p>
            @if ($project->pic)
                <p class="pd-team-role">Menangani {{ $project->pic->userClients()->count() }} klien</p>
            @endif
        </div>
    </div>
    @if ($project->pic)
        <a class="pd-team-contact" href="mailto:{{ $project->pic->email }}">
            <x-heroicon-o-envelope aria-hidden="true" /><span>{{ $project->pic->email }}</span>
        </a>
    @endif
    @if ($canManagePic)
        <div class="pd-lead-actions">
            <x-filament::button color="gray" size="sm" :icon="$project->pic ? 'heroicon-o-pencil-square' : 'heroicon-o-user-plus'"
                wire:click="openChangePicModal">{{ $project->pic ? 'Ubah PIC' : 'Tugaskan PIC' }}</x-filament::button>
            @if ($project->pic)
                <x-filament::dropdown placement="bottom-end">
                    <x-slot name="trigger">
                        <x-filament::icon-button icon="heroicon-m-ellipsis-horizontal" color="gray" label="Opsi penanggung jawab" />
                    </x-slot>
                    <x-filament::dropdown.list>
                        <x-filament::dropdown.list.item icon="heroicon-o-user-minus" color="danger" wire:click="mountAction('clearPic')">
                            Hapus PIC
                        </x-filament::dropdown.list.item>
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            @endif
        </div>
    @endif
    <x-filament-actions::modals />
</aside>
