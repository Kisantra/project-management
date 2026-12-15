<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\AI\ReadinessAssistant;
use App\Services\Projects\CaseReadiness;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ReviewCaseReadiness implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 78;

    public function __construct(
        public readonly int $userId,
        public readonly int $paperId,
        public readonly array $keys,
        public readonly string $hash,
        public readonly string $requestId,
    ) {}

    public static function key(int $userId, int $paperId, string $requestId): string
    {
        return "wp-readiness:$userId:$paperId:$requestId";
    }

    /** Share only a pointer to this reviewer's current, unexpired review with D-1. */
    public static function recent(int $userId, int $paperId, string $hash): array
    {
        $key = Cache::get(self::key($userId, $paperId, 'recent'));
        if (! $key || ! ($value = Cache::get($key))) {
            return [];
        }
        $review = Crypt::decrypt($value);

        return hash_equals($hash, $review['hash']) ? $review['findings'] : [];
    }

    public function handle(ReadinessAssistant $assistant): void
    {
        $key = self::key($this->userId, $this->paperId, $this->requestId);
        if (Cache::get($key) !== 'pending' || ! Cache::add($key.':claim', true, 180)) {
            return;
        }
        try {
            $check = new CaseReadiness($this->paperId, User::find($this->userId));
            $report = $check->report();
            if (! hash_equals($this->hash, $report['hash'])) {
                $this->finish('stale');

                return;
            }
            $input = $check->packet($report, $this->keys);
            if (Cache::get($key) === 'pending') {
                $result = $assistant->review($input);
                $this->finish(Crypt::encrypt(['hash' => $this->hash, 'findings' => $result]));
            }
        } catch (Throwable $e) {
            Log::warning('Pemeriksaan kesiapan kasus gagal', ['request' => $this->requestId, 'type' => $e::class, 'code' => $e->getCode()]);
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
            if (! in_array($value, ['failed', 'stale'], true)) {
                Cache::put(self::key($this->userId, $this->paperId, 'recent'), $key, now()->addMinutes(20));
            }
        }
    }
}
