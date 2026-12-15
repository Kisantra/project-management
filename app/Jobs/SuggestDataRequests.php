<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\AI\DataRequestAssistant;
use App\Services\AI\DataRequestContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SuggestDataRequests implements ShouldQueue
{
    use Dispatchable,Queueable;

    public int $tries = 1;

    public int $timeout = 78;

    public function __construct(
        public readonly int $userId,
        public readonly int $paperId,
        public readonly array $points,
        public readonly string $hash,
        public readonly string $requestId,
    ) {}

    public static function key(int $userId, int $paperId, string $requestId): string
    {
        return "wp-requests:$userId:$paperId:$requestId";
    }

    public function handle(DataRequestAssistant $assistant): void
    {
        $key = self::key($this->userId, $this->paperId, $this->requestId);
        if (Cache::get($key) !== 'pending' || ! Cache::add($key.':claim', true, 180)) {
            return;
        }
        try {
            $snapshot = (new DataRequestContext($this->paperId, User::find($this->userId)))->snapshot();
            if (! hash_equals($this->hash, $snapshot['hash'])) {
                $this->finish('stale');

                return;
            }
            $input = DataRequestContext::packet($snapshot, $this->points);
            if (Cache::get($key) === 'pending') {
                $result = $assistant->suggest($input);
                $this->finish(Crypt::encrypt(['hash' => $this->hash, 'suggestions' => $result]));
            }
        } catch (Throwable $e) {
            Log::warning('Analisis permintaan data gagal', ['id' => $this->requestId, 'type' => $e::class, 'code' => $e->getCode()]);
            $this->finish('failed');
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->finish('failed');
    }

    private function finish(string $value): void
    {
        $key = self::key($this->userId, $this->paperId, $this->requestId);
        if (Cache::get($key) === 'pending') {
            Cache::put($key, $value, now()->addMinutes(20));
        }
    }
}
