@php
    $npwp = $this->getFormattedNpwp();
    $report = $this->completeness();
    $contact = $this->primaryContact();
    $whatsapp = $this->whatsAppUrl($contact?->mobile ?: $contact?->phone);
    $hasContract = $this->hasTaxContract();
    $ar = $client->accountRepresentative;
    $arName = $ar?->name ?: $client->account_representative;
    $arPhone = $ar?->phone_number ?: $client->ar_phone_number;
    $arOffice = $ar?->KPP ?: $ar?->kpp;
    $arWhatsapp = $this->whatsAppUrl($arPhone);
    $isBusiness = $client->client_type === 'Badan';
@endphp

<div class="client-dossier">
    <div class="client-dossier__main">
        <section class="client-sheet client-sheet--tax" id="sec-pajak" tabindex="-1" aria-labelledby="client-tax-title">
            <h2 id="client-tax-title"><x-heroicon-o-identification aria-hidden="true" />Identitas pajak</h2>
            <dl>
                <div class="client-tax-number">
                    <dt>NPWP</dt>
                    <dd>
                        @if ($npwp)
                            <span>{{ $npwp }}</span>
                            <div x-data="{ state: '', timer: null }">
                                <button type="button" class="client-copy" aria-label="Salin NPWP" title="Salin NPWP"
                                    @click="clearTimeout(timer); try { await navigator.clipboard.writeText(@js($npwp)); state = 'Tersalin' } catch { state = 'Gagal menyalin' } timer = setTimeout(() => state = '', 2500)">
                                    <x-heroicon-o-square-2-stack aria-hidden="true" x-show="state !== 'Tersalin'" />
                                    <x-heroicon-m-check aria-hidden="true" x-show="state === 'Tersalin'" x-cloak />
                                </button>
                                <span class="client-copy__feedback" role="status" x-text="state"></span>
                            </div>
                        @else
                            <span class="client-profile-missing">Belum diisi</span>
                        @endif
                    </dd>
                </div>
                <x-client-management.profile-field label="Status PKP" :value="$client->pkp_status ? $this->getPkpStatusLabel() : null" />
                <x-client-management.profile-field label="EFIN">
                    @if (filled($client->EFIN))
                        <div class="client-sensitive" x-data="{ visible: false }">
                            <span x-show="!visible" aria-hidden="true">••••••••••</span>
                            <span x-show="visible" x-cloak>{{ $client->EFIN }}</span>
                            <button type="button" :aria-expanded="visible" @click="visible = !visible"
                                x-text="visible ? 'Sembunyikan EFIN' : 'Lihat EFIN'">Lihat EFIN</button>
                        </div>
                    @else
                        <span class="client-profile-missing">Belum diisi · opsional</span>
                    @endif
                </x-client-management.profile-field>
                @if ($isBusiness)
                    <x-client-management.profile-field label="Kode lapangan usaha" :value="$client->klu" />
                @endif
            </dl>
        </section>

        <section class="client-sheet" id="sec-identitas" tabindex="-1" aria-labelledby="client-legal-title">
            <h2 id="client-legal-title"><x-heroicon-o-building-office-2 aria-hidden="true" />Identitas legal</h2>
            <dl>
                <x-client-management.profile-field label="Nama legal" :value="$client->name" />
                <x-client-management.profile-field label="Tipe klien" :value="$client->client_type" />
                @if ($isBusiness || $client->client_type === 'Pemerintah' || $client->client_subtype)
                    <x-client-management.profile-field :label="$client->client_type === 'Pemerintah' ? 'Jenis instansi' : 'Bentuk badan'" :value="$client->client_subtype" />
                @endif
                <x-client-management.profile-field label="Logo" :value="filled($client->logo) ? 'Terpasang' : 'Belum diunggah'" />
                <x-client-management.profile-field label="Terdaftar" :value="$client->created_at?->locale('id')->translatedFormat('j F Y')" />
            </dl>
        </section>
    </div>

    <aside class="client-dossier__side" aria-label="Kontak dan kelengkapan">
        <section class="client-sheet client-sheet--contact" id="sec-kontak" tabindex="-1" aria-labelledby="client-contact-title">
            <h2 id="client-contact-title"><x-heroicon-o-chat-bubble-left-right aria-hidden="true" />Kontak utama</h2>
            @if ($contact?->name)
                <div class="client-contact-person">
                    <span class="client-person-avatar" aria-hidden="true">{{ \App\Support\Ui\ClientAvatar::initials($contact->name) }}</span>
                    <div><strong>{{ $contact->name }}</strong>@if ($contact->position)<small>{{ $contact->position }}</small>@endif</div>
                </div>
            @endif
            <dl class="client-contact-list">
                @if ($client->email)
                    <div><dt><x-heroicon-o-envelope aria-hidden="true" /><span class="sr-only">Email klien</span></dt><dd>@if ($contact?->email && $contact->email !== $client->email)<span class="client-channel-label">Email klien</span>@endif<a href="mailto:{{ $client->email }}">{{ $client->email }}</a></dd></div>
                @endif
                @if ($contact?->email && $contact->email !== $client->email)
                    <div><dt><x-heroicon-o-at-symbol aria-hidden="true" /><span class="sr-only">Email kontak</span></dt><dd><span class="client-channel-label">Email kontak</span><a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a></dd></div>
                @endif
                @if ($contact?->phone)
                    <div><dt><x-heroicon-o-phone aria-hidden="true" /><span class="sr-only">Telepon</span></dt><dd><a href="tel:{{ $contact->phone }}">{{ $contact->phone }}</a></dd></div>
                @endif
                @if ($whatsapp)
                    <div><dt><x-heroicon-o-chat-bubble-oval-left aria-hidden="true" /><span class="sr-only">WhatsApp</span></dt><dd><a href="{{ $whatsapp }}" target="_blank" rel="noopener">{{ $contact->mobile ?: $contact->phone }} <small>WhatsApp ↗</small></a></dd></div>
                @endif
            </dl>
            @unless ($client->email || $contact?->email || $contact?->phone || $contact?->mobile)
                <p class="client-profile-empty">Email dan nomor telepon belum diisi.</p>
            @endunless
            <div class="client-address">
                <h3>Alamat domisili</h3>
                @if ($client->adress)
                    <address>{{ $client->adress }}</address>
                    <a class="client-map" href="https://www.google.com/maps/search/?api=1&query={{ urlencode($client->adress) }}" target="_blank" rel="noopener">Buka di peta <x-heroicon-m-arrow-up-right aria-hidden="true" /></a>
                @else
                    <p class="client-profile-missing">Belum diisi</p>
                @endif
            </div>
        </section>

        @if (isset($report['groups']['pj']) || $ar || $arName || $arPhone || $client->pic)
            <section class="client-sheet" id="sec-pj" tabindex="-1" aria-labelledby="client-owner-title">
                <h2 id="client-owner-title"><x-heroicon-o-user-group aria-hidden="true" />Penanggung jawab</h2>
                <dl class="client-owners">
                    @if ($isBusiness || $client->pic)
                        <x-client-management.profile-field label="PIC klien" :value="$client->pic?->name" />
                    @endif
                    <x-client-management.profile-field :label="$hasContract ? 'Account Representative' : 'Account Representative (opsional)'">
                        @if ($arName || $arOffice || $arPhone || $ar?->email)
                            {{ $arName }} @if ($arOffice)<small>{{ $arOffice }}</small>@endif
                            @if ($arPhone || $ar?->email)
                                <div class="client-owner-links">
                                    @if ($arPhone)<a href="tel:{{ $arPhone }}">Telepon</a>@endif
                                    @if ($arWhatsapp)<a href="{{ $arWhatsapp }}" target="_blank" rel="noopener">WhatsApp</a>@endif
                                    @if ($ar?->email)<a href="mailto:{{ $ar->email }}">Email</a>@endif
                                </div>
                            @endif
                        @else
                            <span class="client-profile-missing">Belum ditentukan</span>
                        @endif
                    </x-client-management.profile-field>
                </dl>
            </section>
        @endif

        <details class="client-completeness">
            <summary>
                <span class="client-completeness__label">
                    <strong>Kelengkapan profil</strong><span>{{ $report['filled'] }} dari {{ $report['total'] }} data terisi</span>
                </span>
                <span class="client-completeness__percent">{{ $report['pct'] }}%</span>
                <x-heroicon-m-chevron-down class="client-completeness__chevron" aria-hidden="true" />
                <progress value="{{ $report['filled'] }}" max="{{ $report['total'] }}" aria-label="Kelengkapan profil"></progress>
            </summary>
            <ul>
                @foreach ($report['groups'] as $key => $group)
                    <li>
                        <a href="#sec-{{ $key }}" @click.prevent="document.getElementById('sec-{{ $key }}').focus()">
                            <span>{{ $group['label'] }}</span><span>{{ $group['filled'] }}/{{ $group['total'] }}</span>
                        </a>
                        @if ($group['missing'])<small>Belum diisi: {{ implode(', ', $group['missing']) }}.</small>@endif
                    </li>
                @endforeach
            </ul>
        </details>
    </aside>
</div>
