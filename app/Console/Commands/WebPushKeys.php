<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Minishlink\WebPush\VAPID;

class WebPushKeys extends Command
{
    protected $signature = 'webpush:keys';

    protected $description = 'Siapkan satu pasangan kunci push untuk instalasi Kisantra ini';

    public function handle(): int
    {
        $path = config('webpush.key_file');
        if (is_file($path)) {
            $this->info('Kunci Web Push sudah tersedia.');

            return self::SUCCESS;
        }

        $directory = dirname($path);
        if (! is_dir($directory)) {
            File::makeDirectory($directory, 0700, recursive: true, force: true);
        }

        $temp = is_dir($directory) && is_writable($directory) ? @tempnam($directory, 'vapid-') : false;
        try {
            // tempnam can fall back to system temp. Never stage a private key there.
            if ($temp === false || realpath(dirname($temp)) !== realpath($directory)) {
                $this->error('Tidak dapat membuat berkas kunci. Periksa izin tulis dan ruang disk direktori WEBPUSH_KEY_FILE.');

                return self::FAILURE;
            }

            $keys = json_encode(VAPID::createVapidKeys(), JSON_THROW_ON_ERROR);
            if (@file_put_contents($temp, $keys, LOCK_EX) !== strlen($keys)
                || (! @link($temp, $path) && ! is_file($path))) {
                $this->error('Kunci tidak dapat disimpan. Periksa direktori WEBPUSH_KEY_FILE.');

                return self::FAILURE;
            }
        } finally {
            if ($temp !== false) {
                unlink($temp);
            }
        }

        $this->info('Kunci Web Push tersedia. Simpan file ini bersama cadangan rahasia aplikasi.');

        return self::SUCCESS;
    }
}
