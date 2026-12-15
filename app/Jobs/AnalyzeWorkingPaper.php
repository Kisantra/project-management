<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\WorkingPaperAssistant;
use App\Services\AI\WorkingPaperContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

final class AnalyzeWorkingPaper implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 70;

    public function __construct(
        public readonly int $userId,
        public readonly int $paperId,
        public readonly ?int $issueId,
        public readonly string $hash,
        public readonly string $requestId,
    ) {}

    public static function key(int $userId, string $requestId): string
    {
        return "wp-ai:{$userId}:{$requestId}";
    }

    public function handle(WorkingPaperAssistant $assistant): void
    {
        $key = self::key($this->userId, $this->requestId);
        if (Cache::get($key) !== 'pending') {
            return;
        }

        $paper = WorkingPaper::find($this->paperId);
        $user = User::find($this->userId);
        if (! $paper || ! WorkingPaperContext::enabled() || ! WorkingPaperContext::allowed($paper, $user)) {
            Cache::forget($key);

            return;
        }
        $context = WorkingPaperContext::build($paper, $this->issueId);
        if ($context['problem'] || $this->hash !== $context['hash']) {
            Cache::forget($key);

            return;
        }

        $audit = [
            'user_id' => $this->userId, 'paper_id' => $this->paperId, 'issue_id' => $this->issueId,
            'revision' => $paper->revision_number, 'source_hash' => $this->hash, 'request_id' => $this->requestId,
        ];
        try {
            $result = $assistant->generate($context['input']);
            $value = Crypt::encrypt($result);
            Log::info('Analisis kertas kerja selesai', $audit + ['model' => $result['model'], 'tokens' => $result['tokens']]);
        } catch (Throwable $exception) {
            // Provider/transport exceptions may include the prompt, authorization header or a fragment of the key.
            Log::warning('Analisis kertas kerja gagal', $audit + ['type' => $exception::class, 'code' => $exception->getCode()]);
            $value = 'failed';
        }
        if (Cache::get($key) === 'pending') {
            Cache::put($key, $value, now()->addMinutes(10));
        }
    }

    public function failed(?Throwable $exception): void
    {
        Cache::forget(self::key($this->userId, $this->requestId));
    }
}
