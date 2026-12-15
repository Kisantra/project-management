<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\ReconciliationAssistant;
use App\Services\Projects\ReconciliationDraft;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

final class AssistReconciliation implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 78;

    public function __construct(public readonly int $userId, public readonly int $paperId, public readonly string $id) {}

    public function handle(ReconciliationAssistant $assistant): void
    {
        $key = ReconciliationDraft::key($this->userId, $this->paperId, $this->id);
        try {
            $request = ReconciliationDraft::read($key);
            if (! $request || $request['status'] !== 'pending' || ! Cache::add($key.':processing', true, 180)) {
                return;
            }
            $paper = WorkingPaper::findOrFail($this->paperId);
            $draft = ReconciliationDraft::key($this->userId, $this->paperId, $request['batch']);
            if (! ReconciliationDraft::allowed($paper, User::find($this->userId))
                || ! Cache::has($draft) || $request['version'] !== ReconciliationDraft::version($paper)) {
                Cache::forget($key);

                return;
            }
            $result = $assistant->suggest($paper->index_code, $request['mode'], $request['input']);
            if (Cache::has($key)) {
                ReconciliationDraft::put($key, ['status' => 'done', 'result' => $result, 'hash' => $request['hash']], 10);
            }
        } catch (Throwable $e) {
            Log::warning('Asisten rekonsiliasi gagal', ['id' => $this->id, 'type' => $e::class, 'code' => $e->getCode()]);
            $this->failed($e);
        }
    }

    public function failed(?Throwable $exception): void
    {
        ReconciliationDraft::put(ReconciliationDraft::key($this->userId, $this->paperId, $this->id), ['status' => 'failed'], 2);
    }
}
