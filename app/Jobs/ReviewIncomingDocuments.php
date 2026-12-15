<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\AI\IncomingContext;
use App\Services\AI\IncomingReview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ReviewIncomingDocuments implements ShouldQueue
{
    use Dispatchable,Queueable;

    public int $tries = 1;

    public int $timeout = 78;

    public function __construct(
        public readonly int $userId,
        public readonly int $paperId,
        public readonly string $rowKey,
        public readonly array $files,
        public readonly array $points,
        public readonly string $hash,
        public readonly string $requestId,
    ) {}

    public static function key(int $userId, int $paperId, string $requestId): string
    {
        return "wp-incoming:$userId:$paperId:$requestId";
    }

    public function handle(IncomingReview $assistant): void
    {
        $key = self::key($this->userId, $this->paperId, $this->requestId);
        if (Cache::get($key) !== 'pending' || ! Cache::add($key.':claim', true, 180)) {
            return;
        }
        try {
            $context = new IncomingContext($this->paperId, User::find($this->userId), $this->rowKey);
            $packet = $context->packet($this->files, $this->points);
            if (! hash_equals($this->hash, $packet['fingerprint'])) {
                $this->finish('stale');

                return;
            }
            if (Cache::get($key) === 'pending') {
                $result = $assistant->analyze($packet);
                $this->finish(Crypt::encrypt(['hash' => $this->hash, 'review' => $result]));
            }
        } catch (Throwable $e) {
            Log::warning('Pemeriksaan unggahan D-1 gagal', ['id' => $this->requestId, 'type' => $e::class, 'code' => $e->getCode()]);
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
