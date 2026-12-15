<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\AI\ResponseDraftAssistant;
use App\Services\AI\ResponseDraftContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ComposeResponseDraft implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 78;

    public function __construct(
        public readonly int $userId,
        public readonly int $paperId,
        public readonly int $issueId,
        public readonly array $selection,
        public readonly string $hash,
        public readonly string $requestId,
    ) {}

    public static function key(int $userId, int $paperId, string $requestId): string
    {
        return "wp-response-draft:$userId:$paperId:$requestId";
    }

    public function handle(ResponseDraftAssistant $assistant): void
    {
        $key = self::key($this->userId, $this->paperId, $this->requestId);
        if (Cache::get($key) !== 'pending' || ! Cache::add($key.':claim', true, 180)) {
            return;
        }
        try {
            $context = new ResponseDraftContext($this->paperId, User::find($this->userId));
            $source = $context->sources($this->issueId);
            $packet = ResponseDraftContext::packet($source, $this->selection['codes'], $this->selection['amounts'], (int) $context->paper->tax_year);
            if (! hash_equals($this->hash, $packet['hash'])) {
                $this->finish('stale');

                return;
            }
            if (Cache::get($key) !== 'pending') {
                return;
            }
            $result = $assistant->compose($packet['input']);
            $this->finish(Crypt::encrypt(['hash' => $this->hash, 'result' => $result]));
        } catch (ValidationException) {
            $this->finish('stale');
        } catch (Throwable $e) {
            Log::warning('Penyusunan tanggapan gagal', ['request' => $this->requestId, 'type' => $e::class, 'code' => $e->getCode()]);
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
