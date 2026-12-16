@php
    use App\Support\Ui\ClientAvatar;
    use App\Support\Ui\Tone;
    $logo = ClientAvatar::url($client->logo);
@endphp

<header class="client-profile-header {{ ($editing ?? false) ? 'client-profile' : '' }}">
    @if (filament()->hasBreadcrumbs())
        <x-filament::breadcrumbs :breadcrumbs="[\App\Filament\Resources\ClientResource::getUrl('index') => 'Klien', ($editing ?? false) ? 'Ubah profil' : 'Detail klien']" />
    @endif
    <div class="client-profile-heading">
        <div class="client-profile-heading__identity">
            <div class="client-profile-avatar" aria-hidden="true">
                {{ ClientAvatar::initials($client->name) }}
                @if ($logo)
                    <img src="{{ $logo }}" alt="" x-data x-on:error="$el.hidden = true">
                @endif
            </div>
            <div class="min-w-0">
                <h1>{{ $client->name }}</h1>
                <div class="client-profile-meta">
                    @if ($client->status)
                        <x-kis.badge :tone="Tone::forClientStatus($client->status)" dot size="sm">{{ match ($client->status) { 'Active' => 'Aktif', 'Inactive' => 'Nonaktif', default => $client->status } }}</x-kis.badge>
                    @endif
                    @if ($client->client_type)<span>{{ $client->client_type }}</span>@endif
                    @if ($client->pkp_status)<span>{{ $client->pkp_status }}</span>@endif
                </div>
            </div>
        </div>
        <div class="client-profile-actions">
            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, scopes: $this->getRenderHookScopes()) }}
            <x-filament::actions :actions="$this->getCachedHeaderActions()" />
            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, scopes: $this->getRenderHookScopes()) }}
        </div>
    </div>
</header>
