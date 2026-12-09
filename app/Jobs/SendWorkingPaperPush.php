<?php

namespace App\Jobs;

use App\Models\PushDevice;
use App\Models\WorkingPaper;
use App\Services\Projects\ExplanationPaper;
use App\Services\WebPush\PushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class SendWorkingPaperPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    private const MESSAGES = [
        'submitted' => 'Ada kertas kerja yang perlu diverifikasi.',
        'reviewed' => 'Ada kertas kerja yang menunggu persetujuan.',
        'returned' => 'Kertas kerjamu dikembalikan untuk diperbaiki.',
    ];

    public function __construct(
        public int $paperId,
        public int $revision,
        public string $status,
        public int $deviceId,
        public int $userId,
    ) {
        $this->onConnection(config('webpush.connection'))->afterCommit();
    }

    public static function forTransition(WorkingPaper $paper, int $actorId): void
    {
        if (! isset(self::MESSAGES[$paper->status])) {
            return;
        }

        $devices = PushDevice::query()->where('user_id', '!=', $actorId);
        if ($paper->status === 'returned') {
            $devices->where('user_id', $paper->prepared_by);
        } else {
            $roles = $paper->status === 'submitted' ? ExplanationPaper::VERIFY_ROLES : ExplanationPaper::APPROVE_ROLES;
            $devices->whereHas('user.roles', fn ($query) => $query->where('guard_name', 'web')->whereIn('name', $roles));
        }
        foreach ($devices->get(['id', 'user_id']) as $device) {
            self::dispatch($paper->id, $paper->revision_number, $paper->status, $device->id, $device->user_id);
        }
    }

    public function handle(PushSender $sender): void
    {
        $device = PushDevice::with('user')->where('user_id', $this->userId)->find($this->deviceId);
        $paper = WorkingPaper::with('project.client')->find($this->paperId);
        if (! $device || $device->user?->status !== 'active' || ! $paper || $paper->status !== $this->status
            || $paper->revision_number !== $this->revision || $paper->project->status === 'completed'
            || $paper->project->client?->status === 'Inactive' || ! WorkingPaper::canView($paper->project, $device->user->asProjectRecipient($paper->project))) {
            return;
        }

        $eligible = match ($this->status) {
            'submitted' => $device->user->hasAnyRole(ExplanationPaper::VERIFY_ROLES),
            'reviewed' => $device->user->hasAnyRole(ExplanationPaper::APPROVE_ROLES),
            'returned' => $paper->prepared_by == $this->userId,
            default => false,
        };
        if ($eligible) {
            $sender->send($device, [
                'body' => self::MESSAGES[$this->status],
                'url' => route('push.paper', ['paper' => $paper->id], false),
                'tag' => "paper-{$this->paperId}-{$this->revision}-{$this->status}",
            ]);
        }
    }
}
