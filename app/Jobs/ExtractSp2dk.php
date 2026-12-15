<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Project;
use App\Models\Sp2dkImport;
use App\Models\User;
use App\Services\AI\Sp2dkExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ExtractSp2dk implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 78;

    public function __construct(public readonly string $id) {}

    public function handle(Sp2dkExtractor $extractor): void
    {
        // Claim once, even if the queue delivers the same identifier twice.
        if (! Sp2dkImport::whereKey($this->id)->where('status', 'queued')->where('expires_at', '>', now())
            ->update(['status' => 'pending'])) {
            return;
        }

        try {
            $draft = Sp2dkImport::findOrFail($this->id);
            $project = Project::findOrFail($draft->project_id);
            if (! Sp2dkImport::allowed($project, User::find($draft->user_id))
                || $draft->version !== Sp2dkImport::version($project)) {
                $this->finish('stale');

                return;
            }
            $result = $extractor->extract($draft->bytes(), $draft->pages);
            $this->finish($result === null ? 'invalid' : 'review', $result);
        } catch (Throwable $exception) {
            Log::warning('Analisis SP2DK gagal', [
                'id' => $this->id, 'type' => $exception::class, 'code' => $exception->getCode(),
            ]);
            $this->finish('failed');
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->finish('failed');
    }

    private function finish(string $status, ?array $result = null): void
    {
        // Use the encrypted cast before the conditional write. Never restore a discarded draft.
        $attributes = (new Sp2dkImport)->forceFill(['status' => $status, 'result' => $result])->getAttributes();
        Sp2dkImport::whereKey($this->id)->where('status', 'pending')->where('expires_at', '>', now())->update($attributes);
    }
}
