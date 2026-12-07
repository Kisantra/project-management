<?php

namespace App\Console\Commands;

use App\Models\PushDevice;
use App\Models\User;
use App\Services\WebPush\PushSender;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

class TestWebPush extends Command
{
    protected $signature = 'webpush:test {email : Email akun staf pemilik perangkat}';

    protected $description = 'Kirim notifikasi uji langsung ke perangkat terdaftar milik satu akun staf';

    public function handle(PushSender $sender): int
    {
        $user = User::where('email', trim($this->argument('email')))->first();
        if (! $user || $user->status !== 'active' || $user->hasRole('client')) {
            $this->error('Email tersebut tidak terdaftar sebagai akun staf aktif.');

            return self::FAILURE;
        }

        $devices = PushDevice::where('user_id', $user->id)->orderBy('id')->get();
        if ($devices->isEmpty()) {
            $this->warn('Belum ada perangkat. Buka menu akun → Notifikasi perangkat ini → Aktifkan notifikasi.');

            return self::FAILURE;
        }
        if (! $sender->keys()) {
            $this->error('Kunci belum tersedia. Jalankan php artisan webpush:keys.');

            return self::FAILURE;
        }

        $message = [
            'body' => 'Ini notifikasi uji Kisantra. Ketuk untuk membuka dashboard.',
            'url' => '/',
            'tag' => 'webpush-test-'.Str::uuid(),
        ];
        $accepted = 0;
        foreach ($devices as $device) {
            try {
                if ($sender->send($device, $message)) {
                    $accepted++;
                } else {
                    $this->warn("Perangkat #{$device->id} sudah kedaluwarsa. Aktifkan notifikasi kembali.");
                }
            } catch (Throwable $e) {
                $code = $e->getCode();
                $reason = is_int($code) && $code >= 100 && $code <= 599 ? "HTTP {$code}" : 'periksa konfigurasi Web Push dan koneksi server';
                $this->error("Perangkat #{$device->id} gagal dikirim ($reason).");
            }
        }

        $this->line("Layanan push menerima pesan untuk {$accepted} dari {$devices->count()} perangkat.");

        return $accepted === $devices->count() ? self::SUCCESS : self::FAILURE;
    }
}
