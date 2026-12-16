<?php

namespace App\Services\Clients;

use App\Models\Client;
use App\Models\Pic;

/** Resolve Coretax accounts for this client only. Only opaque choices and masked labels go to the dialog. */
final class CoretaxPic
{
    public function __construct(
        public readonly string $source,
        public readonly string $name,
        public readonly ?string $nik,
        public readonly ?string $password,
        public readonly ?Pic $existing,
    ) {}

    /** @return array<string, self> */
    public static function choices(Client $client, string $name): array
    {
        $accounts = [];
        $primary = $client->clientCredential;
        if ($primary?->isActive()) {
            $accounts['Akun utama'] = [$primary->core_tax_user_id, $primary->core_tax_password];
        }

        $apps = $client->applicationCredentials()->where('is_active', true)
            ->whereHas('application', fn ($query) => $query->whereRaw("LOWER(TRIM(name)) IN ('coretax', 'core tax')"))
            ->orderByDesc('id')->get(['id', 'username', 'password']);
        foreach ($apps as $app) {
            $accounts['Akun aplikasi'.($apps->count() > 1 ? ' #'.$app->id : '')] = [$app->username, $app->password];
        }

        $choices = [];
        foreach ($accounts as $source => [$login, $password]) {
            if (blank($login) && blank($password)) {
                continue;
            }

            // Preserve leading zeroes. A username or a 15-digit NPWP is not a NIK.
            $digits = preg_replace('/[.\s-]+/', '', (string) $login);
            $nik = preg_match('/^[0-9]{16}$/D', $digits) ? $digits : null;
            $existing = $nik ? Pic::where('nik', $nik)->first(['id', 'name', 'nik']) : null;
            // Historical migrations copied some primary accounts into application_clients.
            $key = hash_hmac('sha256', serialize([$client->id, $name, $nik ?? $login, $password, $existing?->id, $existing?->name]), config('app.key'));
            $choices[$key] ??= new self($source, $name, $nik, filled($password) ? $password : null, $existing);
        }

        return $choices;
    }

    public function label(): string
    {
        return $this->source.' · '.($this->nik ? 'NIK •••• '.substr($this->nik, -4) : 'NIK perlu diisi');
    }

    public function description(): string
    {
        if ($this->existing) {
            return "NIK sudah terdaftar atas nama {$this->existing->name}. Tautkan PIC ini tanpa mengubah nama atau kata sandinya.";
        }

        return 'Nama PIC mengikuti nama klien. '
            .($this->nik ? 'NIK disalin dari ID pengguna Coretax. ' : 'ID pengguna bukan NIK 16 digit. Isi NIK secara manual. ')
            .($this->password !== null ? 'Kata sandi Coretax ikut disalin.' : 'Isi kata sandi secara manual.');
    }
}
