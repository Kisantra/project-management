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

        File::ensureDirectoryExists(dirname($path), 0700);
        $temp = tempnam(dirname($path), 'vapid-');
        try {
            File::put($temp, json_encode(VAPID::createVapidKeys(), JSON_THROW_ON_ERROR), true);
            if (! @link($temp, $path) && ! is_file($path)) {
                $this->error('Kunci tidak dapat disimpan. Periksa direktori WEBPUSH_KEY_FILE.');

                return self::FAILURE;
            }
        } finally {
            unlink($temp);
        }

        $this->info('Kunci Web Push tersedia. Simpan file ini bersama cadangan rahasia aplikasi.');

        return self::SUCCESS;
    }
}
