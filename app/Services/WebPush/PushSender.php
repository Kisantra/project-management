<?php

namespace App\Services\WebPush;

use App\Models\PushDevice;
use Illuminate\Support\Facades\File;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

class PushSender
{
    public function keys(): array
    {
        $path = config('webpush.key_file');

        return is_file($path) ? File::json($path, JSON_THROW_ON_ERROR) : [];
    }

    /** True when the push service accepts the message, false for an expired subscription. */
    public function send(PushDevice $device, array $message): bool
    {
        $keys = $this->keys();
        if (! $keys) {
            throw new RuntimeException('Kunci Web Push belum disiapkan.');
        }

        $client = new WebPush(['VAPID' => $keys + ['subject' => config('webpush.subject')]], ['TTL' => 3600], 10, ['allow_redirects' => false]);
        $report = $client->sendOneNotification(Subscription::create($device->subscription), json_encode($message, JSON_THROW_ON_ERROR));
        if ($report->isSubscriptionExpired()) {
            PushDevice::whereKey($device->id)->where('endpoint_hash', $device->endpoint_hash)->delete();

            return false;
        }
        if (! $report->isSuccess()) {
            $status = $report->getResponse()?->getStatusCode() ?? 0;
            throw new RuntimeException("Layanan Web Push gagal mengirim pesan (HTTP {$status}).", $status);
        }

        return true;
    }
}
