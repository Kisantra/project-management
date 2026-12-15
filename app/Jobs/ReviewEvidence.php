<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\AI\EvidenceContext;
use App\Services\AI\EvidenceReview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ReviewEvidence implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(
        public readonly int $userId,
        public readonly int $paperId,
        public readonly int $issueId,
        public readonly array $fileIds,
        public readonly string $fingerprint,
        public readonly string $requestId,
    ) {}

    public static function key(int $userId, string $id): string
    {
        return "wp-evidence:$userId:$id";
    }

    public function handle(EvidenceReview $review): void
    {
        $key = self::key($this->userId, $this->requestId);
        if (Cache::get($key) !== 'pending' || ! Cache::add($key.':claimed', true, 180)) {
            return;
        }
        try {
            $context = new EvidenceContext($this->paperId, User::find($this->userId));
            $packet = $context->packet($this->issueId, $this->fileIds);
            if (! hash_equals($this->fingerprint, $packet['fingerprint'])) {
                $this->finish('stale');

                return;
            }
            if (Cache::get($key) !== 'pending') {
                return;
            }
            $result = $review->analyze($packet);
            $this->finish(Crypt::encrypt($result));
        } catch (Throwable $e) {
            // Never log HTTP bodies, document fragments, or provider error messages.
            Log::warning('Analisis bukti gagal', [
                'paper' => $this->paperId, 'request' => $this->requestId,
                'type' => $e::class, 'code' => $e->getCode(),
            ]);
            $this->finish('failed');
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->finish('failed');
    }

    private function finish(string $value): void
    {
        $key = self::key($this->userId, $this->requestId);
        if (Cache::get($key) === 'pending') {
            Cache::put($key, $value, now()->addMinutes(20));
        }
    }
}
