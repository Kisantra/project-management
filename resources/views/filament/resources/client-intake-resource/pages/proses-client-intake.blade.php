@php
    use App\Filament\Resources\ClientResource;
    use App\Models\ClientIntake;
    use App\Support\Ui\ClientAvatar;

    $intake = $this->getIntake()->loadMissing('suggestedClient', 'client');
    $date = fn ($value) => $value?->locale('id')->translatedFormat('j M Y');
    $waited = $intake->waitingDays();
    $status = match (true) {
        $intake->isWithdrawn() => ['Batal di CM', 'red'],
        $intake->isCompleted() => ['Selesai', 'blue'],
        $intake->isOverdue() => ['Menunggu ' . $waited . ' hari', 'red'],
        default => ['Menunggu dicek', 'outline'],
    };
    $contact = collect([$intake->sent('contact.name'), $intake->sent('contact.position')])->filter()->implode(' · ');
@endphp

<x-filament-panels::page class="intake-review">
    {{-- Cancelled in CM: before processing it cannot be processed; afterwards the client and project stay. --}}
    @if ($intake->isWithdrawn())
        <div role="alert" class="kis-callout is-red kis-intake-alert">
            <x-heroicon-m-x-circle class="kis-callout__icon" />
            <div class="kis-callout__body">
                <p class="kis-callout__title">
                    Deal dibatalkan di Client Management{{ filled($intake->withdrawn_detail) ? ': ' . $intake->withdrawn_detail : '' }}
                </p>
                <p>
                    Dibatalkan {{ $intake->withdrawn_at->locale('id')->translatedFormat('j M Y H.i') }}.
                    @if (filled($intake->withdrawn_note))
                        Catatan: {{ $intake->withdrawn_note }}
                    @endif
                </p>
                @if ($intake->isCompleted())
                    <p>Klien dan proyeknya sudah dibuat dan tidak dihapus. Tinjau apakah proyek perlu dihentikan atau status klien diubah.</p>
                @endif
            </div>
        </div>
    @endif

    <div class="intake-layout">
        <aside class="intake-summary" aria-label="Ringkasan deal">
            <div class="intake-summary__head">
                <x-kis.badge :tone="$status[1]" dot>{{ $status[0] }}</x-kis.badge>
                <span>Diterima {{ $waited === 0 ? 'hari ini' : $waited . ' hari lalu' }}</span>
            </div>

            <div class="intake-client">
                <span class="kis-gtile" aria-hidden="true">{{ ClientAvatar::initials($intake->name) }}</span>
                <div>
                    <h2>{{ $intake->name }}</h2>
                    <span>{{ collect([$intake->entity, $intake->sent('client_type')])->filter()->implode(' · ') ?: '–' }}</span>
                </div>
            </div>

            <dl class="intake-deal">
                <div><dt>Layanan</dt><dd>{{ $intake->service ?: '–' }}</dd></div>
                <div><dt>Nilai deal</dt><dd>{{ ClientIntake::formatRupiah($intake->deal_value) ?? '–' }}</dd></div>
            </dl>

            <details class="intake-reference" open wire:ignore.self x-data
                x-init="$nextTick(() => { if (getComputedStyle($el).getPropertyValue('--compact-deal').trim() === '1') $el.open = false })">
                <summary>
                    Rincian dari CM
                    <x-heroicon-m-chevron-down aria-hidden="true" />
                </summary>
                <dl class="intake-facts">
                    <div><dt>Tanggal deal</dt><dd>{{ $date($intake->deal_at) ?? '–' }}</dd></div>
                    <div><dt>PJ marketing</dt><dd>{{ $intake->marketing_owner ?: '–' }}</dd></div>
                    <div>
                        <dt>{{ $intake->isPending() ? 'Saran awal' : 'Di PM' }}</dt>
                        <dd>
                            @if ($intake->client)
                                <a href="{{ ClientResource::getUrl('view', ['record' => $intake->client]) }}">{{ $intake->client->name }}</a>
                            @elseif ($intake->suggestedClient)
                                {{ $intake->suggestedClient->name }}
                            @elseif (! $intake->isPending())
                                {{ $intake->isCompleted() ? 'Klien sudah dihapus' : 'Belum diproses' }}
                            @else
                                Klien baru
                            @endif
                        </dd>
                    </div>
                </dl>
                <dl class="intake-facts">
                    <div><dt>NPWP</dt><dd>{{ $intake->sent('npwp') ?: '–' }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $intake->sent('email') ?: '–' }}</dd></div>
                    <div class="intake-stacked"><dt>Alamat</dt><dd>{{ $intake->sent('address') ?: '–' }}</dd></div>
                    <div class="intake-stacked">
                        <dt>Kontak</dt>
                        <dd>
                            {{ $contact ?: '–' }}
                            @if (filled($intake->sent('contact.phone')))
                                <span>{{ $intake->sent('contact.phone') }}</span>
                            @endif
                            @if (filled($intake->sent('contact.email')))
                                <span>{{ $intake->sent('contact.email') }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </details>
        </aside>

        <div class="intake-work">
            <x-filament-panels::form
                id="form"
                :wire:key="$this->getId() . '.forms.data'"
                wire:submit="process"
            >
                {{ $this->form }}
            </x-filament-panels::form>

            {{-- Keep the preview independent of wizard validation and the action bar. --}}
            <details class="intake-contracts" open wire:ignore.self>
                <summary>
                    <x-heroicon-o-paper-clip aria-hidden="true" />
                    Kontrak &amp; lampiran dari CM
                    <x-heroicon-m-chevron-down aria-hidden="true" />
                </summary>
                <livewire:clients.intake-contract-panel
                    :cm-lead-id="$intake->cm_lead_id"
                    :key="'cm-contract-' . $intake->id"
                    lazy
                />
            </details>
        </div>
    </div>
</x-filament-panels::page>
